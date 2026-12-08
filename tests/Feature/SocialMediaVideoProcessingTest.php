<?php
namespace Tests\Feature;
use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class SocialMediaVideoProcessingTest extends TestCase
{
    use RefreshDatabase;
    public function test_linkedin_processing_polls_then_posts_once(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,'social_media.video_enabled'=>true,'social_media.linkedin'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'202609']]);
        $actor=User::create(['name'=>'Video Admin','username'=>'smm_video','email'=>'smm-video@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'linkedin','provider_page_id'=>'123','name'=>'Organization','access_token'=>'fixture','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Video post','page_ids'=>[$page->id],'version'=>1,'status'=>'processing']);
        $row=$post->publications()->create(['page_id'=>$page->id,'approved_by'=>$actor->id,'approval_hash'=>app(PublicationBatch::class)->fingerprint($post),'status'=>'processing','mode'=>'now','scheduled_at'=>now()->subMinutes(5),'claimed_at'=>now()->subMinutes(5),'provider_video_id'=>'urn:li:video:abc','processing_state'=>['stage'=>'linkedin_wait','started'=>time()]]);
        $row->timestamps=false;$row->updated_at=now()->subMinutes(2);$row->save();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.linkedin.com/rest/videos/*'=>Http::response(['id'=>'urn:li:video:abc','owner'=>'urn:li:organization:123','status'=>'AVAILABLE']),
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[['organization'=>'urn:li:organization:123','role'=>'ADMINISTRATOR','state'=>'APPROVED']]]),
            'https://api.linkedin.com/rest/organizations/123'=>Http::response(['id'=>123,'localizedName'=>'Organization']),
            'https://api.linkedin.com/rest/posts'=>Http::response([],201,['x-restli-id'=>'urn:li:share:456']),
        ]);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('urn:li:share:456',$row->fresh()->provider_post_id);
        $this->assertSame('urn:li:video:abc',$row->fresh()->provider_video_id);
        Http::assertSentCount(4);
    }

    private function memberFixture(): array
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,'social_media.video_enabled'=>true,'social_media.linkedin_member_publishing_enabled'=>true,'social_media.linkedin_member_video_enabled'=>true,'social_media.linkedin'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'202611']]);
        $actor=User::create(['name'=>'Member Video','username'=>'smm_member_video','email'=>'smm-member-video@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'linkedin_member','provider_page_id'=>'Member_A7','name'=>'Member','access_token'=>'fixture-member','verified_at'=>now(),'expires_at'=>now()->addDays(2)]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Member video','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        $post->attachments()->create(['disk'=>'local','path'=>'social-media/snapshots/00000000-0000-4000-8000-000000000001','mime'=>'video/mp4','bytes'=>1024,'sha256'=>str_repeat('a',64),'position'=>1]);
        Http::preventStrayRequests();
        return [$actor,$page,$post];
    }

    private function pendingMember($actor,$page,$post): \App\Models\SocialMediaPublication
    {
        $post->update(['status'=>'processing']);
        $row=$post->publications()->create(['page_id'=>$page->id,'approved_by'=>$actor->id,'approval_hash'=>app(PublicationBatch::class)->fingerprint($post),'status'=>'processing','mode'=>'now','scheduled_at'=>now()->subMinutes(5),'claimed_at'=>now()->subMinutes(5),'provider_video_id'=>'urn:li:video:abc','processing_state'=>['stage'=>'linkedin_wait','started'=>time()]]);
        $row->timestamps=false;$row->updated_at=now()->subMinutes(2);$row->save();
        return $row;
    }

    public function test_member_video_requires_independent_flags_and_valid_size(): void
    {
        [$actor,$page,$post]=$this->memberFixture();
        Http::fake([]);
        $this->actingAs($actor);
        $args=['fingerprint'=>app(PublicationBatch::class)->fingerprint($post),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!'];
        config(['social_media.linkedin_member_video_enabled'=>false]);
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(422);
        config(['social_media.linkedin_member_video_enabled'=>true,'social_media.video_enabled'=>false]);
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(422);
        config(['social_media.video_enabled'=>true]);
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertRedirect();
        $this->assertDatabaseCount('social_media_publications',1);
        Http::assertNothingSent();
    }

    public function test_member_ready_asset_is_published_once_with_person_owner(): void
    {
        [$actor,$page,$post]=$this->memberFixture();$row=$this->pendingMember($actor,$page,$post);
        Http::fake([
            'https://api.linkedin.com/rest/videos/*'=>Http::response(['id'=>'urn:li:video:abc','owner'=>'urn:li:person:Member_A7','status'=>'AVAILABLE']),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/rest/posts'=>Http::response([],201,['x-restli-id'=>'urn:li:share:456']),
        ]);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('urn:li:share:456',$row->fresh()->provider_post_id);
        Http::assertSentCount(3);
        Http::assertSent(fn($r)=>$r->url()==='https://api.linkedin.com/rest/posts'&&$r['author']==='urn:li:person:Member_A7'&&$r['content']['media']['id']==='urn:li:video:abc');
    }

    public function test_member_wrong_asset_owner_never_publishes(): void
    {
        [$actor,$page,$post]=$this->memberFixture();$row=$this->pendingMember($actor,$page,$post);
        Http::fake(['https://api.linkedin.com/rest/videos/*'=>Http::response(['id'=>'urn:li:video:abc','owner'=>'urn:li:person:SomeoneElse','status'=>'AVAILABLE'])]);
        $this->assertSame('failed',app(PublicationWorker::class)->runOne());
        $this->assertNull($row->fresh()->provider_post_id);Http::assertSentCount(1);
    }

    public function test_member_ambiguous_public_write_is_never_replayed(): void
    {
        [$actor,$page,$post]=$this->memberFixture();$row=$this->pendingMember($actor,$page,$post);
        Http::fake([
            'https://api.linkedin.com/rest/videos/*'=>Http::response(['id'=>'urn:li:video:abc','owner'=>'urn:li:person:Member_A7','status'=>'AVAILABLE']),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/rest/posts'=>Http::response([],503),
        ]);
        $worker=app(PublicationWorker::class);
        $this->assertSame('unconfirmed',$worker->runOne());$this->assertSame('idle',$worker->runOne());Http::assertSentCount(3);
    }

    public function test_member_signed_upload_url_and_complete_partition_are_validated(): void
    {
        $video=app(\App\Support\SocialMedia\VideoPublisher::class);
        $urn='urn:li:video:abc';
        $url='https://www.linkedin.com/dms-uploads/AA/bB/abc/uploadedVideo/123456789012345?sig=fixture';
        $this->assertTrue($video::validMemberVideoUploadUrl($url,$urn));
        $this->assertTrue($video::validMemberVideoUploadUrl('https://www.linkedin.com/dms-uploads/abc/uploadedVideo?sig=fixture',$urn));
        foreach([str_replace('/abc/','/wrong/',$url),str_replace('www.linkedin.com','evil.example',$url),$url.'#fragment',strtok($url,'?')] as $bad)$this->assertFalse($video::validMemberVideoUploadUrl($bad,$urn));
        $parts=[['firstByte'=>0,'lastByte'=>9,'uploadUrl'=>$url],['firstByte'=>10,'lastByte'=>19,'uploadUrl'=>$url]];
        $this->assertTrue($video->validVideoPartition($parts,20,$urn,true));
        $this->assertFalse($video->validVideoPartition($parts,21,$urn,true));
        $parts[1]['firstByte']=11;
        $this->assertFalse($video->validVideoPartition($parts,20,$urn,true));
    }


    public function test_existing_large_video_draft_can_be_reviewed_and_confirmed_without_reupload(): void
    {
        [$actor,$page,$post]=$this->memberFixture();
        Http::fake([]);
        config(['social_media.video_max_kb'=>102400]);
        $post->attachments()->update(['bytes'=>38503831]);
        $batch=app(PublicationBatch::class);
        $this->assertTrue($batch->memberMediaAllowed($post));
        $this->assertNull($batch->memberMediaRejection($post));
        $this->actingAs($actor)->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Confirm publication');
        $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>$batch->fingerprint($post),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!'])->assertRedirect();
        $this->assertDatabaseCount('social_media_publications',1);
        $this->assertSame(38503831,(int)$post->attachments()->sole()->bytes);
        Http::assertNothingSent();
    }

    public function test_member_video_limit_and_lower_application_cap_are_enforced(): void
    {
        [$actor,$page,$post]=$this->memberFixture();
        Http::fake([]);
        config(['social_media.video_max_kb'=>102400]);
        $batch=app(PublicationBatch::class);
        $limit=45*1024*1024;
        $this->assertSame($limit,PublicationBatch::memberVideoMaxBytes());
        $post->attachments()->update(['bytes'=>$limit]);
        $this->assertTrue($batch->memberMediaAllowed($post));
        $post->attachments()->update(['bytes'=>$limit+1]);
        $this->assertFalse($batch->memberMediaAllowed($post));
        $this->assertStringContainsString('at most 45.00 MiB',$batch->memberMediaRejection($post));
        $this->actingAs($actor)->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('at most 45.00 MiB')->assertDontSee('Confirm publication');
        $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>$batch->fingerprint($post),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!'])->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        config(['social_media.video_max_kb'=>20480]);
        $post->attachments()->update(['bytes'=>38503831]);
        $this->assertFalse($batch->memberMediaAllowed($post));
        $this->assertSame(20*1024*1024,PublicationBatch::memberVideoMaxBytes());
        Http::assertNothingSent();
    }


    public function test_shortened_video_commentary_and_new_member_limit_coexist(): void
    {
        [$actor,$page,$post]=$this->memberFixture();
        config(['short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true,'social_media.video_max_kb'=>102400]);
        $original='https://bambodia.com/product/fixture-video';
        $link=app(\App\Support\SocialMedia\ShortLinkService::class)->create($actor,$original);
        $post->update(['body'=>$original,'publishing_body'=>$link->publicUrl(),'shorten_urls'=>true]);
        $post->attachments()->update(['bytes'=>38503831]);
        $batch=app(PublicationBatch::class);
        $this->assertSame(45*1024*1024,PublicationBatch::memberVideoMaxBytes());
        $this->assertTrue($batch->memberMediaAllowed($post));
        $this->actingAs($actor)->get(route('dashboard.social-media.preview',$post))->assertOk()
            ->assertSee($link->publicUrl())->assertSee('Original post content')->assertSee('Confirm publication');
        $row=$this->pendingMember($actor,$page,$post);
        Http::fake([
            'https://api.linkedin.com/rest/videos/*'=>Http::response(['id'=>'urn:li:video:abc','owner'=>'urn:li:person:Member_A7','status'=>'AVAILABLE']),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/rest/posts'=>Http::response([],201,['x-restli-id'=>'urn:li:share:456']),
        ]);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('urn:li:share:456',$row->fresh()->provider_post_id);
        Http::assertSentCount(3);
        Http::assertSent(fn($r)=>$r->url()==='https://api.linkedin.com/rest/posts'&&$r['commentary']===$link->publicUrl());
        $this->assertSame($original,$post->fresh()->body);
    }

}
