@extends('layouts.dashboard')
@section('title','Feature Manager Pro')
@section('content')
@php
    $tabs=['overview'=>'Overview & live controls','schedules'=>'Change windows','history'=>'History & rollback','audit'=>'Coverage & safety'];
    $state=fn($enabled)=>$enabled?'Enabled':'Disabled';
    $time=fn($value)=>$value?$value->timezone($timezone)->format('d M Y H:i'):'—';
    $names=['immediate'=>'Manual change','scheduled'=>'Scheduled change','rollback'=>'Rollback'];
    $matched=collect($coverage)->where('matched',true)->count();
@endphp
<div class="page-intro">
    <h1>Feature Manager Pro</h1>
    <p>Manage existing platform-wide backend switches with controlled changes, planned windows and an auditable history.</p>
</div>
<nav class="panel" aria-label="Feature Manager sections" style="margin-bottom:20px">
    <div style="padding:18px 22px;display:flex;flex-wrap:wrap;gap:9px">
        @foreach($tabs as $key=>$label)
            <a class="btn {{ $tab===$key?'primary':'subtle' }}" href="{{ route('dashboard.features',['tab'=>$key]) }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </div>
</nav>
<div class="metrics">
    <div class="metric"><span><x-icon name="settings"/> Operational features</span><strong>{{ $features->count() }}</strong><small>Registered global backend switches</small></div>
    <div class="metric"><span><x-icon name="shield-check"/> Enabled now</span><strong>{{ $features->where('enabled',true)->count() }} / {{ $features->count() }}</strong><small>{{ $features->where('enabled',false)->count() }} disabled</small></div>
    <div class="metric"><span>Pending changes</span><strong>{{ $pending->count() }}</strong><small>One scheduled window per feature</small></div>
    <div class="metric"><span><x-icon name="activity"/> Schedule runner</span><strong style="font-size:20px">{{ $runnerFresh?'Recently checked':'Not recently observed' }}</strong><small>{{ $lastRun?'Last run: '.$time($lastRun).' ICT':'No recent runner heartbeat' }}</small></div>
</div>
@if($tab==='overview')
<section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Operational features</h2><p>All switches are global. Changes take effect on new requests; existing permissions and unrelated routes remain in place.</p></div></div>
    <div style="padding:0 22px 22px;display:grid;gap:16px">
    @foreach($features as $feature)
        @php($info=$available[$feature->key])
        @php($next=$pending->get($feature->key))
        <article class="panel" style="padding:20px;margin:0;display:grid;gap:12px">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:14px">
                <div style="min-width:0"><div class="hint">{{ $info['category'] }}</div><h2 style="margin:5px 0">{{ $info['label'] }}</h2><p>{{ $info['description'] }}</p></div>
                <span class="role-pill" style="color:{{ $feature->enabled?'#13866b':'#b45309' }}">{{ $state($feature->enabled) }}</span>
            </div>
            <div class="metrics" style="margin-top:0">
                <div class="metric"><span>Runtime scope</span><strong style="font-size:18px">Global</strong><small>{{ $info['risk'] }}</small></div>
                <div class="metric"><span>Revision</span><strong>{{ $feature->revision }}</strong><small>{{ $latest[$feature->key]?'Tracked change: '.$time($latest[$feature->key]->created_at).' ICT':'Existing baseline' }}</small></div>
                <div class="metric"><span>Next planned change</span><strong style="font-size:17px">{{ $next?$state($next->target_enabled):'None' }}</strong><small>{{ $next?$time($next->scheduled_at).' ICT':'No scheduled state change' }}</small></div>
            </div>
            <div style="border-radius:12px;padding:14px;border:1px solid var(--border,#d7dce2)">
                <strong>Impact if disabled</strong><p style="margin:5px 0">{{ $info['off'] }}</p><p class="hint" style="margin:0">{{ $info['scope'] }}</p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn {{ $feature->enabled?'subtle':'primary' }}" type="button" data-modal-open="feature-{{ $feature->id }}" aria-label="{{ $feature->enabled?'Disable':'Enable' }} {{ $info['label'] }}">{{ $feature->enabled?'Turn off':'Turn on' }}</button>
                <button class="btn subtle" type="button" data-modal-open="schedule-{{ $feature->id }}" @disabled($next)>Schedule change</button>
                <a class="btn subtle" href="{{ route('dashboard.features',['tab'=>'history','feature'=>$feature->key]) }}">History</a>
            </div>
            <dialog class="config-dialog" id="feature-{{ $feature->id }}">
                <form action="{{ route('dashboard.features.update',$feature) }}" method="post">
                    @csrf @method('PATCH')
                    <h2>{{ $feature->enabled?'Disable':'Enable' }} {{ $info['label'] }}</h2>
                    <p>{{ $state($feature->enabled) }} → {{ $state(!$feature->enabled) }} · Global · Revision {{ $feature->revision }}</p>
                    <p>{{ $feature->enabled?$info['off']:'Restore the covered feature for new requests. Other access checks still apply.' }}</p>
                    @if($next)<p class="hint">Applying this change will cancel the existing pending change.</p>@endif
                    <input type="hidden" name="enabled" value="{{ $feature->enabled?'0':'1' }}">
                    <input type="hidden" name="expected_revision" value="{{ $feature->revision }}">
                    <input type="hidden" name="expected_enabled" value="{{ $feature->enabled?'1':'0' }}">
                    <label for="reason-{{ $feature->id }}">Reason for change</label>
                    <textarea id="reason-{{ $feature->id }}" name="reason" required minlength="8" maxlength="240" rows="3" placeholder="Operational reason; do not include secrets or personal data"></textarea>
                    <label style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="confirm" value="1" required> I understand this changes live platform behavior.</label>
                    <div class="dialog-actions"><button type="button" class="btn subtle" data-modal-close>Cancel</button><button class="btn primary" type="submit">Apply change</button></div>
                </form>
            </dialog>
            <dialog class="config-dialog" id="schedule-{{ $feature->id }}">
                <form action="{{ route('dashboard.features.schedule',$feature) }}" method="post">
                    @csrf
                    <h2>Schedule {{ $info['label'] }}</h2>
                    <p>{{ $state($feature->enabled) }} → {{ $state(!$feature->enabled) }} · Global</p>
                    <p>{{ $feature->enabled?$info['off']:'Restore access to the covered actions.' }} The feature state stays unchanged until execution.</p>
                    <input type="hidden" name="enabled" value="{{ $feature->enabled?'0':'1' }}">
                    <input type="hidden" name="expected_revision" value="{{ $feature->revision }}">
                    <input type="hidden" name="expected_enabled" value="{{ $feature->enabled?'1':'0' }}">
                    <label for="schedule-at-{{ $feature->id }}">Execution time (Cambodia / ICT)</label>
                    <input id="schedule-at-{{ $feature->id }}" type="datetime-local" name="scheduled_at" required min="{{ now()->timezone($timezone)->addMinutes(3)->format('Y-m-d\TH:i') }}" max="{{ now()->timezone($timezone)->addDays(30)->format('Y-m-d\TH:i') }}">
                    <label for="schedule-reason-{{ $feature->id }}">Reason</label>
                    <textarea id="schedule-reason-{{ $feature->id }}" name="reason" required minlength="8" maxlength="240" rows="3" placeholder="Planned maintenance or release reason"></textarea>
                    <p class="hint">Runs within 15 minutes of the selected time only if your authorization and the recorded state still match.</p>
                    <label style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="confirm" value="1" required> I authorize the future live change.</label>
                    <div class="dialog-actions"><button type="button" class="btn subtle" data-modal-close>Cancel</button><button class="btn primary" type="submit">Schedule</button></div>
                </form>
            </dialog>
        </article>
    @endforeach
    </div>
</section>
@endif
@if(in_array($tab,['schedules','history'],true))
<section class="panel" style="margin-top:20px">
    <form action="{{ route('dashboard.features') }}" method="get" style="display:flex;flex-wrap:wrap;gap:12px;padding:16px 22px;align-items:end">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div><label for="feature-filter">Filter by feature</label><select name="feature" id="feature-filter"><option value="all" @selected($filter==='all')>All features</option>@foreach($available as $key=>$info)<option value="{{ $key }}" @selected($filter===$key)>{{ $info['label'] }}</option>@endforeach</select></div><button class="btn subtle" type="submit">Filter</button>
        <a class="btn subtle" href="{{ route('dashboard.features',['tab'=>'overview']) }}">Live controls</a>
    </form>
</section>
@endif
@if($tab==='schedules')
<section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Scheduled change windows</h2><p>Future changes are not active until applied. The runner checks every minute, refuses stale or unauthorized operations, and skips changes more than 15 minutes late. Times are ICT (UTC+7).</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Feature / target</th><th>Scheduled time</th><th>Requested by / reason</th><th>Status / outcome</th><th>Action</th></tr></thead><tbody>
    @forelse($schedules as $entry)
        <tr>
            <td><strong>{{ $available[$entry->feature_key]['label'] }}</strong><br>{{ $state($entry->expected_enabled) }} → {{ $state($entry->target_enabled) }}</td>
            <td>{{ $time($entry->scheduled_at) }}<br><small>Revision {{ $entry->expected_revision }}</small></td>
            <td>{{ $entry->requester?->name??'Former administrator' }}<br><small style="overflow-wrap:anywhere">{{ $entry->reason }}</small></td>
            <td><span class="role-pill">{{ ucfirst($entry->status) }}</span>@if($entry->outcome)<p style="overflow-wrap:anywhere">{{ $entry->outcome }}</p>@endif @if($entry->processed_at)<small>{{ $time($entry->processed_at) }}{{ $entry->resolver?' · '.$entry->resolver->name:'' }}</small>@endif</td>
            <td>@if($entry->status==='pending')
                <x-row-action-menu :id="'feature-schedule-'.$entry->id" :label="$available[$entry->feature_key]['label']"><button type="button" data-modal-open="cancel-{{ $entry->id }}"><x-icon name="x" size="16"/> Cancel</button></x-row-action-menu>
                <dialog class="config-dialog" id="cancel-{{ $entry->id }}"><form action="{{ route('dashboard.features.cancel',$entry) }}" method="post">@csrf @method('PATCH')
                    <h2>Cancel scheduled change?</h2><p>Live state is unchanged.</p>
                    <label for="cancel-reason-{{ $entry->id }}">Reason</label><textarea id="cancel-reason-{{ $entry->id }}" name="reason" required minlength="8" maxlength="240" rows="3"></textarea>
                    <label style="display:flex;gap:8px"><input type="checkbox" name="confirm" value="1" required> Confirm cancellation.</label>
                    <div class="dialog-actions"><button class="btn subtle" type="button" data-modal-close>Close</button><button class="btn primary" type="submit">Cancel change</button></div>
                </form></dialog>
            @else — @endif</td>
        </tr>
    @empty
        <tr><td colspan="5">No scheduled changes found. Use Schedule change in Overview to plan a global state change.</td></tr>
    @endforelse
    </tbody></table></div><x-pagination :paginator="$schedules"/>
</section>
@endif
@if($tab==='history')
<section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Feature change history</h2><p>Revision, actor, before/after state and reason for changes recorded after this upgrade. Earlier general audit entries do not contain recoverable per-feature states.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Feature / change</th><th>Time (ICT)</th><th>Actor / source</th><th>Reason</th><th>Rollback</th></tr></thead><tbody>
    @forelse($changes as $change)
        @php($flag=$features->firstWhere('key',$change->feature_key))
        @php($canRollback=$flag&&$latest[$change->feature_key]?->id===$change->id&&$flag->revision===$change->revision_after&&$flag->enabled===$change->to_enabled)
        <tr><td><strong>{{ $available[$change->feature_key]['label'] }}</strong><br>{{ $state($change->from_enabled) }} → {{ $state($change->to_enabled) }}<br><small>Revision {{ $change->revision_before }} → {{ $change->revision_after }}</small></td>
            <td>{{ $time($change->created_at) }}</td><td>{{ $change->actor?->name??'Former administrator' }}<br><small>{{ $names[$change->source]??$change->source }}</small>@if($change->rollback_of_id)<br><small>Restored change #{{ $change->rollback_of_id }}</small>@endif</td>
            <td style="overflow-wrap:anywhere">{{ $change->reason }}</td>
            <td>@if($canRollback)
                <x-row-action-menu :id="'feature-history-'.$change->id" :label="$available[$change->feature_key]['label']"><button type="button" data-modal-open="rollback-{{ $change->id }}"><x-icon name="undo-2" size="16"/> Restore previous</button></x-row-action-menu>
                <dialog class="config-dialog" id="rollback-{{ $change->id }}"><form method="post" action="{{ route('dashboard.features.rollback',$change) }}">@csrf
                    <h2>Restore previous state</h2><p>{{ $available[$change->feature_key]['label'] }}: {{ $state($change->to_enabled) }} → {{ $state($change->from_enabled) }}. Global change; pending schedule will be cancelled.</p>
                    <p>{{ !$change->from_enabled?$available[$change->feature_key]['off']:'Restore the covered feature on new requests.' }}</p>
                    <input type="hidden" name="expected_revision" value="{{ $flag->revision }}"><input type="hidden" name="expected_enabled" value="{{ $flag->enabled?'1':'0' }}">
                    <label for="rollback-reason-{{ $change->id }}">Reason</label><textarea id="rollback-reason-{{ $change->id }}" name="reason" required minlength="8" maxlength="240" rows="3"></textarea>
                    <label style="display:flex;gap:8px"><input name="confirm" value="1" type="checkbox" required> Confirm live rollback.</label>
                    <div class="dialog-actions"><button class="btn subtle" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit">Restore</button></div>
                </form></dialog>
            @else <span class="hint">Not latest</span> @endif</td>
        </tr>
    @empty <tr><td colspan="5">No tracked changes yet. The existing live state is preserved as revision zero.</td></tr> @endforelse
    </tbody></table></div><x-pagination :paginator="$changes"/>
</section>
@endif
@if($tab==='audit')
<section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Backend coverage inventory</h2><p>{{ $matched }} / {{ count($coverage) }} reviewed route definitions match the expected method and controller. This inventory is not a live request probe or an exhaustive route scan.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Feature</th><th>Registered route</th><th>Gate scope</th><th>Route match</th></tr></thead><tbody>
    @foreach($coverage as $row)
        <tr><td>{{ $available[$row['key']]['label'] }}</td><td class="mono">{{ $row['method'] }} /{{ $row['path'] }}</td><td>{{ $row['purpose'] }}</td><td><strong style="color:{{ $row['matched']?'#13866b':'#b45309' }}">{{ $row['matched']?'Matched':'Review' }}</strong></td></tr>
    @endforeach
    </tbody></table></div>
</section>
<section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Change safety & security monitoring</h2><p>Changes are recorded transactionally. Existing feature flags do not grant access or bypass authorization.</p></div><a class="btn subtle" href="{{ url('/security-dashboard?section=alerts') }}">Security Center</a></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Control</th><th>State</th></tr></thead><tbody>
        <tr><td>Access control</td><td>Super administrators only</td></tr><tr><td>Concurrency protection</td><td>Version check, row locking, transaction and stale-screen refusal</td></tr>
        <tr><td>Schedule safety</td><td>One pending change per feature; recheck requester authorization and baseline; 15-minute execution grace period</td></tr>
        <tr><td>Feature state changes alert</td><td>{{ $alertRules->get('feature.flag.changed')?->is_enabled?'Enabled':'Not enabled' }}</td></tr>
        <tr><td>Skipped schedule alert</td><td>{{ $alertRules->get('feature.flag.schedule.skipped')?->is_enabled?'Enabled':'Not enabled' }}</td></tr>
        <tr><td>Schedule runner observed</td><td>{{ $runnerFresh?'Recently checked':'Not recently observed' }} · {{ $time($lastRun) }} ICT</td></tr>
        <tr><td>Rollout scope</td><td>Global only; no audience targeting or experimentation is configured</td></tr>
    </tbody></table></div>
</section>
@endif
@endsection
