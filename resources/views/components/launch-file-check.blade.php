@props(['check'])
<div class="launch-files" role="status" aria-label="On-demand file verification">
  @if($check['limited'])
    <p class="launch-attention">Verification limit reached. Wait a minute before checking again.</p>
  @else
    <strong>File verification</strong>
    <div class="text-muted">{{ $check['checked_at'] }}</div>
    <ul class="launch-checks">
      <li><span class="{{ $check['cover'] === 'Cover file found' ? 'launch-pass' : 'launch-attention' }}">{{ $check['cover'] }}</span></li>
      <li><span class="{{ $check['release'] === 'Latest eligible original verified' ? 'launch-pass' : 'launch-attention' }}">{{ $check['release'] }}</span></li>
    </ul>
    @if($check['version'])<div class="text-muted">Version {{ $check['version'] }} · {{ ucfirst($check['release_status']) }}</div>@endif
    <p class="text-muted">Point-in-time cover availability and size/SHA-256 check of the newest pending or approved original only. Does not perform malware screening, approve rights, certify other versions or authorize downloads.</p>
  @endif
</div>
