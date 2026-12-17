<section class="panel" style="margin-top:20px">
  <div class="panel-head">
    <div><h2>Administrator authentication posture</h2><p>Active super-admins, admins and staff. Enrollment is not proof of the authentication method used in a particular session.</p></div>
    <a class="btn subtle" href="{{ route('account.security') }}">Manage my authentication</a>
  </div>
  <div class="metrics" style="padding:0 22px 18px">
    <div class="metric"><span>Active administrators</span><strong>{{ $access['counts']['administrators'] }}</strong></div>
    <div class="metric"><span>Authenticator 2FA enrolled</span><strong>{{ $access['counts']['totp'] }}</strong></div>
    <div class="metric"><span>Passkey registered</span><strong>{{ $access['counts']['passkey'] }}</strong></div>
    <div class="metric"><span>No authenticator enrolled</span><strong>{{ $access['counts']['without_totp'] }}</strong><small>{{ $access['counts']['unconfirmed_email'] }} administrative accounts with unconfirmed email</small></div>
  </div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Account</th><th>Public ID</th><th>Role</th><th>Authenticator 2FA</th><th>Passkey</th><th>Email confirmation</th></tr></thead><tbody>
    @forelse($access['accounts'] as $member)
      <tr><td>{{ $member->name }}</td><td class="mono">{{ $member->public_id }}</td><td>{{ ucwords(str_replace('_',' ',$member->role)) }}</td><td>{{ $member->has_totp?'Enrolled':'Not enrolled' }}</td><td>{{ $member->has_passkey?'Registered':'Not registered' }}</td><td>{{ $member->email_verified_at?'Confirmed':'Unconfirmed' }}</td></tr>
    @empty
      <tr><td class="empty-cell" colspan="6">No active administrative accounts.</td></tr>
    @endforelse
  </tbody></table></div>
  <x-pagination :paginator="$access['accounts']"/>
</section>
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Developer API token posture</h2><p>Aggregate metadata, without token prefixes, hashes or secrets. Only unexpired non-revoked tokens belonging to active super-admins are eligible for API access; scopes still apply.</p></div><a class="btn subtle" href="{{ route('developer.index') }}">Manage my tokens</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Token state</th><th>Count</th></tr></thead><tbody>
    @foreach(['eligible_owner'=>'Unexpired tokens with eligible owners','ineligible_owner'=>'Unexpired tokens with ineligible owners','expiring'=>'Eligible tokens expiring within seven days','unused'=>'Eligible tokens never used','expired'=>'Expired, not revoked','revoked'=>'Revoked'] as $key=>$label)
      <tr><td>{{ $label }}</td><td>{{ number_format($access['tokens'][$key]) }}</td></tr>
    @endforeach
  </tbody></table></div>
</section>
<section class="panel" style="margin-top:20px">
  <div class="panel-head"><div><h2>Application protection configuration</h2><p>Actual saved application settings, not an external penetration test, server firewall inspection or availability check.</p></div><a class="btn subtle" href="{{ route('dashboard.system-security.index') }}">Security settings</a></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Control</th><th>Configured state</th></tr></thead><tbody>
    <tr><td>HTTPS application URL</td><td>{{ $access['controls']['https']?'HTTPS configured':'Review application URL' }}</td></tr>
    <tr><td>Application debug mode</td><td>{{ $access['controls']['debug']?'On — review for production':'Off' }}</td></tr>
    <tr><td>Secure session cookie</td><td>{{ $access['controls']['secure_cookie'] }}</td></tr>
    <tr><td>HttpOnly session cookie</td><td>{{ $access['controls']['http_only']?'Enabled':'Disabled — review' }}</td></tr>
    <tr><td>SameSite session cookie</td><td>{{ $access['controls']['same_site'] }}</td></tr>
    <tr><td>Session payload encryption option</td><td>{{ $access['controls']['session_encryption']?'Enabled':'Not enabled' }}</td></tr>
    <tr><td>Passkey sign-in and enrollment</td><td>{{ $access['settings']['passkeys']?'Enabled':'Disabled' }}</td></tr>
    <tr><td>New 2FA enrollment</td><td>{{ $access['settings']['two_factor_enrollment']?'Enabled':'Disabled' }}</td></tr>
    <tr><td>Bot protection</td><td>{{ $access['controls']['bot_enabled']?'Enabled':'Disabled' }}</td></tr>
    @foreach(['bot_login'=>'Login','bot_register'=>'Registration','bot_reset'=>'Password reset'] as $key=>$label)
      <tr><td>Bot protection: {{ $label }}</td><td>{{ $access['controls'][$key]?'Configured on':'Not configured on' }}</td></tr>
    @endforeach
    <tr><td>Last recorded bot protection test</td><td>{{ $access['controls']['bot_tested_at']?->format('d M Y H:i:s')??'No test recorded' }}</td></tr>
  </tbody></table></div>
</section>
