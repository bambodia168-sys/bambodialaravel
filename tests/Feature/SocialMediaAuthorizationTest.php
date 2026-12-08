<?php
namespace Tests\Feature;

use App\Support\SocialMedia\PageAuthorization;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialMediaAuthorizationTest extends TestCase
{
    public function test_facebook_only_returns_content_authorized_pages(): void
    {
        config(['social_media.facebook'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'v25.0']]);
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/v25.0/me/permissions'=>Http::response(['data'=>array_map(fn($p)=>['permission'=>$p,'status'=>'granted'],['pages_show_list','pages_read_engagement','pages_manage_posts'])]),
            'https://graph.facebook.com/v25.0/me/accounts*'=>Http::response(['data'=>[
                ['id'=>'123','name'=>'Allowed','tasks'=>['CREATE_CONTENT'],'access_token'=>'fixture-page'],
                ['id'=>'456','name'=>'Read only','tasks'=>['ANALYZE'],'access_token'=>'fixture-other'],
            ]]),
        ]);
        $pages=app(PageAuthorization::class)->discover('facebook','fixture-user',null);
        $this->assertCount(1,$pages);
        $this->assertSame('123',$pages[0]['id']);
        Http::assertSentCount(2);
    }
    public function test_linkedin_only_returns_approved_organization_roles(): void
    {
        config(['social_media.linkedin'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'202611']]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[
                ['organization'=>'urn:li:organization:123','role'=>'ADMINISTRATOR','state'=>'APPROVED'],
                ['organization'=>'urn:li:organization:456','role'=>'ANALYST','state'=>'APPROVED'],
                ['organization'=>'urn:li:organization:789','role'=>'ADMINISTRATOR','state'=>'REQUESTED'],
            ]]),
            'https://api.linkedin.com/rest/organizations/123'=>Http::response(['id'=>123,'localizedName'=>'Allowed']),
        ]);
        $pages=app(PageAuthorization::class)->discover('linkedin','fixture-user',null);
        $this->assertCount(1,$pages);
        $this->assertSame('123',$pages[0]['id']);
        Http::assertSentCount(2);
    }
}
