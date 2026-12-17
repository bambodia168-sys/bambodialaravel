<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertRule;
use App\Models\User;
use App\Support\Security\BotProtectionMonitoring;
use App\Support\Security\BotProtectionTelemetry;
use App\Support\Security\SecurityAlertMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BotProtectionCenterProTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role='super_admin'): User
    {
        return User::query()->create(['name'=>'Bot monitor test','email'=>uniqid($role,true).'@example.test','password'=>'LongPassword123!','role'=>$role]);
    }

    public function test_durable_data_is_bounded_separate_private_and_exportable(): void
    {
        $this->travel(-95)->days();
        BotProtectionTelemetry::record('login','verified',80);
        $this->travelBack();
        $this->travel(-25)->days();
        BotProtectionTelemetry::record('register','verified',90);
        $this->travelBack();
        BotProtectionTelemetry::record('login','verified',100);
        BotProtectionTelemetry::record('login','verified',300);
        BotProtectionTelemetry::record('login','missing_token');
        BotProtectionTelemetry::record('reset','provider_unavailable',500);
        BotProtectionTelemetry::record('admin_test','configuration_error',50);
        BotProtectionTelemetry::record('unknown','verified',1);
        BotProtectionTelemetry::record('login','TOKEN_NOT_ALLOWED',1);
        $s=BotProtectionMonitoring::summary(7);
        $this->assertSame(2,$s['totals']['verified']);
        $this->assertSame(2,$s['totals']['rejected']);
        $this->assertSame(1,$s['totals']['provider_issues']);
        $this->assertSame(1,$s['totals']['admin_tests']);
        $this->assertSame(3,$s['totals']['provider_calls']);
        $this->assertSame(900,$s['totals']['duration_ms']);
        $this->assertSame(3,BotProtectionMonitoring::summary(30)['totals']['verified']);
        $this->assertSame(3,BotProtectionMonitoring::summary(90)['totals']['verified']);
        $this->artisan('security:bot-prune')->assertSuccessful();
        $this->assertDatabaseCount('bot_protection_metrics',5);
        $this->actingAs($this->user());
        foreach (['traffic','threats','policies','limits','alerts','waf','health','reports'] as $tab) {
            $this->get(route('dashboard.turnstile.index',['tab'=>$tab,'period'=>'90']))->assertOk()->assertSee('Bot Protection Center Pro');
        }
        $response=$this->get(route('dashboard.turnstile.index',['tab'=>'reports','period'=>'7','export'=>'csv']))->assertOk();
        $this->assertStringContainsString('private',$response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $csv=$response->streamedContent();
        $this->assertStringContainsString('utc_hour,action,outcome,attempts,provider_calls,total_processing_ms',$csv);
        $this->assertStringContainsString('login,verified,2,2,400',$csv);
        $this->assertStringNotContainsString('TOKEN_NOT_ALLOWED',$csv);
        $this->get(route('dashboard.turnstile.index',['tab'=>'reports','period'=>'91','export'=>'csv']))->assertNotFound();
        $this->get(route('dashboard.turnstile.index',['tab'=>'health','export'=>'csv']))->assertNotFound();
    }

    public function test_real_threshold_crossings_deduplicate_and_create_security_center_alerts(): void
    {
        $this->user();
        $this->artisan('security:recommended-rules --apply')->assertSuccessful();
        $this->freezeTime(function (): void {
            foreach (range(1,25) as $ignored) BotProtectionTelemetry::record('admin_test','invalid_token',5);
            $this->assertSame(0,BotProtectionMonitoring::scan());
            foreach (range(1,2) as $ignored) BotProtectionTelemetry::record('login','provider_unavailable',10);
            $this->assertSame(0,BotProtectionMonitoring::scan());
            BotProtectionTelemetry::record('login','provider_unavailable',10);
            $this->assertSame(1,BotProtectionMonitoring::scan());
            $this->assertSame(0,BotProtectionMonitoring::scan());
            $this->assertDatabaseHas('bot_protection_signals',['event'=>'security.bot.provider_issue','observed'=>3,'threshold'=>3]);
            $this->assertDatabaseHas('audit_events',['event'=>'security.bot.provider_issue']);
            $this->assertSame(1,app(SecurityAlertMonitor::class)->scan());
            $this->assertSame(0,app(SecurityAlertMonitor::class)->scan());
            $this->assertDatabaseHas('security_alerts',['event'=>'security.bot.provider_issue','observed_count'=>1]);
            $this->assertDatabaseCount('security_alerts',1);
        });
    }

    public function test_monitor_policy_is_audited_validated_and_restricted_to_super_admins(): void
    {
        $event='security.bot.registration_surge';
        $data=['event'=>$event,'threshold'=>2,'enabled'=>0];
        $route=route('dashboard.turnstile.policy');
        $this->actingAs($this->user('admin'))->patch($route,$data)->assertForbidden();
        $this->get(route('dashboard.turnstile.index',['tab'=>'reports','export'=>'csv']))->assertForbidden();
        $this->actingAs($this->user())->patch($route,['event'=>'invalid','threshold'=>0,'enabled'=>1])->assertSessionHasErrors(['event','threshold']);
        $this->patch($route,$data)->assertRedirect();
        $this->assertDatabaseHas('bot_protection_policies',['event'=>$event,'threshold'=>2,'enabled'=>0]);
        $this->assertDatabaseHas('audit_events',['event'=>'security.bot.policy.updated']);
        BotProtectionTelemetry::record('register','missing_token');
        BotProtectionTelemetry::record('register','missing_token');
        $this->assertSame(0,BotProtectionMonitoring::scan());
        $this->patch($route,array_replace($data,['enabled'=>1]))->assertRedirect();
        $this->assertSame(1,BotProtectionMonitoring::scan());
        $this->assertDatabaseHas('bot_protection_signals',['event'=>$event,'observed'=>2,'threshold'=>2]);
    }
}
