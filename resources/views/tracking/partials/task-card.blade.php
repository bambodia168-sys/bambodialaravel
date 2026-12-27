<div class="tracking-task-item tracking-task-{{ $task->status }} {{ $boardCard ? 'tracking-board-task' : '' }}" data-tracking-task="{{ $task->id }}">
  @if($boardCard && $canWriteTasks)
    <span class="tracking-drag-handle" draggable="true" data-tracking-drag title="{{ __('tracking.drag_help') }}" aria-hidden="true"><x-icon name="grip-horizontal" size="18"/></span>
  @endif
  <span class="tracking-task-icon"><x-icon name="{{ $task->status === 'completed' ? 'check-circle' : ($task->status === 'in_progress' ? 'clock' : 'circle') }}" size="19"/></span>
  <div class="tracking-task-copy">
    <strong>{{ $task->title }}</strong>
    <small>{{ __('tracking.status_'.$task->status) }}
      @if($task->due_on) · {{ __('tracking.target') }} {{ \Carbon\Carbon::parse($task->due_on)->translatedFormat('d M Y') }}@endif
    </small>
    @if(\App\Support\TrackingWorkspaceView::isOverdue($task, $today) && !in_array($deliveryStatus,['accepted','delivered'],true))
      <span class="tracking-health tracking-health-risk"><span></span>{{ __('tracking.overdue') }}</span>
    @endif
  </div>
  @if($canWriteTasks)
    <form method="post" action="{{ route('tracking.tasks.update', [$order->reference(), $task->id]) }}" class="tracking-task-edit" data-tracking-status-form>
      @csrf @method('PATCH')
      @if($boardCard)<input type="hidden" name="task_view" value="board">@endif
      <label for="tracking-task-{{ $task->id }}" class="visually-hidden">{{ __('tracking.task_status') }}</label>
      <select id="tracking-task-{{ $task->id }}" name="status">
        @foreach(\App\Support\TrackingWorkspaceView::TASK_STAGES as $key)
          <option value="{{ $key }}" @selected($task->status === $key)>{{ __('tracking.status_'.$key) }}</option>
        @endforeach
      </select>
      <button class="btn subtle compact" type="submit">{{ __('tracking.save') }}</button>
    </form>
  @elseif(!$boardCard)
    <span class="tracking-state tracking-state-{{ $task->status }}">{{ __('tracking.status_'.$task->status) }}</span>
  @endif
</div>
