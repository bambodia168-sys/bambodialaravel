<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\FeatureFlag;
use App\Models\FeatureFlagChange;
use App\Models\FeatureFlagSchedule;
use App\Models\SecurityAlertRule;
use App\Support\Security\FeatureCatalog;
use App\Support\Security\FeatureChangeControl;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

final class FeatureManagerController extends Controller
{
    public function index(Request $request, FeatureChangeControl $control): Response
    {
        $tab=$request->query('tab','overview');
        abort_unless(in_array($tab,['overview','schedules','history','audit'],true),404);
        $filter=$request->query('feature','all');
        abort_unless(is_string($filter)&&($filter==='all'||array_key_exists($filter,FeatureFlag::AVAILABLE)),404);
        $control->initialize();
        $keys=array_keys(FeatureFlag::AVAILABLE);
        $features=FeatureFlag::query()->whereIn('key',$keys)->orderBy('key')->get();
        $pending=FeatureFlagSchedule::query()->whereIn('feature_key',$keys)->where('status','pending')->orderBy('scheduled_at')->get()->keyBy('feature_key');
        $latest=[];
        foreach ($features as $feature) {
            $latest[$feature->key]=FeatureFlagChange::query()->where('feature_key',$feature->key)->latest('id')->first();
        }
        $heartbeat=Cache::get(FeatureChangeControl::HEARTBEAT);
        $lastRun=is_string($heartbeat)?CarbonImmutable::parse($heartbeat):null;
        $fresh=$lastRun&&$lastRun->lte(now())&&$lastRun->gte(now()->subMinutes(5));
        $changes=$tab==='history'?FeatureFlagChange::query()->whereIn('feature_key',$keys)->when($filter!=='all',fn($q)=>$q->where('feature_key',$filter))
            ->with('actor:id,name')->latest('id')->paginate(20)->withQueryString():null;
        $schedules=$tab==='schedules'?FeatureFlagSchedule::query()->whereIn('feature_key',$keys)->when($filter!=='all',fn($q)=>$q->where('feature_key',$filter))
            ->with(['requester:id,name','resolver:id,name'])->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest('id')->paginate(20)->withQueryString():null;
        return response()->view('dashboard.features',[
            'tab'=>$tab,'filter'=>$filter,'features'=>$features,'available'=>FeatureCatalog::entries(),
            'pending'=>$pending,'latest'=>$latest,'changes'=>$changes,'schedules'=>$schedules,'coverage'=>FeatureCatalog::audit(),
            'lastRun'=>$lastRun,'runnerFresh'=>$fresh,'timezone'=>FeatureChangeControl::TIMEZONE,
            'alertRules'=>SecurityAlertRule::query()->whereIn('event',['feature.flag.changed','feature.flag.schedule.skipped'])->get()->keyBy('event'),
        ])->header('Cache-Control','private, no-store');
    }

    public function update(Request $request, FeatureFlag $feature, FeatureChangeControl $control): RedirectResponse
    {
        abort_unless(array_key_exists($feature->key,FeatureFlag::AVAILABLE),404);
        $data=$request->validate($this->changeRules()+['enabled'=>['required','boolean']]);
        $changed=$control->immediate($feature,$data,$request->user(),$request);
        return $this->page('overview')->with('status',$changed?FeatureFlag::AVAILABLE[$feature->key]['label'].' updated. Pending changes for this feature were superseded.':'No state change was needed.');
    }

    public function schedule(Request $request, FeatureFlag $feature, FeatureChangeControl $control): RedirectResponse
    {
        abort_unless(array_key_exists($feature->key,FeatureFlag::AVAILABLE),404);
        $data=$request->validate($this->changeRules()+['enabled'=>['required','boolean'],'scheduled_at'=>['required','date_format:Y-m-d\TH:i']]);
        $control->schedule($feature,$data,$request->user(),$request);
        return $this->page('schedules')->with('status','Change scheduled. The current feature state is unchanged.');
    }

    public function cancel(Request $request, FeatureFlagSchedule $schedule, FeatureChangeControl $control): RedirectResponse
    {
        $data=$request->validate(['reason'=>['required','string','min:8','max:240'],'confirm'=>['required','accepted']]);
        $control->cancel($schedule,$data['reason'],$request->user(),$request);
        return $this->page('schedules')->with('status','Scheduled change cancelled; live feature state is unchanged.');
    }

    public function rollback(Request $request, FeatureFlagChange $change, FeatureChangeControl $control): RedirectResponse
    {
        $data=$request->validate($this->changeRules());
        $control->rollback($change,$data,$request->user(),$request);
        return $this->page('history')->with('status','Previous feature state restored and recorded. Pending changes were superseded.');
    }

    private function changeRules(): array
    {
        return [
            'expected_revision'=>['required','integer','min:0'],
            'expected_enabled'=>['required','boolean'],
            'reason'=>['required','string','min:8','max:240'],
            'confirm'=>['required','accepted'],
        ];
    }

    private function page(string $tab): RedirectResponse
    {
        return redirect()->route('dashboard.features',['tab'=>$tab]);
    }
}
