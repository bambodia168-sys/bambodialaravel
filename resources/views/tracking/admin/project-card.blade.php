@php $stageKey=$order->serviceInquiry->deliveryStatus(); $tasks=$tasksByOrder->get($order->id,collect()); $progress=\App\Support\TrackingWorkspaceView::progress($stageKey,$tasks); @endphp
<article class="tracking-admin-card v3-project-card">
  <div class="v3-project-card-top"><span class="v3-project-icon"><x-icon name="folders" size="22"/></span><span class="tracking-state tracking-state-{{ $stageKey }}">{{ __('tracking.status_'.$stageKey) }}</span></div>
  <div><span class="tracking-reference">#{{ $order->reference() }}</span><h3><a href="{{ route('dashboard.tracking.show',$order->reference()) }}">{{ $order->listing_title }}</a></h3></div>
  <div class="v3-participants"><span><span class="v3-avatar">{{ mb_strtoupper(mb_substr($order->buyer_name ?: 'C',0,1)) }}</span><span><small>{{ __('tracking.customer') }}</small>{{ $order->buyer_name }}</span></span><span><span class="v3-avatar v3-avatar-alt">{{ mb_strtoupper(mb_substr($order->seller_name ?: 'F',0,1)) }}</span><span><small>{{ __('tracking.creator') }}</small>{{ $order->seller_name }}</span></span></div>
  <div class="tracking-admin-progress"><span>{{ __('tracking.delivery_progress') }}</span><strong>{{ $progress }}%</strong></div>
  <progress value="{{ $progress }}" max="100" aria-label="{{ __('tracking.workflow') }}">{{ $progress }}%</progress>
  <dl class="v3-project-facts">
    <div><dt>{{ __('tracking_admin.oversight') }}</dt><dd>{{ $order->oversight_archived_at ? __('tracking_admin.archived') : ($order->oversight_state ? __('tracking_admin.'.$order->oversight_state) : __('tracking_admin.unassigned')) }}</dd></div>
    <div><dt>{{ __('tracking_admin.priority') }}</dt><dd>{{ $order->oversight_priority ? __('tracking_admin.'.$order->oversight_priority) : '—' }}</dd></div>
    <div><dt>{{ __('tracking_admin.follow_up_on') }}</dt><dd>{{ $order->oversight_follow_up_on ?? '—' }}</dd></div>
  </dl>
  <div class="tracking-card-footer"><span><x-icon name="clipboard-check" size="16"/> {{ $tasks->where('status','completed')->count() }}/{{ $tasks->count() }} {{ __('tracking.tasks') }}</span>
    <a class="btn primary" href="{{ route('dashboard.tracking.show',$order->reference()) }}">{{ __('tracking_admin.open') }}</a></div>
</article>
