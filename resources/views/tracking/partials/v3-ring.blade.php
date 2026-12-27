<div class="v3-progress-ring" role="img" aria-label="{{ __('tracking.delivery_progress') }}: {{ $progress }}%">
  <svg viewBox="0 0 128 128" aria-hidden="true">
    <circle class="v3-ring-track" cx="64" cy="64" r="53" fill="none" stroke-width="9"/>
    <circle class="v3-ring-value" cx="64" cy="64" r="53" fill="none" stroke-width="9" stroke-linecap="round" pathLength="100" stroke-dasharray="{{ max(0,min(100,$progress)) }} 100" transform="rotate(-90 64 64)"/>
  </svg>
  <span><strong data-tracking-percent>{{ $progress }}%</strong><small>{{ __('tracking_v3.progress') }}</small></span>
</div>
