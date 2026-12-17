@extends('layouts.dashboard')
@section('title','Bot Protection Center')
@section('content')
<div class="page-intro">
  <h1>Bot Protection Center</h1>
  <p>Manage Cloudflare Turnstile, review server-side verification outcomes and inspect authentication route coverage.</p>
</div>
<nav class="panel" aria-label="Bot Protection Center sections">
  <div class="panel-head user-manager-heading-actions">
    @foreach(['overview'=>'Overview','configuration'=>'Configuration','traffic'=>'Verification analytics','coverage'=>'Route coverage','activity'=>'Activity & diagnostics'] as $key=>$label)
      <a href="{{ route('dashboard.turnstile.index',['tab'=>$key]) }}" class="btn {{ $tab===$key?'primary':'subtle' }}" @if($tab===$key) aria-current="page" @endif>{{ $label }}</a>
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
  <div class="panel-head"><div><h2>Cloudflare Turnstile health</h2><p>Enabled challenges are fail-closed. A provider error cannot silently turn off protection. An old connection test does not disable existing active checks.</p></div><a class="btn subtle" href="{{ route('dashboard.turnstile.index',['tab'=>'activity']) }}">Review diagnostics</a></div>
  <div class="metrics" style="padding:0 22px 18px">
    <div class="metric"><span>Verified requests · 7 days</span><strong>{{ $telemetry['available']&&$telemetry['observations']?number_format($telemetry['totals']['verified']):'—' }}</strong></div>
    <div class="metric"><span>Rejected requests · 7 days</span><strong>{{ $telemetry['available']&&$telemetry['observations']?number_format($telemetry['totals']['rejected']):'—' }}</strong></div>
    <div class="metric"><span>Provider or configuration issues</span><strong>{{ $telemetry['available']&&$telemetry['observations']?number_format($telemetry['totals']['provider_issues']):'—' }}</strong></div>
  </div>
  <p class="hint" style="padding:0 22px 18px"> {{ !$telemetry['available']?'Verification counters are currently unavailable.':(!$telemetry['observations']?'No verification outcomes recorded in the selected period.':'Counts reflect actual server-side verification attempts, not confirmed attacks.') }} <a href="{{ route('dashboard.turnstile.index',['tab'=>'traffic']) }}">View verification analytics</a>.</p>
</section>
@endif
@if(in_array($tab,['overview','configuration'],true))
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
@if($tab==='traffic')
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Verification analytics</h2><p>Daily aggregate server-side outcomes since this feature was installed. Counts exclude requests that never reached an enabled challenge. Cache counters are best-effort and may reset on cache eviction.</p></div></div>
  <form method="get" action="{{ route('dashboard.turnstile.index') }}" class="settings-form">
    <input type="hidden" name="tab" value="traffic">
    <label for="period">Reporting period (UTC)</label>
    <select name="period" id="period"><option value="1" @selected($period==='1')>Today</option><option value="7" @selected($period==='7')>Last seven calendar days</option></select>
    <button class="btn primary" type="submit">Apply period</button>
  </form>
  @if(!$telemetry['available'])
    <p class="hint" style="padding:20px">Verification counters are unavailable. Enforcement remains independent of analytics.</p>
  @elseif(!$telemetry['observations'])
    <p class="hint" style="padding:20px">No verification outcomes recorded in this period. New requests will populate the counters.</p>
  @else
    <div class="table-scroll"><table class="data-table">
      <thead><tr><th>Outcome</th>@foreach(\App\Support\Security\BotProtectionTelemetry::ACTIONS as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
      <tbody>
        @foreach(\App\Support\Security\BotProtectionTelemetry::OUTCOMES as $key=>$label)
          <tr><td>{{ $label }}</td>@foreach($telemetry['byAction'] as $counts)<td>{{ number_format($counts[$key]) }}</td>@endforeach</tr>
        @endforeach
        <tr><td><strong>Total validation attempts</strong></td>@foreach($telemetry['byAction'] as $counts)<td><strong>{{ number_format(array_sum($counts)) }}</strong></td>@endforeach</tr>
      </tbody>
    </table></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>UTC date</th><th>Verified</th><th>Rejected</th><th>Provider/configuration issues (subset)</th></tr></thead><tbody>
    @foreach($telemetry['byDay'] as $date=>$counts)
      <tr><td>{{ $date }}</td><td>{{ number_format($counts['verified']) }}</td><td>{{ number_format($counts['rejected']) }}</td><td>{{ number_format($counts['provider_issues']) }}</td></tr>
    @endforeach
    </tbody></table></div>
  @endif
  <p class="hint" style="padding:0 22px 18px">No raw IP addresses, tokens, secret keys, account identifiers, or provider response bodies are stored in these counters. Administrative connection tests are separated from public form statistics.</p>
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
