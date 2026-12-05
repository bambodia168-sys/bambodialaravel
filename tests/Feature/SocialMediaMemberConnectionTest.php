<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PageAuthorization,PublicationBatch,PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class SocialMediaMemberConnectionTest extends TestCase
{
    use RefreshDatabase;
    private function actor(string $suffix): User
    {
        return User::create(['name'=>'Member Admin '.$suffix,'username'=>'smm_member_'.$suffix,'email'=>'smm-member-'.$suffix.'@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }
    private function settings(): void
    {
        config(['social_media.enabled'=>true,'social_media.oauth_enabled'=>true,'social_media.live_publishing_enabled'=>false,'social_media.linkedin'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'202611']]);
    }
    private function authorize(User $actor,?int $reconnect=null): string
    {
        $data=['password'=>'TestPassword123!'];
        if($reconnect!==null)$data['reconnect_page_id']=$reconnect;
        $r=$this->actingAs($actor)->post(route('dashboard.social-media.connect','linkedin_member'),$data)->assertRedirect();
        $url=$r->headers->get('Location');
        $this->assertSame('www.linkedin.com',parse_url($url,PHP_URL_HOST));
        parse_str(parse_url($url,PHP_URL_QUERY),$query);
        $this->assertSame('openid profile w_member_social',$query['scope']);
        return $query['state'];
    }
    private function completeMemberOAuthCallback(string $state): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('dashboard.social-media.callback',['provider'=>'linkedin_member','state'=>$state,'code'=>'fixture-code']));
    }
    private function fakeMember(string $id='Abc_-123',string $scope='openid profile w_member_social'): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken'=>Http::response(['access_token'=>'private-member-fixture','expires_in'=>3600,'scope'=>$scope]),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>$id,'name'=>'Fixture Personal Profile']),
        ]);
    }
    public function test_member_connection_is_private_encrypted_and_draft_only(): void
    {
        $this->settings();$this->fakeMember();$owner=$this->actor('owner');$other=$this->actor('other');
        $state=$this->authorize($owner);
        $this->completeMemberOAuthCallback($state)->assertRedirect(route('dashboard.social-media.select-pages'));
        $this->get(route('dashboard.social-media.select-pages'))->assertOk()->assertSee('Fixture Personal Profile')->assertDontSee('private-member-fixture');
        $this->post(route('dashboard.social-media.save-pages'),['pages'=>['Abc_-123']])->assertRedirect(route('dashboard.social-media.pages'));
        $page=SocialMediaPage::sole();
        $this->assertSame('linkedin_member',$page->provider);$this->assertSame($owner->id,$page->connected_by);
        $this->assertSame('private-member-fixture',$page->access_token);
        $this->assertNotSame('private-member-fixture',DB::table('social_media_pages')->where('id',$page->id)->value('access_token'));
        $this->assertArrayNotHasKey('access_token',$page->toArray());
        $this->get(route('dashboard.social-media.create'))->assertOk()->assertSee('Fixture Personal Profile')->assertSee('publishing pending');
        $this->post(route('dashboard.social-media.store'),['body'=>'Fixture draft','page_ids'=>[$page->id]])->assertRedirect();
        $post=SocialMediaPost::sole();
        $this->actingAs($other)->get(route('dashboard.social-media.pages'))->assertOk()->assertDontSee('Fixture Personal Profile');
        $this->get(route('dashboard.social-media.create'))->assertOk()->assertDontSee('Fixture Personal Profile');
        $this->postJson(route('dashboard.social-media.store'),['body'=>'Forbidden','page_ids'=>[$page->id]])->assertUnprocessable();
        $this->post(route('dashboard.social-media.disconnect',$page),['password'=>'TestPassword123!'])->assertNotFound();
        $this->actingAs($owner);
        config(['social_media.live_publishing_enabled'=>true]);
        $this->post(route('dashboard.social-media.confirm',$post),['mode'=>'now','confirm'=>'1','password'=>'TestPassword123!','fingerprint'=>app(PublicationBatch::class)->fingerprint($post)])->assertStatus(409);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertSentCount(2);
        config(['social_media.live_publishing_enabled'=>false]);
        $this->post(route('dashboard.social-media.disconnect',$page),['password'=>'TestPassword123!'])->assertRedirect();
        $this->assertNull($page->fresh()->access_token);
        $this->assertNotNull($page->fresh()->disconnected_at);
    }
    public function test_reconnect_rejects_different_identity_and_member_scope_denial(): void
    {
        $this->settings();$owner=$this->actor('reconnect');
        $page=SocialMediaPage::create(['provider'=>'linkedin_member','provider_page_id'=>'Original-Id','name'=>'Original','connected_by'=>$owner->id,'access_token'=>'original','verified_at'=>now(),'expires_at'=>now()->addHour()]);
        // Register each endpoint once; repeated Http::fake() registrations retain earlier matching stubs.
        Http::preventStrayRequests();
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken'=>Http::sequence()
                ->push(['access_token'=>'private-member-fixture','expires_in'=>3600,'scope'=>'openid profile w_member_social'])
                ->push(['access_token'=>'private-member-fixture','expires_in'=>3600,'scope'=>'openid profile'])
                ->push(['access_token'=>'private-member-fixture','expires_in'=>3600,'scope'=>'openid profile w_member_social']),
            'https://api.linkedin.com/v2/userinfo'=>Http::sequence()
                ->push(['sub'=>'Different-Id','name'=>'Fixture Personal Profile'])
                ->push(['sub'=>'Original-Id','name'=>'Fixture Personal Profile']),
        ]);
        $this->completeMemberOAuthCallback($this->authorize($owner,$page->id))->assertRedirect(route('dashboard.social-media.pages'));
        $this->assertSame('original',$page->fresh()->access_token);
        $this->assertDatabaseCount('social_media_pages',1);
        Http::assertSentCount(2);
        $this->completeMemberOAuthCallback($this->authorize($owner,$page->id))->assertRedirect(route('dashboard.social-media.pages'));
        $this->assertSame('original',$page->fresh()->access_token);
        Http::assertSentCount(3);
        $this->completeMemberOAuthCallback($this->authorize($owner,$page->id))->assertRedirect(route('dashboard.social-media.select-pages'));
        $this->post(route('dashboard.social-media.save-pages'),['pages'=>['Original-Id']])->assertRedirect(route('dashboard.social-media.pages'));
        $this->assertSame('private-member-fixture',$page->fresh()->access_token);
        $this->assertDatabaseCount('social_media_pages',1);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertSentCount(5);
    }
    public function test_other_admin_cannot_claim_existing_profile_even_with_grant(): void
    {
        $this->settings();$this->fakeMember();$owner=$this->actor('first');$other=$this->actor('second');
        $page=SocialMediaPage::create(['provider'=>'linkedin_member','provider_page_id'=>'Abc_-123','name'=>'Original','connected_by'=>$owner->id,'access_token'=>'original','verified_at'=>now(),'expires_at'=>now()->addHour()]);
        $this->completeMemberOAuthCallback($this->authorize($other))->assertRedirect(route('dashboard.social-media.select-pages'));
        $this->post(route('dashboard.social-media.save-pages'),['pages'=>['Abc_-123']])->assertForbidden();
        $this->assertSame($owner->id,$page->fresh()->connected_by);
        $this->assertSame('original',$page->fresh()->access_token);
        $this->assertDatabaseCount('social_media_pages',1);
    }
}
