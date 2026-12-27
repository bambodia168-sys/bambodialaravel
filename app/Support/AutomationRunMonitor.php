<?php

namespace App\Support;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Cache;

/** Best-effort bounded metadata from the existing scheduler, never command output. */
final class AutomationRunMonitor
{
    public const JOBS = [
        'audit-prune'=>['label'=>'Audit record retention','cadence'=>'Daily','stale_minutes'=>1800,'group'=>'security'],
        'security-alerts'=>['label'=>'Security alert evaluation','cadence'=>'Every minute','stale_minutes'=>5,'group'=>'security'],
        'bot-scan'=>['label'=>'Bot protection monitoring','cadence'=>'Every minute','stale_minutes'=>5,'group'=>'security'],
        'bot-prune'=>['label'=>'Bot aggregate retention','cadence'=>'Daily','stale_minutes'=>1800,'group'=>'security'],
        'waf-sync'=>['label'=>'Cloudflare WAF synchronization','cadence'=>'Every 15 minutes','stale_minutes'=>45,'group'=>'security'],
        'feature-due'=>['label'=>'Approved feature changes','cadence'=>'Every minute','stale_minutes'=>10,'group'=>'platform'],
        'commerce-qr'=>['label'=>'QR reconciliation','cadence'=>'Every minute','stale_minutes'=>10,'group'=>'commerce'],
        'bakong-renew'=>['label'=>'Bakong credential renewal','cadence'=>'Every 5 minutes','stale_minutes'=>20,'group'=>'commerce'],
        'commerce-delivery'=>['label'=>'Delayed delivery monitoring','cadence'=>'Every 15 minutes','stale_minutes'=>45,'group'=>'commerce'],
        'email-delivery'=>['label'=>'Platform email delivery','cadence'=>'Every minute','stale_minutes'=>20,'group'=>'communications'],
        'email-reminders'=>['label'=>'Reminder evaluation','cadence'=>'Daily','stale_minutes'=>1800,'group'=>'communications'],
        'support-credentials'=>['label'=>'Expired support credential cleanup','cadence'=>'Hourly','stale_minutes'=>180,'group'=>'security'],
        'avatar-thumbnails'=>['label'=>'Public avatar thumbnails','cadence'=>'Every 10 minutes','stale_minutes'=>35,'group'=>'performance'],
        'previews'=>['label'=>'Media preview preparation','cadence'=>'Every 10 minutes','stale_minutes'=>35,'group'=>'performance'],
        'performance-sample'=>['label'=>'Performance sampling','cadence'=>'Every 15 minutes','stale_minutes'=>45,'group'=>'performance'],
    ];

    private const STATES = ['started','succeeded','failed'];

    private static function key(string $job, string $state): string
    {
        return 'automation:observed:v1:'.$job.':'.$state;
    }

    private static function store()
    {
        return Cache::store(app()->environment('testing') && config('cache.default') === 'array' ? 'array' : 'database');
    }

    public static function watch(string $job, Event $event): Event
    {
        return $event->before(fn () => self::record($job,'started'))
            ->onSuccess(fn () => self::record($job,'succeeded'))
            ->onFailure(fn () => self::record($job,'failed'));
    }

    public static function record(string $job, string $state): void
    {
        if (!isset(self::JOBS[$job]) || !in_array($state,self::STATES,true)) return;
        try {
            // One bounded key per task and event class; no output or personal data.
            self::store()->put(self::key($job,$state),now()->timestamp,now()->addDays(30));
        } catch (\Throwable) {
            // Observability must never break a scheduled command.
        }
    }

    public static function report(): array
    {
        $keys=[];
        foreach (self::JOBS as $job=>$unused) {
            foreach (self::STATES as $state) $keys[]=self::key($job,$state);
        }
        try {
            $values=self::store()->many($keys);
        } catch (\Throwable) {
            return ['available'=>false,'rows'=>[],'latest_start'=>null];
        }
        $rows=[];
        $latest=0;
        $now=now()->timestamp;
        foreach (self::JOBS as $job=>$meta) {
            $read=fn ($state) => max(0,(int)($values[self::key($job,$state)] ?? 0));
            $started=$read('started');
            $success=$read('succeeded');
            $failed=$read('failed');
            $lastExit=max($success,$failed);
            $lastActivity=max($started,$lastExit);
            $stale=$lastActivity && $now-$lastActivity > $meta['stale_minutes']*60;
            $status=match (true) {
                $lastActivity===0 => 'Not yet observed',
                $stale => 'Stale observation',
                $started>$lastExit => 'Started; exit not observed',
                $failed && $failed >= $success => 'Last exit failed',
                $success>0 => 'Last exit successful',
                default => 'Not yet observed',
            };
            $latest=max($latest,$started);
            $rows[]=$meta+['status'=>$status,'started'=>$started?:null,'success'=>$success?:null,'failed'=>$failed?:null];
        }

        return ['available'=>true,'rows'=>$rows,'latest_start'=>$latest?:null];
    }
}
