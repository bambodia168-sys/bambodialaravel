<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Policy;
use App\Models\PolicyPublication;
use App\Models\TurnstileBotProtection;
use App\Models\User;
use App\Support\Security\BotProtectionTelemetry;
use App\Support\Security\TurnstileVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BotProtectionCenterAdvancedTest extends TestCase
{
    use RefreshDatabase;

    private const URL='https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private function user(string $role='super_admin'): User
    {
        return User::query()->create(['name'=>'Test '.$role,'email'=>uniqid($role,true).'@example.test','password'=>'LongPassword123!','role'=>$role]);
    }

    private function cfg(array $extra=[]): TurnstileBotProtection
    {
        return TurnstileBotProtection::query()->create(array_replace([
            'id'=>1,'site_key'=>'public_example_sitekey','secret_key'=>'PRIVATE_SECRET_123456789',
            'is_enabled'=>true,'protect_login'=>true,'protect_registration'=>true,'protect_password_reset'=>true,
            'tested_at'=>now()->subDay(),
        ],$extra));
    }

    private function success(string $action): array
    {
        return ['success'=>true,'hostname'=>parse_url(config('app.url'),PHP_URL_HOST),'action'=>$action];
    }

    private function request($token): Request
    {
        return Request::create('/test','POST',['cf-turnstile-response'=>$token]);
    }

    public function test_outcomes_are_classified_strictly_without_saving_sensitive_payloads(): void
    {
        $config=$this->cfg();
        $this->assertSame('missing_token',TurnstileVerifier::verifyOutcome($config,$this->request(null),'login'));
        $this->assertSame('invalid_token',TurnstileVerifier::verifyOutcome($config,$this->request(['bad']),'login'));
        $this->assertSame('invalid_token',TurnstileVerifier::verifyOutcome($config,$this->request(str_repeat('x',2049)),'login'));
        $seq=Http::fakeSequence(self::URL);
        $seq->push($this->success('login'))
            ->push(['success'=>false,'error-codes'=>['timeout-or-duplicate']])
            ->push(['success'=>false,'error-codes'=>['invalid-input-response']])
            ->push(['success'=>false,'error-codes'=>['invalid-input-secret']])
            ->push(['success'=>false,'error-codes'=>['internal-error']])
            ->push(['success'=>false,'error-codes'=>['unknown_PRIVATE_SECRET_123456789']])
            ->push(array_replace($this->success('login'),['hostname'=>['bad']]))
            ->push($this->success('register'))
            ->push(['success'=>'true'])
            ->push('Unavailable',503)
            ->push('',302,['Location'=>'https://example.invalid/']);
        foreach (['verified','expired_or_duplicate','invalid_token','configuration_error','provider_unavailable',
            'provider_rejected','hostname_mismatch','action_mismatch','provider_unavailable','provider_unavailable','provider_unavailable'] as $expected) {
            $this->assertSame($expected,TurnstileVerifier::verifyOutcome($config,$this->request('RAW_CHALLENGE_TOKEN_123'),'login'));
        }
        Http::assertSentCount(11);
        Http::assertSent(fn($request)=>$request->url()===self::URL && $request['secret']==='PRIVATE_SECRET_123456789'
            && $request['response']==='RAW_CHALLENGE_TOKEN_123' && !isset($request['remoteip']));
        $data=BotProtectionTelemetry::summary();
        $this->assertSame(1,$data['totals']['verified']);
        $this->assertSame(13,$data['totals']['rejected']);
        $this->assertSame(5,$data['totals']['provider_issues']);
        $this->assertSame(3,$data['byAction']['login']['invalid_token']);
        $this->assertStringNotContainsString('RAW_CHALLENGE_TOKEN_123',json_encode($data));
        $this->assertStringNotContainsString('PRIVATE_SECRET_123456789',json_encode($data));
        $this->assertArrayNotHasKey('secret_key',$config->toArray());
    }

    public function test_cache_failure_preserves_fail_closed_enforcement_and_valid_verification(): void
    {
        $config=$this->cfg();
        Cache::shouldReceive('add')->andThrow(new \RuntimeException('Counter unavailable'));
        Cache::shouldReceive('many')->andThrow(new \RuntimeException('Counter unavailable'));
        Http::fakeSequence(self::URL)->push($this->success('login'))->push('Unavailable',503);
        $this->assertTrue(TurnstileVerifier::verifyToken($config,$this->request('candidate'),'login'));
        $this->assertFalse(TurnstileVerifier::verifyToken($config,$this->request('candidate'),'login'));
        $this->assertFalse(BotProtectionTelemetry::summary()['available']);
    }

    public function test_live_routes_record_actual_login_registration_and_reset_decisions(): void
    {
        $this->cfg();
        $user=$this->user('customer');
        $publisher=$this->user();
        $policy=Policy::query()->create(['title'=>'Terms of Service','body'=>'Test terms','category'=>'terms','status'=>'published','jurisdiction'=>'global']);
        $terms=PolicyPublication::query()->create([
            'policy_id'=>$policy->id,'revision'=>1,'title'=>$policy->title,'category'=>'terms','jurisdiction'=>'global',
            'body_snapshot'=>'Test terms','sha256'=>PolicyPublication::digestFor($policy),'created_at'=>now(),'published_by'=>$publisher->id,
        ]);
        $registration=['name'=>'Example member','email'=>'new-member@example.test','password'=>'LongPassword123!',
            'password_confirmation'=>'LongPassword123!','terms_accepted'=>1,'terms_publication_id'=>$terms->id];
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.11'])->post(route('register.store'),$registration)->assertSessionHasErrors('turnstile');
        $this->assertDatabaseMissing('users',['email'=>'new-member@example.test']);
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.12'])->post(route('login.store'),['email'=>$user->email,'password'=>'LongPassword123!'])->assertSessionHasErrors('turnstile');
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.13'])->post(route('password.email'),['email'=>'nonexistent@example.test'])->assertSessionHasErrors('turnstile');
        Http::fakeSequence(self::URL)->push($this->success('reset'))->push($this->success('register'));
        $this->post(route('password.email'),['email'=>'nonexistent@example.test','cf-turnstile-response'=>'test-reset'])->assertSessionDoesntHaveErrors('turnstile');
        $this->withServerVariables(['REMOTE_ADDR'=>'192.0.2.11'])->post(route('register.store'),$registration+['cf-turnstile-response'=>'test-register'])->assertRedirect()->assertSessionDoesntHaveErrors('turnstile');
        $this->assertDatabaseHas('users',['email'=>'new-member@example.test']);
        $data=BotProtectionTelemetry::summary();
        $this->assertSame(1,$data['byAction']['login']['missing_token']);
        $this->assertSame(1,$data['byAction']['register']['missing_token']);
        $this->assertSame(1,$data['byAction']['reset']['missing_token']);
        $this->assertSame(1,$data['byAction']['register']['verified']);
        $this->assertSame(1,$data['byAction']['reset']['verified']);
    }

    public function test_active_keys_require_explicit_rotation_and_disconnect_and_unchanged_save_is_safe(): void
    {
        $config=$this->cfg();
        $before=$config->getRawOriginal('secret_key');
        $this->actingAs($this->user())->post(route('dashboard.turnstile.configure'),['site_key'=>$config->site_key])->assertRedirect();
        $this->assertTrue($config->fresh()->is_enabled);
        $this->assertSame($before,$config->fresh()->getRawOriginal('secret_key'));
        $this->assertNotNull($config->fresh()->tested_at);
        $this->post(route('dashboard.turnstile.configure'),['site_key'=>'replaced_site_key','secret_key'=>'replacement_private'])->assertStatus(422);
        $this->delete(route('dashboard.turnstile.destroy'))->assertStatus(422);
        $this->assertTrue($config->fresh()->is_enabled);
        $this->post(route('dashboard.turnstile.configure'),['site_key'=>'replaced_site_key','secret_key'=>'replacement_private','confirm_active_change'=>1])->assertRedirect();
        $this->assertFalse($config->fresh()->is_enabled);
        $this->assertNull($config->fresh()->tested_at);
        $this->assertDatabaseHas('audit_events',['event'=>'security.turnstile.configured']);
    }

    public function test_stale_concurrent_connection_test_cannot_approve_rotated_keys(): void
    {
        $config=$this->cfg(['is_enabled'=>false,'tested_at'=>null]);
        $this->actingAs($this->user());
        Http::fake(function () use ($config) {
            $config->fresh()->update(['site_key'=>'replacement_site','secret_key'=>'replacement_private','tested_at'=>null]);
            return Http::response($this->success('admin_test'));
        });
        $this->post(route('dashboard.turnstile.verify'),['cf-turnstile-response'=>'test-admin'])->assertSessionHasErrors('turnstile');
        $this->assertNull($config->fresh()->tested_at);
        $this->assertDatabaseMissing('audit_events',['event'=>'security.turnstile.tested']);
    }

    public function test_admin_tabs_coverage_diagnostics_period_filters_and_privacy(): void
    {
        $config=$this->cfg(['protect_registration'=>false]);
        $this->actingAs($this->user());
        BotProtectionTelemetry::record('login','verified');
        BotProtectionTelemetry::record('admin_test','configuration_error');
        AuditEvent::record('security.turnstile.tested');
        $overview=$this->get(route('dashboard.turnstile.index'))->assertOk()->assertSee('Bot Protection Center')->assertSee('Cloudflare Turnstile');
        $this->assertStringContainsString('no-store',$overview->headers->get('Cache-Control'));
        $this->assertSame(1,$overview->viewData('telemetry')['totals']['verified']);
        $this->assertSame(0,$overview->viewData('telemetry')['totals']['provider_issues']);
        foreach(['configuration','traffic','coverage','activity'] as $tab) {
            $r=$this->get(route('dashboard.turnstile.index',['tab'=>$tab,'period'=>'1']))->assertOk()
                ->assertDontSee('PRIVATE_SECRET_123456789');
            $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
        }
        $r=$this->get(route('dashboard.turnstile.index',['tab'=>'coverage']))->assertOk();
        $rows=collect($r->viewData('coverage'))->keyBy('label');
        $this->assertTrue($rows['Password sign-in']['protected']);
        $this->assertFalse($rows['Account registration']['protected']);
        $this->assertFalse($rows['Passkey sign-in']['supported']);
        $this->assertContains('8 requests / 1 min',$rows['Password sign-in']['limits']);
        $this->get(route('dashboard.turnstile.index',['tab'=>'activity']))->assertSee('Successful connection test');
        $this->get(route('dashboard.turnstile.index',['tab'=>'traffic','period'=>'99']))->assertNotFound();
        $this->get(route('dashboard.turnstile.index',['tab'=>'invalid']))->assertNotFound();
        $this->actingAs($this->user('admin'))->get(route('dashboard.turnstile.index',['tab'=>'traffic']))->assertForbidden();
    }

    public function test_counts_are_bounded_by_selected_utc_days_and_never_aggregate_admin_traffic(): void
    {
        $this->travel(-8)->days();
        BotProtectionTelemetry::record('login','verified');
        $this->travelBack();
        $this->travel(-1)->days();
        BotProtectionTelemetry::record('login','verified');
        $this->travelBack();
        BotProtectionTelemetry::record('login','missing_token');
        BotProtectionTelemetry::record('admin_test','verified');
        BotProtectionTelemetry::record('arbitrary_untrusted_action','verified');
        $week=BotProtectionTelemetry::summary();
        $today=BotProtectionTelemetry::summary(1);
        $this->assertSame(1,$week['totals']['verified']);
        $this->assertSame(1,$week['totals']['rejected']);
        $this->assertSame(0,$today['totals']['verified']);
        $this->assertSame(1,$today['totals']['rejected']);
        $this->assertSame(1,$today['byAction']['admin_test']['verified']);
    }
}
