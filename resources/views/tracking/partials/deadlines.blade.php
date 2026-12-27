<div class="tracking-deadlines" data-tracking-deadlines>
  @forelse($deadlineEvents->groupBy('date') as $date => $entries)
    <section class="tracking-deadline-group">
      <h3><time datetime="{{ $date }}">{{ \Carbon\Carbon::parse($date)->translatedFormat('d M Y') }}</time></h3>
      <ul>
        @foreach($entries as $event)
          <li>
            <span class="tracking-deadline-marker" aria-hidden="true"></span>
            <div>
              @if($showProject)<a href="{{ $event['url'] }}">{{ $event['title'] }}</a><small>{{ $event['project'] }}</small>
              @else<strong>{{ $event['title'] }}</strong>@endif
            </div>
            <span class="tracking-state tracking-state-{{ $event['status'] }}">{{ __('tracking.status_'.$event['status']) }}</span>
          </li>
        @endforeach
      </ul>
    </section>
  @empty
    <div class="tracking-empty-inline"><x-icon name="calendar" size="26"/><p>{{ __('tracking.no_dated_events') }}</p></div>
  @endforelse
</div>
