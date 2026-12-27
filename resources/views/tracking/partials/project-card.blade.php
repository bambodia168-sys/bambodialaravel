@php
  $order = $project['order'];
  $stage = $project['stage'];
  $percent = $project['progress'];
@endphp
<article class="tracking-order-card {{ $compactCard ? 'tracking-board-card' : '' }}">
  <div class="tracking-order-top">
    <span class="tracking-kind"><x-icon name="folders" size="15"/> {{ __('tracking.types_'.($listingTypes[$order->marketplace_listing_id] ?? 'service')) }}</span>
    @unless($compactCard)
      <span class="tracking-state tracking-state-{{ $stage }}">{{ __('tracking.status_'.$stage) }}</span>
    @endunless
  </div>
  <h3><a href="{{ route('tracking.orders.show', $order->reference()) }}">{{ $order->listing_title }}</a></h3>
  <p class="tracking-subtle">#{{ $order->reference() }} · {{ $workspace === 'creator' ? $order->buyer_name : $order->seller_name }}</p>
  <div class="tracking-progress-label"><span>{{ __('tracking.workflow') }}</span><strong>{{ $percent }}%</strong></div>
  <progress value="{{ $percent }}" max="100" aria-label="{{ __('tracking.workflow') }}">{{ $percent }}%</progress>
  <div class="tracking-card-meta">
    <span><x-icon name="clipboard-check" size="16"/> {{ __('tracking.task_count', ['done'=>$project['completed'],'total'=>$project['tasks']->count()]) }}</span>
    @if($project['target'])<span><x-icon name="calendar" size="16"/> {{ \Carbon\Carbon::parse($project['target'])->format('d M Y') }}</span>@endif
    @include('tracking.partials.project-health')
  </div>
  <div class="tracking-card-footer">
    @unless($compactCard)
      <span>{{ $order->currency }} {{ number_format((float) $order->total, 2) }} · {{ __('tracking.gross_value') }}</span>
    @endunless
    <a class="tracking-open-link" href="{{ route('tracking.orders.show', $order->reference()) }}">{{ __('tracking.open') }} <x-icon name="chevron-right" size="16"/></a>
  </div>
</article>
