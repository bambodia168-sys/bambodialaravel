@extends('layouts.dashboard')
@section('title','Bot Protection Center Pro')
@section('content')
<div class="page-intro">
  <h1>Bot Protection Center Pro</h1>
  <p>Monitor automated abuse signals, manage challenge protection and review security operations.</p>
</div>
<nav class="panel" aria-label="Bot Protection Center sections">
  <div style="padding:18px 22px;display:grid;gap:14px">
    @foreach([
        'Monitor'=>['overview'=>'Overview','traffic'=>'Analytics','threats'=>'Threat intelligence','health'=>'Provider health','alerts'=>'Security alerts','reports'=>'Reports'],
        'Manage'=>['configuration'=>'Configuration','policies'=>'Monitoring policies','coverage'=>'Route coverage','limits'=>'Rate-limit inventory','waf'=>'Cloudflare WAF','activity'=>'Activity & diagnostics'],
    ] as $group=>$tabs)
      <div style="display:grid;gap:8px">
        <span class="hint" style="font-weight:700">{{ $group }}</span>
        <div style="display:flex;flex-wrap:wrap;gap:8px">
          @foreach($tabs as $key=>$label)
            <a href="{{ route('dashboard.turnstile.index',['tab'=>$key]) }}" class="btn {{ $tab===$key?'primary':'subtle' }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
          @endforeach
        </div>
      </div>
    @endforeach
  </div>
</nav>
<div class="metrics" style="margin-top:20px">
  <div class="metric"><span><x-icon name="shield-check"/> Protection status</span><strong style="font-size:22px">{{ $config?->is_enabled?'Enabled':'Disabled' }}</strong><small>{{ $config?'Connection configured':'No keys configured' }}</small></div>
  <div class="metric"><span><x-icon name="activity"/> Latest successful connection test</span><strong style="font-size:18px">{{ $config?->tested_at?->utc()->format('d M Y H:i')??'Not tested' }}</strong><small>{{ $freshTest?'Recent test — eligible for activation':'New test required before applying enabled settings' }}</small></div>
  <div class="metric"><span><x-icon name="shield"/> Protected authentication forms</span><strong>{{ $config?->is_enabled?collect(['protect_login','protect_registration','protect_password_reset'])->filter(fn($field)=>$config->{$field})->count():0 }}/3</strong><small>Current saved coverage</small></div>
  <div class="metric"><span><x-icon name="key"/> Expected hostname</span><strong style="font-size:18px">{{ $hostname??'Not configured' }}</strong><small>Server-side exact hostname and action checks</small></div>
</div>
@if($tab==='overview')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Security operations</h2><p>Cloudflare Turnstile · Seven UTC calendar days of new durable monitoring observations. Rejections are signals, not proof of an attack.</p></div><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'traffic']) }}">View analytics</a></div>
  <div class="metrics" style="padding:0 22px 18px">
    <div class="metric"><span>Verified challenges</span><strong>{{ number_format($monitoring['totals']['verified']) }}</strong></div>
    <div class="metric"><span>Rejected challenges</span><strong>{{ number_format($monitoring['totals']['rejected']) }}</strong></div>
    <div class="metric"><span>Provider / credential issues</span><strong>{{ number_format($monitoring['totals']['provider_issues']) }}</strong></div>
    <div class="metric"><span>Observed provider calls</span><strong>{{ number_format($monitoring['totals']['provider_calls']) }}</strong></div>
  </div>
  <p class="hint" style="padding:0 22px 18px">{{ $monitoring['latest']?'Latest recorded UTC hour: '.$monitoring['latest']:'No new durable observations yet. Monitoring begins with this release.' }} Existing enforcement is unchanged and fails closed.</p>
</section>
<div class="metrics" style="margin-top:20px">
  @foreach(['threats'=>['Threat intelligence','Inspect observed threshold signals'],'policies'=>['Monitoring policies','Configure alert thresholds without blocking users'],'health'=>['Provider health','Review actual provider outcomes'],'reports'=>['Security reports','Download aggregate CSV evidence']] as $key=>[$label,$description])
    <div class="metric"><span>{{ $label }}</span><p>{{ $description }}</p><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>$key]) }}">Open {{ strtolower($label) }}</a></div>
  @endforeach
</div>
@endif
@if($tab==='configuration')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Cloudflare keys</h2><p>Add a Turnstile widget from your Cloudflare dashboard using this website hostname. Never paste keys into public HTML.</p></div></div>
  <form class="settings-form" method="post" action="{{ route('dashboard.turnstile.configure') }}" autocomplete="off">
    @csrf
    <label for="turnstile-sitekey">Public site key</label>
    <input id="turnstile-sitekey" name="site_key" required maxlength="128" value="{{ $config?->site_key??'' }}" placeholder="Cloudflare Turnstile site key">
    <label for="turnstile-secret">Secret key</label>
    <input id="turnstile-secret" name="secret_key" type="password" maxlength="256"
      placeholder="{{ $config ? 'Leave empty to retain the encrypted secret' : 'Enter the private Turnstile secret' }}"
      autocomplete="new-password">
    <p class="hint">Saving changed keys disables protection until a new successful test and explicit activation. Unchanged keys preserve the active connection.</p>
    @if($config?->is_enabled)
      <label><input type="checkbox" name="confirm_active_change" value="1"> I understand that changing active keys temporarily disables Turnstile.</label>
    @endif
    <button type="submit" class="btn primary">Save keys</button>
  </form>
</section>
@if($config)
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Test connection</h2><p>Complete a real challenge on this host. The submitted token is validated by your server using Cloudflare Siteverify, including hostname and expected action.</p></div></div>
  <form class="settings-form" method="post" action="{{ route('dashboard.turnstile.verify') }}">
    @csrf
    <div class="cf-turnstile" data-sitekey="{{ $config->site_key }}" data-action="admin_test" data-theme="auto" data-size="flexible"></div>
    @error('turnstile')<p role="alert">{{ $message }}</p>@enderror
    <button type="submit" class="btn primary">Verify connection</button>
  </form>
</section>
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Protected forms</h2><p>Select the real authentication actions that will require Cloudflare validation. Existing Laravel throttling and session security remain active.</p></div></div>
  <form class="settings-form" method="post" action="{{ route('dashboard.turnstile.status') }}">
    @csrf @method('PATCH')
    <label for="turnstile-enable">Protection status</label>
    <select id="turnstile-enable" name="is_enabled">
      <option value="0" @selected(!$config->is_enabled)>Disabled</option>
      <option value="1" @selected($config->is_enabled)>Enabled (requires recently verified keys)</option>
    </select>
    @foreach(['protect_login'=>'Login','protect_registration'=>'Registration','protect_password_reset'=>'Password reset request'] as $field=>$label)
      <label for="turnstile-{{ $field }}">{{ $label }}</label>
      <select id="turnstile-{{ $field }}" name="{{ $field }}">
        <option value="1" @selected($config->{$field})>Protected</option>
        <option value="0" @selected(!$config->{$field})>Not protected</option>
      </select>
    @endforeach
    <button type="submit" class="btn primary">Save protection</button>
  </form>
</section>
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Disconnect</h2><p>Removing the configuration restores the existing account forms and rate limits.</p></div>
    <form method="post" action="{{ route('dashboard.turnstile.destroy') }}">@csrf @method('DELETE')
      @if($config->is_enabled)
        <label><input type="checkbox" name="confirm_disconnect" value="1" required> Confirm removal of active protection</label>
      @endif
      <button type="submit" class="btn subtle compact">Remove configuration</button>
    </form>
  </div>
</section>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif

@endif
@if(in_array($tab,['traffic','health','reports'],true))
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>{{ ['traffic'=>'Verification analytics','health'=>'Observed provider health','reports'=>'Security reports'][$tab] }}</h2><p>Durable aggregate data, retained for 90 UTC calendar days. Administrative tests are separated from public traffic. Data starts with this release; old cache counters are not imported.</p></div>
    @if($tab==='reports')<a class="btn primary" href="{{ route('dashboard.turnstile.index',['tab'=>'reports','period'=>$period,'export'=>'csv']) }}">Download hourly CSV</a>@endif
  </div>
  <form method="get" action="{{ route('dashboard.turnstile.index') }}" class="settings-form">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <label for="period">Reporting period (UTC calendar days)</label>
    <select name="period" id="period">@foreach([1=>'Today',7=>'Last 7 days',30=>'Last 30 days',90=>'Last 90 days'] as $value=>$label)<option value="{{ $value }}" @selected((int)$period===$value)>{{ $label }}</option>@endforeach</select>
    <button class="btn primary" type="submit">Apply period</button>
  </form>
  <div class="metrics" style="padding:0 22px 18px">
    <div class="metric"><span>Verified challenges</span><strong>{{ number_format($monitoring['totals']['verified']) }}</strong></div>
    <div class="metric"><span>Rejected challenges</span><strong>{{ number_format($monitoring['totals']['rejected']) }}</strong></div>
    <div class="metric"><span>Provider / credential issues</span><strong>{{ number_format($monitoring['totals']['provider_issues']) }}</strong></div>
    <div class="metric"><span>Administrative test attempts</span><strong>{{ number_format($monitoring['totals']['admin_tests']) }}</strong></div>
  </div>
  @if($tab==='health')
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Provider indicator</th><th>Observed state</th></tr></thead><tbody>
      <tr><td>Public provider calls</td><td>{{ number_format($monitoring['totals']['provider_calls']) }}</td></tr>
      <tr><td>Mean provider-attempt processing time</td><td>{{ $monitoring['totals']['provider_calls']?number_format($monitoring['totals']['duration_ms']/$monitoring['totals']['provider_calls']).' ms':'No samples' }}</td></tr>
      <tr><td>Latest verified public challenge (UTC hour)</td><td>{{ $monitoring['lastVerified']??'Not observed' }}</td></tr>
      <tr><td>Latest provider issue (UTC hour)</td><td>{{ $monitoring['lastIssue']??'Not observed' }}</td></tr>
      <tr><td>Provider failure handling</td><td>Fail closed for enabled forms</td></tr>
    </tbody></table></div>
    <p class="hint" style="padding:18px 22px">This is passive observation, not an uptime probe or health guarantee. A period without traffic is not evidence of provider availability. <a href="{{ route('dashboard.turnstile.index',['tab'=>'configuration']) }}">Run a real connection test.</a></p>
  @else
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Outcome</th>@foreach(\App\Support\Security\BotProtectionTelemetry::ACTIONS as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
      @foreach(\App\Support\Security\BotProtectionTelemetry::OUTCOMES as $key=>$label)
        <tr><td>{{ $label }}</td>@foreach($monitoring['actions'] as $counts)<td>{{ number_format($counts[$key]) }}</td>@endforeach</tr>
      @endforeach
    </tbody></table></div>
    <div class="panel-head"><h2>Daily public outcomes</h2></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>UTC date</th><th>Verified</th><th>Rejected</th><th>Provider issues (subset)</th></tr></thead><tbody>
      @forelse($monitoring['daily'] as $date=>$counts)
        <tr><td>{{ $date }}</td><td>{{ number_format($counts['verified']) }}</td><td>{{ number_format($counts['rejected']) }}</td><td>{{ number_format($counts['provider_issues']) }}</td></tr>
      @empty<tr><td colspan="4" class="empty-cell">No public observations in this period.</td></tr>@endforelse
    </tbody></table></div>
  @endif
  <p class="hint" style="padding:18px 22px">Only fixed action and outcome categories, aggregate counts and processing time are stored. No IPs, account IDs, tokens, secrets or response payloads. Recording is best-effort and never changes verification decisions.</p>
</section>
@endif
@if($tab==='policies')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Monitoring policies</h2><p>Configure observations per fixed UTC hour. A threshold creates one signal per policy per hour; it never suspends, blocks, or changes a customer's challenge.</p></div></div>
  @foreach($policies as $event=>$policy)
    <form method="post" action="{{ route('dashboard.turnstile.policy') }}" class="settings-form" style="border-top:1px solid var(--border, #d5dae3)">
      @csrf @method('PATCH')
      <h3>{{ $policy['label'] }}</h3><input type="hidden" name="event" value="{{ $event }}">
      <p class="hint">{{ $policy['action']==='register'?'Registration only':'All public protected forms' }} · {{ implode(', ',array_map(fn($outcome)=>\App\Support\Security\BotProtectionTelemetry::OUTCOMES[$outcome],$policy['outcomes'])) }}</p>
      <label for="threshold-{{ $loop->index }}">Events per UTC hour</label><input id="threshold-{{ $loop->index }}" type="number" name="threshold" min="1" max="10000" required value="{{ $policy['threshold'] }}">
      <label for="enabled-{{ $loop->index }}">Monitoring state</label><select id="enabled-{{ $loop->index }}" name="enabled"><option value="1" @selected($policy['enabled'])>Enabled</option><option value="0" @selected(!$policy['enabled'])>Paused</option></select>
      <button type="submit" class="btn primary">Save policy</button>
    </form>
  @endforeach
</section>
@endif
@if(in_array($tab,['threats','alerts'],true))
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>{{ $tab==='threats'?'Observed threat signals':'Security Center alert integration' }}</h2><p>Rules evaluate aggregate challenge outcomes. A signal is a threshold crossing, not proof of malicious activity. The Security Center independently applies its enabled alert rules and cooldowns.</p></div><a class="btn subtle" href="{{ route('security.index',['section'=>'alerts']) }}">Open Security Center</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Signal</th><th>Hourly threshold</th><th>Monitoring</th><th>Alert rule</th></tr></thead><tbody>
    @foreach($policies as $policy)<tr><td>{{ $policy['label'] }}</td><td>{{ number_format($policy['threshold']) }}</td><td>{{ $policy['enabled']?'Enabled':'Paused' }}</td><td>{{ $policy['alert_enabled']?'Enabled in Security Center':'Not enabled' }}</td></tr>@endforeach
  </tbody></table></div>
</section>
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Recent signals</h2><p>Up to 100 recorded threshold crossings; values are the observed count when the signal first fired.</p></div><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'policies']) }}">Manage thresholds</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Signal</th><th>UTC hour</th><th>Observed / threshold</th><th>Detected UTC</th></tr></thead><tbody>
    @forelse($signals as $signal)<tr><td>{{ $policies[$signal->event]['label']??'Archived signal' }}</td><td>{{ $signal->bucket }}</td><td>{{ number_format($signal->observed) }} / {{ number_format($signal->threshold) }}</td><td>{{ $signal->detected_at }}</td></tr>
    @empty<tr><td colspan="4" class="empty-cell">No recorded threshold crossings.</td></tr>@endforelse
  </tbody></table></div>
</section>
@endif
@if($tab==='limits')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Marketplace rate-limit inventory</h2><p>Read-only inspection of actual route middleware. A route without a route-level throttle may have independent authentication, authorization, or controller controls.</p></div></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Operation</th><th>Registered route</th><th>Route-level throttle</th></tr></thead><tbody>
    @foreach($marketplaceLimits as $row)<tr><td>{{ $row['label'] }}</td><td class="mono">{{ implode(' / ',$row['methods']) }} {{ $row['route']?'/'.$row['route']:'Not registered' }}</td><td>{{ $row['limits']?implode('; ',$row['limits']):'No route-level throttle found' }}</td></tr>@endforeach
  </tbody></table></div>
  <p class="hint" style="padding:18px 22px">Existing rate limits are unchanged. Review business traffic and false-positive impact before changing any limiter. Search indexing, payment callbacks, API and MCP clients are not challenged by this upgrade.</p>
</section>
@endif
@if($tab==='waf')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Cloudflare WAF readiness</h2><p>Turnstile credentials do not grant Cloudflare zone or firewall management access.</p></div><a class="btn subtle" href="https://dash.cloudflare.com/" rel="noopener noreferrer" target="_blank">Open Cloudflare dashboard</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Control</th><th>State</th></tr></thead><tbody>
    <tr><td>Turnstile</td><td>{{ $config?->is_enabled?'Enabled':'Disabled' }}</td></tr>
    <tr><td>Cloudflare zone, subscription and firewall rules</td><td>Not connected / not verified</td></tr>
    <tr><td>WAF rule management</td><td>External management only; no firewall changes made</td></tr>
    <tr><td>DDoS and managed rules</td><td>Verify in Cloudflare for this zone and plan</td></tr>
  </tbody></table></div>
  <p class="hint" style="padding:18px 22px">Before enabling edge challenges, validate the zone, plan, payment and OAuth callbacks, API clients, crawler access and emergency recovery. Do not infer WAF coverage from an active Turnstile widget.</p>
</section>
@endif
@if($tab==='coverage')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Authentication route coverage</h2><p>Saved Turnstile coverage and actual route-level Laravel throttles. A route without Turnstile may still have independent authentication, signed-link or session protections.</p></div><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'configuration']) }}">Manage protected forms</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Action</th><th>Route</th><th>Cloudflare challenge</th><th>Route rate limit</th></tr></thead><tbody>
    @foreach($coverage as $row)
      <tr><td><strong>{{ $row['label'] }}</strong></td><td class="mono">{{ implode(' / ',$row['methods']) }} {{ $row['route']?'/'.$row['route']:'Route not registered' }}</td>
      <td>{{ $row['protected']?'Enabled':($row['supported']?'Disabled':'Not integrated') }}</td><td>{{ $row['limits']?implode('; ',$row['limits']):'No route-level throttle found' }}</td></tr>
    @endforeach
  </tbody></table></div>
  <p class="hint" style="padding:0 22px 18px">This inventory does not claim to inspect Cloudflare WAF, network firewalls, proxy headers or rate limits implemented in controllers.</p>
</section>
@endif
@if($tab==='activity')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Connection diagnostics</h2><p>Review real administrator test history and the expected validation checks. This is not a continuous external availability probe.</p></div><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'configuration']) }}">Run a connection test</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Control</th><th>State</th></tr></thead><tbody>
    <tr><td>Server-side verification</td><td>Cloudflare Siteverify, exact hostname and action required</td></tr>
    <tr><td>Provider failure behavior</td><td>Fail closed when enabled</td></tr>
    <tr><td>Connection test freshness</td><td>{{ $freshTest?'Valid for activation':'Test required before applying enabled settings' }}</td></tr>
    <tr><td>Secret handling</td><td>{{ $config?'Encrypted storage; not displayed':'Not configured' }}</td></tr>
    <tr><td>Privacy</td><td>No remote user IP sent; outcome counters contain no identifiers</td></tr>
    <tr><td>Emergency recovery</td><td>Authorized server operator can disable Turnstile using the existing local recovery command; Laravel throttles remain</td></tr>
  </tbody></table></div>
</section>
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Recent configuration activity</h2><p>Up to 30 retained audit records for connection tests, key changes, activation and disconnection.</p></div><a class="btn subtle" href="{{ route('security.index',['section'=>'audit','category'=>'security']) }}">Open Security Center</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Recorded event</th><th>UTC time</th></tr></thead><tbody>
    @forelse($activity as $event)<tr><td>{{ $event['label'] }}</td><td>{{ $event['at']?->utc()->format('d M Y H:i:s') }}</td></tr>
    @empty<tr><td colspan="2" class="empty-cell">No retained configuration activity.</td></tr>@endforelse
  </tbody></table></div>
</section>
@endif
@endsection
