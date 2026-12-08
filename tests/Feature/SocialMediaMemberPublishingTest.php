<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http,Storage};
use Tests\TestCase;

class SocialMediaMemberPublishingTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $suffix): User
    {
        return User::create(['name'=>'Member Publisher '.$suffix,'username'=>'smm_pub_'.$suffix,'email'=>'smm-pub-'.$suffix.'@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }

    private function fixture(): array
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.linkedin_member_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>false,'social_media.video_enabled'=>false]);
        Storage::fake('local');Http::preventStrayRequests();
        $owner=$this->actor('owner');
        $page=SocialMediaPage::create(['connected_by'=>$owner->id,'provider'=>'linkedin_member','provider_page_id'=>'Member_A7','name'=>'Private member','access_token'=>'fixture-member-token','verified_at'=>now(),'expires_at'=>now()->addHour()]);
        $post=SocialMediaPost::create(['created_by'=>$owner->id,'body'=>'Fixture post','page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $this->actingAs($owner);
        return [$owner,$page,$post];
    }

    private function confirmPost(SocialMediaPost $post,array $extra=[])
    {
        return $this->post(route('dashboard.social-media.confirm',$post),$extra+['fingerprint'=>app(PublicationBatch::class)->fingerprint($post->fresh()),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!']);
    }

    private function attachPhoto(SocialMediaPost $post): string
    {
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        $this->post(route('dashboard.social-media.media.store',$post),['version'=>$post->fresh()->version,'upload'=>UploadedFile::fake()->createWithContent('cover.png',$png)])->assertRedirect();
        return $png;
    }

    public function test_member_text_approval_and_single_provider_write(): void
    {
        [$owner,$page,$post]=$this->fixture();
        Http::fake(['https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7','name'=>'Member']),'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:123'])]);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Confirm publication')->assertDontSee('fixture-member-token');
        $this->actingAs($this->actor('other'));
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertDontSee('Confirm publication')->assertDontSee('Private member')->assertDontSee('fixture-member-token');
        $this->confirmPost($post)->assertStatus(409);
        $this->actingAs($owner);
        config(['social_media.linkedin_member_publishing_enabled'=>false]);$this->confirmPost($post)->assertStatus(409);
        config(['social_media.linkedin_member_publishing_enabled'=>true]);$this->confirmPost($post)->assertRedirect();
        $this->confirmPost($post)->assertStatus(409);
        Http::assertNothingSent();
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());$this->assertSame('idle',$worker->runOne());
        $this->assertSame('urn:li:share:123',$post->publications()->sole()->provider_post_id);
        Http::assertSentCount(2);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/v2/ugcPosts'&&$r['author']==='urn:li:person:Member_A7'&&$r['specificContent']['com.linkedin.ugc.ShareContent']['shareMediaCategory']==='NONE');
    }

    public function test_member_single_image_uses_accepted_synchronous_upload(): void
    {
        [$owner,$page,$post]=$this->fixture();
        $bytes=$this->attachPhoto($post);
        $url='https://www.linkedin.com/dms-uploads/sp/sync/opaqueA/Asset_123/uploaded-image/opaqueB/0?sync=1&ut=test-signature';
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/v2/assets?action=registerUpload'=>Http::response(['value'=>['asset'=>'urn:li:digitalmediaAsset:Asset_123','uploadMechanism'=>['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest'=>['uploadUrl'=>$url]]]]),
            $url=>Http::response('',201),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:ugcPost:456']),
        ]);
        $this->confirmPost($post)->assertRedirect();
        $this->assertSame('published',app(PublicationWorker::class)->runOne());
        Http::assertSentCount(4);
        Http::assertSent(fn(Request $r)=>$r->url()===$url&&$r->method()==='PUT'&&$r->hasHeader('Authorization','Bearer fixture-member-token')&&$r->body()===$bytes);
        Http::assertSent(fn(Request $r)=>$r->url()==='https://api.linkedin.com/v2/ugcPosts'&&$r['specificContent']['com.linkedin.ugc.ShareContent']['media']===[['status'=>'READY','media'=>'urn:li:digitalmediaAsset:Asset_123']]);
    }

    public function test_member_multiple_images_and_schedule_beyond_token_expiry_are_rejected_before_claim(): void
    {
        [$owner,$page,$post]=$this->fixture();Http::fake([]);
        config(['social_media.scheduled_publishing_enabled'=>true]);
        $this->confirmPost($post,['mode'=>'scheduled','scheduled_at'=>now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')])->assertStatus(422);
        $this->attachPhoto($post);$this->attachPhoto($post);
        $this->confirmPost($post)->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);Http::assertNothingSent();
    }

    public function test_member_identity_mismatch_never_publishes(): void
    {
        [$owner,$page,$post]=$this->fixture();Http::fake(['https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Different'])]);
        $this->confirmPost($post)->assertRedirect();
        $this->assertSame('failed',app(PublicationWorker::class)->runOne());
        Http::assertSentCount(1);
    }

    public function test_member_invalid_upload_destination_never_publishes_text_fallback(): void
    {
        [$owner,$page,$post]=$this->fixture();$this->attachPhoto($post);
        Http::fake(['https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),'https://api.linkedin.com/v2/assets?action=registerUpload'=>Http::response(['value'=>['asset'=>'urn:li:digitalmediaAsset:Asset_123','uploadMechanism'=>['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest'=>['uploadUrl'=>'https://evil.example/dms-uploads/Asset_123/feedshare-uploadedImage/0?sync=1']]]])]);
        $this->confirmPost($post)->assertRedirect();
        $this->assertSame('failed',app(PublicationWorker::class)->runOne());Http::assertSentCount(2);
    }

    public function test_member_missing_receipt_is_not_retried(): void
    {
        [$owner,$page,$post]=$this->fixture();
        Http::fake(['https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201)]);
        $this->confirmPost($post)->assertRedirect();
        $worker=app(PublicationWorker::class);
        $this->assertSame('unconfirmed',$worker->runOne());$this->assertSame('idle',$worker->runOne());Http::assertSentCount(2);
    }

    public function test_member_scheduled_single_image_reschedules_and_publishes_only_when_due(): void
    {
        [$owner,$page,$post]=$this->fixture();
        $this->attachPhoto($post);
        $page->update(['expires_at'=>now()->addDays(4)]);
        $due=now()->addHour()->startOfMinute();
        $local=$due->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        Http::fake([]);
        $this->confirmPost($post,['mode'=>'scheduled','scheduled_at'=>$local])->assertStatus(409);
        config(['social_media.scheduled_publishing_enabled'=>true]);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Schedule post')->assertSee('Publication date and time (Cambodia)');
        $this->confirmPost($post,['mode'=>'scheduled','scheduled_at'=>$local])->assertRedirect()->assertSessionHas('status','Post scheduled successfully.');
        $worker=app(PublicationWorker::class);
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame($due->timestamp,$post->publications()->sole()->scheduled_at->timestamp);
        $later=$due->copy()->addHour();
        $this->post(route('dashboard.social-media.reschedule',$post),['scheduled_at'=>$later->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'),'password'=>'TestPassword123!'])->assertRedirect();
        $this->assertSame($later->timestamp,$post->publications()->sole()->scheduled_at->timestamp);
        Http::assertNothingSent();
        $url='https://www.linkedin.com/dms-uploads/sp/sync/opaqueA/Asset_123/uploaded-image/opaqueB/0?sync=1&ut=test-signature';
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/v2/assets?action=registerUpload'=>Http::response(['value'=>['asset'=>'urn:li:digitalmediaAsset:Asset_123','uploadMechanism'=>['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest'=>['uploadUrl'=>$url]]]]),
            $url=>Http::response('',201),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:ugcPost:456']),
        ]);
        $this->travelTo($due);
        $this->assertSame('idle',$worker->runOne());
        $this->travelTo($later);
        config(['social_media.scheduled_publishing_enabled'=>false]);
        $this->assertSame('idle',$worker->runOne());
        config(['social_media.scheduled_publishing_enabled'=>true]);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        Http::assertSentCount(4);
        $this->travelBack();
    }

    public function test_mixed_destinations_schedule_and_cancel_preserves_owner_boundary(): void
    {
        [$owner,$page,$post]=$this->fixture();
        $page->update(['expires_at'=>now()->addDays(4)]);
        $facebook=SocialMediaPage::create(['connected_by'=>$owner->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'fixture-page-token','verified_at'=>now()]);
        $post->update(['page_ids'=>[$page->id,$facebook->id]]);
        config(['social_media.scheduled_publishing_enabled'=>true]);
        Http::fake([]);
        $local=now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $this->confirmPost($post,['mode'=>'scheduled','scheduled_at'=>$local])->assertRedirect();
        $this->assertDatabaseCount('social_media_publications',2);
        $this->actingAs($this->actor('other'));
        $this->post(route('dashboard.social-media.cancel',$post),['password'=>'TestPassword123!'])->assertForbidden();
        $this->post(route('dashboard.social-media.reschedule',$post),['password'=>'TestPassword123!','scheduled_at'=>$local])->assertForbidden();
        $this->actingAs($owner);
        $this->post(route('dashboard.social-media.cancel',$post),['password'=>'TestPassword123!'])->assertRedirect();
        $this->assertSame(['cancelled'],$post->publications()->pluck('status')->unique()->values()->all());
        $this->assertSame('idle',app(PublicationWorker::class)->runOne());
        Http::assertNothingSent();
    }

    public function test_scheduled_mixed_text_is_published_once_per_destination(): void
    {
        [$owner,$page,$post]=$this->fixture();
        $page->update(['expires_at'=>now()->addDays(4)]);
        $facebook=SocialMediaPage::create(['connected_by'=>$owner->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'fixture-page-token','verified_at'=>now()]);
        $post->update(['page_ids'=>[$page->id,$facebook->id]]);
        config(['social_media.scheduled_publishing_enabled'=>true,'social_media.facebook.version'=>'v26.0']);
        Http::fake([
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:123']),
            'https://graph.facebook.com/v26.0/me*'=>Http::response(['id'=>'123']),
            'https://graph.facebook.com/v26.0/123/feed'=>Http::response(['id'=>'123_456']),
        ]);
        $due=now()->addHour()->startOfMinute();
        $local=$due->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $this->confirmPost($post,['mode'=>'scheduled','scheduled_at'=>$local])->assertRedirect();
        $worker=app(PublicationWorker::class);
        $this->assertSame('idle',$worker->runOne());Http::assertNothingSent();
        $this->travelTo($due);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('published',$post->fresh()->status);
        Http::assertSentCount(4);
        $this->travelBack();
    }

}
