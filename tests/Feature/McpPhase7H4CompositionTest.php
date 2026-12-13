<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\BambodiaMcpController;
use App\Http\Middleware\AuthenticateMcpToken;
use App\Http\Middleware\RequireMcpOAuthResource;
use App\Models\User;
use App\Support\Mcp\McpAccessGrant;
use App\Support\Mcp\SocialMediaToolContracts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Contracts\OAuthenticatable;
use Tests\TestCase;

/** Real restored runtime composition; no seam aliases or provider publications. */
final class McpPhase7H4CompositionTest extends TestCase
{
    use RefreshDatabase;

    public function test_restored_routes_and_actual_grant_registry(): void
    {
        Http::fake([]);
        Http::preventStrayRequests();
        $this->assertTrue(is_subclass_of(User::class,OAuthenticatable::class));
        $this->assertSame('passport',config('auth.guards.api.driver'));
        $route=Route::getRoutes()->getByName('mcp');
        $this->assertNotNull($route);
        $this->assertSame('mcp',$route->uri());
        $this->assertContains('mcp.auth',$route->gatherMiddleware());
        foreach(['mcp.oauth.protected-resource','mcp.oauth.protected-resource.mcp','mcp.oauth.register','developer.mcp.index','developer.oauth.index','developer.oauth.revoke'] as $name)
            $this->assertNotNull(Route::getRoutes()->getByName($name),$name);
        foreach(['registry','read','draft','preview','approval','schedule','change'] as $flag)
            $this->assertFalse(config('mcp_social.'.$flag.'_enabled'));
        config(['app.url'=>'https://bambodia.com','mcp.production_enabled'=>true,'mcp.production_writes_enabled'=>true,
            'commerce.enabled'=>true,'invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true,
            'mcp_contract_drafts.milestone_writes_enabled'=>true,'mcp_operational_read.enabled'=>true,
            'invoice_lifecycle.mcp_read_enabled'=>true,'invoice_lifecycle.mcp_write_enabled'=>true,
            'invoice_lifecycle.issuance_enabled'=>true,'invoice_lifecycle.billing_identity_approved'=>true,
            'invoice_lifecycle.numbering_reconciled'=>true,'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.void_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        $a=User::create(['name'=>'Composition test','username'=>'composition_test','email'=>'composition@example.test','password'=>'LocalTestOnly123!','role'=>'super_admin','locale'=>'en']);
        $rpc=function(bool $write)use($a){
            $r=Request::create('https://bambodia.com/mcp','POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json'],
                json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/list','params'=>[]],JSON_THROW_ON_ERROR));
            $r->attributes->set('bambodia_api_owner',$a);
            $r->attributes->set('bambodia_api_token',new McpAccessGrant($write));
            $response=app(BambodiaMcpController::class)->handle($r);
            $this->assertSame(200,$response->getStatusCode());
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $result=json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
            return $result['result']['tools'];
        };
        $legacy=$rpc(true);$readLegacy=$rpc(false);
        $this->assertCount(57,$legacy);
        foreach(['registry','read','draft','preview','approval','schedule','change'] as $flag)
            config(['mcp_social.'.$flag.'_enabled'=>true]);
        $all=$rpc(true);$read=$rpc(false);
        $this->assertCount(67,$all);
        $this->assertCount(61,$read);
        $this->assertSame($legacy,array_slice($all,0,57));
        $this->assertSame($readLegacy,array_slice($read,0,count($readLegacy)));
        $this->assertSame(array_column(SocialMediaToolContracts::definitions(),'name'),array_column(array_slice($all,57),'name'));
        $this->assertSame([...SocialMediaToolContracts::READ,...SocialMediaToolContracts::PREVIEW],array_column(array_slice($read,count($readLegacy)),'name'));
        $this->assertCount(67,array_unique(array_column($all,'name')));
        $r=Request::create('https://bambodia.com/mcp','POST');
        $denied=app(AuthenticateMcpToken::class)->handle($r,fn()=>response('UNEXPECTED'));
        $this->assertSame(401,$denied->getStatusCode());
        $this->assertTrue($denied->headers->hasCacheControlDirective('no-store'));
        $r=Request::create('https://bambodia.com/oauth/token','POST',['resource'=>'https://example.test/mcp','grant_type'=>'refresh_token']);
        $denied=app(RequireMcpOAuthResource::class)->handle($r,fn()=>response('UNEXPECTED'));
        $this->assertSame(400,$denied->getStatusCode());
        foreach(['social_media_posts','social_media_publications','mcp_social_draft_operations','mcp_social_schedule_operations','mcp_social_schedule_approvals'] as $table)
            $this->assertDatabaseCount($table,0);
        Http::assertNothingSent();
    }
}
