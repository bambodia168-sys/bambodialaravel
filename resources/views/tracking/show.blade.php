@extends('layouts.workspace')
@section('workspace', $creatorView ? 'creator' : 'account')
@section('title', __('tracking.title'))
@push('head')
<link rel="stylesheet" href="{{ asset('css/support-tickets.css') }}?v=5">
<link rel="stylesheet" href="{{ asset('css/project-tracking.css') }}?v=7">
<script defer src="{{ asset('js/tracking-rich-editor.js') }}?v=2"></script>
<script defer src="{{ asset('js/project-tracking.js') }}?v=4"></script>
<script defer src="{{ asset('js/tracking-conversation.js') }}?v=4"></script>
<link rel="stylesheet" href="{{ asset('css/project-tracking-v3.css') }}?v=2">
<script defer src="{{ asset('js/project-tracking-v3.js') }}?v=1"></script>
@endpush
@section('content')
@php
  $stageName = __('tracking.status_'.$deliveryStatus);
  $stepIndex = match($deliveryStatus){
    'awaiting_requirements'=>1,'in_progress'=>2,'revision_requested'=>2,
    'delivered'=>3,'accepted'=>4,default=>1,
  };
  $doneTasks = $tasks->where('status','completed')->count();
  $backRoute = $creatorView ? 'studio.tracking.index' : 'account.tracking.index';
  $canWriteTasks = $creatorView && $deliveryStatus !== 'accepted' && $deliveryStatus !== 'delivered';
  $canChangeSchedule = $deliveryStatus !== 'accepted';
  $trackingMode = true;
@endphp
<div class="container inner-page project-tracking project-tracking-detail tracking-premium tracking-v3" data-tracking-workspace data-v3-detail data-v3-default="tracking-overview">
  <div class="tracking-detail-head v3-detail-head">
    <a class="tracking-back" href="{{ route($backRoute) }}"><x-icon name="chevron-left" size="16"/> {{ __('tracking.title') }}</a>
    <div class="tracking-detail-title">
      <div>
        <span class="tracking-reference">#{{ $order->reference() }} · {{ __('tracking.types_'.$listingType) }}</span>
        <h1>{{ $order->listing_title }}</h1>
        <p>{{ __('tracking.customer') }}: {{ $order->buyer_name }} · {{ __('tracking.creator') }}: {{ $order->seller_name }}</p>
      </div>
      <div class="v3-detail-actions"><span class="tracking-state tracking-state-{{ $deliveryStatus }}">{{ $stageName }}</span>
        <a href="#tracking-conversation" class="btn primary" data-v3-chat-toggle aria-controls="tracking-conversation"><x-icon name="message" size="18"/> {{ __('tracking_v3.messages') }}</a>
      </div>
    </div>
    @if(session('status'))<p class="tracking-notice" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())
      <div class="tracking-errors" role="alert"><strong>{{ __('tracking.review_details') }}</strong>
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
  </div>
  <nav class="tracking-view-nav tracking-detail-nav v3-tabs" aria-label="{{ __('tracking.project_sections') }}" data-v3-tabs>
    @foreach(['tracking-overview'=>['layout-dashboard','overview'],'tracking-tasks'=>['clipboard-check','tasks'],'tracking-delivery'=>['file-check','delivery'],'tracking-schedule'=>['calendar','schedule'],'tracking-resources'=>['folders','files'],'tracking-one-time'=>['lock-keyhole','handover'],'tracking-activity'=>['history','activity'],'tracking-order'=>['shield-check','order']] as $anchor=>[$icon,$label])
      <a href="#{{ $anchor }}" data-v3-tab><x-icon :name="$icon" size="17"/> {{ __('tracking_v3.'.$label) }}</a>
    @endforeach
  </nav>
  <div id="tracking-overview" data-v3-panel class="v3-overview-grid">
    <section class="v3-surface v3-overview-progress tracking-progress-section">
      <div class="v3-section-title"><h2>{{ __('tracking.delivery_progress') }}</h2><span class="tracking-state tracking-state-{{ $deliveryStatus }}">{{ $stageName }}</span></div>
      <div class="v3-progress-layout">
        @include('tracking.partials.v3-ring')
        <div class="v3-progress-info"><span>{{ __('tracking_v3.workflow') }}</span><strong>{{ $stageName }}</strong><p>{{ __('tracking.progress_note') }}</p>
          <progress class="tracking-main-progress" value="{{ $progress }}" max="100">{{ $progress }}%</progress>
        </div>
      </div>
      <div class="v3-mini-stats">
        <div><small>{{ __('tracking_v3.task_completion') }}</small><strong>{{ $doneTasks }}/{{ $tasks->count() }}</strong></div>
        <div><small>{{ __('tracking.agreed_date') }}</small><strong>{{ $targetDate ? \Carbon\Carbon::parse($targetDate)->format('d M Y') : __('tracking.not_set') }}</strong></div>
      </div>
    </section>
    <section class="v3-surface v3-overview-health">
      <div class="v3-section-title"><h2>{{ __('tracking_v3.project_health') }}</h2><span class="v3-metric-icon v3-tone-green"><x-icon name="activity" size="19"/></span></div>
      <div class="v3-stat-row"><small>{{ __('tracking.tasks') }}</small><strong>{{ $doneTasks }}/{{ $tasks->count() }}</strong></div>
      <div class="v3-stat-row"><small>{{ __('tracking.agreed_date') }}</small><strong>{{ $targetDate ? \Carbon\Carbon::parse($targetDate)->format('d M Y') : __('tracking.not_set') }}</strong></div>
      <div class="v3-stat-row"><small>{{ __('tracking.payment_verified') }}</small><x-icon name="shield-check" size="21"/></div>
      @if($overdueTasks)<div class="tracking-progress-warning">{{ __('tracking.overdue_detail',['count'=>$overdueTasks]) }}</div>@endif
      <a href="#tracking-schedule" class="btn subtle v3-full" data-v3-jump>{{ __('tracking_v3.view_schedule') }}</a>
    </section>
    <section class="v3-surface v3-overview-milestones"><h2>{{ __('tracking_v3.milestones') }}</h2>
    <ol class="tracking-stepper">
      @foreach([
        [__('tracking.order_placed'),__('tracking.payment_verified')],[__('tracking.requirements'),__('tracking.customer_brief')],
        [__('tracking.status_in_progress'),__('tracking.creator_working')],[__('tracking.status_delivered'),__('tracking.buyer_decision')],[__('tracking.status_completed'),__('tracking.delivery_accepted')]
        ] as $i=>$step)
      <li class="{{ $i < $stepIndex ? 'is-done' : ($i === $stepIndex ? 'is-current' : 'is-future') }}">
        <span class="tracking-step-symbol">@if($i < $stepIndex)<x-icon name="check" size="16"/>@else{{ $i+1 }}@endif</span>
        <span><strong>{{ $step[0] }}</strong><small>{{ $step[1] }}</small></span>
      </li>
      @endforeach
    </ol>
    @if($deliveryStatus === 'revision_requested')
      <p class="tracking-progress-warning"><x-icon name="refresh-cw" size="17"/> {{ __('tracking.revision_warning') }}</p>
    @endif
    </section>
    <section class="v3-surface v3-overview-actions"><h2>{{ __('tracking_v3.quick_actions') }}</h2>
      <div class="v3-quick-grid">
        <a href="#tracking-conversation" data-v3-chat-toggle aria-controls="tracking-conversation"><span class="v3-metric-icon"><x-icon name="message" size="20"/></span><strong>{{ __('tracking_v3.messages') }}</strong></a>
        @foreach(['tracking-tasks'=>['clipboard-check','view_tasks'],'tracking-resources'=>['folders','view_files'],'tracking-delivery'=>['file-check','delivery']] as $anchor=>[$icon,$label])
          <a href="#{{ $anchor }}" data-v3-jump><span class="v3-metric-icon"><x-icon :name="$icon" size="20"/></span><strong>{{ __('tracking_v3.'.$label) }}</strong></a>
        @endforeach
      </div>
    </section>
    <section class="v3-surface v3-overview-updates"><div class="v3-section-title"><h2>{{ __('tracking_v3.latest_updates') }}</h2><a href="#tracking-activity" data-v3-jump>{{ __('tracking_v3.view_activity') }}</a></div>
      <ol class="tracking-activity">@forelse(collect($timeline)->take(3) as $item)
        <li><span class="tracking-activity-dot tracking-activity-{{ $item['type'] }}"></span><div><strong>{{ $item['title'] }}</strong><small>{{ $item['description'] }}</small><time>{{ \Carbon\Carbon::parse($item['time'])->format('d M Y · H:i') }}</time></div></li>
      @empty<li>{{ __('tracking_v3.no_activity') }}</li>@endforelse</ol>
    </section>
  </div>
  <a class="v3-chat-launcher" href="#tracking-conversation" data-v3-chat-toggle aria-controls="tracking-conversation" aria-label="{{ __('tracking_v3.open_chat') }}"><x-icon name="message" size="24"/><span>{{ __('tracking_v3.messages') }}</span><span class="v3-chat-launch-count" data-v3-chat-count>{{ $messageTotal }}</span></a>
  <div class="tracking-workspace-grid">
    <main class="tracking-primary" id="tracking-work">
      <section class="tracking-panel tracking-conversation-panel v3-chat-float" id="tracking-conversation" data-v3-chat aria-labelledby="tracking-chat-title"
        data-conversation-url="{{ route('tracking.conversation.messages', $order->reference()) }}">
        <div class="tracking-panel-heading">
          <div>
            
            <h2 id="tracking-chat-title">{{ __('tracking.chat_title') }}</h2>
            <p>{{ __('tracking.chat_help') }}</p>
          </div>
          <span class="tracking-chat-count" data-chat-counter aria-label="{{ $messageTotal }} {{ $messageTotal === 1 ? 'message' : 'messages' }}">
            <x-icon name="message" size="15"/>
            <span data-chat-count>{{ $messageTotal }}</span>
            <span data-chat-count-label>{{ $messageTotal === 1 ? 'message' : 'messages' }}</span>
          </span>
          <button type="button" class="tracking-v3-icon v3-chat-close" data-v3-chat-close aria-label="{{ __('tracking_v3.close') }}" title="{{ __('tracking_v3.close') }}"><x-icon name="x" size="21"/></button>
        </div>
        <div class="tracking-chat-presence">
          <span class="tracking-presence-avatars" aria-hidden="true">
            <span>{{ mb_strtoupper(mb_substr($order->buyer_name ?: 'C',0,1)) }}</span>
            <span>{{ mb_strtoupper(mb_substr($order->seller_name ?: 'F',0,1)) }}</span>
          </span>
          <span><strong>{{ $order->buyer_name }}</strong> and <strong>{{ $order->seller_name }}</strong>
            <small>{{ __('tracking.chat_privacy') }}</small></span>
        </div>
        <div class="tracking-chat-history">
          <button type="button" class="btn subtle compact" data-chat-older @if(!$hasEarlierMessages) hidden @endif>
            <x-icon name="history" size="15"/> {{ __('tracking.load_earlier') }}
          </button>
          <div class="tracking-chat-thread" data-chat-thread role="log" aria-label="Project conversation"
            aria-relevant="additions" aria-live="polite"
            data-first-id="{{ $messages->first()?->id ?? 0 }}"
            data-last-id="{{ $messages->last()?->id ?? 0 }}">
            @forelse($messages as $message)
              @include('tracking.partials.message', ['message' => $message, 'order' => $order])
            @empty
              <div class="tracking-chat-empty" data-chat-empty>
                <x-icon name="message" size="24"/>
                <strong>{{ __('tracking.chat_empty') }}</strong>
                <p>{{ __('tracking.chat_empty_help') }}</p>
              </div>
            @endforelse
          </div>
        </div>
        @if($inquiry->status === 'open')
          <form method="post" action="{{ route('tracking.conversation.send', $order->reference()) }}"
            data-edit-label="{{ __('tracking_v3.editing') }}" data-save-label="{{ __('tracking_v3.save_edit') }}" data-send-label="{{ __('tracking.send_message') }}"
            data-confirm-withdraw="{{ __('tracking_v3.confirm_withdraw') }}" data-draft-first="{{ __('tracking_v3.draft_first') }}" data-remove-label="{{ __('tracking_v3.remove_file') }}"
            enctype="multipart/form-data" class="tracking-chat-compose" data-tracking-chat-form data-ticket-form>
            @csrf
            <div class="tracking-chat-compose-title">
              <div><x-icon name="pencil" size="17"/><strong>{{ __('tracking.write_message') }}</strong></div>
              <span>{{ __('tracking.compose_help') }}</span>
            </div>
            <div class="v3-chat-edit-banner" data-chat-edit-banner hidden><strong>{{ __('tracking_v3.editing') }}</strong><button type="button" class="btn subtle compact" data-chat-cancel-edit>{{ __('tracking_v3.cancel_edit') }}</button></div>
            <div class="v3-existing-files" data-chat-existing-files hidden></div>
            @include('support.editor', ['editorId' => 'tracking-chat-editor', 'minimum' => 2,
              'editorValue' => '', 'allowCredentialButton' => false])
            <div class="tracking-chat-attach-preview" data-chat-attachment-names hidden></div>
            <div class="tracking-compose-footer">
              <small>{{ __('tracking.attachment_limits') }}</small>
              <div class="tracking-compose-buttons">
                <input id="tracking-chat-attachments" type="file" name="attachments[]" multiple
                  accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain"
                  data-chat-attachments class="tracking-file-input">
                <button type="button" class="btn subtle" data-chat-attach-button>
                  <x-icon name="paperclip" size="17"/> {{ __('tracking.attachment') }}
                </button>
                <button class="btn primary" type="submit" data-chat-submit>
                  <x-icon name="send" size="16"/> <span data-chat-submit-label>{{ __('tracking.send_message') }}</span>
                </button>
              </div>
            </div>
            <p class="tracking-chat-error" data-chat-error role="alert" hidden></p>
            <p class="tracking-chat-success" data-chat-success role="status" hidden></p>
          </form>
        @else
          <p class="tracking-muted">{{ __('tracking.chat_closed') }}</p>
        @endif
      </section>

      <section class="tracking-panel" id="tracking-tasks" data-v3-panel aria-labelledby="tracking-tasks-title">
        <div class="tracking-panel-heading">
          <div><h2 id="tracking-tasks-title">{{ __('tracking.checklist') }}</h2>
            <p>{{ __('tracking.checklist_help') }}</p></div>
          <div class="tracking-count"><strong>{{ $doneTasks }}/{{ $tasks->count() }}</strong><small>{{ __('tracking.tasks_finished') }}</small></div>
        </div>
        <nav class="tracking-view-nav tracking-task-nav" aria-label="{{ __('tracking.task_views') }}">
          @foreach(['list'=>'list','board'=>'layers','timeline'=>'activity','calendar'=>'calendar'] as $key=>$icon)
            <a href="{{ route('tracking.orders.show', ['reference'=>$order->reference(),'task_view'=>$key]).'#tracking-tasks' }}" @if($taskView === $key) aria-current="page" @endif>
              <x-icon :name="$icon" size="17"/> {{ __('tracking.views_'.$key) }}
            </a>
          @endforeach
        </nav>
        @if($overdueTasks && !in_array($deliveryStatus,['accepted','delivered'],true))
          <p class="tracking-progress-warning"><x-icon name="alert" size="18"/> {{ __('tracking.overdue_detail', ['count'=>$overdueTasks]) }}</p>
        @endif
        @if($tasks->isNotEmpty())
          <div class="tracking-task-progress"><progress value="{{ $doneTasks }}" max="{{ $tasks->count() }}" aria-label="{{ __('tracking.task_completion') }}"></progress>
            <span>{{ __('tracking.tasks_percent', ['percent'=>(int) round(100 * $doneTasks / $tasks->count())]) }}</span></div>
        @endif
        @if($taskView === 'calendar')
          @include('tracking.partials.calendar', ['calendarRoute'=>'tracking.orders.show', 'calendarParams'=>['reference'=>$order->reference(),'task_view'=>'calendar'], 'showProject'=>false])
        @elseif($taskView === 'timeline')
          @include('tracking.partials.deadlines', ['showProject'=>false, 'deadlineEvents'=>$events])
        @elseif($taskView === 'board')
          @if($canWriteTasks)<p class="tracking-view-note">{{ __('tracking.drag_help') }}</p>@endif
          <div class="tracking-board tracking-task-board" data-tracking-task-board @if($canWriteTasks) data-tracking-editable @endif>
            @foreach(\App\Support\TrackingWorkspaceView::TASK_STAGES as $column)
              @php $columnTasks = $tasks->where('status',$column); @endphp
              <section class="tracking-board-column tracking-column-{{ $column }}" data-tracking-drop="{{ $column }}" aria-label="{{ __('tracking.status_'.$column) }}">
                <header class="tracking-board-head"><span class="tracking-dot"></span><h3>{{ __('tracking.status_'.$column) }}</h3><span>{{ $columnTasks->count() }}</span></header>
                @forelse($columnTasks as $task)
                  @include('tracking.partials.task-card', ['boardCard'=>true])
                @empty
                  <p class="tracking-column-empty">{{ __('tracking.no_tasks') }}</p>
                @endforelse
              </section>
            @endforeach
          </div>
        @elseif($tasks->isNotEmpty())
          <div class="tracking-task-list">
            @foreach($tasks as $task)
              @include('tracking.partials.task-card', ['boardCard'=>false])
            @endforeach
          </div>
        @else
          <div class="tracking-empty-inline"><x-icon name="clipboard-list" size="26"/><p>{{ __('tracking.empty_tasks') }}</p></div>
        @endif
        @if($canWriteTasks && $tasks->count() < 20)
          @php
            $taskPresetGroups = \App\Support\TrackingTaskPresets::groupsFor($listingType);
            $recommendedTaskPresets = \App\Support\TrackingTaskPresets::recommendedFor($listingType);
          @endphp
          <details class="tracking-details tracking-task-presets" data-v3-drawer @if(!old('kind') && ($errors->has('title') || $errors->has('due_on'))) open @endif>
            <summary><x-icon name="plus" size="17"/> {{ __('tracking.add_task') }}</summary>
            <form method="post" action="{{ route('tracking.tasks.store', $order->reference()) }}" class="tracking-form tracking-preset-form" data-task-preset-form>
              @csrf
              <div class="tracking-presets-intro">
                <span class="tracking-preset-kicker"><x-icon name="clipboard-list" size="17"/> {{ __('tracking.milestone_library') }}</span>
                <strong>{{ __('tracking.preset_title') }}</strong>
                <p>{{ __('tracking.preset_help') }}</p>
              </div>

              <div class="tracking-preset-suggestions" role="group" aria-label="Recommended milestones">
                @foreach($recommendedTaskPresets as $preset)
                  <button type="button" class="tracking-preset-chip" data-task-preset="{{ $preset }}" aria-pressed="false">
                    <x-icon name="plus" size="14"/><span>{{ $preset }}</span>
                  </button>
                @endforeach
              </div>

              <div class="tracking-preset-select-row">
                <div class="tracking-preset-select-field">
                  <label for="tracking-task-preset-select">{{ __('tracking.browse_presets') }}</label>
                  <select id="tracking-task-preset-select" data-task-preset-select aria-describedby="tracking-task-preset-hint">
                    <option value="">{{ __('tracking.choose_preset') }}</option>
                    @foreach($taskPresetGroups as $category => $presetTitles)
                      <optgroup label="{{ $category }}">
                        @foreach($presetTitles as $presetTitle)
                          <option value="{{ $presetTitle }}">{{ $presetTitle }}</option>
                        @endforeach
                      </optgroup>
                    @endforeach
                  </select>
                </div>
                <button type="button" class="btn subtle tracking-custom-task" data-task-custom>
                  <x-icon name="pencil" size="15"/> {{ __('tracking.custom_task') }}
                </button>
              </div>
              <p class="tracking-preset-hint" id="tracking-task-preset-hint" data-task-preset-hint aria-live="polite">
                {{ __('tracking.preset_status') }}
              </p>

              <label for="tracking-task-title">{{ __('tracking.task_title') }} <span class="tracking-required">*</span></label>
              <input id="tracking-task-title" name="title" data-task-title maxlength="180" minlength="5" required
                autocomplete="off" placeholder="Select a preset above or enter your own milestone" value="{{ old('kind') ? '' : old('title') }}">
              <label for="tracking-task-date">{{ __('tracking.task_target') }}</label>
              <input id="tracking-task-date" type="date" name="due_on" min="{{ now()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}" value="{{ old('due_on') }}">
              <div class="tracking-preset-footer">
                <small><x-icon name="shield-check" size="14"/> {{ __('tracking.task_storage_note') }}</small>
                <button class="btn primary" type="submit"><x-icon name="plus" size="16"/> {{ __('tracking.task_submit') }}</button>
              </div>
            </form>
          </details>
        @endif
      </section>

      @include('tracking.partials.resources')
      <div id="tracking-delivery" data-v3-panel>
        @include('inquiries.delivery')
      </div>

    </main>

    <aside class="tracking-aside">
      <section class="tracking-panel tracking-aside-panel v3-form-panel" id="tracking-order" data-v3-panel aria-labelledby="tracking-value-title">
        <div class="tracking-panel-heading"><div>
          <h2 id="tracking-value-title">{{ __('tracking.order_payment') }}</h2></div></div>
        <div class="tracking-payment-status"><x-icon name="shield-check" size="19"/>
          <span><strong>{{ __('tracking.payment_verified') }}</strong><small>{{ __('tracking.payment_record') }}</small></span>
        </div>
        <div class="tracking-amount"><span>{{ __('tracking.gross_value') }}</span><strong>{{ $order->currency }} {{ number_format((float)$order->total,2) }}</strong></div>
        <div class="tracking-money-row"><span>{{ __('tracking.order_reference') }}</span><strong>{{ $order->reference() }}</strong></div>
        <div class="tracking-money-row"><span>{{ __('tracking.paid_on') }}</span><strong>{{ $order->completed_at?->format('d M Y') ?? __('tracking.recorded') }}</strong></div>
        <p class="tracking-disclaimer">{{ __('tracking.payment_disclaimer') }}</p>
        <a class="btn subtle tracking-full" href="{{ route($creatorView ? 'studio.orders.show' : 'account.orders.show', $order->reference()) }}">{{ __('tracking.order_details') }}</a>
      <div class="tracking-aside-links">
        <a class="btn subtle tracking-full" href="{{ route('inquiries.show', $inquiry) }}">{{ __('tracking.original_delivery') }}</a>
        <a class="btn subtle tracking-full" href="{{ route($creatorView ? 'studio.tracking.index' : 'account.tracking.index') }}">{{ __('tracking.all_workspaces') }}</a>
      </div>
      </section>

      <section class="tracking-panel tracking-aside-panel" id="tracking-schedule" data-v3-panel aria-labelledby="tracking-schedule-title">
        <div class="tracking-panel-heading"><div>
          <h2 id="tracking-schedule-title">{{ __('tracking.schedule') }}</h2>
          <p>{{ __('tracking.schedule_help') }}</p></div></div>
        <div class="tracking-money-row"><span>{{ __('tracking.agreed_date') }}</span>
          <strong>{{ $targetDate ? \Carbon\Carbon::parse($targetDate)->format('d M Y') : __('tracking.not_set') }}</strong></div>
        @if($pendingExtension)
          <div class="tracking-extension-pending"><strong>{{ __('tracking.waiting_decision') }}</strong>
            <p>{{ \Carbon\Carbon::parse($pendingExtension->proposed_due_on)->format('d M Y') }} · {{ $pendingExtension->reason }}</p>
            @if((int)$pendingExtension->requested_by !== (int)auth()->id() && $canChangeSchedule)
              <form method="post" action="{{ route('tracking.extensions.decide', [$order->reference(), $pendingExtension->id]) }}">
                @csrf @method('PATCH')
                <button class="btn primary compact" type="submit" name="decision" value="approved">{{ __('tracking.approve_date') }}</button>
                <button class="btn subtle compact" type="submit" name="decision" value="declined">{{ __('tracking.decline') }}</button>
              </form>
            @else
              <small>{{ __('tracking.other_approval') }}</small>
            @endif
          </div>
        @elseif($canChangeSchedule)
          <details class="tracking-details" data-v3-drawer>
            <summary><x-icon name="calendar" size="17"/> {{ __('tracking.schedule_request') }}</summary>
            <form method="post" action="{{ route('tracking.extensions.store', $order->reference()) }}" class="tracking-form">
              @csrf
              <label for="tracking-proposed-date">{{ __('tracking.proposed_target') }}</label>
              <input id="tracking-proposed-date" type="date" name="proposed_due_on"
                min="{{ now()->addDay()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}" required>
              <label for="tracking-schedule-reason">{{ __('tracking.change_reason') }}</label>
              <textarea id="tracking-schedule-reason" name="reason" minlength="20" maxlength="2500"
                rows="3" required placeholder="Explain the revised plan to the other participant."></textarea>
              <button class="btn primary" type="submit">{{ __('tracking.send_request') }}</button>
            </form>
          </details>
        @endif
        @if($extensions->isNotEmpty())
          <div class="tracking-extension-history">
            @foreach($extensions->take(4) as $extension)
              <div><span>{{ ucfirst($extension->status) }} · {{ $extension->proposed_due_on }}</span>
                <small>{{ $extension->created_at }}</small></div>
            @endforeach
          </div>
        @endif
      </section>

      <section class="tracking-panel tracking-aside-panel tracking-one-time-panel" id="tracking-one-time" data-v3-panel>
        <div class="tracking-panel-heading">
          <div>
            <h2><x-icon name="lock-keyhole" size="19"/> {{ __('tracking.one_time_handover') }}</h2>
            <p>{{ __('tracking.handover_help') }}</p></div>
        </div>
        <details class="tracking-details tracking-one-time-details" data-v3-drawer>
          <summary><x-icon name="plus" size="16"/> {{ __('tracking.share_note') }}</summary>
          <form method="post" class="tracking-form tracking-one-time-form"
            data-once-form action="{{ route('tracking.one-time.share', $order->reference()) }}">
            @csrf
            <label for="tracking-once-label">{{ __('tracking.note_label') }}</label>
            <input id="tracking-once-label" name="label" maxlength="100" minlength="3" required
              placeholder="e.g. Temporary access instructions">
            <label for="tracking-once-content">{{ __('tracking.private_content') }}</label>
            <textarea id="tracking-once-content" name="content" rows="4" minlength="3" maxlength="2000" required
              autocomplete="off" spellcheck="false" placeholder="Information intended for a single viewing"></textarea>
            <small>{{ __('tracking.handover_security') }}</small>
            <button class="btn primary" type="submit"><x-icon name="lock-keyhole" size="15"/> {{ __('tracking.share_once') }}</button>
          </form>
        </details>
        <div class="tracking-one-time-list" data-once-list>
          @foreach($oneTimeNotes as $note)
            @include('tracking.partials.one-time-note', ['note' => $note, 'order' => $order])
          @endforeach
          @if($oneTimeNotes->isEmpty())
            <p class="tracking-muted" data-once-empty>{{ __('tracking.no_notes') }}</p>
          @endif
        </div>
        <p class="tracking-chat-error" data-once-error role="alert" hidden></p>
        <div class="tracking-once-accessibility" aria-live="polite" data-once-status></div>
      </section>

      <section class="tracking-panel tracking-aside-panel" id="tracking-activity" data-v3-panel>
        <div class="tracking-panel-heading"><div><h2>{{ __('tracking.activity') }}</h2><p>{{ __('tracking.activity_help') }}</p></div></div>
        <ol class="tracking-activity">
          @foreach($timeline as $item)
            <li>
              <span class="tracking-activity-dot tracking-activity-{{ $item['type'] }}"></span>
              <div><strong>{{ $item['title'] }}</strong><small>{{ $item['description'] }}</small>
                <time>{{ \Carbon\Carbon::parse($item['time'])->format('d M Y · H:i') }}</time></div>
            </li>
          @endforeach
        </ol>
      </section>

    </aside>
  </div>
</div>
@endsection


