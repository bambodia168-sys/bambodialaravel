<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AutomationRunMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AutomationRunMonitorTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::query()->create(['name'=>'Automation fixture','email'=>Str::uuid().'@example.test',
            'password'=>'TestOnlyRandomPassword2026!','role'=>$role]);
    }

    private function state(string $label): string
    {
        return collect(AutomationRunMonitor::report()['rows'])->firstWhere('label',$label)['status'];
    }

    public function test_unknown_started_success_failed_and_stale_states_have_a_bounded_keyspace(): void
    {
        config(['cache.default'=>'array']);
        Cache::store('array')->flush();
        $this->assertCount(15,AutomationRunMonitor::report()['rows']);
        $this->assertSame('Not yet observed',$this->state('Bot protection monitoring'));
        $this->assertSame('Not yet observed',$this->state('Public avatar thumbnails'));
        AutomationRunMonitor::record('bot-scan','started');
        $this->assertSame('Started; exit not observed',$this->state('Bot protection monitoring'));
        AutomationRunMonitor::record('bot-scan','succeeded');
        $this->assertSame('Last exit successful',$this->state('Bot protection monitoring'));
        $this->travel(1)->minutes();
        AutomationRunMonitor::record('bot-scan','started');
        AutomationRunMonitor::record('bot-scan','failed');
        $this->assertSame('Last exit failed',$this->state('Bot protection monitoring'));
        AutomationRunMonitor::record('unapproved-command','started');
        $this->assertNull(Cache::get('automation:observed:v1:unapproved-command:started'));
        $this->travel(6)->minutes();
        $this->assertSame('Stale observation',$this->state('Bot protection monitoring'));
        $this->travel(31)->days();
        $this->assertSame('Not yet observed',$this->state('Bot protection monitoring'));
        $this->travelBack();
    }

    public function test_hooks_observe_harmless_isolated_process_exits_not_existing_jobs(): void
    {
        config(['cache.default'=>'array']);
        Cache::store('array')->flush();
        $success=AutomationRunMonitor::watch('bot-scan',Schedule::exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg('exit(0);')));
        $success->run(app());
        $this->assertSame('Last exit successful',$this->state('Bot protection monitoring'));
        $failure=AutomationRunMonitor::watch('security-alerts',Schedule::exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg('exit(2);')));
        $failure->run(app());
        $this->assertSame('Last exit failed',$this->state('Security alert evaluation'));
    }

    public function test_database_store_gives_observations_without_changing_default_cache(): void
    {
        config(['cache.default'=>'file']);
        AutomationRunMonitor::record('bot-scan','started');
        AutomationRunMonitor::record('bot-scan','succeeded');
        $this->assertSame('Last exit successful',$this->state('Bot protection monitoring'));
        $this->assertSame('file',config('cache.default'));
        config(['cache.stores.database'=>null]);
        app('cache')->forgetDriver('database');
        AutomationRunMonitor::record('bot-scan','failed');
        $this->assertFalse(AutomationRunMonitor::report()['available']);
    }

    public function test_automation_center_is_super_admin_only(): void
    {
        $url=route('dashboard',['tab'=>'automation']);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->user('customer'))->get($url)->assertForbidden();
        $this->actingAs($this->user('staff'))->get($url)->assertForbidden();
        $this->actingAs($this->user('admin'))->get($url)->assertForbidden();
        $this->actingAs($this->user('super_admin'))->get($url)->assertOk()
            ->assertSee('Platform Automation Center')->assertSee('Not yet observed');
    }
}
