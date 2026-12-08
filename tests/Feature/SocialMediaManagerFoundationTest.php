<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\UserManagementAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SocialMediaManagerFoundationTest extends TestCase
{
    use RefreshDatabase;
    private function actor(string $role): User
    {
        return User::create(['name'=>'Social '.$role,'username'=>'social_'.$role,'email'=>'social_'.$role.'@example.test','password'=>'TestPassword123!','role'=>$role,'locale'=>'en']);
    }
    public function test_feature_is_off_and_restricted_admin_has_no_implicit_access(): void
    {
        $admin=$this->actor('admin');
        $this->assertFalse(UserManagementAccess::allows($admin,'social_media_manager'));
        $this->assertFalse(UserManagementAccess::allows($admin,'social_media_publish'));
        config(['social_media.enabled'=>true]);
        $this->actingAs($admin)->get(route('dashboard.social-media.overview'))->assertForbidden();
        $super=$this->actor('super_admin');
        $this->assertTrue(UserManagementAccess::allows($super,'social_media_manager'));
        config(['social_media.enabled'=>false]);
        $this->actingAs($super)->get(route('dashboard.social-media.overview'))->assertNotFound();
    }
    public function test_draft_lifecycle_and_stale_edit(): void
    {
        config(['social_media.enabled'=>true]);
        $actor=$this->actor('super_admin');
        $this->actingAs($actor)->post(route('dashboard.social-media.store'),['body'=>'First draft'])->assertRedirect();
        $post=SocialMediaPost::firstOrFail();
        $this->assertSame('draft',$post->status);
        $this->patch(route('dashboard.social-media.update',$post),['body'=>'Updated','version'=>1])->assertRedirect();
        $this->assertSame(2,$post->fresh()->version);
        $this->patch(route('dashboard.social-media.update',$post),['body'=>'Stale','version'=>1])->assertStatus(409);
        $this->post(route('dashboard.social-media.duplicate',$post))->assertRedirect();
        $this->assertDatabaseCount('social_media_posts',2);
        $this->assertDatabaseCount('social_media_publications',0);
        $this->delete(route('dashboard.social-media.destroy',$post),['version'=>2])->assertRedirect();
        $this->assertDatabaseCount('social_media_posts',1);
    }
    public function test_invalid_destination_and_encrypted_token(): void
    {
        config(['social_media.enabled'=>true]);
        $actor=$this->actor('super_admin');
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123456','name'=>'Test Page','access_token'=>'fixture-secret','verified_at'=>now()]);
        $this->assertNotSame('fixture-secret',DB::table('social_media_pages')->where('id',$page->id)->value('access_token'));
        $this->assertArrayNotHasKey('access_token',$page->toArray());
        $this->actingAs($actor)->postJson(route('dashboard.social-media.store'),['body'=>'Draft','page_ids'=>[999999]])->assertUnprocessable();
        $this->post(route('dashboard.social-media.store'),['body'=>'Draft','page_ids'=>[$page->id]])->assertRedirect();
        $this->assertDatabaseCount('social_media_posts',1);
        $this->assertDatabaseCount('social_media_publications',0);
    }
}
