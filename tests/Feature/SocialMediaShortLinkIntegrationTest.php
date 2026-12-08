<?php

namespace Tests\Feature;

use App\Models\{ShortLink, SocialMediaPage, SocialMediaPost, User};
use App\Support\SocialMedia\{PublicationBatch, PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialMediaShortLinkIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        return User::create(['name'=>'Short Link Admin','username'=>'smm_short_admin','email'=>'smm-short@example.test',
            'password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }

    private function enableLinks(): void
    {
        config(['social_media.enabled'=>true,'short_links.creation_enabled'=>true,
            'short_links.redirect_enabled'=>true,'short_links.external_hosts'=>['example.org']]);
    }

    public function test_legacy_approval_bytes_remain_identical_and_no_links_are_created(): void
    {
        config(['social_media.enabled'=>true]);
        $actor=$this->actor();
        $this->actingAs($actor)->post(route('dashboard.social-media.store'),['body'=>'Legacy https://bambodia.com/product'])->assertRedirect();
        $post=SocialMediaPost::firstOrFail();
        $old=hash('sha256',json_encode([$post->id,$post->version,$post->body,$post->page_ids,[],[]],JSON_THROW_ON_ERROR));
        $this->assertSame($old,app(PublicationBatch::class)->fingerprint($post));
        $this->assertNull($post->publishing_body);
        $this->assertSame($post->body,$post->publishingBody());
        $this->assertDatabaseCount('short_links',0);
        $this->post(route('dashboard.social-media.store'),['body'=>'Try shortening','intent'=>'shorten'])->assertNotFound();
        $this->assertDatabaseCount('social_media_posts',1);
    }

    public function test_manual_shortening_keeps_original_text_and_survives_unchanged_saves(): void
    {
        $this->enableLinks();
        $actor=$this->actor();
        $body="First\nhttps://bambodia.com/product?ref=123\nhttps://example.org/article\nhttps://evil.example/a\nhttps://bambodia.com/ambiguous.";
        $this->actingAs($actor)->post(route('dashboard.social-media.store'),['body'=>$body,'intent'=>'shorten'])->assertRedirect();
        $post=SocialMediaPost::firstOrFail();
        $this->assertSame($body,$post->body);
        $this->assertFalse($post->shorten_urls);
        $this->assertDatabaseCount('short_links',2);
        $saved=$post->publishingBody();
        $this->assertStringNotContainsString('https://bambodia.com/product?ref=123',$saved);
        $this->assertStringContainsString('https://evil.example/a',$saved);
        $this->assertStringContainsString('https://bambodia.com/ambiguous.',$saved);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Original post content')->assertSee(ShortLink::firstOrFail()->publicUrl());
        $this->patch(route('dashboard.social-media.update',$post),['body'=>$body,'version'=>1,'shorten_urls'=>'0'])->assertRedirect();
        $this->assertSame($saved,$post->fresh()->publishingBody());
        $this->assertDatabaseCount('short_links',2);
        $this->patch(route('dashboard.social-media.update',$post),['body'=>$body,'version'=>2,'intent'=>'original'])->assertRedirect();
        $this->assertNull($post->fresh()->publishing_body);
        $this->assertSame($body,$post->fresh()->publishingBody());
        $this->assertDatabaseCount('short_links',2);
    }

    public function test_automatic_shortening_reuses_codes_and_new_edits_require_new_review(): void
    {
        $this->enableLinks();
        $actor=$this->actor();
        $body="https://bambodia.com/product\nhttps://bambodia.com/product";
        $this->actingAs($actor)->post(route('dashboard.social-media.store'),['body'=>$body,'shorten_urls'=>'1'])->assertRedirect();
        $post=SocialMediaPost::firstOrFail();
        $link=ShortLink::sole();
        $this->assertSame($link->publicUrl()."\n".$link->publicUrl(),$post->publishingBody());
        $batch=app(PublicationBatch::class);
        $hash=$batch->fingerprint($post);
        $post->publishing_body='Different publishing content';
        $this->assertNotSame($hash,$batch->fingerprint($post));
        $this->patch(route('dashboard.social-media.update',$post),['body'=>"Updated\n".$body,'version'=>1,'shorten_urls'=>'1'])->assertRedirect();
        $this->assertSame("Updated\n".$link->publicUrl()."\n".$link->publicUrl(),$post->fresh()->publishingBody());
        $this->assertDatabaseCount('short_links',1);
        $this->patch(route('dashboard.social-media.update',$post),['body'=>"Updated\n".$body,'version'=>2,'shorten_urls'=>'0'])->assertRedirect();
        $this->assertNull($post->fresh()->publishing_body);
    }

    public function test_scheduled_payload_is_frozen_and_legacy_publisher_retry_protection_is_preserved(): void
    {
        $this->enableLinks();
        config(['social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,
            'social_media.facebook'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'v27.0']]);
        $actor=$this->actor();
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123',
            'name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now()]);
        config(['social_media.linkedin_member_publishing_enabled'=>true]);
        $member=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'linkedin_member','provider_page_id'=>'Member_A7',
            'name'=>'Fixture Member','access_token'=>'fixture-member','verified_at'=>now(),'expires_at'=>now()->addDays(4)]);
        $this->actingAs($actor)->post(route('dashboard.social-media.store'),[
            'body'=>'https://bambodia.com/product?ref=123','shorten_urls'=>'1','page_ids'=>[$page->id,$member->id],
        ])->assertRedirect();
        $post=SocialMediaPost::firstOrFail();
        $saved=$post->publishingBody();
        $batch=app(PublicationBatch::class);
        $due=now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>$batch->fingerprint($post),'mode'=>'scheduled',
            'scheduled_at'=>$due,'confirm'=>'1','password'=>'TestPassword123!'])->assertRedirect();
        $this->patch(route('dashboard.social-media.update',$post),['body'=>'Changed','version'=>1])->assertStatus(409);
        config(['short_links.creation_enabled'=>false]);
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/v27.0/me*'=>Http::response(['id'=>'123']),
            'https://graph.facebook.com/v27.0/123/feed'=>Http::response(['id'=>'123_456']),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:123'])]);
        $this->travel(2)->days();
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/123/feed') && $request['message']===$saved);
        Http::assertSent(fn($request)=>$request->url()==='https://api.linkedin.com/v2/ugcPosts'
            && $request['specificContent']['com.linkedin.ugc.ShareContent']['shareCommentary']['text']===$saved);
        Http::assertSentCount(4);
        $this->travelBack();
        $this->assertSame($saved,$post->fresh()->publishingBody());
        $this->assertDatabaseCount('short_links',1);
    }

    public function test_missing_short_link_blocks_confirmation_without_provider_requests(): void
    {
        $this->enableLinks();
        config(['social_media.live_publishing_enabled'=>true]);
        $actor=$this->actor();
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123',
            'name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now()]);
        $this->actingAs($actor)->post(route('dashboard.social-media.store'),[
            'body'=>'https://bambodia.com/product','shorten_urls'=>'1','page_ids'=>[$page->id],
        ])->assertRedirect();
        $post=SocialMediaPost::firstOrFail();
        ShortLink::sole()->update(['is_active'=>false]);
        Http::preventStrayRequests();
        Http::fake();
        $this->post(route('dashboard.social-media.confirm',$post),[
            'fingerprint'=>app(PublicationBatch::class)->fingerprint($post),'mode'=>'now',
            'confirm'=>'1','password'=>'TestPassword123!',
        ])->assertStatus(409);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }

    public function test_composer_has_one_preview_with_exact_saved_shortened_text_and_default_on(): void
    {
        $this->enableLinks();
        $actor=$this->actor();
        Http::preventStrayRequests();
        Http::fake([]);
        $this->actingAs($actor);
        $create=$this->get(route('dashboard.social-media.create'))->assertOk()
            ->assertSee('name="shorten_urls" value="1" checked',false)
            ->assertDontSee('Saved shortened publishing text')
            ->assertDontSee('Shorten URLs &amp; save',false);
        $body="Listing\nhttps://bambodia.com/freelance?=111496427-hire-me-to-speed-up-a-wordpress-website";
        $this->post(route('dashboard.social-media.store'),['body'=>$body,'shorten_urls'=>'1'])->assertRedirect();
        $post=SocialMediaPost::sole();
        $link=ShortLink::sole();
        $this->assertSame($body,$post->body);
        $this->assertSame("Listing\n".$link->publicUrl(),$post->publishingBody());
        $html=$this->get(route('dashboard.social-media.show',$post))->assertOk()
            ->assertDontSee('Saved shortened publishing text')
            ->assertDontSee('Shorten URLs &amp; save',false)
            ->assertSee('Saved publishing text · Short URLs applied.')->getContent();
        $this->assertSame(1,substr_count($html,'data-smm-live-preview '));
        $this->assertStringContainsString('data-smm-saved-shortened="1">Listing'."\n".$link->publicUrl().'</p>',$html);
        $this->assertStringContainsString($body,$html);
        $this->patch(route('dashboard.social-media.update',$post),['version'=>1,'body'=>$body,'shorten_urls'=>'0'])->assertRedirect();
        $this->assertNull($post->fresh()->publishing_body);
        $this->get(route('dashboard.social-media.show',$post))->assertOk()
            ->assertSee('data-smm-saved-shortened="0"',false)
            ->assertDontSee('name="shorten_urls" value="1" checked',false);
        $this->assertDatabaseCount('short_links',1);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }

}
