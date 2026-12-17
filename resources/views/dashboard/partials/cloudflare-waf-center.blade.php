@php
    $connection=$waf['connection'];
    $snapshot=$waf['snapshot'];
    $fresh=$waf['fresh'];
    $zone=$snapshot['zone']??[];
    $phases=$snapshot['phases']??[];
    $settings=$snapshot['settings']??[];
    $events=$snapshot['events']??[];
    $stateLabels=\App\Support\Security\CloudflareWafMonitor::STATES;
    $state=$connection?->last_status;
    $phaseLabels=\App\Support\Security\CloudflareWafInspector::PHASES;
    $settingLabels=\App\Support\Security\CloudflareWafInspector::SETTINGS;
    $isFree=str_contains(strtolower((string)($zone['plan']??'')),'free')||($zone['plan_id']??null)==='free';
    $stateText=fn($value)=>$stateLabels[$value??'pending']??'Unverified';
    $sections=['overview'=>'Overview','inventory'=>'Rule inventory','analytics'=>'Security analytics','audit'=>'Configuration audit','alerts'=>'Alerts & history','connection'=>'Connection'];
@endphp
<section class="panel" style="margin-top:20px">
  <div class="panel-head">
    <div><h2>Cloudflare WAF Center</h2><p>Edge security inventory, sampled threat observations, configuration audits and alert history. Read-only integration; Cloudflare remains the enforcement authority.</p></div>
    <a class="btn subtle" href="https://dash.cloudflare.com/" rel="noopener noreferrer" target="_blank">Cloudflare dashboard</a>
  </div>
  <nav aria-label="Cloudflare WAF sections" style="display:flex;flex-wrap:wrap;gap:8px;padding:0 22px 18px">
    @foreach($sections as $section=>$label)
      <a class="btn {{ $wafSection===$section?'primary':'subtle' }}" href="{{ route('dashboard.turnstile.index',['tab'=>'waf','waf_section'=>$section]) }}" @if($wafSection===$section) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
  </nav>
</section>
<div class="metrics" style="margin-top:20px">
  <div class="metric"><span><x-icon name="shield-check"/> Provider visibility</span><strong style="font-size:19px">{{ !$connection?'Not connected':($fresh?($state==='available'?'Read verified':'Partial visibility'):($state==='pending'?'Awaiting sync':'Stale / unavailable')) }}</strong><small>{{ $connection?$stateText($state):'Turnstile keys are separate' }}</small></div>
  <div class="metric"><span>Zone & plan</span><strong style="font-size:19px">{{ $zone['name']??$waf['host']??'Not configured' }}</strong><small>{{ isset($zone['plan'])?($fresh?'Verified: ':'Last reported: ').$zone['plan']:'Plan not verified' }}</small></div>
  <div class="metric"><span>Custom / rate rules</span><strong>{{ ($phases['http_request_firewall_custom']['state']??null)==='available'?count($phases['http_request_firewall_custom']['rules']):'—' }} / {{ ($phases['http_ratelimit']['state']??null)==='available'?count($phases['http_ratelimit']['rules']):'—' }}</strong><small>{{ $fresh?'Returned inventory':'Not a current inventory' }}{{ $isFree?' · Free plan limits 5 / 1':'' }}</small></div>
  <div class="metric"><span>Last provider snapshot</span><strong style="font-size:17px">{{ $connection?->checked_at?$connection->checked_at->utc()->format('d M Y H:i').' UTC':'Not synchronized' }}</strong><small>{{ $connection?->checked_at?($fresh?'Fresh · refresh every 15 minutes':'Stale · retained for review'):'No complete zone snapshot' }}</small></div>
</div>
@if($connection && !$fresh)
  <section class="panel" style="margin-top:20px;padding:18px 22px">
    <strong>Provider visibility is not current.</strong>
    <p class="hint">Last attempt: {{ $connection->attempted_at?->utc()->format('d M Y H:i')??'None' }} UTC. Retained values are historical; they do not confirm current edge protection.</p>
  </section>
@endif
@if($connection)
  <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:14px">
    <form method="POST" action="{{ route('dashboard.turnstile.waf.refresh') }}">@csrf<button class="btn primary" type="submit">Synchronize now</button></form>
    <a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'waf','waf_section'=>'connection']) }}">Connection settings</a>
  </div>
@endif
@if($wafSection==='overview')
  @if(!$connection)
    <section class="panel" style="margin-top:20px">
      <div class="panel-head"><div><h2>Connect to Cloudflare</h2><p>Verify the zone and create a scoped read-only connection to pull actual firewall settings and sampled security observations.</p></div><a class="btn primary" href="{{ route('dashboard.turnstile.index',['tab'=>'waf','waf_section'=>'connection']) }}">Set up connection</a></div>
    </section>
    @if($waf['host']==='bambodia.com')
      <section class="panel" style="margin-top:20px">
        <div class="panel-head"><div><h2>Last manual deployment audit</h2><p>17 Dec 2026 · Cloudflare dashboard and aaPanel smoke tests. Historical reference only — not a live API reading.</p></div></div>
        <div class="table-scroll"><table class="data-table"><thead><tr><th>Verified control at deployment</th><th>Recorded result</th></tr></thead><tbody>
          <tr><td>Subscription</td><td>Free</td></tr>
          <tr><td>Private application file protection</td><td>Enabled; HTTP 403 canary test and matching firewall event</td></tr>
          <tr><td>Authentication rate limiting</td><td>30 requests / 10 seconds; 10-second block; apex isolation rule enabled</td></tr>
          <tr><td>Continuous script monitoring</td><td>Enabled (monitor only)</td></tr>
          <tr><td>Existing Cloudflare protections</td><td>Default managed protection, DDoS, Bot Fight Mode, Browser Integrity</td></tr>
          <tr><td>Public smoke tests</td><td>Homepage, search, login, register, reset, sitemap, robots and OAuth discovery passed</td></tr>
        </tbody></table></div>
      </section>
    @endif
  @endif
  <div class="metrics" style="margin-top:20px">
    @foreach(['inventory'=>['Rule inventory','Custom WAF, rate limiting and managed phase inventory.'],'analytics'=>['Security analytics','Recent sampled edge events, actions and sources.'],'audit'=>['Configuration audit','Review expected safeguards and settings.'],'alerts'=>['Alerts & history','Security Center integration and audit trail.']] as $section=>[$label,$description])
      <div class="metric"><span>{{ $label }}</span><p>{{ $description }}</p><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'waf','waf_section'=>$section]) }}">Open {{ strtolower($label) }}</a></div>
    @endforeach
  </div>
  <section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Edge configuration</h2><p>Latest returned read-only settings. Unavailable responses are never treated as disabled or secure.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Control</th><th>Reported value</th><th>Visibility</th></tr></thead><tbody>
      @foreach($settingLabels as $key=>$label)
        <tr><td>{{ $label }}</td><td>{{ $settings[$key]['value']??'—' }}</td><td>{{ $fresh?$stateText($settings[$key]['state']??null):'Unverified / historical' }}</td></tr>
      @endforeach
    </tbody></table></div>
    <p class="hint" style="padding:18px 22px">Review Bot Fight Mode, DDoS controls and per-rule managed coverage directly in Cloudflare. This center does not claim to inspect origin firewalls, DNS, or all plan-specific security features.</p>
  </section>
@endif
@if($wafSection==='inventory')
  @foreach($phaseLabels as $phase=>$label)
    @php($data=$phases[$phase]??[])
    <section class="panel" style="margin-top:20px">
      <div class="panel-head"><div><h2>{{ $label }} <small>{{ ($data['state']??null)==='available'?count($data['rules']):'—' }}</small></h2><p>{{ $fresh?$stateText($data['state']??null):'Unverified / historical' }}. {{ $phase==='http_request_firewall_managed'?'A missing entrypoint does not establish that provider-managed defaults are disabled.':'Provider-returned rules in evaluation order.' }}</p></div></div>
      <div class="table-scroll"><table class="data-table"><thead><tr><th>Rule name</th><th>Action</th><th>Enabled</th>@if($phase==='http_ratelimit')<th>Threshold / interval</th><th>Mitigation</th>@endif</tr></thead><tbody>
      @forelse($data['rules']??[] as $rule)
        <tr><td>{{ $rule['name'] }}</td><td>{{ $rule['action'] }}</td><td>{{ $rule['enabled']?'Yes':'No' }}</td>@if($phase==='http_ratelimit')<td>{{ $rule['threshold']??'—' }} / {{ $rule['period']??'—' }} s</td><td>{{ $rule['mitigation']??'—' }} s</td>@endif</tr>
      @empty
        <tr><td colspan="{{ $phase==='http_ratelimit'?5:3 }}">{{ ($data['state']??null)==='available'?'No rules returned in this phase.':'Inventory not verified.' }}</td></tr>
      @endforelse
      </tbody></table></div>
    </section>
  @endforeach
  <section class="panel" style="padding:18px 22px;margin-top:20px"><h2>Plan & change controls</h2><p>{{ $isFree?'Free plan: up to five custom rules and one rate limiting rule. Advanced rate fields and full managed rule customization require different entitlements.':'Review your current plan entitlements in Cloudflare.' }}</p><p class="hint">Expressions and action parameters are analyzed as digests for change detection, not displayed. Edit rules in Cloudflare, then synchronize; changes here never alter enforcement.</p></section>
@endif
@if($wafSection==='analytics')
  <section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Security event sample</h2><p>Latest 60-minute zone-wide Cloudflare sample, up to 100 returned records. Sampling and provider plan limits prevent interpreting these as total requests or attacks.</p></div></div>
    @if(($events['state']??null)==='available')
      <div class="metrics" style="padding:0 22px 18px">
        <div class="metric"><span>Returned events</span><strong>{{ $events['sampled'] }}</strong><small>{{ $events['capped']?'Sample cap reached':'Provider sample' }}</small></div>
        <div class="metric"><span>Block events in sample</span><strong>{{ $events['actions']['block']??0 }}</strong><small>Not an unsampled traffic count</small></div>
        <div class="metric"><span>Observed service sources</span><strong>{{ count($events['sources']) }}</strong><small>{{ $fresh?'Fresh snapshot':'Historical snapshot' }}</small></div>
      </div>
      <p class="hint" style="padding:0 22px 14px">{{ $events['from'] }} — {{ $events['until'] }} UTC</p>
      @foreach(['actions'=>'Observed actions','sources'=>'Observed service sources','timeline'=>'10-minute UTC event buckets'] as $key=>$label)
        <div style="padding:12px 22px"><h3>{{ $label }}</h3>
          @forelse($events[$key] as $name=>$count)
            <div style="display:grid;grid-template-columns:minmax(120px,1fr) minmax(80px,2fr) 40px;align-items:center;gap:12px;margin-top:10px">
              <span style="overflow-wrap:anywhere">{{ $name }}</span>
              <progress aria-label="{{ $name }} sample count" max="{{ max(1,$events['sampled']) }}" value="{{ $count }}" style="width:100%;accent-color:var(--accent,#b54708)"></progress>
              <strong style="text-align:right">{{ $count }}</strong>
            </div>
          @empty
            <p class="hint">No observations returned in this sample.</p>
          @endforelse
        </div>
      @endforeach
    @else
      <p class="hint" style="padding:18px 22px">{{ $stateText($events['state']??null) }}. A missing sample is not zero attacks. Verify Analytics Read permission and plan access.</p>
    @endif
  </section>
@endif
@if($wafSection==='audit')
  <section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Configuration audit</h2><p>Checks the returned zone, expected named rules and selected transport and browser controls. Rule names do not prove exact expression scope or complete protection.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Safeguard</th><th>Result</th><th>Finding</th></tr></thead><tbody>
      @foreach($waf['audit'] as $row)
        <tr><td>{{ $row['title'] }}</td><td><strong style="color:{{ $row['state']==='Pass'?'#13866b':($row['state']==='Review'?'#b45309':'inherit') }}">{{ $row['state'] }}</strong></td><td>{{ $row['message'] }}</td></tr>
      @endforeach
    </tbody></table></div>
    <p class="hint" style="padding:18px 22px">Before any edge change, verify public indexing, authentication, API/MCP, OAuth and payment callbacks. No automatic remediation or firewall writes are performed.</p>
  </section>
@endif
@if($wafSection==='alerts')
  <section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Security Center alert rules</h2><p>Provider failure, rule drift, loss of inventory visibility, high observed block sample (50 or more returned block rows) and disconnection. The existing Security Center evaluates durable audit signals and notifies super administrators.</p></div><a class="btn subtle" href="{{ url('/security-dashboard?section=alerts') }}">Security Center</a></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Monitor</th><th>Rule status</th><th>Threshold / window</th><th>Last alert</th></tr></thead><tbody>
      @foreach(\App\Support\Security\CloudflareWafMonitor::ALERTS as $event=>$label)
        @php($rule=$waf['alertRules']->firstWhere('event',$event))
        <tr><td>{{ $label }}</td><td>{{ !$rule?'Not configured':($rule->is_enabled?'Enabled':'Disabled') }}</td><td>{{ $rule?$rule->threshold.' / '.$rule->window_minutes.' min':'—' }}</td><td>{{ $rule?->last_triggered_at?->utc()->format('d M Y H:i')??'—' }}</td></tr>
      @endforeach
    </tbody></table></div>
    <p class="hint" style="padding:18px 22px">A sample threshold is an advisory signal, not evidence of a successful intrusion. Manage thresholds and cooldowns in Security Center.</p>
  </section>
  <section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>Monitoring change history</h2><p>Most recent 30 durable WAF audit events. No Cloudflare visitor IP addresses or raw request details are stored.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>UTC time</th><th>Event</th><th>Actor</th></tr></thead><tbody>
      @forelse($waf['history'] as $entry)
        <tr><td>{{ $entry->created_at->utc()->format('d M Y H:i') }}</td><td>{{ \App\Support\Security\CloudflareWafMonitor::ALERTS[$entry->event]??match($entry->event){'security.waf.connected'=>'Monitoring connection verified','security.waf.synced'=>'Manual synchronization',default=>$entry->event} }}</td><td>{{ $entry->actor?->name??'System' }}</td></tr>
      @empty
        <tr><td colspan="3">No WAF monitoring activity recorded yet.</td></tr>
      @endforelse
    </tbody></table></div>
  </section>
@endif
@if($wafSection==='connection')
  <section class="panel" style="margin-top:20px">
    <div class="panel-head"><div><h2>{{ $connection?'Replace verified monitoring connection':'Connect read-only API token' }}</h2><p>Super administrators only. The API token is encrypted at rest and never echoed. Use a token scoped exclusively to {{ $waf['host']??'this site' }}, not a global API key.</p></div><a class="btn subtle" href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener noreferrer">Cloudflare API tokens</a></div>
    <div style="padding:0 22px 18px"><h3>Required permissions</h3><ul>
      <li>Zone — Zone — Read (verify the exact hostname).</li>
      <li>Zone — WAF — Read (custom, rate and managed rule inventory).</li>
      <li>Zone — Zone Settings — Read (read-only security settings and script monitoring).</li>
      <li>Zone — Analytics — Read (sampled security events).</li>
    </ul><p class="hint">If a provider permission is unavailable on your plan, affected panels show unknown. This application only sends fixed read requests and a fixed analytics query, even if a broader token is supplied. Do not grant Write or Edit permissions.</p></div>
    <form method="POST" action="{{ route('dashboard.turnstile.waf.connect') }}" style="display:grid;gap:14px;padding:0 22px 22px">
      @csrf
      <label for="waf-zone">Zone ID</label><input id="waf-zone" name="zone_id" required pattern="[0-9a-fA-F]{32}" maxlength="32" value="{{ $connection?->zone_id??'' }}" placeholder="32-character zone ID" autocomplete="off">
      <label for="waf-token">Scoped API token</label><input id="waf-token" name="password" type="password" required minlength="20" maxlength="256" placeholder="Paste read-only API token" autocomplete="new-password">
      <p class="hint">A replacement is stored only after the hostname is verified. Synchronization runs every 15 minutes after connection and can be requested manually.</p>
      <div><button type="submit" class="btn primary">Verify and connect</button></div>
    </form>
  </section>
  @if($connection)
    <section class="panel" style="margin-top:20px">
      <div class="panel-head"><div><h2>Disconnect monitoring</h2><p>Remove the encrypted local token and snapshot, without changing any Cloudflare WAF, DNS, or Turnstile setting. Revoke the old API token in Cloudflare if no longer needed.</p></div></div>
      <form method="POST" action="{{ route('dashboard.turnstile.waf.disconnect') }}" style="padding:18px 22px;display:grid;gap:14px">@csrf @method('DELETE')
        <label><input type="checkbox" name="confirmation" value="1" required> I understand this stops live monitoring but does not disable edge protection.</label>
        <div><button type="submit" class="btn subtle">Disconnect monitoring</button></div>
      </form>
    </section>
  @endif
@endif
