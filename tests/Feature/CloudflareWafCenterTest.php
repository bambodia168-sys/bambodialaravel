<?php

namespace Tests\Feature;

use App\Models\CloudflareWafConnection;
use App\Models\User;
use App\Support\Security\CloudflareWafInspector;
use App\Support\Security\CloudflareWafMonitor;
use App\Support\Security\SecurityAlertMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CloudflareWafCenterTest extends TestCase
{
    use RefreshDatabase;

    private const ZONE='1234567890abcdef1234567890abcdef';
    private const TOKEN='test_waf_token_abcdefghijklmnopqrstuvwxyz';
    private const BASE='https://api.cloudflare.com/client/v4';

    private function user(string $role='super_admin'): User
    {
        return User::query()->create(['name'=>'WAF monitor test','email'=>uniqid($role,true).'@example.test','password'=>'LongPassword123!','role'=>$role]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url'=>'https://bambodia.com']);
        Http::preventStrayRequests();
    }

    private function page(string $section='overview'): string
    {
        return route('dashboard.turnstile.index',['tab'=>'waf','waf_section'=>$section]);
    }

    private function mockProvider(bool $changed=false, int $zoneStatus=200, bool $partial=false, bool $wrongZone=false): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $zone=self::ZONE;
        $url=self::BASE.'/zones/'.$zone;
        $wrap=fn($data)=>Http::response(['success'=>true,'result'=>$data]);
        $rule=fn($id,$name,$action,$expression,$extra=[])=>array_merge([
            'id'=>$id,'description'=>$name,'action'=>$action,'expression'=>$expression,'enabled'=>true,
        ],$extra);
        $custom=[
            $rule('a','Bambodia - Deny private application files','block',$changed?'different-scope':'baseline-private-scope'),
            $rule('b','Bambodia - Rate limit apex host only','skip','baseline-apex-scope'),
        ];
        $rate=[$rule('c','Bambodia - Authentication burst protection','block','auth-scope',['ratelimit'=>[
            'requests_per_period'=>30,'period'=>10,'mitigation_timeout'=>10,
        ]])];
        $events=array_fill(0,55,['action'=>'block','source'=>'firewallCustom','datetime'=>now()->utc()->subMinutes(5)->format('Y-m-d\TH:i:s\Z'),'clientIP'=>'192.0.2.1','clientRequestPath'=>'PRIVATE_TEST_PATH']);
        Http::fake([
            $url=>$zoneStatus===200?$wrap(['id'=>$zone,'name'=>$wrongZone?'other.example':'bambodia.com','status'=>'active','paused'=>false,'plan'=>['name'=>'Free Website','id'=>'free']]):Http::response(['success'=>false],$zoneStatus),
            $url.'/rulesets/phases/http_request_firewall_custom/entrypoint'=>$partial?Http::response(['success'=>false],403):$wrap(['rules'=>$custom]),
            $url.'/rulesets/phases/http_ratelimit/entrypoint'=>$wrap(['rules'=>$rate]),
            $url.'/rulesets/phases/http_request_firewall_managed/entrypoint'=>Http::response(['success'=>false],404),
            $url.'/settings/browser_check'=>$wrap(['value'=>'on']),
            $url.'/settings/ssl'=>$wrap(['value'=>'strict']),
            $url.'/settings/always_use_https'=>$wrap(['value'=>'on']),
            $url.'/page_shield'=>$wrap(['enabled'=>true]),
            self::BASE.'/graphql'=>$partial?Http::response(['errors'=>[['message'=>'Raw provider error not for UI']]]):Http::response(['data'=>['viewer'=>['zones'=>[['firewallEventsAdaptive'=>$events]]]],'errors'=>null]),
        ]);
    }

    public function test_pages_and_mutations_are_restricted_and_disconnected_view_is_truthful(): void
    {
        $this->get($this->page())->assertRedirect();
        $this->actingAs($this->user('admin'))->get($this->page())->assertForbidden();
        foreach (['connect','refresh'] as $route) $this->post(route('dashboard.turnstile.waf.'.$route))->assertForbidden();
        $this->delete(route('dashboard.turnstile.waf.disconnect'))->assertForbidden();
        $this->actingAs($this->user());
        foreach (CloudflareWafMonitor::SECTIONS as $section) {
            $response=$this->get($this->page($section))->assertOk()->assertSee('Cloudflare WAF Center')->assertSee('Not connected');
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        }
        $this->get($this->page())->assertSee('Historical reference only');
        $this->get($this->page('bogus'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_encrypted_verified_connection_refresh_and_safe_sample(): void
    {
        $this->actingAs($this->user());
        $this->mockProvider();
        $this->post(route('dashboard.turnstile.waf.connect'),['zone_id'=>self::ZONE,'password'=>self::TOKEN])->assertRedirect($this->page());
        $connection=CloudflareWafConnection::query()->findOrFail(1);
        $this->assertSame(self::TOKEN,$connection->api_token);
        $this->assertNotSame(self::TOKEN,$connection->getRawOriginal('api_token'));
        $this->assertStringNotContainsString(self::TOKEN,$connection->toJson());
        $this->get($this->page('connection'))->assertOk()->assertDontSee(self::TOKEN);
        $this->post(route('dashboard.turnstile.waf.refresh'))->assertRedirect($this->page());
        $connection->refresh();
        $this->assertSame('available',$connection->last_status);
        $this->assertSame(55,$connection->snapshot['events']['sampled']);
        $this->assertSame(55,$connection->snapshot['events']['actions']['block']);
        $this->assertSame('not_returned',$connection->snapshot['phases']['http_request_firewall_managed']['state']);
        $this->assertStringNotContainsString('PRIVATE_TEST_PATH',json_encode($connection->snapshot));
        $this->assertStringNotContainsString('192.0.2.1',json_encode($connection->snapshot));
        $this->assertStringNotContainsString('baseline-private-scope',json_encode($connection->snapshot));
        $this->get($this->page('inventory'))->assertOk()->assertSee('Bambodia - Authentication burst protection');
        $this->get($this->page('analytics'))->assertOk()->assertSee('55')->assertDontSee('PRIVATE_TEST_PATH');
        $this->get($this->page('audit'))->assertOk()->assertSee('Pass');
        $this->get($this->page('alerts'))->assertOk()->assertSee('high observed block sample');
        Http::assertSent(fn(Request $r)=>$r->url()===self::BASE.'/graphql' && $r->method()==='POST'
            && $r->hasHeader('Authorization','Bearer '.self::TOKEN)
            && ! str_contains($r['query'],'clientIP') && ! str_contains($r['query'],'mutation'));
        foreach (Http::recorded() as [$request,$response]) {
            $this->assertStringStartsWith(self::BASE.'/',$request->url());
            $this->assertTrue($request->method()==='GET'||($request->method()==='POST'&&$request->url()===self::BASE.'/graphql'));
        }
        $this->assertDatabaseHas('audit_events',['event'=>'security.waf.block_sample']);
        $this->assertDatabaseHas('audit_events',['event'=>'security.waf.connected']);
        $this->assertDatabaseHas('audit_events',['event'=>'security.waf.synced']);
        $this->artisan('security:recommended-rules --apply')->assertSuccessful();
        $this->assertSame(1,app(SecurityAlertMonitor::class)->scan());
        $this->assertDatabaseHas('security_alerts',['event'=>'security.waf.block_sample']);
    }

    public function test_invalid_or_wrong_zone_does_not_replace_credentials(): void
    {
        $this->actingAs($this->user());
        $this->post(route('dashboard.turnstile.waf.connect'),['zone_id'=>'https://private.example','password'=>self::TOKEN])->assertSessionHasErrors('zone_id')->assertSessionMissing('_old_input.password');
        Http::assertNothingSent();
        $this->mockProvider();
        $this->post(route('dashboard.turnstile.waf.connect'),['zone_id'=>self::ZONE,'password'=>self::TOKEN])->assertRedirect();
        $before=CloudflareWafConnection::query()->findOrFail(1)->getRawOriginal('api_token');
        $this->mockProvider(wrongZone:true);
        $this->post(route('dashboard.turnstile.waf.connect'),['zone_id'=>self::ZONE,'password'=>'different_abcdefghijklmnopqrstuvwxyz'])->assertSessionHasErrors('waf')->assertSessionMissing('_old_input.password');
        $this->assertSame($before,CloudflareWafConnection::query()->findOrFail(1)->getRawOriginal('api_token'));
    }

    public function test_failure_staleness_rule_drift_visibility_alert_and_disconnection(): void
    {
        $this->actingAs($this->user());
        $this->mockProvider();
        $this->post(route('dashboard.turnstile.waf.connect'),['zone_id'=>self::ZONE,'password'=>self::TOKEN])->assertRedirect();
        $monitor=app(CloudflareWafMonitor::class);
        $this->assertSame('available',$monitor->refresh());
        $this->assertSame('recent',$monitor->refresh());
        $this->travel(2)->minutes();
        $this->mockProvider(changed:true);
        $this->assertSame('available',$monitor->refresh());
        $this->assertDatabaseHas('audit_events',['event'=>'security.waf.rules.changed']);
        $this->travel(2)->minutes();
        $this->mockProvider(partial:true);
        $this->assertSame('partial',$monitor->refresh());
        $this->assertDatabaseHas('audit_events',['event'=>'security.waf.visibility_lost']);
        $this->get($this->page('analytics'))->assertSee('Analytics unavailable')->assertDontSee('Raw provider error not for UI');
        $this->travel(2)->minutes();
        $this->mockProvider(zoneStatus:403);
        $this->assertSame('access_denied',$monitor->refresh());
        $this->get($this->page('audit'))->assertOk()->assertSee('Unverified')->assertSee('Provider visibility is not current.');
        $this->travel(2)->minutes();
        $this->assertSame('access_denied',$monitor->refresh());
        $this->assertSame(1,\App\Models\AuditEvent::query()->where('event','security.waf.connection.failed')->count());
        $this->assertSame(1,\App\Models\AuditEvent::query()->where('event','security.waf.block_sample')->count());
        $this->delete(route('dashboard.turnstile.waf.disconnect'))->assertSessionHasErrors('confirmation');
        $this->delete(route('dashboard.turnstile.waf.disconnect'),['confirmation'=>1])->assertRedirect();
        $this->assertDatabaseCount('cloudflare_waf_connections',0);
        $this->assertDatabaseHas('audit_events',['event'=>'security.waf.disconnected']);
        $this->artisan('security:waf-sync')->assertSuccessful();
    }

    public function test_provider_malformed_or_unavailable_results_are_never_treated_as_zero_or_secure(): void
    {
        $inspector=app(CloudflareWafInspector::class);
        Http::fake([self::BASE.'/zones/'.self::ZONE=>Http::response(['success'=>true,'result'=>['id'=>self::ZONE,'name'=>'bambodia.com']])]);
        $this->assertSame('invalid_response',$inspector->inspect(self::ZONE,self::TOKEN)['state']);
        $this->assertSame('invalid_credentials',$inspector->inspect('invalid',self::TOKEN)['state']);
    }
}
