<div class="tracking-report-grid" data-tracking-report>
  <section class="tracking-report-card">
    <h3>{{ __('tracking.delivery_breakdown') }}</h3>
    @foreach($stages as $stage)
      @php $count = $projects->where('stage', $stage)->count(); @endphp
      <div class="tracking-report-row"><span>{{ __('tracking.status_'.$stage) }}</span><strong>{{ $count }}</strong>
        <progress value="{{ $count }}" max="{{ max(1,$projects->count()) }}" aria-label="{{ __('tracking.status_'.$stage) }}"></progress>
      </div>
    @endforeach
  </section>
  <section class="tracking-report-card">
    <h3>{{ __('tracking.task_completion') }}</h3>
    <div class="tracking-report-value">{{ $doneCount }}<small>/{{ $taskCount }}</small></div>
    <progress value="{{ $doneCount }}" max="{{ max(1,$taskCount) }}" aria-label="{{ __('tracking.task_completion') }}"></progress>
    <div class="tracking-report-stat"><span>{{ __('tracking.overdue_tasks') }}</span><strong>{{ $overdueCount }}</strong></div>
    <div class="tracking-report-stat"><span>{{ __('tracking.status_delivered') }}</span><strong>{{ $reviewCount }}</strong></div>
    <div class="tracking-report-stat"><span>{{ __('tracking.at_risk') }}</span><strong>{{ $riskCount }}</strong></div>
    <p class="tracking-view-note">{{ __('tracking.report_note') }}</p>
  </section>
  <section class="tracking-report-card tracking-report-wide">
    <h3><x-icon name="target" size="19"/> {{ __('tracking.next_actions') }}</h3>
    @if($riskCount)
      <p>{{ __('tracking.recommend_risk', ['count'=>$riskCount]) }}</p>
      <ul class="tracking-guidance-list">
        @foreach($projects->where('risk', true) as $project)
          <li><a href="{{ route('tracking.orders.show', $project['order']->reference()) }}">{{ $project['order']->listing_title }}</a></li>
        @endforeach
      </ul>
    @endif
    @if($reviewCount)<p>{{ __('tracking.recommend_review', ['count'=>$reviewCount]) }}</p>@endif
    @if($projects->where('stage','awaiting_requirements')->isNotEmpty())<p>{{ __('tracking.recommend_brief') }}</p>@endif
    @if(!$riskCount && !$reviewCount && !$projects->where('stage','awaiting_requirements')->count())<p>{{ __('tracking.recommend_clear') }}</p>@endif
    <small>{{ __('tracking.guidance_note') }}</small>
  </section>
</div>
