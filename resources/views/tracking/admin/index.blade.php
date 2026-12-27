@extends('layouts.workspace')
@section('workspace','admin')
@section('title',__('tracking.title'))
@push('head')
<link rel="stylesheet" href="{{ asset('css/project-tracking.css') }}?v=7">
<link rel="stylesheet" href="{{ asset('css/project-tracking-admin.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/project-tracking-v3.css') }}?v=1">
@endpush
@section('content')
@php
  $queryParams = array_filter(['filter'=>$filter,'q'=>$search,'status'=>$stage,'layout'=>$layout]);
@endphp
<div class="container inner-page project-tracking tracking-premium tracking-admin tracking-v3" data-tracking-admin>
  <header class="tracking-page-head v3-page-head">
    <div><h1>{{ __('tracking.title') }}</h1><p>{{ __('tracking_admin.intro') }}</p></div>
    @if(auth()->user()->role === 'super_admin')
      <a class="btn subtle" href="{{ route('developer.docs') }}#project-tracking-api"><x-icon name="terminal" size="17"/> API</a>
    @endif
  </header>
  <div class="v3-metrics">
    @foreach([['folders','total',$stats->total,'neutral','all'],['activity','active',$stats->active,'blue','all'],['check-circle','completed',$stats->completed,'green','all'],['clock','followups',$stats->followups,'amber','followups']] as [$icon,$key,$value,$tone,$destination])
      <div class="v3-metric v3-tone-{{ $tone }}">
        <span class="v3-metric-icon"><x-icon :name="$icon" size="20"/></span>
        <span class="v3-metric-copy"><small>{{ __('tracking_v3.'.$key) }}</small><strong>{{ number_format((int)$value) }}</strong></span>
      </div>
    @endforeach
  </div>
  <div class="v3-portfolio-grid">
    <section class="v3-portfolio-main" aria-labelledby="admin-portfolio-title">
      <div class="v3-section-title"><div><h2 id="admin-portfolio-title">{{ __('tracking_admin.portfolio') }}</h2>
        <p>{{ __('tracking.page_scope',['count'=>$orders->count(),'total'=>$orders->total()]) }}</p></div>
        <nav class="v3-view-toggle" aria-label="{{ __('tracking_v3.layout') }}">
          @foreach(['grid'=>'layout-grid','list'=>'list','board'=>'layers','timeline'=>'activity','calendar'=>'calendar','reports'=>'trending-up'] as $key=>$icon)
            <a href="{{ route('dashboard.tracking.index',array_replace($queryParams,['layout'=>$key])) }}" aria-label="{{ __('tracking_v3.'.$key) }}" title="{{ __('tracking_v3.'.$key) }}" @if($layout===$key) aria-current="page" @endif><x-icon :name="$icon" size="19"/></a>
          @endforeach
        </nav>
      </div>
      <div class="v3-toolbar">
        <nav class="tracking-view-nav" aria-label="{{ __('tracking_admin.portfolio') }}">
          @foreach(['all','followups','unmanaged','archived'] as $key)
            <a href="{{ route('dashboard.tracking.index',array_replace($queryParams,['filter'=>$key])) }}" @if($filter===$key) aria-current="page" @endif>{{ __('tracking_admin.'.$key) }}</a>
          @endforeach
        </nav>
        <form method="get" action="{{ route('dashboard.tracking.index') }}" class="tracking-filters tracking-admin-filters">
          <input type="hidden" name="filter" value="{{ $filter }}"><input type="hidden" name="layout" value="{{ $layout }}">
          @if($layout==='calendar')<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
          <label>{{ __('tracking_admin.search') }}<input name="q" value="{{ $search }}" maxlength="120" placeholder="{{ __('tracking.search_placeholder') }}"></label>
          <label>{{ __('tracking.stage') }}<select name="status"><option value="">{{ __('tracking.all_stages') }}</option>
            @foreach(\App\Support\TrackingWorkspaceView::STAGES as $key)
              <option value="{{ $key }}" @selected($stage===$key)>{{ __('tracking.status_'.$key) }}</option>
            @endforeach
          </select></label>
          <button type="submit" class="btn primary">{{ __('tracking.apply') }}</button>
          <a class="btn subtle" href="{{ route('dashboard.tracking.index',['filter'=>$filter,'layout'=>$layout]) }}">{{ __('tracking.reset') }}</a>
        </form>
      </div>
      @if($layout==='board')
        <div class="tracking-board tracking-project-board" data-tracking-project-board>
          @foreach(\App\Support\TrackingWorkspaceView::STAGES as $stageKey)
            @php $column=$orders->getCollection()->filter(fn($order)=>$order->serviceInquiry->deliveryStatus()===$stageKey); @endphp
            <section class="tracking-board-column tracking-column-{{ $stageKey }}">
              <header class="tracking-board-head"><span class="tracking-dot"></span><h3>{{ __('tracking.status_'.$stageKey) }}</h3><span>{{ $column->count() }}</span></header>
              @forelse($column as $order) @include('tracking.admin.project-card')
              @empty <p class="tracking-column-empty">{{ __('tracking.no_projects') }}</p>@endforelse
            </section>
          @endforeach
        </div>
      @elseif($layout==='timeline')
        <div class="v3-surface">@include('tracking.partials.deadlines',['deadlineEvents'=>$events,'showProject'=>true])</div>
      @elseif($layout==='calendar')
        <div class="v3-surface">@include('tracking.partials.calendar',['calendarRoute'=>'dashboard.tracking.index','calendarParams'=>array_replace($queryParams,['layout'=>'calendar','page'=>$orders->currentPage()]),'showProject'=>true])</div>
      @elseif($layout==='reports')
        <div class="tracking-report-grid" data-tracking-report>
          <section class="v3-surface tracking-report-card"><h3>{{ __('tracking.delivery_breakdown') }}</h3>
            @foreach(\App\Support\TrackingWorkspaceView::STAGES as $key)
              @php $count=$orders->getCollection()->filter(fn($order)=>$order->serviceInquiry->deliveryStatus()===$key)->count(); @endphp
              <div class="tracking-report-row"><span>{{ __('tracking.status_'.$key) }}</span><strong>{{ $count }}</strong><progress value="{{ $count }}" max="{{ max(1,$orders->count()) }}">{{ $count }}</progress></div>
            @endforeach<p class="tracking-view-note">{{ __('tracking.report_note') }}</p>
          </section>
          <section class="v3-surface tracking-report-card"><h3>{{ __('tracking.task_completion') }}</h3>
            @php $allTasks=$tasksByOrder->flatten(1); $done=$allTasks->where('status','completed')->count(); @endphp
            <div class="tracking-report-value">{{ $done }}<small>/{{ $allTasks->count() }}</small></div>
            <progress value="{{ $done }}" max="{{ max(1,$allTasks->count()) }}">{{ $done }}</progress>
            <div class="tracking-report-stat"><span>{{ __('tracking.overdue_tasks') }}</span><strong>{{ $allTasks->filter(fn($task)=>\App\Support\TrackingWorkspaceView::isOverdue($task,$today))->count() }}</strong></div>
            <p class="tracking-view-note">{{ __('tracking.report_note') }}</p>
          </section>
        </div>
      @elseif($layout==='list' && $orders->isNotEmpty())
        <div class="tracking-list-wrap v3-list-card">
          <table class="tracking-list-table">
            <caption class="visually-hidden">{{ __('tracking.projects') }}</caption>
            <thead><tr><th>{{ __('tracking.project') }}</th><th>{{ __('tracking.stage') }}</th><th>{{ __('tracking.workflow') }}</th><th>{{ __('tracking_admin.priority') }}</th><th>{{ __('tracking_admin.follow_up_on') }}</th><th>{{ __('tracking_v3.actions') }}</th></tr></thead>
            <tbody>@foreach($orders as $order)
              @php $stageKey=$order->serviceInquiry->deliveryStatus(); $tasks=$tasksByOrder->get($order->id,collect()); $progress=\App\Support\TrackingWorkspaceView::progress($stageKey,$tasks); @endphp
              <tr><th scope="row"><a href="{{ route('dashboard.tracking.show',$order->reference()) }}">{{ $order->listing_title }}</a><small>#{{ $order->reference() }}</small></th>
                <td><span class="tracking-state tracking-state-{{ $stageKey }}">{{ __('tracking.status_'.$stageKey) }}</span></td>
                <td>{{ $progress }}%<progress value="{{ $progress }}" max="100">{{ $progress }}%</progress></td>
                <td>{{ $order->oversight_priority ? __('tracking_admin.'.$order->oversight_priority) : '—' }}</td>
                <td>{{ $order->oversight_follow_up_on ?? '—' }}</td><td><a href="{{ route('dashboard.tracking.show',$order->reference()) }}" class="btn subtle compact">{{ __('tracking_admin.open') }}</a></td>
              </tr>
            @endforeach</tbody>
          </table>
        </div>
      @else
      <div class="tracking-admin-portfolio v3-card-grid">
        @forelse($orders as $order)
          @include('tracking.admin.project-card')
        @empty
          <div class="v3-empty"><x-icon name="folder-open" size="30"/><p>{{ __('tracking_admin.no_matches') }}</p></div>
        @endforelse
      </div>
      @endif
      {{ $orders->links() }}
    </section>
    <aside class="v3-portfolio-aside">
      <section class="v3-surface v3-attention">
        <div class="v3-section-title"><h2>{{ __('tracking_v3.attention') }}</h2><span class="v3-metric-icon v3-tone-amber"><x-icon name="alert" size="18"/></span></div>
        @foreach([['clock','followups',$stats->followups],['clipboard-check','unmanaged',$stats->unmanaged],['folder','archived',$stats->archived]] as [$icon,$key,$value])
          <a href="{{ route('dashboard.tracking.index',['filter'=>$key,'layout'=>$layout]) }}" class="v3-attention-row"><x-icon :name="$icon" size="18"/><span>{{ __('tracking_v3.'.$key) }}</span><strong>{{ number_format((int)$value) }}</strong></a>
        @endforeach
      </section>
      <section class="v3-surface"><h2>{{ __('tracking_v3.project_health') }}</h2>
        <div class="v3-stat-row"><small>{{ __('tracking_v3.total') }}</small><strong>{{ number_format((int)$stats->total) }}</strong></div>
        <div class="v3-stat-row"><small>{{ __('tracking_v3.completed') }}</small><strong>{{ number_format((int)$stats->completed) }}</strong></div>
        @php $completion = $stats->total ? round($stats->completed*100/$stats->total) : 0; @endphp
        <progress class="tracking-main-progress" value="{{ $completion }}" max="100" aria-label="{{ __('tracking_v3.completed') }}">{{ $completion }}%</progress>
      </section>
    </aside>
  </div>
</div>
@endsection
