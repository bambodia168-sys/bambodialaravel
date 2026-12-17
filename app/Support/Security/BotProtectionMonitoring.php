<?php

namespace App\Support\Security;

use App\Models\AuditEvent;
use App\Models\SecurityAlertRule;
use Illuminate\Support\Facades\DB;

final class BotProtectionMonitoring
{
    public const PERIODS = [1, 7, 30, 90];
    public const POLICIES = [
        'security.bot.rejection_surge' => ['Challenge rejection surge', 25, null, ['missing_token','invalid_token','expired_or_duplicate','hostname_mismatch','action_mismatch','provider_rejected']],
        'security.bot.registration_surge' => ['Registration rejection surge', 12, 'register', ['missing_token','invalid_token','expired_or_duplicate','hostname_mismatch','action_mismatch','provider_rejected']],
        'security.bot.provider_issue' => ['Provider / credential issues', 3, null, ['provider_unavailable','configuration_error']],
        'security.bot.integrity_mismatch' => ['Hostname or action mismatches', 3, null, ['hostname_mismatch','action_mismatch']],
    ];

    public static function begin(): string
    {
        return now()->utc()->startOfHour()->format('Y-m-d H:i:s');
    }

    public static function record(string $action, string $outcome, ?int $duration = null): void
    {
        if (!isset(BotProtectionTelemetry::ACTIONS[$action], BotProtectionTelemetry::OUTCOMES[$outcome])) return;
        $key=['bucket'=>self::begin(),'action'=>$action,'outcome'=>$outcome];
        $ms=$duration===null?0:min(60000,max(0,$duration));
        $calls=$duration===null?0:1;
        try {
            DB::table('bot_protection_metrics')->insertOrIgnore($key);
            DB::table('bot_protection_metrics')->where($key)->increment('attempts',1,[
                'provider_calls'=>DB::raw('provider_calls + '.$calls),
                'duration_ms'=>DB::raw('duration_ms + '.$ms),
            ]);
        } catch (\Throwable) {
            // Telemetry can never change a verification decision or expose provider data.
        }
    }

    public static function rows(int $days): array
    {
        abort_unless(in_array($days,self::PERIODS,true),404);
        return DB::table('bot_protection_metrics')
            ->whereBetween('bucket',[now()->utc()->startOfDay()->subDays($days-1)->format('Y-m-d H:i:s'),self::begin()])
            ->where('attempts','>',0)->orderBy('bucket')->orderBy('action')->orderBy('outcome')->get()->all();
    }

    public static function summary(int $days): array
    {
        $totals=['verified'=>0,'rejected'=>0,'provider_issues'=>0,'admin_tests'=>0,'provider_calls'=>0,'duration_ms'=>0];
        $daily=[];
        $latest=null;
        $lastIssue=null;
        $lastVerified=null;
        $actions=[];
        foreach (BotProtectionTelemetry::ACTIONS as $action=>$label) {
            $actions[$action]=array_fill_keys(array_keys(BotProtectionTelemetry::OUTCOMES),0);
        }
        foreach (self::rows($days) as $row) {
            $n=(int)$row->attempts;
            $actions[$row->action][$row->outcome]+=$n;
            $latest=$row->bucket;
            if ($row->action==='admin_test') {
                $totals['admin_tests']+=$n;
                continue;
            }
            $date=substr($row->bucket,0,10);
            $daily[$date]??=['verified'=>0,'rejected'=>0,'provider_issues'=>0];
            $outcome=$row->outcome==='verified'?'verified':'rejected';
            $totals[$outcome]+=$n;
            $daily[$date][$outcome]+=$n;
            if (in_array($row->outcome,['provider_unavailable','configuration_error'],true)) {
                $totals['provider_issues']+=$n;
                $daily[$date]['provider_issues']+=$n;
                $lastIssue=$row->bucket;
            }
            if ($row->outcome==='verified') $lastVerified=$row->bucket;
            $totals['provider_calls']+=(int)$row->provider_calls;
            $totals['duration_ms']+=(int)$row->duration_ms;
        }
        return compact('totals','daily','actions','latest','lastIssue','lastVerified');
    }

    public static function policies(): array
    {
        $stored=DB::table('bot_protection_policies')->get()->keyBy('event');
        $rules=SecurityAlertRule::query()->whereIn('event',array_keys(self::POLICIES))->get()->groupBy('event');
        $rows=[];
        foreach (self::POLICIES as $event=>[$label,$threshold,$action,$outcomes]) {
            $rule=$rules->get($event,collect());
            $rows[$event]=[
                'label'=>$label,'threshold'=>(int)($stored[$event]->threshold??$threshold),
                'enabled'=>(bool)($stored[$event]->enabled??true),'action'=>$action,'outcomes'=>$outcomes,
                'alert_enabled'=>$rule->contains(fn($r)=>$r->is_enabled),
            ];
        }
        return $rows;
    }

    public static function scan(): int
    {
        $count=0;
        $buckets=[now()->utc()->subHour()->startOfHour()->format('Y-m-d H:i:s'),self::begin()];
        foreach (self::policies() as $event=>$policy) {
            if (!$policy['enabled']) continue;
            foreach ($buckets as $bucket) {
                $query=DB::table('bot_protection_metrics')->where('bucket',$bucket)->where('action','!=','admin_test')
                    ->whereIn('outcome',$policy['outcomes']);
                if ($policy['action']) $query->where('action',$policy['action']);
                $observed=(int)$query->sum('attempts');
                if ($observed<$policy['threshold']) continue;
                $count+=DB::transaction(function () use ($bucket,$event,$observed,$policy): int {
                    $created=DB::table('bot_protection_signals')->insertOrIgnore([
                        'bucket'=>$bucket,'event'=>$event,'observed'=>$observed,'threshold'=>$policy['threshold'],
                        'detected_at'=>now()->utc()->format('Y-m-d H:i:s'),
                    ]);
                    if ($created) AuditEvent::record($event,null,\Illuminate\Http\Request::create('/artisan/security/bot-scan','POST'));
                    return $created;
                },3);
            }
        }
        return $count;
    }

    public static function signals(): array
    {
        return DB::table('bot_protection_signals')->orderByDesc('detected_at')->orderBy('event')->limit(100)->get()->all();
    }

    public static function prune(): int
    {
        $cutoff=now()->utc()->startOfDay()->subDays(89)->format('Y-m-d H:i:s');
        return DB::table('bot_protection_metrics')->where('bucket','<',$cutoff)->delete()
            +DB::table('bot_protection_signals')->where('bucket','<',$cutoff)->delete();
    }
}
