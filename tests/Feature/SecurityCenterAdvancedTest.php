<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertRule;
use App\Models\User;
use App\Support\Security\SecurityAlertMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SecurityCenterAdvancedTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $name, array $extra=[]): User
    {
        $user=User::query()->create(['name'=>$name,'email'=>uniqid('security-',true).'@example.test','password'=>'LongPassword123!','role'=>$role]);
        $user->forceFill($extra)->save();
        return $user->refresh();
    }

    private function event(string $type, $at, ?User $actor=null): AuditEvent
    {
        return AuditEvent::query()->create(['event'=>$type,'created_at'=>$at,'actor_id'=>$actor?->id,'ip_fingerprint'=>'0123456789abcdef']);
    }

    private function rule(array $extra=[]): SecurityAlertRule
    {
        return SecurityAlertRule::query()->create(array_replace([
            'name'=>'Failed sign-ins','event'=>'auth.login.failed','threshold'=>2,'window_minutes'=>15,'cooldown_minutes'=>60,'is_enabled'=>true,
        ],$extra));
    }

    private function alert(SecurityAlertRule $rule, array $extra=[]): SecurityAlert
    {
        return SecurityAlert::query()->create(array_replace([
            'security_alert_rule_id'=>$rule->id,'rule_name'=>$rule->name,'event'=>$rule->event,
            'observed_count'=>2,'observed_from'=>now()->subMinutes(15),'observed_until'=>now(),
        ],$extra));
    }

    public function test_audit_filters_combine_real_event_category_period_and_actor(): void
    {
        $owner=$this->user('super_admin','Owner');
        $known=$this->event('auth.login.success',now()->subHour(),$owner);
        $this->event('auth.login.failed',now()->subHour());
        $this->event('auth.login.success',now()->subDays(10),$owner);
        $this->event('user.role.changed',now()->subHour(),$owner);
        $this->event('auth.login.success',now()->addHour(),$owner);
        $response=$this->actingAs($owner)->get(route('security.index',[
            'section'=>'audit','category'=>'auth','period'=>'7','actor'=>'authenticated','public_id'=>$owner->public_id,
        ]))->assertOk()->assertSee('Audit explorer');
        $this->assertSame([$known->id],$response->viewData('events')->pluck('id')->all());
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $response=$this->get(route('security.index',['section'=>'audit','category'=>'auth','period'=>'24','actor'=>'anonymous','event'=>'auth.login.failed']))->assertOk();
        $this->assertSame(1,$response->viewData('events')->total());
        $this->get(route('security.index',['section'=>'audit','event'=>'','category'=>'','public_id'=>'','period'=>'all']))->assertOk();
        foreach ([['period'=>'999'],['section'=>'unknown'],['event'=>'not.a.real.event'],['public_id'=>'not-an-id'],['category'=>'%'],['event'=>['auth.login.failed']]] as $invalid) {
            $this->get(route('security.index',$invalid))->assertStatus(404);
        }
    }

    public function test_exact_alert_selection_and_evidence_window_ignore_unrelated_records(): void
    {
        $owner=$this->user('super_admin','Owner');
        $rule=$this->rule();
        $match=$this->event('auth.login.failed',now()->subMinutes(5));
        $this->event('auth.login.failed',now()->subMinutes(30));
        $this->event('auth.login.success',now()->subMinutes(5),$owner);
        $alert=$this->alert($rule);
        foreach(range(1,12) as $i) $this->alert($rule,['acknowledged_at'=>now(),'acknowledged_by'=>$owner->id]);
        $r=$this->actingAs($owner)->get(route('security.index',['section'=>'alerts','alert'=>$alert->id]))->assertOk()->assertSee('Showing the selected alert')->assertSee('View audit evidence');
        $this->assertSame([$alert->id],$r->viewData('alerts')->pluck('id')->all());
        $r=$this->get(route('security.index',['section'=>'alerts','alert_state'=>'open','alert_period'=>'7']))->assertOk();
        $this->assertSame(1,$r->viewData('alerts')->total());
        $r=$this->get(route('security.index',['section'=>'audit','evidence_alert'=>$alert->id,'event'=>'auth.login.success','period'=>'90']))->assertOk()->assertSee('Alert evidence window');
        $this->assertSame([$match->id],$r->viewData('events')->pluck('id')->all());
        $this->get(route('security.index',['section'=>'audit','evidence_alert'=>999999]))->assertNotFound();
    }

    public function test_rule_health_and_signal_counts_use_recorded_events_without_future_entries(): void
    {
        $owner=$this->user('super_admin','Owner');
        $rule=$this->rule(['last_checked_at'=>now()->subMinutes(10)]);
        $this->rule(['event'=>'auth.two_factor.disabled','name'=>'Authenticator disabled','last_checked_at'=>now()->subMinute()]);
        $this->rule(['event'=>'auth.passkey.removed','name'=>'Passkey removed','is_enabled'=>false]);
        $this->event('auth.login.failed',now()->subMinute());
        $this->event('auth.login.failed',now()->addMinute());
        $this->event('auth.login.failed',now()->subDays(10));
        $r=$this->actingAs($owner)->get(route('security.index'))->assertOk()->assertSee('Security signals')->assertSee('Check overdue');
        $this->assertSame(['enabled'=>2,'overdue'=>1],$r->viewData('ruleHealth'));
        $this->assertSame(1,$r->viewData('alertRules')->firstWhere('id',$rule->id)->observed_count);
        $this->assertSame('Check overdue',$r->viewData('alertRules')->firstWhere('id',$rule->id)->health_label);
        $this->assertSame(1,$r->viewData('signals')['days'][now()->toDateString()]['auth.login.failed']);
    }

    public function test_access_posture_counts_actual_enrollment_and_token_owner_eligibility_without_secrets(): void
    {
        $owner=$this->user('super_admin','Owner',['email_verified_at'=>now()]);
        $admin=$this->user('admin','Admin');
        $inactive=$this->user('super_admin','Inactive',['account_status'=>'suspended']);
        $customer=$this->user('customer','Customer');
        DB::table('user_two_factors')->insert(['user_id'=>$owner->id,'secret'=>'AUTHENTICATOR_SECRET_NOT_DISCLOSED','recovery_hashes'=>'RECOVERY_SECRET_NOT_DISCLOSED','enabled_at'=>now()]);
        DB::table('passkeys')->insert(['authenticatable_id'=>$owner->id,'name'=>'Key','credential_id'=>str_repeat('a',64),'data'=>json_encode(['secret'=>'PASSKEY_DATA_NOT_DISCLOSED']),'created_at'=>now(),'updated_at'=>now()]);
        [$token,$plain]=ApiToken::issue($owner,'Token',['account.read'],7);
        ApiToken::issue($inactive,'Inactive token',['account.read'],30);
        ApiToken::issue($customer,'Customer token',['account.read'],30);
        [$revoked]=ApiToken::issue($owner,'Revoked',['account.read'],30);
        $revoked->update(['revoked_at'=>now()]);
        $r=$this->actingAs($owner)->get(route('security.index',['section'=>'access']))->assertOk()
            ->assertSee('Administrator authentication posture')->assertSee('Developer API token posture')
            ->assertDontSee('AUTHENTICATOR_SECRET_NOT_DISCLOSED')->assertDontSee('RECOVERY_SECRET_NOT_DISCLOSED')
            ->assertDontSee('PASSKEY_DATA_NOT_DISCLOSED')->assertDontSee($plain)->assertDontSee($token->token_hash);
        $access=$r->viewData('access');
        $this->assertSame(['administrators'=>2,'totp'=>1,'passkey'=>1,'without_totp'=>1,'unconfirmed_email'=>1],$access['counts']);
        $this->assertSame(1,$access['tokens']['eligible_owner']);
        $this->assertSame(2,$access['tokens']['ineligible_owner']);
        $this->assertSame(1,$access['tokens']['expiring']);
        $this->assertSame(1,$access['tokens']['unused']);
        $this->assertSame(1,$access['tokens']['revoked']);
        $this->assertSame(2,$access['accounts']->total());
    }

    public function test_new_monitorable_security_event_uses_existing_real_scanner(): void
    {
        $owner=$this->user('super_admin','Owner');
        $payload=['name'=>'Authenticator disabled','event'=>'auth.two_factor.disabled','threshold'=>1,'window_minutes'=>15,'cooldown_minutes'=>60,'is_enabled'=>1];
        $this->actingAs($owner)->post(route('security.rules.store'),$payload)->assertRedirect();
        $this->event('auth.two_factor.disabled',now()->subMinute(),$owner);
        $this->assertSame(1,app(SecurityAlertMonitor::class)->scan());
        $this->assertDatabaseHas('security_alerts',['event'=>'auth.two_factor.disabled','observed_count'=>1]);
        $this->assertSame(0,app(SecurityAlertMonitor::class)->scan());
    }

    public function test_all_security_sections_and_evidence_are_super_admin_only(): void
    {
        $rule=$this->rule();
        $alert=$this->alert($rule);
        foreach(['admin','staff','customer','freelancer'] as $role) {
            $user=$this->user($role,'Denied '.$role);
            foreach(['overview','alerts','audit','access'] as $section) {
                $this->actingAs($user)->get(route('security.index',['section'=>$section]))->assertForbidden();
            }
            $this->get(route('security.index',['section'=>'audit','evidence_alert'=>$alert->id]))->assertForbidden();
        }
    }

    public function test_acknowledgment_and_rule_mutations_roll_back_if_cannot_record_audit(): void
    {
        $owner=$this->user('super_admin','Owner');
        $rule=$this->rule();
        $alert=$this->alert($rule);
        $this->actingAs($owner)->withoutExceptionHandling();
        AuditEvent::creating(function () { throw new \RuntimeException('Simulated audit failure'); });
        try {
            $this->patch(route('security.alerts.acknowledge',$alert));
            $this->fail('Acknowledgment unexpectedly succeeded');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated audit failure',$e->getMessage());
        }
        $this->assertNull($alert->fresh()->acknowledged_at);
        try {
            $this->delete(route('security.rules.destroy',$rule));
            $this->fail('Deletion unexpectedly succeeded');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated audit failure',$e->getMessage());
        }
        $this->assertDatabaseHas('security_alert_rules',['id'=>$rule->id]);
        $this->assertSame($rule->id,$alert->fresh()->security_alert_rule_id);
    }
}
