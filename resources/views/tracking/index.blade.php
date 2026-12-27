@extends('layouts.workspace')
@section('workspace', $workspace)
@section('title', __('tracking.title'))
@push('head')
<link rel="stylesheet" href="{{ asset('css/project-tracking.css') }}?v=7">
<link rel="stylesheet" href="{{ asset('css/project-tracking-v3.css') }}?v=1">
@endpush
@section('content')
@php
  $indexRoute = $workspace === 'creator' ? 'studio.tracking.index' : 'account.tracking.index';
  $historyRoute = $workspace === 'creator' ? 'studio.orders.index' : 'account.orders.index';
  $filterParams = array_filter(['q'=>$search, 'type'=>$type, 'status'=>$status], fn($value) => $value !== '' && $value !== 'all');
  $stages = \App\Support\TrackingWorkspaceView::STAGES;
  $icons = ['overview'=>'layout-dashboard', 'list'=>'list', 'board'=>'layers', 'tasks'=>'clipboard-check', 'timeline'=>'activity', 'calendar'=>'calendar', 'reports'=>'trending-up'];
  $activeCount = $stageTotals->only(['awaiting_requirements','in_progress','revision_requested'])->sum();
  $acceptedCount = $stageTotals->get('accepted',0);
  $riskCount = $projects->where('risk', true)->count();
  $reviewCount = $projects->where('stage', 'delivered')->count();
  $taskCount = $projects->sum(fn($project) => $project['tasks']->count());
  $doneCount = $projects->sum('completed');
  $overdueCount = $projects->sum('overdue');
@endphp
<div class="container inner-page project-tracking tracking-premium tracking-v3" data-tracking-workspace>
  <header class="tracking-page-head v3-page-head">
    <div>
      <h1>{{ __('tracking.title') }}</h1>
      <p>{{ __('tracking.'.($workspace === 'creator' ? 'creator_intro' : 'customer_intro')) }}</p>
    </div>
    <a class="btn subtle tracking-action" href="{{ route($historyRoute) }}"><x-icon name="history" size="17"/> {{ __('tracking.order_history') }}</a>
  </header>

  <div class="v3-metrics">
    @foreach([
      ['folders', 'total', $orders->total(), 'matching_orders', 'neutral'],
      ['activity', 'active', $activeCount, 'matching_orders', 'blue'],
      ['check-circle', 'completed_projects', $acceptedCount, 'matching_orders', 'green'],
      ['alert', 'at_risk', $riskCount, 'overdue_rule', 'amber'],
    ] as [$icon, $label, $number, $caption, $tone])
      <div class="v3-metric v3-tone-{{ $tone }}">
        <span class="v3-metric-icon"><x-icon :name="$icon" size="20"/></span>
        <span class="v3-metric-copy"><small>{{ __('tracking.'.$label) }}</small><strong>{{ number_format($number) }}</strong><small>{{ __('tracking.'.$caption) }}</small></span>
      </div>
    @endforeach
  </div>

  <section class="v3-portfolio-main tracking-portfolio">
    <div class="v3-section-title">
      <div><h2>{{ __('tracking.projects') }}</h2><p>{{ __('tracking.verified_only') }}</p></div>
      <span class="tracking-scope">{{ __('tracking.page_scope', ['count'=>$projects->count(), 'total'=>$orders->total()]) }}</span>
    </div>
    <div class="v3-toolbar">
    <nav class="tracking-view-nav" aria-label="{{ __('tracking.views') }}">
      @foreach($icons as $key => $icon)
        <a href="{{ route($indexRoute, array_merge($filterParams, ['view'=>$key])) }}" @if($view === $key) aria-current="page" @endif>
          <x-icon :name="$icon" size="17"/>{{ __('tracking.views_'.$key) }}
        </a>
      @endforeach
    </nav>
    <form method="get" action="{{ route($indexRoute) }}" class="tracking-filters">
      <input type="hidden" name="view" value="{{ $view }}">
      @if($view === 'calendar')<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
      <label>{{ __('tracking.search') }} <input name="q" value="{{ $search }}" maxlength="120" placeholder="{{ __('tracking.search_placeholder') }}"></label>
      <label>{{ __('tracking.type') }} <select name="type">
        @foreach(['all', 'service', 'project', 'freelance'] as $key)
          <option value="{{ $key }}" @selected($type === $key)>{{ __('tracking.types_'.$key) }}</option>
        @endforeach
      </select></label>
      <label>{{ __('tracking.stage') }} <select name="status">
        <option value="all" @selected($status === 'all')>{{ __('tracking.all_stages') }}</option>
        @foreach($stages as $key)
          <option value="{{ $key }}" @selected($status === $key)>{{ __('tracking.status_'.$key) }}</option>
        @endforeach
      </select></label>
      <button class="btn primary" type="submit">{{ __('tracking.apply') }}</button>
      <a class="btn subtle" href="{{ route($indexRoute, ['view'=>$view]) }}">{{ __('tracking.reset') }}</a>
    </form>
    </div>

    @if($view === 'calendar')
      @include('tracking.partials.calendar', ['calendarRoute'=>$indexRoute, 'calendarParams'=>array_merge($filterParams, ['view'=>'calendar','page'=>$orders->currentPage()]), 'showProject'=>true])
    @elseif($view === 'timeline')
      @include('tracking.partials.deadlines', ['showProject'=>true, 'deadlineEvents'=>$events])
    @elseif($view === 'tasks')
      @include('tracking.partials.portfolio-tasks')
    @elseif($view === 'reports')
      @include('tracking.partials.portfolio-report')
    @elseif($projects->isEmpty())
      <div class="tracking-empty">
        <x-icon name="folder-open" size="32"/>
        <h3>{{ __('tracking.empty_title') }}</h3>
        <p>{{ __('tracking.empty_help') }}</p>
        <a class="btn subtle" href="{{ route($historyRoute) }}">{{ __('tracking.order_history') }}</a>
      </div>
    @elseif($view === 'board')
      <p class="tracking-view-note">{{ __('tracking.board_note') }}</p>
      <div class="tracking-board tracking-project-board" data-tracking-project-board>
        @foreach($stages as $stage)
          @php $column = $projects->where('stage', $stage); @endphp
          <section class="tracking-board-column tracking-column-{{ $stage }}" aria-label="{{ __('tracking.status_'.$stage) }}">
            <header class="tracking-board-head"><span class="tracking-dot"></span><h3>{{ __('tracking.status_'.$stage) }}</h3><span>{{ $column->count() }}</span></header>
            @forelse($column as $project)
              @include('tracking.partials.project-card', ['compactCard'=>true])
            @empty
              <p class="tracking-column-empty">{{ __('tracking.no_projects') }}</p>
            @endforelse
          </section>
        @endforeach
      </div>
    @elseif($view === 'list')
      <div class="tracking-list-wrap">
        <table class="tracking-list-table" data-tracking-project-list>
          <caption class="visually-hidden">{{ __('tracking.projects') }}</caption>
          <thead><tr>
            <th scope="col">{{ __('tracking.project') }}</th><th scope="col">{{ __('tracking.stage') }}</th><th scope="col">{{ __('tracking.workflow') }}</th><th scope="col">{{ __('tracking.tasks') }}</th><th scope="col">{{ __('tracking.agreed_date') }}</th><th scope="col">{{ __('tracking.health') }}</th>
          </tr></thead>
          <tbody>
          @foreach($projects as $project)
            @php $order=$project['order']; $stage=$project['stage']; @endphp
            <tr>
              <th scope="row"><a href="{{ route('tracking.orders.show', $order->reference()) }}">{{ $order->listing_title }}</a><small>#{{ $order->reference() }} · {{ $workspace === 'creator' ? $order->buyer_name : $order->seller_name }}</small><a class="tracking-v3-icon" href="{{ route('tracking.orders.show',$order->reference()) }}#tracking-conversation" aria-label="{{ __('tracking_v3.open_chat') }}" title="{{ __('tracking_v3.open_chat') }}"><x-icon name="message" size="17"/></a></th>
              <td><span class="tracking-state tracking-state-{{ $stage }}">{{ __('tracking.status_'.$stage) }}</span></td>
              <td><span>{{ $project['progress'] }}%</span><progress value="{{ $project['progress'] }}" max="100" aria-label="{{ __('tracking.workflow') }}"></progress></td>
              <td>{{ $project['completed'] }}/{{ $project['tasks']->count() }}</td>
              <td>{{ $project['target'] ? \Carbon\Carbon::parse($project['target'])->format('d M Y') : '—' }}</td>
              <td>@include('tracking.partials.project-health')</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @else
      <div class="tracking-order-grid v3-card-grid">
        @foreach($projects as $project)
          @include('tracking.partials.project-card', ['compactCard'=>false])
        @endforeach
      </div>
    @endif
    <x-pagination :paginator="$orders"/>
  </section>

  @if($contracts->isNotEmpty())
    <section class="v3-surface v3-contracts">
      <div class="v3-section-title"><div><h2>{{ __('tracking.agreements') }}</h2><p>{{ __('tracking.agreements_help') }}</p></div>
        <a class="btn subtle compact" href="{{ route('contracts.index', $workspace === 'creator' ? ['workspace'=>'creator'] : []) }}">{{ __('tracking.view_contracts') }}</a>
      </div>
      <div class="tracking-contract-list">
        @foreach($contracts as $contract)
          @php $percent = $contract->milestones_count ? (int)round(100 * $contract->accepted_milestones_count / $contract->milestones_count) : 0; @endphp
          <a href="{{ route('contracts.show', $contract) }}" class="tracking-contract-row">
            <span class="tracking-contract-title"><strong>{{ $contract->title }}</strong><small>{{ ucfirst($contract->status) }}</small></span>
            <span class="tracking-contract-progress"><progress value="{{ $percent }}" max="100" aria-label="{{ __('tracking.milestones') }}"></progress><small>{{ __('tracking.milestones_accepted', ['done'=>$contract->accepted_milestones_count, 'total'=>$contract->milestones_count]) }}</small></span>
            <span>{{ __('tracking.view_agreement') }}</span>
          </a>
        @endforeach
      </div>
    </section>
  @endif
</div>
@endsection

