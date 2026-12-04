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
        $this->get(route('dashboard.social-media.overview'))->assertOk()->assertSee('Social Media Manager')->assertSee('Unconfirmed')->assertSee('Fixture Page')->assertDontSee('private-fixture-token');
        $this->get(route('dashboard.social-media.create'))->assertOk()->assertSee('Post content')->assertSee('Save draft');
        $this->get(route('dashboard.social-media.posts',['status'=>'draft']))->assertOk()->assertSee('Interface fixture');
        $this->get(route('dashboard.social-media.pages'))->assertOk()->assertSee('Facebook')->assertSee('LinkedIn')->assertSee('Connection not enabled')->assertDontSee('private-fixture-token');
        $this->get(route('dashboard.social-media.show',$post))->assertOk()->assertSee('Upload media')->assertSee('Browse Media Library')->assertSee('Review saved post');
        $this->get(route('dashboard.social-media.media.index',$post))->assertOk()->assertSee('Media Library');
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Interface fixture')->assertSee('Fixture Page')->assertSee('live publishing is disabled')->assertDontSee('Confirm publication')->assertDontSee('private-fixture-token');
        Http::assertNothingSent();
        $this->assertDatabaseCount('social_media_publications',0);
    }
}
