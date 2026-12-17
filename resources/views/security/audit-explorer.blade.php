<section class="panel" style="margin-top:20px">
  <div class="panel-head">
    <div><h2>Access audit <span class="count">{{ $events->total() }}</span></h2><p>IP addresses are not stored in raw form in this audit ledger; fingerprints rotate daily.</p></div>
    <a class="btn subtle" href="{{ route('security.index',['section'=>'audit']) }}">Reset filters</a>
  </div>
  @if($evidence)
    <div style="padding:0 22px 18px">
      <h3>Alert evidence window</h3>
      <p>{{ $evidence->rule_name }} · {{ $evidence->event }} · {{ $evidence->observed_from->format('d M Y H:i:s') }} – {{ $evidence->observed_until->format('d M Y H:i:s') }}</p>
      <p class="hint">The alert recorded {{ number_format($evidence->observed_count) }} matching events. This query displays currently retained matching audit records; older records may have expired.</p>
      <a class="btn subtle" href="{{ route('security.index',['section'=>'alerts','alert'=>$evidence->id]) }}">Back to alert</a>
    </div>
  @else
    <form method="get" action="{{ route('security.index') }}" class="user-manager-filters" style="padding:0 22px 18px" aria-label="Audit filters">
      <input type="hidden" name="section" value="audit">
      <select name="event" class="table-select" aria-label="Filter security event">
        <option value="">All events</option>
        @foreach($availableEvents as $type)
          <option value="{{ $type }}" @selected($eventFilter === $type)>{{ str_replace('.', ' / ', $type) }}</option>
        @endforeach
      </select>
      <select name="category" aria-label="Audit category">
        <option value="">All categories</option>
        @foreach($categories as $key=>$label)<option value="{{ $key }}" @selected($category===$key)>{{ $label }}</option>@endforeach
      </select>
      <select name="period" aria-label="Audit period">
        @foreach($periods as $key=>$label)<option value="{{ $key }}" @selected($period===(string)$key)>{{ $label }}</option>@endforeach
      </select>
      <select name="actor" aria-label="Audit actor">
        @foreach(['all'=>'All actors','authenticated'=>'Known account','anonymous'=>'No recorded actor'] as $key=>$label)
          <option value="{{ $key }}" @selected($actorFilter===$key)>{{ $label }}</option>
        @endforeach
      </select>
      <input name="public_id" inputmode="numeric" type="search" maxlength="8" pattern="[0-9]{8}" aria-label="Account public ID" placeholder="Public ID (optional)" value="{{ $publicId }}">
      <button class="btn primary compact" type="submit">Apply filters</button>
    </form>
  @endif
  <div class="table-scroll"><table class="data-table"><thead><tr><th>Time</th><th>Recorded event</th><th>Account</th><th>Public ID</th><th>Daily network fingerprint</th></tr></thead><tbody>
    @forelse($events as $event)
      <tr><td>{{ $event->created_at->format('d M Y H:i:s') }}</td><td><strong>{{ str_replace('.', ' / ', $event->event) }}</strong></td><td>{{ $event->actor?->name ?? 'No recorded actor' }}</td><td class="mono">{{ $event->actor?->public_id ?? '—' }}</td><td class="mono">{{ $event->ip_fingerprint ?? '—' }}</td></tr>
    @empty
      <tr><td class="empty-cell" colspan="5">No events were recorded for this filter.</td></tr>
    @endforelse
  </tbody></table></div>
  <x-pagination :paginator="$events"/>
</section>
