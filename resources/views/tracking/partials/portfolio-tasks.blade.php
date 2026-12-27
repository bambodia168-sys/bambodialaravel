<p class="tracking-view-note">{{ __('tracking.portfolio_tasks_note') }}</p>
@if($taskCount)
  <div class="tracking-list-wrap">
    <table class="tracking-list-table" data-tracking-portfolio-tasks>
      <caption class="visually-hidden">{{ __('tracking.views_tasks') }}</caption>
      <thead><tr><th scope="col">{{ __('tracking.tasks') }}</th><th scope="col">{{ __('tracking.project') }}</th><th scope="col">{{ __('tracking.task_status') }}</th><th scope="col">{{ __('tracking.target') }}</th><th scope="col">{{ __('tracking.health') }}</th></tr></thead>
      <tbody>
      @foreach($projects as $project)
        @foreach($project['tasks'] as $task)
          <tr>
            <th scope="row"><a href="{{ route('tracking.orders.show', $project['order']->reference()).'#tracking-tasks' }}">{{ $task->title }}</a></th>
            <td>{{ $project['order']->listing_title }}</td>
            <td><span class="tracking-state tracking-state-{{ $task->status }}">{{ __('tracking.status_'.$task->status) }}</span></td>
            <td>{{ $task->due_on ? \Carbon\Carbon::parse($task->due_on)->translatedFormat('d M Y') : '—' }}</td>
            <td>
              @if(!in_array($project['stage'], ['accepted','delivered'], true) && \App\Support\TrackingWorkspaceView::isOverdue($task,$today))
                <span class="tracking-health tracking-health-risk"><span></span>{{ __('tracking.overdue') }}</span>
              @else — @endif
            </td>
          </tr>
        @endforeach
      @endforeach
      </tbody>
    </table>
  </div>
@else
  <div class="tracking-empty-inline"><x-icon name="clipboard-list" size="25"/><p>{{ __('tracking.empty_tasks') }}</p></div>
@endif
