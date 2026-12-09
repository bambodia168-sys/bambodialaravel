<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialMediaPreviewInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_gated_workspace_pages_render_without_provider_requests(): void
    {
        config(['social_media.enabled'=>true,'social_media.oauth_enabled'=>false,'social_media.live_publishing_enabled'=>false,'social_media.scheduled_publishing_enabled'=>false,'social_media.video_enabled'=>false]);
        Http::preventStrayRequests();
        Http::fake([]);
        $actor=User::create(['name'=>'Preview Admin','username'=>'smm_preview_admin','email'=>'smm-preview@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'private-fixture-token','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Interface fixture','page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $this->actingAs($actor);
        $this->get(route('dashboard.social-media.overview'))->assertOk()->assertSee('Social Media Manager')->assertSee('Unconfirmed')->assertSee('Fixture Page')->assertDontSee('id="smm-body"',false)->assertDontSee('private-fixture-token');
        $this->get(route('dashboard.social-media.create'))->assertOk()->assertSee('Post content')->assertSee('Save draft')->assertSee('Destination Pages')->assertSee('Media Library')->assertSee('Live post preview')->assertSee('data-smm-live-preview',false)->assertSee('data-smm-destination-count',false)->assertSee('smm-destinations',false)->assertSee('smm-page-filter',false);
        $this->get(route('dashboard.social-media.posts',['status'=>'draft']))->assertOk()->assertSee('Interface fixture');
        $this->get(route('dashboard.social-media.pages'))->assertOk()->assertSee('Facebook')->assertSee('LinkedIn')->assertSee('Connection not enabled')->assertSee('Connect Facebook Page')->assertSee('Connect LinkedIn Organization Page')->assertSee('Manual sharing only')->assertSee('LinkedIn Profile')->assertDontSee('private-fixture-token');
        $this->get(route('dashboard.social-media.show',$post))->assertOk()->assertSee('Upload media')->assertSee('Browse Media Library')->assertSee('Review saved post')->assertSeeInOrder(['id="smm-attachments-title"','<legend>Destination Pages</legend>','id="smm-live-preview-title"'],false)->assertSee('form="smm-draft-form"',false)->assertDontSee('aria-label="Media Library"',false);
        $this->get(route('dashboard.social-media.media.index',$post))->assertOk()->assertSee('Media Library')->assertSee('name="media_type"',false)->assertSee('Photos')->assertSee('Videos');
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Interface fixture')->assertSee('Fixture Page')->assertSee('live publishing is disabled')->assertDontSee('Confirm publication')->assertDontSee('private-fixture-token');
        Http::assertNothingSent();
        $this->assertDatabaseCount('social_media_publications',0);
    }
    public function test_connected_account_actions_use_floating_popovers_and_guarded_dialogs(): void
    {
        config(['social_media.enabled'=>true,'social_media.oauth_enabled'=>true,'social_media.live_publishing_enabled'=>false,'social_media.scheduled_publishing_enabled'=>false,'social_media.video_enabled'=>false]);
        Http::preventStrayRequests();Http::fake([]);
        $actor=User::create(['name'=>'Actions Admin','username'=>'smm_actions_admin','email'=>'smm-actions@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $facebook=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Facebook','access_token'=>'private-facebook-fixture','verified_at'=>now()]);
        $member=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'linkedin_member','provider_page_id'=>'member-fixture','name'=>'Fixture Profile','access_token'=>'private-member-fixture','verified_at'=>now()]);
        $disconnected=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'456','name'=>'Disconnected Fixture','disconnected_at'=>now()]);
        $response=$this->actingAs($actor)->get(route('dashboard.social-media.pages'))->assertOk();
        foreach([$facebook,$member,$disconnected] as $page){
            $response->assertSee('popovertarget="smm-actions-'.$page->id.'"',false)
                ->assertSee('id="smm-reconnect-'.$page->id.'"',false)
                ->assertSee('name="reconnect_page_id" value="'.$page->id.'"',false);
        }
        $response->assertSee('id="smm-disconnect-'.$facebook->id.'"',false)
            ->assertSee('id="smm-disconnect-'.$member->id.'"',false)
            ->assertDontSee('id="smm-disconnect-'.$disconnected->id.'"',false)
            ->assertSee('id="token-'.$facebook->id.'"',false)
            ->assertDontSee('id="token-'.$member->id.'"',false)
            ->assertSee('popover="auto"',false)
            ->assertSee('name="password"',false)
            ->assertDontSee('<details class="smm-account-menu">',false)
            ->assertDontSee('private-facebook-fixture')->assertDontSee('private-member-fixture');
        config(['social_media.oauth_enabled'=>false]);
        $this->get(route('dashboard.social-media.pages'))->assertOk()
            ->assertDontSee('id="smm-reconnect-'.$facebook->id.'"',false)
            ->assertSee('id="smm-disconnect-'.$facebook->id.'"',false)
            ->assertDontSee('popovertarget="smm-actions-'.$disconnected->id.'"',false);
        Http::assertNothingSent();
        $this->assertDatabaseCount('social_media_publications',0);
    }

    public function test_save_and_review_or_browse_only_creates_drafts(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true]);
        Http::preventStrayRequests();Http::fake([]);
        $actor=User::create(['name'=>'Composer Admin','username'=>'smm_composer_admin','email'=>'smm-composer@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'private-token','verified_at'=>now()]);
        $response=$this->actingAs($actor)->post(route('dashboard.social-media.store'),['body'=>'Original draft','page_ids'=>[$page->id],'intent'=>'media']);
        $post=SocialMediaPost::sole();
        $response->assertRedirect(route('dashboard.social-media.media.index',$post));
        $this->assertSame('draft',$post->status);
        $this->assertSame([$page->id],$post->page_ids);
        $this->patch(route('dashboard.social-media.update',$post),['version'=>1,'body'=>'Edited draft','page_ids'=>[$page->id],'intent'=>'review'])->assertRedirect(route('dashboard.social-media.preview',$post));
        $this->assertSame('Edited draft',$post->fresh()->body);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }

    public function test_publication_media_has_responsive_preview_and_full_screen_viewer(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.linkedin_member_publishing_enabled'=>true]);
        Http::preventStrayRequests();Http::fake([]);
        \Illuminate\Support\Facades\Storage::fake('local');
        $actor=User::create(['name'=>'Media Preview Admin','username'=>'smm_media_preview','email'=>'smm-media-preview@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Preview Page','access_token'=>'private-preview-token','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Photo preview','page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        $this->actingAs($actor)->post(route('dashboard.social-media.media.store',$post),['version'=>1,'upload'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('cover.png',$png)])->assertRedirect();
        $attachment=$post->attachments()->sole();
        $this->get(route('dashboard.social-media.show',$post))->assertOk()
            ->assertSee('data-smm-saved-live-media',false)->assertSee('1 saved attachment')
            ->assertSee(route('dashboard.social-media.media.preview',[$post,$attachment]))
            ->assertSee('aria-label="Insert listing"',false)->assertSee('data-smm-live-media-empty',false);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()
            ->assertSee('smm-review-media-single',false)->assertSee('data-smm-expand-photo',false)
            ->assertSee('id="smm-photo-dialog"',false)->assertSee('Close full-screen preview')
            ->assertSee(route('dashboard.social-media.media.preview',[$post,$attachment]))
            ->assertDontSee('style="max-width:180px"',false)->assertDontSee('private-preview-token');
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }

    public function test_saved_mp4_is_in_the_composer_preview_without_provider_requests(): void
    {
        config(['social_media.enabled'=>true,'social_media.video_enabled'=>true]);
        Http::preventStrayRequests();Http::fake([]);
        \Illuminate\Support\Facades\Storage::fake('local');
        $actor=User::create(['name'=>'Video Preview Admin','username'=>'smm_video_preview','email'=>'smm-video-preview@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Video draft','page_ids'=>[],'status'=>'draft','version'=>1]);
        $bytes=hex2bin('00000018667479706d703432000000006d70343269736f6d');
        $path='social-media/snapshots/video-preview-fixture';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path,$bytes);
        $attachment=$post->attachments()->create(['disk'=>'local','path'=>$path,'mime'=>'video/mp4','bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'position'=>1]);
        $this->actingAs($actor)->get(route('dashboard.social-media.show',$post))->assertOk()
            ->assertSee('<video data-smm-saved-live-media controls playsinline',false)
            ->assertSee(route('dashboard.social-media.media.preview',[$post,$attachment]))
            ->assertSee('1 saved attachment');
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }

}
