@if($project['risk'])
  <span class="tracking-health tracking-health-risk"><span></span>{{ __('tracking.at_risk') }}</span>
@elseif($project['stage'] === 'accepted')
  <span class="tracking-health tracking-health-ok"><span></span>{{ __('tracking.status_completed') }}</span>
@elseif($project['stage'] === 'delivered')
  <span class="tracking-health"><span></span>{{ __('tracking.status_delivered') }}</span>
@elseif($project['target'] || $project['tasks']->contains(fn($task) => $task->due_on && $task->status !== 'completed'))
  <span class="tracking-health tracking-health-ok"><span></span>{{ __('tracking.no_overdue') }}</span>
@else
  <span class="tracking-health"><span></span>{{ __('tracking.no_deadline') }}</span>
@endif
