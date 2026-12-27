@extends('layouts.workspace')
@section('workspace','admin')
@section('title',__('tracking.title'))
@push('head')
<link rel="stylesheet" href="{{ asset('css/project-tracking.css') }}?v=7">
<link rel="stylesheet" href="{{ asset('css/project-tracking-admin.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/project-tracking-v3.css') }}?v=3">
<script defer src="{{ asset('js/project-tracking-v3.js') }}?v=3"></script>
@endpush
@section('content')
@php
  $stage=$order->serviceInquiry->deliveryStatus();
  $progress=\App\Support\TrackingWorkspaceView::progress($stage,$tasks);
@endphp
<div class="container inner-page project-tracking tracking-premium tracking-admin tracking-v3" data-tracking-admin data-v3-detail data-v3-default="admin-overview">
  <header class="tracking-detail-head v3-detail-head">
    <a class="tracking-back" href="{{ route('dashboard.tracking.index') }}"><x-icon name="chevron-left" size="16"/> {{ __('tracking.title') }}</a>
    <div class="tracking-detail-title">
      <div><span class="tracking-reference">#{{ $order->reference() }}</span><h1>{{ $order->listing_title }}</h1>
        <p>{{ __('tracking.customer') }}: {{ $order->buyer_name }} · {{ __('tracking.creator') }}: {{ $order->seller_name }}</p></div>
      <div class="v3-detail-actions"><span class="tracking-state tracking-state-{{ $stage }}">{{ __('tracking.status_'.$stage) }}</span><a href="#admin-notifications" class="btn subtle" data-v3-jump><x-icon name="bell" size="17"/> {{ __('tracking_v3.notifications') }}</a><a href="#admin-oversight" class="btn primary" data-v3-jump>{{ __('tracking_v3.manage_oversight') }}</a></div>
    </div>
    @if(session('status'))<p class="tracking-notice" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="tracking-errors" role="alert"><strong>{{ __('tracking.review_details') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  </header>
  <div class="v4-project-layout">
  <nav class="tracking-view-nav tracking-detail-nav v3-tabs v4-section-menu" aria-label="{{ __('tracking.project_sections') }}" data-v3-tabs>
    <button type="button" class="v4-section-toggle" data-section-toggle aria-expanded="false"><x-icon name="list" size="18"/><span data-section-label>{{ __('tracking_v3.overview') }}</span><x-icon name="chevron-down" size="16"/></button>
    <div class="v4-section-links">
    @foreach(['overview'=>['layout-dashboard','overview'],'oversight'=>['clipboard-check','oversight'],'tasks'=>['list','tasks'],'resources'=>['folders','files'],'notifications'=>['bell','notifications'],'activity'=>['history','activity']] as $id=>[$icon,$label])
      <a href="#admin-{{ $id }}" data-v3-tab><x-icon :name="$icon" size="17"/> {{ __('tracking_v3.'.$label) }}</a>
    @endforeach
    </div>
  </nav>
  <div class="v4-section-content">
  <div id="admin-overview" data-v3-panel class="v3-overview-grid">
    <section class="v3-surface v3-overview-progress">
      <div class="v3-section-title"><h2>{{ __('tracking.delivery_progress') }}</h2><span class="tracking-state tracking-state-{{ $stage }}">{{ __('tracking.status_'.$stage) }}</span></div>
      <div class="v3-progress-layout">
        @include('tracking.partials.v3-ring')
        <div class="v3-progress-info"><span>{{ __('tracking_v3.workflow') }}</span><strong>{{ __('tracking.status_'.$stage) }}</strong><p>{{ __('tracking_admin.participant_workspaces') }}</p>
          <progress value="{{ $progress }}" max="100" class="tracking-main-progress">{{ $progress }}%</progress>
        </div>
      </div>
      <div class="v3-mini-stats">
        <div><small>{{ __('tracking_admin.completed_tasks') }}</small><strong>{{ $tasks->where('status','completed')->count() }}/{{ $tasks->count() }}</strong></div>
        <div><small>{{ __('tracking_admin.approved_target') }}</small><strong>{{ $target ?? __('tracking_admin.no_target') }}</strong></div>
      </div>
    </section>
    <section class="v3-surface v3-overview-health">
      <div class="v3-section-title"><h2>{{ __('tracking_v3.project_health') }}</h2><span class="v3-metric-icon v3-tone-green"><x-icon name="activity" size="19"/></span></div>
      <div class="v3-stat-row"><small>{{ __('tracking_admin.oversight') }}</small><strong>{{ $record?->archived_at ? __('tracking_admin.archived') : ($record ? __('tracking_admin.'.$record->state) : __('tracking_admin.unassigned')) }}</strong></div>
      <div class="v3-stat-row"><small>{{ __('tracking_admin.priority') }}</small><strong>{{ $record ? __('tracking_admin.'.$record->priority) : '—' }}</strong></div>
      <div class="v3-stat-row"><small>{{ __('tracking_admin.follow_up_on') }}</small><strong>{{ $record?->follow_up_on ?? '—' }}</strong></div>
      <a href="#admin-oversight" data-v3-jump class="btn subtle v3-full">{{ __('tracking_v3.manage_oversight') }}</a>
    </section>
    <section class="v3-surface v3-overview-people">
      <h2>{{ __('tracking_v3.project_at_glance') }}</h2>
      <div class="v3-participants"><span><span class="v3-avatar">{{ mb_strtoupper(mb_substr($order->buyer_name ?: 'C',0,1)) }}</span><span><small>{{ __('tracking.customer') }}</small>{{ $order->buyer_name }}</span></span><span><span class="v3-avatar v3-avatar-alt">{{ mb_strtoupper(mb_substr($order->seller_name ?: 'F',0,1)) }}</span><span><small>{{ __('tracking.creator') }}</small>{{ $order->seller_name }}</span></span></div>
      <div class="v3-stat-row"><small>{{ __('tracking_v3.files') }}</small><strong>{{ $resources->count() }}</strong></div>
      <div class="v3-stat-row"><small>{{ __('tracking_v3.tasks') }}</small><strong>{{ $tasks->count() }}</strong></div>
      <p class="tracking-admin-muted">{{ __('tracking_admin.no_payment_change') }}</p>
    </section>
    <section class="v3-surface v3-overview-actions"><h2>{{ __('tracking_v3.quick_actions') }}</h2>
      <div class="v3-quick-grid">@foreach(['tasks'=>['clipboard-check','tasks'],'resources'=>['folders','files'],'notifications'=>['bell','notifications'],'activity'=>['history','activity']] as $id=>[$icon,$label])
        <a href="#admin-{{ $id }}" data-v3-jump><span class="v3-metric-icon"><x-icon :name="$icon" size="20"/></span><strong>{{ __('tracking_v3.'.$label) }}</strong></a>
      @endforeach</div>
    </section>
  </div>
  <section class="tracking-panel v3-form-panel" id="admin-oversight" data-v3-panel aria-labelledby="admin-oversight-title">
    <div class="tracking-panel-heading"><div><h2 id="admin-oversight-title">{{ __('tracking_admin.record') }}</h2><p>{{ __('tracking_admin.record_help') }}</p></div></div>
    @if($record?->archived_at)
      <p>{{ __('tracking_admin.archive_help') }}</p>
      <div class="tracking-admin-note">{{ $record->note ?: '—' }}</div>
      <form method="post" action="{{ route('dashboard.tracking.restore',$order->reference()) }}">@csrf @method('PATCH')
        <button class="btn primary" type="submit">{{ __('tracking_admin.restore') }}</button>
      </form>
    @else
      <form class="tracking-form tracking-admin-form" method="post" action="{{ $record ? route('dashboard.tracking.update',$order->reference()) : route('dashboard.tracking.store',$order->reference()) }}">
        @csrf @if($record) @method('PATCH') @endif
        <label>{{ __('tracking_admin.state') }}<select name="state" required>
          @foreach(\App\Support\ProjectTrackingManagement::STATES as $status)
            <option value="{{ $status }}" @selected(old('state',$record?->state??'monitoring')===$status)>{{ __('tracking_admin.'.$status) }}</option>
          @endforeach
        </select></label>
        <label>{{ __('tracking_admin.priority') }}<select name="priority" required>
          @foreach(\App\Support\ProjectTrackingManagement::PRIORITIES as $priority)
            <option value="{{ $priority }}" @selected(old('priority',$record?->priority??'normal')===$priority)>{{ __('tracking_admin.'.$priority) }}</option>
          @endforeach
        </select></label>
        <label>{{ __('tracking_admin.follow_up_on') }}<input name="follow_up_on" type="date" min="2000-01-01" max="2099-12-31" value="{{ old('follow_up_on',$record?->follow_up_on) }}"></label>
        <label class="tracking-admin-span">{{ __('tracking_admin.internal_note') }}<textarea name="note" maxlength="3000">{{ old('note',$record?->note) }}</textarea><small>{{ __('tracking_admin.internal_note_help') }}</small></label>
        <button class="btn primary" type="submit">{{ $record ? __('tracking_admin.save') : __('tracking_admin.create') }}</button>
      </form>
      @if($record)
        <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.archive') }}</summary>
          <p>{{ __('tracking_admin.archive_help') }}</p>
          <form method="post" action="{{ route('dashboard.tracking.archive',$order->reference()) }}">@csrf @method('DELETE')
            <button type="submit" class="btn subtle">{{ __('tracking_admin.archive') }}</button>
          </form>
        </details>
      @endif
    @endif
  </section>
  @if($locked)<p class="tracking-notice">{{ __('tracking_admin.locked') }}</p>@endif
  <section class="tracking-panel" id="admin-tasks" data-v3-panel aria-labelledby="admin-task-title">
    <div class="tracking-panel-heading"><div><h2 id="admin-task-title">{{ __('tracking_admin.shared_tasks') }} · {{ $tasks->count() }}</h2><p>{{ __('tracking_admin.shared_tasks_help') }}</p></div></div>
    @forelse($tasks as $task)
      <article class="tracking-admin-item">
        <div class="tracking-admin-card-head"><div><h3>{{ $task->title }}</h3><small>{{ __('tracking_admin.due_on') }}: {{ $task->due_on ?? '—' }}</small></div>
          <span class="tracking-state">{{ __('tracking.status_'.$task->status) }}</span></div>
        @unless($locked)
          <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.edit_task') }}</summary>@include('tracking.admin.task-form',['task'=>$task])</details>
          <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.remove_task') }}</summary><p>{{ __('tracking_admin.confirm_remove_task') }}</p>
            <form method="post" action="{{ route('dashboard.tracking.tasks.destroy',[$order->reference(),$task->id]) }}">@csrf @method('DELETE')
              <button class="btn subtle tracking-admin-danger" type="submit">{{ __('tracking_admin.delete') }}</button>
            </form>
          </details>
        @endunless
      </article>
    @empty
      <p class="tracking-admin-muted">{{ __('tracking.no_tasks') }}</p>
    @endforelse
    @if(!$locked && $tasks->count()<20)
      <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.add_task') }}</summary>@include('tracking.admin.task-form',['task'=>null])</details>
    @endif
  </section>
  <section class="tracking-panel" id="admin-resources" data-v3-panel aria-labelledby="admin-resource-title">
    <div class="tracking-panel-heading"><div><h2 id="admin-resource-title">{{ __('tracking_admin.shared_resources') }} · {{ $resources->count() }}</h2><p>{{ __('tracking_admin.resources_help') }}</p></div></div>
    @forelse($resources as $resource)
      <article class="tracking-admin-item">
        <div class="tracking-admin-card-head"><div><h3><a href="{{ $resource->url }}" target="_blank" rel="noopener noreferrer">{{ $resource->title }}</a></h3><small>{{ __('tracking.resource_'.$resource->kind) }}</small></div>
          <span class="tracking-state">{{ __('tracking.resource_status_'.$resource->status) }}</span></div>
        @unless($locked)
          <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.edit_resource') }}</summary>@include('tracking.admin.resource-form',['resource'=>$resource])</details>
          <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.remove_resource') }}</summary><p>{{ __('tracking_admin.confirm_remove_resource') }}</p>
            <form method="post" action="{{ route('dashboard.tracking.resources.destroy',[$order->reference(),$resource->id]) }}">@csrf @method('DELETE')
              <button class="btn subtle tracking-admin-danger" type="submit">{{ __('tracking_admin.delete') }}</button>
            </form>
          </details>
        @endunless
      </article>
    @empty
      <p class="tracking-admin-muted">{{ __('tracking.no_resources') }}</p>
    @endforelse
    @if(!$locked && $resources->count()<40)
      <details class="tracking-admin-action" data-v3-drawer><summary>{{ __('tracking_admin.add_resource') }}</summary>@include('tracking.admin.resource-form',['resource'=>null])</details>
    @endif
  </section>
  <section class="tracking-panel v3-form-panel" id="admin-notifications" data-v3-panel aria-labelledby="admin-notify-title">
    <div class="tracking-panel-heading"><div><h2 id="admin-notify-title">{{ __('tracking_admin.notifications') }}</h2><p>{{ __('tracking_admin.notify_help') }}</p></div></div>
    <form class="tracking-form tracking-admin-form" method="post" action="{{ route('dashboard.tracking.notify',$order->reference()) }}">
      @csrf
      <label>{{ __('tracking_admin.audience') }}<select name="audience" required>
        @foreach(['customer','creator','both'] as $audience)<option value="{{ $audience }}">{{ __('tracking_admin.'.$audience) }}</option>@endforeach
      </select></label>
      <label>{{ __('tracking_admin.notification_title') }}<input name="title" required maxlength="180"></label>
      <label class="tracking-admin-span">{{ __('tracking_admin.notification_message') }}<textarea name="message" required maxlength="500"></textarea></label>
      <button class="btn primary" type="submit">{{ __('tracking_admin.send') }}</button>
    </form>
  </section>
  <section class="tracking-panel" id="admin-activity" data-v3-panel aria-labelledby="admin-activity-title">
    <div class="tracking-panel-heading"><div><h2 id="admin-activity-title">{{ __('tracking_admin.activity') }}</h2><p>{{ __('tracking_admin.activity_help') }}</p></div></div>
    <ol class="tracking-admin-events">
      @forelse($events as $event)
        <li><div><strong>{{ __('tracking_admin.'.$event->action) }}</strong><small>{{ $event->actor_name ?? __('tracking_admin.system') }} @if($event->audience)· {{ __('tracking_admin.'.$event->audience) }}@endif</small></div><time>{{ $event->created_at }}</time></li>
      @empty<li>{{ __('tracking_admin.no_activity') }}</li>@endforelse
    </ol>
  </section>
  </div>
  </div>
</div>
@endsection

