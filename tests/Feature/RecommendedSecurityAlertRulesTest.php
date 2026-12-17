<?php

namespace Tests\Feature;

use App\Console\Commands\RecommendedSecurityAlertRules;
use App\Models\AccountNotification;
use App\Models\AuditEvent;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertRule;
use App\Models\User;
use App\Support\Security\SecurityAlertMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RecommendedSecurityAlertRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_baseline_covers_supported_events_and_applies_idempotently_preserving_existing_rules(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(SecurityAlertRule::MONITORED_EVENTS), array_keys(RecommendedSecurityAlertRules::BASELINE));
        $existing = SecurityAlertRule::query()->create([
            'name'=>'Custom sign-in rule', 'event'=>'auth.login.failed',
            'threshold'=>12,'window_minutes'=>60,'cooldown_minutes'=>240,'is_enabled'=>false,
            'last_checked_at'=>now()->subDays(1),'last_triggered_at'=>now()->subDays(2),
        ]);
        $before=$existing->getAttributes();
        $this->artisan('security:recommended-rules')->assertSuccessful();
        $this->assertDatabaseCount('security_alert_rules',1);
        $this->assertDatabaseCount('audit_events',0);
        $this->assertFalse($existing->fresh()->is_enabled);
        $this->artisan('security:recommended-rules --apply')->assertSuccessful();
        $this->assertDatabaseCount('security_alert_rules',count(SecurityAlertRule::MONITORED_EVENTS));
        $this->assertSame(count(SecurityAlertRule::MONITORED_EVENTS),SecurityAlertRule::query()->where('is_enabled',true)->count());
        $this->assertDatabaseCount('audit_events',count(SecurityAlertRule::MONITORED_EVENTS));
        $fresh=$existing->fresh()->getAttributes();
        foreach (['id','name','event','threshold','window_minutes','cooldown_minutes','last_checked_at','last_triggered_at'] as $key) {
            $this->assertEquals($before[$key],$fresh[$key]);
        }
        foreach (RecommendedSecurityAlertRules::BASELINE as $event=>[$threshold,$window,$cooldown]) {
            if ($event==='auth.login.failed') continue;
            $this->assertDatabaseHas('security_alert_rules',[
                'event'=>$event,'threshold'=>$threshold,'window_minutes'=>$window,'cooldown_minutes'=>$cooldown,'is_enabled'=>true,
            ]);
        }
        $this->artisan('security:recommended-rules --apply')->assertSuccessful();
        $this->assertDatabaseCount('audit_events',count(SecurityAlertRule::MONITORED_EVENTS));
        $this->assertDatabaseCount('security_alerts',0);
    }

    public function test_every_recommended_rule_matches_threshold_excludes_old_and_future_events_and_notifies_active_super_admins_once(): void
    {
        $owner=User::query()->create(['name'=>'Owner','email'=>'alert-owner@example.test','password'=>'LongPassword123!','role'=>'super_admin']);
        $other=User::query()->create(['name'=>'Admin','email'=>'alert-admin@example.test','password'=>'LongPassword123!','role'=>'admin']);
        $inactive=User::query()->create(['name'=>'Inactive','email'=>'alert-inactive@example.test','password'=>'LongPassword123!','role'=>'super_admin']);
        $inactive->forceFill(['account_status'=>'suspended'])->save();
        $this->artisan('security:recommended-rules --apply')->assertSuccessful();
        $this->freezeTime(function (): void {
            foreach (RecommendedSecurityAlertRules::BASELINE as $event=>[$threshold,$window,$cooldown]) {
                AuditEvent::query()->create(['event'=>$event,'created_at'=>now()->subMinutes($window+1)]);
                AuditEvent::query()->create(['event'=>$event,'created_at'=>now()->addMinute()]);
                for($i=1;$i<$threshold;$i++) {
                    AuditEvent::query()->create(['event'=>$event,'created_at'=>now()->subMinute()]);
                }
            }
            $monitor=app(SecurityAlertMonitor::class);
            $this->assertSame(0,$monitor->scan());
            foreach (RecommendedSecurityAlertRules::BASELINE as $event=>[$threshold,$window,$cooldown]) {
                AuditEvent::query()->create(['event'=>$event,'created_at'=>now()->subMinute()]);
            }
            $this->assertSame(count(RecommendedSecurityAlertRules::BASELINE),$monitor->scan());
            $this->assertSame(0,$monitor->scan());
            foreach (RecommendedSecurityAlertRules::BASELINE as $event=>[$threshold,$window,$cooldown]) {
                $this->assertDatabaseHas('security_alerts',['event'=>$event,'observed_count'=>$threshold]);
            }
            $this->assertSame(count(RecommendedSecurityAlertRules::BASELINE),SecurityAlertRule::query()->whereNotNull('last_checked_at')->count());
        });
        $this->assertDatabaseCount('security_alerts',count(RecommendedSecurityAlertRules::BASELINE));
        $this->assertSame(count(RecommendedSecurityAlertRules::BASELINE),AccountNotification::query()->where('user_id',$owner->id)->where('event','security.alert.detected')->count());
        $this->assertSame(0,AccountNotification::query()->whereIn('user_id',[$other->id,$inactive->id])->where('event','security.alert.detected')->count());
    }

    public function test_failed_audit_rolls_back_the_configuration_batch(): void
    {
        AuditEvent::creating(function () { throw new \RuntimeException('Simulated audit write failure'); });
        try {
            $this->artisan('security:recommended-rules --apply')->run();
            $this->fail('Expected audited configuration to fail.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated audit write failure',$e->getMessage());
        }
        $this->assertDatabaseCount('security_alert_rules',0);
        $this->assertDatabaseCount('audit_events',0);
    }
}
