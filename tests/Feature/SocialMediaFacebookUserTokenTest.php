<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class SocialMediaFacebookUserTokenTest extends TestCase
{
    use RefreshDatabase;

    private function actor(): User
    {
        config(['social_media.enabled'=>true,'social_media.oauth_enabled'=>true,
            'social_media.live_publishing_enabled'=>false,'social_media.scheduled_publishing_enabled'=>false,
            'social_media.facebook'=>['client_id'=>null,'client_secret'=>null,'version'=>'v26.0']]);
        return User::create(['name'=>'Facebook Admin','username'=>'smm_facebook_token_admin',
            'email'=>'smm-facebook-token@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }

    public function test_user_token_discovers_multiple_pages_and_saves_only_selected_encrypted_page_tokens(): void
    {
        $actor=$this->actor();
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/v26.0/me/permissions'=>Http::response(['data'=>array_map(fn($p)=>['permission'=>$p,'status'=>'granted'],['pages_show_list','pages_read_engagement','pages_manage_posts'])]),
            'https://graph.facebook.com/v26.0/me/accounts*'=>Http::response(['data'=>[
                ['id'=>'101','name'=>'First Page','access_token'=>'first-private-page-token','tasks'=>['CREATE_CONTENT']],
                ['id'=>'102','name'=>'Second Page','access_token'=>'second-private-page-token','tasks'=>['PROFILE_PLUS_FULL_CONTROL']],
                ['id'=>'103','name'=>'Read Only Page','access_token'=>'read-only-page-token','tasks'=>['ANALYZE']],
            ]]),
        ]);
        $this->actingAs($actor)->post(route('dashboard.social-media.connect','facebook'),[
            'password'=>'TestPassword123!','credential_key'=>'private-user-token',
        ])->assertRedirect(route('dashboard.social-media.select-pages'));
        $this->get(route('dashboard.social-media.select-pages'))->assertOk()->assertSee('First Page')->assertSee('Second Page')
            ->assertDontSee('Read Only Page')->assertDontSee('private-user-token')->assertDontSee('first-private-page-token');
        $this->post(route('dashboard.social-media.save-pages'),['pages'=>['101','102']])->assertRedirect(route('dashboard.social-media.pages'));
        $this->assertDatabaseCount('social_media_pages',2);
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertSame('first-private-page-token',SocialMediaPage::where('provider_page_id','101')->sole()->access_token);
        $this->assertNotSame('first-private-page-token',DB::table('social_media_pages')->where('provider_page_id','101')->value('access_token'));
        $this->assertNull(SocialMediaPage::where('provider_page_id','101')->sole()->expires_at);
        Http::assertSentCount(2);
        Http::assertSent(fn($request)=>str_contains($request->url(),'/me/accounts') && $request->hasHeader('Authorization','Bearer private-user-token'));
        Http::assertNotSent(fn($request)=>str_contains($request->url(),'debug_token'));
    }

    public function test_invalid_user_token_is_rejected_with_error_feedback_and_no_token_flash(): void
    {
        $actor=$this->actor();
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/v26.0/me/permissions'=>Http::response(['error'=>['code'=>190,'message'=>'private-user-token']],400)]);
        $this->actingAs($actor)->post(route('dashboard.social-media.connect','facebook'),[
            'password'=>'TestPassword123!','credential_key'=>'private-user-token',
        ])->assertRedirect(route('dashboard.social-media.pages'))->assertSessionMissing('social_media_candidates')
          ->assertSessionMissing('_old_input.credential_key')->assertSessionMissing('status')
          ->assertSessionHas('error','Facebook rejected the User Token. Generate a fresh User Token and try again.');
        $this->get(route('dashboard.social-media.pages'))->assertOk()->assertSee('data-feedback-kind="error"',false)
            ->assertDontSee('private-user-token');
        $this->assertDatabaseCount('social_media_pages',0);
        Http::assertSentCount(1);
    }

    public function test_partial_grant_stops_before_page_discovery(): void
    {
        $actor=$this->actor();
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/v26.0/me/permissions'=>Http::response(['data'=>[
            ['permission'=>'pages_show_list','status'=>'granted'],
            ['permission'=>'pages_read_engagement','status'=>'granted'],
            ['permission'=>'pages_manage_posts','status'=>'declined'],
        ]])]);
        $this->actingAs($actor)->post(route('dashboard.social-media.connect','facebook'),[
            'password'=>'TestPassword123!','credential_key'=>'private-user-token',
        ])->assertRedirect(route('dashboard.social-media.pages'))->assertSessionHas('error')
          ->assertSessionMissing('social_media_candidates');
        $this->assertDatabaseCount('social_media_pages',0);
        Http::assertSentCount(1);
    }

    public function test_wrong_password_does_not_send_user_token_to_provider_or_flash_it(): void
    {
        $actor=$this->actor();Http::fake();
        $this->actingAs($actor)->from(route('dashboard.social-media.pages'))->post(route('dashboard.social-media.connect','facebook'),[
            'password'=>'wrong','credential_key'=>'private-user-token',
        ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.credential_key');
        Http::assertNothingSent();
    }
}
