<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\TurnstileBotProtection;
use App\Support\Security\BotProtectionInsights;
use App\Support\Security\CloudflareWafMonitor;
use App\Support\Security\BotProtectionMonitoring;
use App\Support\Security\BotProtectionTelemetry;
use App\Support\Security\TurnstileVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TurnstileProtectionController extends Controller
{
    public function index(Request $request): Response|StreamedResponse
    {
        $tab=$request->query('tab','overview');
        $period=$request->query('period','7');
        abort_unless(in_array($tab,['overview','configuration','traffic','coverage','activity','threats','policies','limits','alerts','waf','health','reports'],true),404);
        abort_unless(in_array($period,['1','7','30','90'],true),404);

        if ($request->query('export')!==null) {
            abort_unless($tab==='reports' && $request->query('export')==='csv',404);
            $rows=BotProtectionMonitoring::rows((int)$period);
            return response()->streamDownload(function () use ($rows): void {
                $out=fopen('php://output','w');
                fputcsv($out,['utc_hour','action','outcome','attempts','provider_calls','total_processing_ms'],',','"','');
                foreach ($rows as $row) {
                    fputcsv($out,[$row->bucket,$row->action,$row->outcome,$row->attempts,$row->provider_calls,$row->duration_ms],',','"','');
                }
                fclose($out);
            },'bambodia-bot-protection-'.$period.'d.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        }
        $wafSection=$request->query('waf_section','overview');
        if ($tab==='waf') abort_unless(in_array($wafSection,CloudflareWafMonitor::SECTIONS,true),404);
        $config=TurnstileBotProtection::current();
        return response()->view('dashboard.turnstile-protection', [
            'config'=>$config,
            'wafSection'=>$wafSection,
            'waf'=>$tab==='waf'?app(CloudflareWafMonitor::class)->dashboard():null,
            'tab'=>$tab,
            'period'=>$period,
            'telemetry'=>in_array($tab,['overview','traffic'],true)?BotProtectionTelemetry::summary($tab==='overview'?7:(int)$period):null,
            'monitoring'=>in_array($tab,['overview','traffic','health','reports'],true)?BotProtectionMonitoring::summary($tab==='overview'?7:(int)$period):null,
            'policies'=>in_array($tab,['policies','alerts','threats'],true)?BotProtectionMonitoring::policies():[],
            'signals'=>in_array($tab,['threats','alerts'],true)?BotProtectionMonitoring::signals():[],
            'marketplaceLimits'=>$tab==='limits'?BotProtectionInsights::marketplaceLimits():[],
            'coverage'=>in_array($tab,['overview','coverage'],true)?BotProtectionInsights::coverage($config):[],
            'activity'=>$tab==='activity'?BotProtectionInsights::audit():[],
            'freshTest'=>$config?->tested_at && $config->tested_at->lte(now()) && $config->tested_at->gt(now()->subMinutes(30)),
            'hostname'=>parse_url((string)config('app.url'),PHP_URL_HOST),
        ])->header('Cache-Control','private, no-store');
    }

    public function policy(Request $request): RedirectResponse
    {
        $data=$request->validate([
            'event'=>['required','string',\Illuminate\Validation\Rule::in(array_keys(BotProtectionMonitoring::POLICIES))],
            'enabled'=>['required','boolean'],
            'threshold'=>['required','integer','min:1','max:10000'],
        ]);
        DB::transaction(function () use ($data,$request): void {
            DB::table('bot_protection_policies')->upsert([
                ['event'=>$data['event'],'enabled'=>(bool)$data['enabled'],'threshold'=>(int)$data['threshold']],
            ],['event'],['enabled','threshold']);
            AuditEvent::record('security.bot.policy.updated',$request->user(),$request);
        },3);
        return redirect()->route('dashboard.turnstile.index',['tab'=>'policies'])->with('status','Monitoring policy saved. Enforcement and rate limits are unchanged.');
    }

    public function configure(Request $request): RedirectResponse
    {
        $data=$request->validate([
            'site_key'=>['required','string','min:8','max:128','regex:/\A[0-9A-Za-z_-]+\z/'],
            'secret_key'=>['nullable','string','min:8','max:256'],
            'confirm_active_change'=>['sometimes','boolean'],
        ]);

        $changed=DB::transaction(function () use ($data,$request): bool {
            $existing=TurnstileBotProtection::query()->lockForUpdate()->find(1);
            $secret=trim((string)($data['secret_key']??'')) ?: ($existing?->secret_key??'');
            abort_unless($secret!=='',422,'A Turnstile secret key is required for a new connection.');
            if ($existing && $existing->site_key===$data['site_key'] && hash_equals($existing->secret_key,$secret)) {
                return false;
            }
            abort_if($existing?->is_enabled && !($data['confirm_active_change']??false),422,
                'Confirm that rotating active keys temporarily disables Turnstile until a new live test and activation.');
            TurnstileBotProtection::query()->updateOrCreate(['id'=>1],[
                'site_key'=>$data['site_key'],'secret_key'=>$secret,
                'is_enabled'=>false,'tested_at'=>null,
                'protect_login'=>$existing?->protect_login??true,
                'protect_registration'=>$existing?->protect_registration??true,
                'protect_password_reset'=>$existing?->protect_password_reset??true,
                'updated_by'=>$request->user()->id,
            ]);
            AuditEvent::record('security.turnstile.configured',$request->user(),$request);
            return true;
        },3);

        return back()->with('status',$changed
            ? 'Turnstile keys saved encrypted. Protection remains disabled until you pass a test and enable it.'
            : 'Keys are unchanged. Existing protection and connection test were preserved.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $config=TurnstileBotProtection::current();
        abort_unless($config,404);

        $outcome=TurnstileVerifier::verifyOutcome($config,$request,'admin_test');
        if ($outcome!=='verified') {
            return back()->withErrors(['turnstile'=>'Turnstile test failed: '.BotProtectionTelemetry::OUTCOMES[$outcome].'. Check the connection and try again.']);
        }

        // Do not approve rotated or replaced credentials using a stale response.
        $unchanged=DB::transaction(function () use ($config,$request): bool {
            $locked=TurnstileBotProtection::query()->lockForUpdate()->find(1);
            if (! $locked || $locked->site_key!==$config->site_key
                || $locked->getRawOriginal('secret_key')!==$config->getRawOriginal('secret_key')) {
                return false;
            }
            $locked->update(['tested_at'=>now(),'updated_by'=>$request->user()->id]);
            AuditEvent::record('security.turnstile.tested',$request->user(),$request);
            return true;
        },3);
        if (! $unchanged) return back()->withErrors(['turnstile'=>'Keys changed during verification. Complete a new connection test.']);
        return back()->with('status','Turnstile site and secret keys verified for this host.');
    }

    public function status(Request $request): RedirectResponse
    {
        $data=$request->validate([
            'is_enabled'=>['required','boolean'],
            'protect_login'=>['required','boolean'],
            'protect_registration'=>['required','boolean'],
            'protect_password_reset'=>['required','boolean'],
        ]);
        $enabled=DB::transaction(function () use ($data,$request): bool {
            $config=TurnstileBotProtection::query()->lockForUpdate()->findOrFail(1);
            if ($data['is_enabled']) {
                abort_unless(
                    $config->tested_at && $config->tested_at->lte(now()) && $config->tested_at->greaterThan(now()->subMinutes(30)),
                    422,'Complete a successful Turnstile test within 30 minutes before enabling protection.'
                );
                abort_unless(
                    $data['protect_login'] || $data['protect_registration'] || $data['protect_password_reset'],
                    422,'Select at least one action to protect.'
                );
            }
            $config->update([
                'is_enabled'=>(bool)$data['is_enabled'],
                'protect_login'=>(bool)$data['protect_login'],
                'protect_registration'=>(bool)$data['protect_registration'],
                'protect_password_reset'=>(bool)$data['protect_password_reset'],
                'updated_by'=>$request->user()->id,
            ]);
            AuditEvent::record('security.turnstile.status.changed',$request->user(),$request);
            return $config->is_enabled;
        },3);
        return back()->with('status',$enabled
            ? 'Turnstile protection enabled for selected forms.'
            : 'Turnstile protection disabled.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data=$request->validate(['confirm_disconnect'=>['sometimes','boolean']]);
        DB::transaction(function () use ($request,$data): void {
            $config=TurnstileBotProtection::query()->lockForUpdate()->findOrFail(1);
            abort_if($config->is_enabled && !($data['confirm_disconnect']??false),422,
                'Confirm removal of an active bot-protection connection.');
            $config->delete();
            AuditEvent::record('security.turnstile.removed',$request->user(),$request);
        },3);
        return back()->with('status','Turnstile keys removed; original authentication remains available.');
    }
}
