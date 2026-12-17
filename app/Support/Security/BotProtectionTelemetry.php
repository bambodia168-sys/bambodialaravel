<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Cache;

final class BotProtectionTelemetry
{
    public const ACTIONS = [
        'login'=>'Login', 'register'=>'Registration', 'reset'=>'Password reset request', 'admin_test'=>'Administrator connection test',
    ];

    public const OUTCOMES = [
        'verified'=>'Verified',
        'missing_token'=>'Missing token',
        'invalid_token'=>'Invalid or malformed token',
        'expired_or_duplicate'=>'Expired or duplicate token',
        'hostname_mismatch'=>'Unexpected hostname',
        'action_mismatch'=>'Unexpected action',
        'provider_unavailable'=>'Provider unavailable or malformed response',
        'configuration_error'=>'Provider credential or configuration error',
        'provider_rejected'=>'Other provider rejection',
    ];

    private static function key(string $day, string $action, string $outcome): string
    {
        return "bot-protection:v1:{$day}:{$action}:{$outcome}";
    }

    /**
     * Fixed-size, expiring aggregate counters only. No token, IP address,
     * account identifier, credential or provider response is ever retained.
     * Failure to record telemetry never changes the verification decision.
     */
    public static function record(string $action, string $outcome, ?int $duration = null): void
    {
        if (! isset(self::ACTIONS[$action], self::OUTCOMES[$outcome])) {
            return;
        }
        BotProtectionMonitoring::record($action,$outcome,$duration);
        try {
            $key=self::key(now()->utc()->toDateString(),$action,$outcome);
            Cache::add($key,0,now()->addDays(8));
            Cache::increment($key);
        } catch (\Throwable) {
            // Best-effort operational visibility, independent of enforcement.
        }
    }

    public static function summary(int $days=7): array
    {
        $days=$days===1?1:7;
        $dates=[];
        $keys=[];
        for ($i=$days-1;$i>=0;$i--) {
            $date=now()->utc()->subDays($i)->toDateString();
            $dates[]=$date;
            foreach (self::ACTIONS as $action=>$_) {
                foreach (self::OUTCOMES as $outcome=>$_label) {
                    $keys[]=self::key($date,$action,$outcome);
                }
            }
        }
        $available=true;
        try {
            $values=Cache::many($keys);
        } catch (\Throwable) {
            $available=false;
            $values=[];
        }
        $byAction=[];
        $byDay=[];
        foreach (self::ACTIONS as $action=>$_) {
            $byAction[$action]=array_fill_keys(array_keys(self::OUTCOMES),0);
        }
        foreach ($dates as $date) {
            $byDay[$date]=['verified'=>0,'rejected'=>0,'provider_issues'=>0];
            foreach (self::ACTIONS as $action=>$_) {
                foreach (self::OUTCOMES as $outcome=>$_label) {
                    $n=max(0,(int)($values[self::key($date,$action,$outcome)]??0));
                    $byAction[$action][$outcome]+=$n;
                    if ($action==='admin_test') continue;
                    $byDay[$date][$outcome==='verified'?'verified':'rejected']+=$n;
                    if (in_array($outcome,['provider_unavailable','configuration_error'],true)) {
                        $byDay[$date]['provider_issues']+=$n;
                    }
                }
            }
        }
        $totals=['verified'=>array_sum(array_column($byDay,'verified')), 'rejected'=>array_sum(array_column($byDay,'rejected')), 'provider_issues'=>array_sum(array_column($byDay,'provider_issues'))];
        return [
            'available'=>$available, 'byAction'=>$byAction, 'byDay'=>$byDay,
            'totals'=>$totals, 'days'=>$days,
            'observations'=>$totals['verified']+$totals['rejected']+array_sum($byAction['admin_test']),
        ];
    }
}
