@php
  $monthEvents = $events->filter(fn($event) => substr($event['date'], 0, 7) === $month->format('Y-m'));
  $byDay = $monthEvents->groupBy('date');
  $offset = $month->dayOfWeekIso - 1;
  $previous = $month->subMonth();
  $next = $month->addMonth();
  $anchor = $showProject ? null : 'tracking-tasks';
@endphp
<div class="tracking-calendar" data-tracking-calendar>
  <div class="tracking-calendar-head">
    <h3>{{ $month->locale(app()->getLocale())->translatedFormat('F Y') }}</h3>
    <div class="tracking-calendar-controls">
      @if($previous->year >= 2000)
        <a class="btn subtle compact" href="{{ route($calendarRoute, array_merge($calendarParams,['month'=>$previous->format('Y-m')]), true).($anchor ? '#'.$anchor : '') }}" aria-label="{{ __('tracking.previous_month') }}"><x-icon name="chevron-left" size="18"/></a>
      @endif
      <a class="btn subtle compact" href="{{ route($calendarRoute, array_merge($calendarParams,['month'=>now()->format('Y-m')]), true).($anchor ? '#'.$anchor : '') }}">{{ __('tracking.today') }}</a>
      @if($next->year <= 2099)
        <a class="btn subtle compact" href="{{ route($calendarRoute, array_merge($calendarParams,['month'=>$next->format('Y-m')]), true).($anchor ? '#'.$anchor : '') }}" aria-label="{{ __('tracking.next_month') }}"><x-icon name="chevron-right" size="18"/></a>
      @endif
    </div>
  </div>
  <table class="tracking-calendar-table">
    <caption class="visually-hidden">{{ __('tracking.calendar_dates') }}</caption>
    <thead><tr>@foreach(['mon','tue','wed','thu','fri','sat','sun'] as $day)<th scope="col">{{ __('tracking.day_'.$day) }}</th>@endforeach</tr></thead>
    <tbody>
      @for($row=0; $row<ceil(($offset + $month->daysInMonth)/7); $row++)
        <tr>
          @for($col=0; $col<7; $col++)
            @php
              $day = $row*7+$col-$offset+1;
              $inMonth = $day>=1 && $day<=$month->daysInMonth;
              $date = $inMonth ? $month->addDays($day-1)->toDateString() : null;
              $count = $inMonth ? $byDay->get($date, collect())->count() : 0;
            @endphp
            <td @class(['tracking-calendar-blank'=>!$inMonth, 'tracking-calendar-today'=>$date===$today, 'tracking-calendar-event'=>$count>0])>
              @if($inMonth)<time datetime="{{ $date }}">{{ $day }}</time>@endif
              @if($count)<span class="tracking-calendar-count" aria-label="{{ __('tracking.dated_events', ['count'=>$count]) }}">{{ $count }}</span>@endif
            </td>
          @endfor
        </tr>
      @endfor
    </tbody>
  </table>
  <p class="tracking-view-note">{{ __('tracking.calendar_note') }}</p>
  @include('tracking.partials.deadlines', ['deadlineEvents'=>$monthEvents])
</div>
