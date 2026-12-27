<form class="tracking-form tracking-admin-form" method="post" action="{{ $task ? route('dashboard.tracking.tasks.update',[$order->reference(),$task->id]) : route('dashboard.tracking.tasks.store',$order->reference()) }}">
  @csrf
  @if($task) @method('PATCH') @endif
  <label class="tracking-admin-span">{{ __('tracking_admin.task_title') }}<input name="title" required minlength="5" maxlength="180" value="{{ $task?->title }}"></label>
  <label>{{ __('tracking_admin.task_status') }}<select name="status" required>
    @foreach(\App\Support\ProjectTrackingManagement::TASK_STATUSES as $status)
      <option value="{{ $status }}" @selected(($task?->status??'planned')===$status)>{{ __('tracking.status_'.$status) }}</option>
    @endforeach
  </select></label>
  <label>{{ __('tracking_admin.due_on') }}<input type="date" name="due_on" min="2000-01-01" max="2099-12-31" value="{{ $task?->due_on }}"></label>
  <button class="btn primary" type="submit">{{ $task ? __('tracking_admin.save') : __('tracking_admin.add_task') }}</button>
</form>
