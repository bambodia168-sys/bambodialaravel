@extends('layouts.workspace')
@section('workspace','admin')
@section('title',__('tracking.title'))
@push('head')
<link rel="stylesheet" href="{{ asset('css/project-tracking.css') }}?v=6">
<link rel="stylesheet" href="{{ asset('css/project-tracking-admin.css') }}?v=1">
@endpush
@section('content')
<div class="container inner-page project-tracking tracking-premium tracking-admin" data-tracking-admin>
  <header class="tracking-page-head">
    <div><h1>{{ __('tracking.title') }}</h1><p>{{ __('tracking_admin.intro') }}</p></div>
    @if(auth()->user()->role === 'super_admin')
      <a class="btn subtle" href="{{ route('developer.docs') }}#project-tracking-api"><x-icon name="terminal" size="17"/> API</a>
    @endif
  </header>
  <section class="tracking-panel" aria-labelledby="admin-portfolio-title">
    <div class="tracking-panel-heading">
      <div><h2 id="admin-portfolio-title">{{ __('tracking_admin.portfolio') }}</h2>
      <p>{{ __('tracking.verified_only') }}</p></div>
      <span class="tracking-scope">{{ __('tracking.page_scope',['count'=>$orders->count(),'total'=>$orders->total()]) }}</span>
    </div>
    <nav class="tracking-view-nav" aria-label="{{ __('tracking_admin.portfolio') }}">
      @foreach(['all','followups','unmanaged','archived'] as $key)
        <a href="{{ route('dashboard.tracking.index',array_filter(['filter'=>$key,'q'=>$search,'status'=>$stage])) }}"
           @if($filter===$key) aria-current="page" @endif>{{ __('tracking_admin.'.$key) }}</a>
      @endforeach
    </nav>
    <form method="get" action="{{ route('dashboard.tracking.index') }}" class="tracking-filters tracking-admin-filters">
      <input type="hidden" name="filter" value="{{ $filter }}">
      <label>{{ __('tracking_admin.search') }}<input name="q" value="{{ $search }}" maxlength="120" placeholder="{{ __('tracking.search_placeholder') }}"></label>
      <label>{{ __('tracking.stage') }}<select name="status">
        <option value="">{{ __('tracking.all_stages') }}</option>
        @foreach(\App\Support\TrackingWorkspaceView::STAGES as $key)
          <option value="{{ $key }}" @selected($stage===$key)>{{ __('tracking.status_'.$key) }}</option>
        @endforeach
      </select></label>
      <button type="submit" class="btn primary">{{ __('tracking.apply') }}</button>
      <a class="btn subtle" href="{{ route('dashboard.tracking.index',['filter'=>$filter]) }}">{{ __('tracking.reset') }}</a>
    </form>
    <div class="tracking-admin-portfolio">
      @forelse($orders as $order)
        @php
          $stageKey=$order->serviceInquiry->deliveryStatus();
          $tasks=$tasksByOrder->get($order->id,collect());
          $progress=\App\Support\TrackingWorkspaceView::progress($stageKey,$tasks);
        @endphp
        <article class="tracking-admin-card">
          <div class="tracking-admin-card-head">
            <div><span class="tracking-reference">#{{ $order->reference() }}</span><h3>{{ $order->listing_title }}</h3></div>
            <span class="tracking-state tracking-state-{{ $stageKey }}">{{ __('tracking.status_'.$stageKey) }}</span>
          </div>
          <div class="tracking-card-meta"><span>{{ __('tracking.customer') }}: {{ $order->buyer_name }}</span><span>{{ __('tracking.creator') }}: {{ $order->seller_name }}</span></div>
          <div class="tracking-admin-progress"><span>{{ __('tracking.delivery_progress') }}</span><strong>{{ $progress }}%</strong></div>
          <progress class="tracking-main-progress" value="{{ $progress }}" max="100">{{ $progress }}%</progress>
          <div class="tracking-admin-metadata">
            <div><small>{{ __('tracking_admin.oversight') }}</small><strong>{{ $order->oversight_archived_at ? __('tracking_admin.archived') : ($order->oversight_state ? __('tracking_admin.'.$order->oversight_state) : __('tracking_admin.unassigned')) }}</strong></div>
            <div><small>{{ __('tracking_admin.priority') }}</small><strong>{{ $order->oversight_priority ? __('tracking_admin.'.$order->oversight_priority) : '—' }}</strong></div>
            <div><small>{{ __('tracking_admin.follow_up_on') }}</small><strong>{{ $order->oversight_follow_up_on ?? '—' }}</strong></div>
          </div>
          <div class="tracking-card-footer"><span>{{ $tasks->where('status','completed')->count() }}/{{ $tasks->count() }} {{ __('tracking.tasks') }}</span>
            <a class="btn primary" href="{{ route('dashboard.tracking.show',$order->reference()) }}">{{ __('tracking_admin.open') }} <x-icon name="chevron-right" size="16"/></a></div>
        </article>
      @empty
        <div class="tracking-admin-empty">{{ __('tracking_admin.no_matches') }}</div>
      @endforelse
    </div>
    {{ $orders->links() }}
  </section>
</div>
@endsection
