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
            'social_media.facebook'=>['client_id'=>'123456','client_secret'=>'fixture-secret','version'=>'v26.0']]);
        return User::create(['name'=>'Facebook Admin','username'=>'smm_facebook_token_admin',
            'email'=>'smm-facebook-token@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }

    private function grant(string $app='123456', bool $valid=true): array
    {
        return ['data'=>['is_valid'=>$valid,'type'=>'USER','app_id'=>$app,'user_id'=>'98765',
            'scopes'=>['pages_show_list','pages_read_engagement','pages_manage_posts'],
            'expires_at'=>time()+3600,'data_access_expires_at'=>time()+7200]];
    }

    public function test_user_token_discovers_multiple_pages_and_saves_only_selected_encrypted_page_tokens(): void
    {
        $actor=$this->actor();
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/v26.0/debug_token*'=>Http::response($this->grant()),
            'https://graph.facebook.com/v26.0/me/permissions'=>Http::response(['data'=>array_map(fn($p)=>['permission'=>$p,'status'=>'granted'],['pages_show_list','pages_read_engagement','pages_manage_posts'])]),
            'https://graph.facebook.com/v26.0/me/accounts*'=>Http::response(['data'=>[
                ['id'=>'101','name'=>'First Page','access_token'=>'first-private-page-token','tasks'=>['CREATE_CONTENT']],
                ['id'=>'102','name'=>'Second Page','access_token'=>'second-private-page-token','tasks'=>['CREATE_CONTENT']],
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
        Http::assertSentCount(3);
    }

    public function test_wrong_app_user_token_is_rejected_without_discovery_or_token_flash(): void
    {
        $actor=$this->actor();
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/v26.0/debug_token*'=>Http::response($this->grant('999999'))]);
        $this->actingAs($actor)->post(route('dashboard.social-media.connect','facebook'),[
            'password'=>'TestPassword123!','credential_key'=>'private-user-token',
        ])->assertRedirect(route('dashboard.social-media.pages'))->assertSessionMissing('social_media_candidates')
          ->assertSessionMissing('_old_input.credential_key');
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
