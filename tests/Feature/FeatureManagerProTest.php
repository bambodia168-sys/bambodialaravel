<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\FeatureFlagChange;
use App\Models\FeatureFlagSchedule;
use App\Models\User;
use App\Support\Security\FeatureCatalog;
use App\Support\Security\FeatureChangeControl;
use App\Support\Security\SecurityAlertMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class FeatureManagerProTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role='super_admin'): User
    {
        return User::query()->create(['name'=>'Feature tester','email'=>uniqid($role,true).'@example.test','password'=>'LongSecurePassword123!','role'=>$role]);
    }

    private function flag(string $key): FeatureFlag
    {
        return FeatureFlag::query()->where('key',$key)->firstOrFail();
    }

    private function data(FeatureFlag $flag,bool $target): array
    {
        return ['enabled'=>(int)$target,'expected_enabled'=>(int)$flag->enabled,'expected_revision'=>$flag->revision,
            'reason'=>'Approved operational change','confirm'=>1];
    }

    private function scheduled(FeatureFlag $flag,bool $target,int $minutes=5): array
    {
        return $this->data($flag,$target)+['scheduled_at'=>now()->timezone(FeatureChangeControl::TIMEZONE)->addMinutes($minutes)->format('Y-m-d\TH:i')];
    }

    private function signIn(): User
    {
        $owner=$this->user();
        $this->actingAs($owner)->get(route('dashboard.features'))->assertOk();
        return $owner;
    }

    public function test_dashboard_preserves_existing_states_and_audits_real_routes_without_running_changes(): void
    {
        FeatureFlag::query()->create(['key'=>'registration','enabled'=>false]);
        $this->signIn();
        $this->assertFalse($this->flag('registration')->enabled);
        $this->assertTrue($this->flag('marketplace_search')->enabled);
        $this->assertTrue($this->flag('creator_submissions')->enabled);
        $this->get(route('dashboard.features'))->assertOk()->assertSee('Feature Manager Pro')->assertSee('Global')->assertSee('Impact if disabled');
        foreach (['schedules','history','audit'] as $tab) {
            $r=$this->get(route('dashboard.features',['tab'=>$tab]))->assertOk();
            $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
        }
        $this->assertCount(12,FeatureCatalog::audit());
        $this->assertTrue(collect(FeatureCatalog::audit())->every(fn($row)=>$row['matched']));
        $this->get(route('dashboard.features',['tab'=>'audit']))->assertSee('12 / 12');
        $this->get(route('dashboard.features',['tab'=>'invalid']))->assertNotFound();
        $this->get(route('dashboard.features',['feature'=>'not-real']))->assertNotFound();
        $this->assertDatabaseCount('feature_flag_changes',0);
        $this->assertDatabaseCount('feature_flag_schedules',0);
    }

    public function test_only_super_admins_can_mutate_and_confirmation_revision_and_reason_are_required(): void
    {
        $owner=$this->signIn();
        $flag=$this->flag('registration');
        $route=route('dashboard.features.update',$flag);
        $this->actingAs($this->user('admin'))->patch($route,$this->data($flag,false))->assertForbidden();
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false))->assertForbidden();
        $this->actingAs($owner)->patch($route,['enabled'=>0])->assertSessionHasErrors(['expected_enabled','expected_revision','reason','confirm']);
        $this->patch($route,array_replace($this->data($flag,false),['expected_revision'=>99]))->assertSessionHasErrors('feature');
        $this->patch($route,array_replace($this->data($flag,false),['expected_enabled'=>0]))->assertSessionHasErrors('feature');
        $this->assertTrue($flag->fresh()->enabled);
        $this->assertDatabaseCount('feature_flag_changes',0);
        $this->assertDatabaseMissing('audit_events',['event'=>'feature.flag.changed']);
        $unknown=FeatureFlag::query()->create(['key'=>'unknown','enabled'=>true]);
        $this->patch(route('dashboard.features.update',$unknown),$this->data($unknown,false))->assertNotFound();
    }

    public function test_manual_change_is_transactional_and_latest_only_rollback_is_guarded(): void
    {
        $owner=$this->signIn();
        $flag=$this->flag('marketplace_search');
        $route=route('dashboard.features.update',$flag);
        $this->patch($route,$this->data($flag,false))->assertRedirect();
        $flag->refresh();
        $this->assertFalse($flag->enabled);
        $this->assertSame(1,$flag->revision);
        $this->get('/search')->assertNotFound();
        $change=FeatureFlagChange::query()->firstOrFail();
        $this->assertDatabaseHas('feature_flag_changes',['id'=>$change->id,'feature_key'=>$flag->key,'actor_id'=>$owner->id,'from_enabled'=>true,'to_enabled'=>false,'source'=>'immediate','revision_after'=>1]);
        $this->assertDatabaseHas('audit_events',['event'=>'feature.flag.changed','actor_id'=>$owner->id]);
        $this->get(route('dashboard.features',['tab'=>'history','feature'=>$flag->key]))->assertOk()->assertSee('Restore previous')->assertSee('Approved operational change');
        $this->post(route('dashboard.features.rollback',$change),$this->data($flag,true))->assertRedirect();
        $flag->refresh();
        $this->assertTrue($flag->enabled);
        $this->assertSame(2,$flag->revision);
        $this->get('/search')->assertOk();
        $this->assertDatabaseHas('feature_flag_changes',['source'=>'rollback','rollback_of_id'=>$change->id,'revision_after'=>2]);
        $this->post(route('dashboard.features.rollback',$change),$this->data($flag,false))->assertSessionHasErrors('feature');
        $this->patch($route,$this->data($flag,true))->assertRedirect();
        $this->assertDatabaseCount('feature_flag_changes',2);
    }

    public function test_due_schedule_changes_real_registration_only_once_and_is_alertable(): void
    {
        $owner=$this->signIn();
        $this->artisan('security:recommended-rules --apply')->assertSuccessful();
        $flag=$this->flag('registration');
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false))->assertRedirect();
        $entry=FeatureFlagSchedule::query()->firstOrFail();
        $this->assertTrue($flag->fresh()->enabled);
        $this->assertSame('pending',$entry->status);
        $this->get(route('dashboard.features',['tab'=>'schedules']))->assertOk()->assertSee('Cancel scheduled change?')->assertSee('Pending');
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false))->assertSessionHasErrors('feature');
        $control=app(FeatureChangeControl::class);
        $this->assertSame(['applied'=>0,'skipped'=>0],$control->runDue());
        $this->travel(6)->minutes();
        $this->artisan('features:apply-due')->assertSuccessful();
        $this->assertFalse($flag->fresh()->enabled);
        $this->assertSame('applied',$entry->fresh()->status);
        $this->assertSame(['applied'=>0,'skipped'=>0],$control->runDue());
        $this->assertDatabaseHas('feature_flag_changes',['source'=>'scheduled','schedule_id'=>$entry->id,'actor_id'=>$owner->id,'revision_after'=>1]);
        $this->assertDatabaseCount('feature_flag_changes',1);
        $this->assertNotNull(Cache::get(FeatureChangeControl::HEARTBEAT));
        $this->assertSame(1,app(SecurityAlertMonitor::class)->scan());
        $this->assertDatabaseHas('security_alerts',['event'=>'feature.flag.changed']);
        $this->post('/logout')->assertRedirect();
        $this->get('/register')->assertNotFound();
        $this->post('/register',[])->assertNotFound();
        $this->get('/login')->assertOk();
    }

    public function test_cancellation_and_manual_change_supersede_pending_work(): void
    {
        $owner=$this->signIn();
        $flag=$this->flag('creator_submissions');
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false))->assertRedirect();
        $first=FeatureFlagSchedule::query()->firstOrFail();
        $this->actingAs($this->user('admin'))->patch(route('dashboard.features.cancel',$first),['reason'=>'Approved cancellation','confirm'=>1])->assertForbidden();
        $this->actingAs($owner)->patch(route('dashboard.features.cancel',$first),['reason'=>'Approved cancellation','confirm'=>1])->assertRedirect();
        $this->assertSame('cancelled',$first->fresh()->status);
        $this->assertTrue($flag->fresh()->enabled);
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false))->assertRedirect();
        $this->patch(route('dashboard.features.update',$flag),$this->data($flag,false))->assertRedirect();
        $this->assertSame('cancelled',FeatureFlagSchedule::query()->latest('id')->first()->status);
        $this->travel(6)->minutes();
        $this->assertSame(['applied'=>0,'skipped'=>0],app(FeatureChangeControl::class)->runDue());
        $this->assertDatabaseCount('feature_flag_changes',1);
        $creator=$this->user('freelancer');
        $this->actingAs($creator)->post('/studio/listings',[])->assertForbidden();
        $this->post('/studio/products',[])->assertForbidden();
    }

    public function test_scheduler_skips_out_of_band_change_lost_authorization_and_expired_window(): void
    {
        $owner=$this->signIn();
        $other=$this->user();
        $registration=$this->flag('registration');
        $creator=$this->flag('creator_submissions');
        $search=$this->flag('marketplace_search');
        $this->post(route('dashboard.features.schedule',$registration),$this->scheduled($registration,false))->assertRedirect();
        $this->actingAs($other)->post(route('dashboard.features.schedule',$creator),$this->scheduled($creator,false))->assertRedirect();
        $this->post(route('dashboard.features.schedule',$search),$this->scheduled($search,false,3))->assertRedirect();
        $owner->update(['role'=>'customer']);
        $creator->update(['enabled'=>false]); // outside the manager; detect stale expectation.
        // Expire the third entry without delaying the first two.
        FeatureFlagSchedule::query()->where('feature_key','marketplace_search')->update(['scheduled_at'=>now()->subMinutes(20)]);
        $this->travel(6)->minutes();
        $this->assertSame(['applied'=>0,'skipped'=>3],app(FeatureChangeControl::class)->runDue());
        $this->assertTrue($registration->fresh()->enabled);
        $this->assertFalse($creator->fresh()->enabled);
        $this->assertTrue($search->fresh()->enabled);
        $this->assertDatabaseCount('feature_flag_changes',0);
        $this->assertSame(3,\App\Models\AuditEvent::query()->where('event','feature.flag.schedule.skipped')->count());
        $this->assertStringContainsString('no longer authorized',FeatureFlagSchedule::query()->where('feature_key','registration')->first()->outcome);
        $this->assertStringContainsString('state or revision changed',FeatureFlagSchedule::query()->where('feature_key','creator_submissions')->first()->outcome);
        $this->assertStringContainsString('window expired',FeatureFlagSchedule::query()->where('feature_key','marketplace_search')->first()->outcome);
    }

    public function test_invalid_schedule_time_and_rollback_authorization_are_rejected(): void
    {
        $owner=$this->signIn();
        $flag=$this->flag('registration');
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false,-10))->assertSessionHasErrors('scheduled_at');
        $this->post(route('dashboard.features.schedule',$flag),$this->scheduled($flag,false,45*24*60))->assertSessionHasErrors('scheduled_at');
        $this->patch(route('dashboard.features.update',$flag),$this->data($flag,false))->assertRedirect();
        $change=FeatureFlagChange::query()->firstOrFail();
        $this->actingAs($this->user('admin'))->post(route('dashboard.features.rollback',$change),$this->data($flag->fresh(),true))->assertForbidden();
        $this->assertFalse($flag->fresh()->enabled);
    }

    public function test_audit_write_failure_rolls_back_feature_state_and_history(): void
    {
        $owner=$this->signIn();
        $flag=$this->flag('registration');
        \App\Models\AuditEvent::creating(function ($event): void {
            if ($event->event==='feature.flag.changed') throw new \RuntimeException('Simulated audit write failure.');
        });
        try {
            app(FeatureChangeControl::class)->immediate($flag,$this->data($flag,false),$owner,\Illuminate\Http\Request::create('/test','PATCH'));
            $this->fail('Expected transaction failure.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated audit write failure.',$e->getMessage());
        }
        $this->assertTrue($flag->fresh()->enabled);
        $this->assertSame(0,$flag->fresh()->revision);
        $this->assertDatabaseCount('feature_flag_changes',0);
    }
}
