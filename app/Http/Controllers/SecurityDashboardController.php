<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertRule;
use App\Support\Security\SecurityCenterInsights;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SecurityDashboardController extends Controller
{
    private function choice(Request $request, string $key, array $choices, string $default=''): string
    {
        $value=$request->query($key,$default) ?? $default;
        abort_unless(is_string($value) && in_array($value,$choices,true),404);
        return $value;
    }

    private function identifier(Request $request, string $key): ?int
    {
        $value=$request->query($key);
        if ($value===null || $value==='') return null;
        abort_unless(is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/D',$value),404);
        $id=filter_var($value,FILTER_VALIDATE_INT);
        abort_unless($id!==false && $id>0,404);
        return $id;
    }

    public function index(Request $request): Response
    {
        // Route middleware already denies other roles; keep the sensitive
        // read-only reports protected even if routing is refactored.
        abort_unless($request->user()?->role==='super_admin' && $request->user()?->account_status==='active',403);
        $sections=['overview'=>'Overview','alerts'=>'Alert center','audit'=>'Audit explorer','access'=>'Access posture'];
        $section=$this->choice($request,'section',array_keys($sections),'overview');
        $type=$this->choice($request,'event',['',...AuditEvent::EVENTS]);
        $category=$this->choice($request,'category',['',...array_keys(SecurityCenterInsights::CATEGORIES)]);
        $period=$this->choice($request,'period',array_map('strval',array_keys(SecurityCenterInsights::PERIODS)),'all');
        $actor=$this->choice($request,'actor',['all','authenticated','anonymous'],'all');
        $publicId=$request->query('public_id','') ?? '';
        abort_unless(is_string($publicId) && ($publicId==='' || preg_match('/^[0-9]{8}$/D',$publicId)),404);
        $alertState=$this->choice($request,'alert_state',['all','open','acknowledged'],'all');
        $alertPeriod=$this->choice($request,'alert_period',array_map('strval',array_keys(SecurityCenterInsights::PERIODS)),'all');
        $alertEvent=$this->choice($request,'alert_event',['',...array_keys(SecurityAlertRule::MONITORED_EVENTS)]);
        $alertId=$this->identifier($request,'alert');
        $evidenceId=$this->identifier($request,'evidence_alert');
        $evidence=$evidenceId ? SecurityAlert::query()->findOrFail($evidenceId) : null;
        $now=now();
        $since=$now->copy()->subDay();

        $events = AuditEvent::query()->with('actor:id,name,public_id')
            ->where('created_at','<=',$now);
        if ($evidence) {
            // The saved event and window define the investigation, not
            // caller-supplied dates or an arbitrary replacement event.
            $events->where('event',$evidence->event)
                ->whereBetween('created_at',[$evidence->observed_from,$evidence->observed_until]);
        } else {
            $start=SecurityCenterInsights::fromPeriod($period,$now);
            $events->when($type!=='',fn ($q)=>$q->where('event',$type))
                ->when($category!=='',fn ($q)=>$q->where('event','like',$category.'.%'))
                ->when($start,fn ($q)=>$q->where('created_at','>=',$start))
                ->when($actor==='authenticated',fn ($q)=>$q->whereNotNull('actor_id'))
                ->when($actor==='anonymous',fn ($q)=>$q->whereNull('actor_id'))
                ->when($publicId!=='',fn ($q)=>$q->whereHas('actor',fn ($user)=>$user->where('public_id',$publicId)));
        }
        $events=$events->latest('id')->paginate(10,['*'],'audit_page')->withQueryString();

        $rules=SecurityAlertRule::query()->orderBy('id')->paginate(10,['*'],'rule_page')->withQueryString();
        $rules->getCollection()->each(function (SecurityAlertRule $rule) use ($now): void {
            // Match the scanner: never count future-dated records.
            $rule->observed_count=AuditEvent::query()->where('event',$rule->event)
                ->whereBetween('created_at',[$now->copy()->subMinutes($rule->window_minutes),$now])->count();
            $rule->health_label=SecurityCenterInsights::ruleHealth($rule,$now);
        });
        $enabled=SecurityAlertRule::query()->where('is_enabled',true);
        $ruleHealth=[
            'enabled'=>(clone $enabled)->count(),
            'overdue'=>(clone $enabled)->where(function ($q) use ($now) {
                $q->whereNull('last_checked_at')->orWhere('last_checked_at','<',$now->copy()->subMinutes(5))->orWhere('last_checked_at','>',$now);
            })->count(),
        ];

        $alerts=SecurityAlert::query()->with('acknowledger:id,name');
        if ($alertId) $alerts->whereKey($alertId);
        else {
            $alertStart=SecurityCenterInsights::fromPeriod($alertPeriod,$now);
            $alerts->when($alertState==='open',fn ($q)=>$q->whereNull('acknowledged_at'))
                ->when($alertState==='acknowledged',fn ($q)=>$q->whereNotNull('acknowledged_at'))
                ->when($alertEvent!=='',fn ($q)=>$q->where('event',$alertEvent))
                ->when($alertStart,fn ($q)=>$q->whereBetween('created_at',[$alertStart,$now]));
        }
        $alerts=$alerts->latest('id')->paginate(10,['*'],'alert_page')->withQueryString();

        return response()->view('security.index', [
            'section'=>$section,'sections'=>$sections,'periods'=>SecurityCenterInsights::PERIODS,'categories'=>SecurityCenterInsights::CATEGORIES,
            'category'=>$category,'period'=>$period,'actorFilter'=>$actor,'publicId'=>$publicId,'evidence'=>$evidence,
            'alertState'=>$alertState,'alertPeriod'=>$alertPeriod,'alertEvent'=>$alertEvent,'alertId'=>$alertId,'ruleHealth'=>$ruleHealth,
            'signals'=>$section==='overview' ? SecurityCenterInsights::signals($now) : null,
            'access'=>$section==='access' ? SecurityCenterInsights::access($now) : null,
            'events'=>$events,'alertRules'=>$rules,'alerts'=>$alerts,
            'monitorEvents'=>SecurityAlertRule::MONITORED_EVENTS,
            'monitorWindows'=>SecurityAlertRule::WINDOWS,
            'monitorCooldowns'=>SecurityAlertRule::COOLDOWNS,
            'openAlerts'=>SecurityAlert::query()->whereNull('acknowledged_at')->count(),
            'alertsToday'=>SecurityAlert::query()->whereBetween('created_at',[$since,$now])->count(),
            'lastSecurityScan'=>SecurityAlertRule::query()->max('last_checked_at'),
            'eventFilter'=>$type,'availableEvents'=>AuditEvent::EVENTS,
            'eventsToday'=>AuditEvent::query()->whereBetween('created_at',[$since,$now])->count(),
            'failedLoginsToday'=>AuditEvent::query()->where('event','auth.login.failed')->whereBetween('created_at',[$since,$now])->count(),
            'activeTokens'=>ApiToken::query()->whereNull('revoked_at')->where('expires_at','>',$now)->count(),
        ])->header('Cache-Control','private, no-store');
    }
}
