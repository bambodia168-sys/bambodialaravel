<?php
namespace Tests\Feature;

use App\Models\User;
use App\Support\Mcp\{SocialMediaToolContracts,SocialMediaReadTools,SocialMediaDraftTools,SocialMediaSchedulePreview,SocialMediaScheduleTools,SocialMediaScheduleChangeTools};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpSocialMediaPhase7FSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role='super_admin',string $status='active'): User {
        $n=User::count()+1;
        return User::create(['name'=>'Security '.$n,'username'=>'security_test_'.$n,'email'=>'security_test_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>$role,'locale'=>'en','account_status'=>$status]);
    }
    private function enable(): void {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,
            'mcp_social.draft_enabled'=>true,'mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,
            'mcp_social.schedule_enabled'=>true,'mcp_social.change_enabled'=>true]);
        Http::fake([]);
        Http::preventStrayRequests();
    }
    private function invoke(string $name,array $args,User $actor,bool $scope): array {
        if(in_array($name,SocialMediaToolContracts::READ,true))return app(SocialMediaReadTools::class)->call($name,$args,$actor,$scope);
        if(in_array($name,SocialMediaDraftTools::TOOLS,true))return app(SocialMediaDraftTools::class)->call($name,$args,$actor,$scope);
        if($name==='bambodia_social_schedule_preview')return app(SocialMediaSchedulePreview::class)->preview($args,$actor,$scope);
        if(in_array($name,SocialMediaScheduleTools::TOOLS,true))return app(SocialMediaScheduleTools::class)->call($name,$args,$actor,$scope);
        if(in_array($name,SocialMediaScheduleChangeTools::TOOLS,true))return app(SocialMediaScheduleChangeTools::class)->call($name,$args,$actor,$scope);
        throw new \LogicException('Unmapped contract: '.$name);
    }
    private function denied(callable $fn,?string $field=null): void {
        try{$fn();$this->fail('Expected denial');}
        catch(ValidationException $e){
            $this->assertNotEmpty($e->errors());
            if($field!==null)$this->assertArrayHasKey($field,$e->errors());
        }
    }
    private function emptyState(): void {
        foreach(['social_media_posts','social_media_publications','social_media_attachments','mcp_social_draft_operations','mcp_social_schedule_operations','mcp_social_schedule_approvals'] as $table)
            $this->assertDatabaseCount($table,0);
        Http::assertNothingSent();
    }

    public function test_all_ten_contracts_reject_missing_scope_role_and_inactive_account(): void {
        $this->enable();
        $owner=$this->actor();$other=$this->actor('customer');$inactive=$this->actor('super_admin','suspended');
        $defs=SocialMediaToolContracts::definitions();
        $this->assertCount(10,$defs);
        foreach($defs as $d){
            $name=$d['name'];
            $this->denied(fn()=>$this->invoke($name,[],$owner,false),'access');
            $this->denied(fn()=>$this->invoke($name,[],$other,true),'access');
            $this->denied(fn()=>$this->invoke($name,[],$inactive,true),'access');
            $this->assertFalse($d['inputSchema']['additionalProperties']);
        }
        $this->emptyState();
    }

    public function test_default_off_flags_and_global_manager_gate_fail_closed(): void {
        foreach(['draft_enabled','preview_enabled','approval_enabled','schedule_enabled','change_enabled'] as $flag)
            $this->assertFalse(config('mcp_social.'.$flag));
        $this->enable();$owner=$this->actor();
        config(['social_media.enabled'=>false]);
        foreach(SocialMediaToolContracts::definitions() as $d)$this->denied(fn()=>$this->invoke($d['name'],[],$owner,true),'access');
        config(['social_media.enabled'=>true,'mcp_social.draft_enabled'=>false,'mcp_social.preview_enabled'=>false,
            'mcp_social.approval_enabled'=>false,'mcp_social.schedule_enabled'=>false,'mcp_social.change_enabled'=>false]);
        foreach(array_merge(SocialMediaToolContracts::WRITE,SocialMediaToolContracts::PREVIEW) as $name)
            $this->denied(fn()=>$this->invoke($name,[],$owner,true),'access');
        $this->emptyState();
    }

    public function test_stale_actor_cannot_continue_reading_or_previewing_after_role_revocation(): void {
        $this->enable();$actor=$this->actor();
        $this->assertSame([],app(SocialMediaReadTools::class)->call('bambodia_social_posts_list',[],$actor,true)['items']);
        User::whereKey($actor->id)->update(['role'=>'customer']);
        $this->assertSame('super_admin',$actor->role);
        foreach(SocialMediaToolContracts::READ as $name)$this->denied(fn()=>$this->invoke($name,[],$actor,true),'access');
        $this->denied(fn()=>$this->invoke('bambodia_social_schedule_preview',[],$actor,true),'access');
        $this->emptyState();
    }

    public function test_unknown_arguments_rejected_across_all_tools_without_side_effects(): void {
        $this->enable();$actor=$this->actor();
        foreach(SocialMediaToolContracts::definitions() as $d)$this->denied(fn()=>$this->invoke($d['name'],['unexpected'=>'fixture'],$actor,true));
        $this->emptyState();
    }

    public function test_dashboard_route_authorization_no_store_and_sensitive_input_not_flashed(): void {
        $this->enable();$actor=$this->actor();$customer=$this->actor('customer');
        $url=route('dashboard.social-media.mcp.index');
        $this->actingAs($customer,'web')->get($url)->assertForbidden();
        $this->actingAs($actor,'web');
        config(['mcp_social.approval_enabled'=>false]);
        $this->get($url)->assertNotFound();
        config(['mcp_social.approval_enabled'=>true]);
        $response=$this->get($url)->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $response->assertHeader('Referrer-Policy','no-referrer')->assertHeader('X-Frame-Options','DENY');
        $secret='fixture-password-never-render';
        $response=$this->post(route('dashboard.social-media.mcp.approve'),['items_json'=>'not-json','password'=>$secret]);
        $response->assertStatus(422)->assertDontSee($secret)->assertSessionMissing('_old_input.password');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->emptyState();
    }
}
