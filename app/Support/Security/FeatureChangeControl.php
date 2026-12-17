<?php

namespace App\Support\Security;

use App\Models\AuditEvent;
use App\Models\FeatureFlag;
use App\Models\FeatureFlagChange;
use App\Models\FeatureFlagSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FeatureChangeControl
{
    public const TIMEZONE = 'Asia/Phnom_Penh';
    public const GRACE_MINUTES = 15;
    public const HEARTBEAT = 'feature-manager.scheduler.last-run';

    public function initialize(): void
    {
        foreach (FeatureFlag::AVAILABLE as $key=>$info) {
            FeatureFlag::query()->firstOrCreate(['key'=>$key],['enabled'=>true]);
        }
    }

    public function immediate(FeatureFlag $feature, array $data, User $actor, Request $request): bool
    {
        return DB::transaction(function () use ($feature,$data,$actor,$request): bool {
            $flag=$this->lockFlag($feature->key);
            abort_unless($flag,404);
            $this->assertVersion($flag,$data);
            if ($flag->enabled===(bool)$data['enabled']) return false;
            $this->supersede($flag,$actor,$request);
            $this->apply($flag,(bool)$data['enabled'],$data['reason'],'immediate',$actor,$request);
            return true;
        },3);
    }

    public function schedule(FeatureFlag $feature, array $data, User $actor, Request $request): FeatureFlagSchedule
    {
        $when=CarbonImmutable::createFromFormat('!Y-m-d\TH:i',$data['scheduled_at'],self::TIMEZONE)->utc();
        $now=CarbonImmutable::now('UTC');
        if ($when->lt($now->addMinutes(2))||$when->gt($now->addDays(30))) {
            throw ValidationException::withMessages(['scheduled_at'=>'Select a time from 2 minutes to 30 days in the future (Cambodia time).']);
        }
        return DB::transaction(function () use ($feature,$data,$actor,$request,$when): FeatureFlagSchedule {
            $flag=$this->lockFlag($feature->key);
            abort_unless($flag,404);
            $this->assertVersion($flag,$data);
            if ($flag->enabled===(bool)$data['enabled']) throw ValidationException::withMessages(['enabled'=>'Select a state different from the current state.']);
            if (FeatureFlagSchedule::query()->where('feature_key',$flag->key)->where('status','pending')->exists()) {
                throw ValidationException::withMessages(['feature'=>'One pending change per feature is allowed. Cancel the existing change first.']);
            }
            $entry=FeatureFlagSchedule::query()->create([
                'feature_key'=>$flag->key,'requested_by'=>$actor->id,'expected_enabled'=>$flag->enabled,
                'expected_revision'=>$flag->revision,'target_enabled'=>(bool)$data['enabled'],'reason'=>$data['reason'],
                'status'=>'pending','scheduled_at'=>$when,
            ]);
            AuditEvent::record('feature.flag.schedule.created',$actor,$request);
            return $entry;
        },3);
    }

    public function cancel(FeatureFlagSchedule $schedule, string $reason, User $actor, Request $request): void
    {
        DB::transaction(function () use ($schedule,$reason,$actor,$request): void {
            $this->lockFlag($schedule->feature_key);
            $entry=FeatureFlagSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            abort_unless(array_key_exists($entry->feature_key,FeatureFlag::AVAILABLE),404);
            if ($entry->status!=='pending') throw ValidationException::withMessages(['feature'=>'This change has already been resolved.']);
            $entry->update(['status'=>'cancelled','outcome'=>$reason,'resolved_by'=>$actor->id,'processed_at'=>now()]);
            AuditEvent::record('feature.flag.schedule.cancelled',$actor,$request);
        },3);
    }

    public function rollback(FeatureFlagChange $change, array $data, User $actor, Request $request): void
    {
        DB::transaction(function () use ($change,$data,$actor,$request): void {
            $flag=$this->lockFlag($change->feature_key);
            abort_unless($flag,404);
            $this->assertVersion($flag,$data);
            $latest=FeatureFlagChange::query()->where('feature_key',$flag->key)->latest('id')->first();
            if (!$latest||$latest->id!==$change->id||$flag->revision!==$change->revision_after||$flag->enabled!==$change->to_enabled) {
                throw ValidationException::withMessages(['feature'=>'Rollback is only available for the latest matching change. Refresh the history.']);
            }
            $this->supersede($flag,$actor,$request);
            $this->apply($flag,$change->from_enabled,$data['reason'],'rollback',$actor,$request,rollbackId:$change->id);
        },3);
    }

    /** Run due changes once. Row locks serialize with manual edits/cancellation. */
    public function runDue(): array
    {
        $counts=['applied'=>0,'skipped'=>0];
        $request=Request::create('/artisan/features/apply-due','POST');
        $pending=FeatureFlagSchedule::query()->where('status','pending')->where('scheduled_at','<=',now())->orderBy('scheduled_at')->orderBy('id')->limit(50)->get(['id','feature_key']);
        foreach ($pending as $candidate) {
            $result=DB::transaction(function () use ($candidate,$request): ?string {
                $flag=$this->lockFlag($candidate->feature_key);
                $entry=FeatureFlagSchedule::query()->lockForUpdate()->find($candidate->id);
                if (!$entry||$entry->status!=='pending'||$entry->scheduled_at->gt(now())) return null;
                $owner=$entry->requested_by?User::query()->lockForUpdate()->find($entry->requested_by):null;
                $problem=match(true) {
                    $entry->scheduled_at->lt(now()->subMinutes(self::GRACE_MINUTES))=>'Execution window expired; create a new schedule.',
                    !$flag=>'Feature is no longer available.',
                    !$owner||$owner->role!=='super_admin'||$owner->account_status!=='active'=>'Requesting administrator is no longer authorized.',
                    $flag->revision!==$entry->expected_revision||$flag->enabled!==$entry->expected_enabled=>'Feature state or revision changed; automatic execution refused.',
                    $flag->enabled===$entry->target_enabled=>'Target state is already active.',
                    default=>null,
                };
                if ($problem!==null) {
                    $entry->update(['status'=>'skipped','outcome'=>$problem,'processed_at'=>now()]);
                    AuditEvent::record('feature.flag.schedule.skipped',null,$request);
                    return 'skipped';
                }
                $this->apply($flag,$entry->target_enabled,$entry->reason,'scheduled',$owner,$request,scheduleId:$entry->id);
                $entry->update(['status'=>'applied','outcome'=>'Applied within the scheduled execution window.','processed_at'=>now()]);
                return 'applied';
            },3);
            if ($result!==null) $counts[$result]++;
        }
        Cache::put(self::HEARTBEAT,now()->toIso8601String(),now()->addDay());
        return $counts;
    }

    private function lockFlag(string $key): ?FeatureFlag
    {
        if (!array_key_exists($key,FeatureFlag::AVAILABLE)) return null;
        return FeatureFlag::query()->where('key',$key)->lockForUpdate()->first();
    }

    private function assertVersion(FeatureFlag $flag, array $data): void
    {
        if ($flag->revision!==(int)$data['expected_revision']||$flag->enabled!==(bool)$data['expected_enabled']) {
            throw ValidationException::withMessages(['feature'=>'This screen is out of date. Refresh before applying a change.']);
        }
    }

    private function supersede(FeatureFlag $flag, User $actor, Request $request): void
    {
        $rows=FeatureFlagSchedule::query()->where('feature_key',$flag->key)->where('status','pending')->lockForUpdate()->get();
        foreach ($rows as $row) {
            $row->update(['status'=>'cancelled','outcome'=>'Superseded by a manual change or rollback.','resolved_by'=>$actor->id,'processed_at'=>now()]);
            AuditEvent::record('feature.flag.schedule.cancelled',$actor,$request);
        }
    }

    private function apply(FeatureFlag $flag,bool $target,string $reason,string $source,User $actor,Request $request,?int $rollbackId=null,?int $scheduleId=null): void
    {
        $prior=$flag->enabled;
        $revision=$flag->revision;
        $flag->forceFill(['enabled'=>$target,'revision'=>$revision+1])->save();
        FeatureFlagChange::query()->create([
            'feature_key'=>$flag->key,'actor_id'=>$actor->id,'from_enabled'=>$prior,'to_enabled'=>$target,
            'revision_before'=>$revision,'revision_after'=>$revision+1,'reason'=>$reason,'source'=>$source,
            'rollback_of_id'=>$rollbackId,'schedule_id'=>$scheduleId,'created_at'=>now(),
        ]);
        AuditEvent::record('feature.flag.changed',$actor,$request);
    }
}
