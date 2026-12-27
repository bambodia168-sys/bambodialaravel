<section class="tracking-panel" id="tracking-resources" aria-labelledby="tracking-resources-title">
  <div class="tracking-panel-heading">
    <div><h2 id="tracking-resources-title">{{ __('tracking.development') }}</h2><p>{{ __('tracking.resource_note') }}</p></div>
    <span class="tracking-count"><strong>{{ $resources->count() }}</strong><small>{{ __('tracking.references') }}</small></span>
  </div>
  @foreach(\App\Http\Controllers\ProjectTrackingController::RESOURCE_KINDS as $kind)
    @php $group = $resources->where('kind', $kind); @endphp
    @if($group->isNotEmpty())
      <section class="tracking-resource-group">
        <h3>{{ __('tracking.resource_'.$kind) }}</h3>
        @foreach($group as $resource)
          <article class="tracking-resource-row">
            <div>
              <a href="{{ $resource->url }}" target="_blank" rel="noopener noreferrer">{{ $resource->title }} <x-icon name="chevron-right" size="14"/></a>
              <small>{{ parse_url($resource->url, PHP_URL_HOST) }} · {{ __('tracking.manual_status') }} · {{ \Carbon\Carbon::parse($resource->created_at)->translatedFormat('d M Y') }}</small>
              @if($kind === 'performance')
                <small>{{ __('tracking.measured_on') }}: {{ $resource->measured_on }}</small>
                <dl class="tracking-vitals">
                  @foreach(['performance_score'=>'score', 'lcp_ms'=>'LCP', 'tbt_ms'=>'TBT', 'ttfb_ms'=>'TTFB'] as $field=>$label)
                    @if($resource->$field !== null)
                      <div><dt>{{ $label === 'score' ? __('tracking.performance_score') : $label }}</dt><dd>{{ number_format($resource->$field) }}{{ $label === 'score' ? '%' : ' ms' }}</dd></div>
                    @endif
                  @endforeach
                </dl>
              @endif
            </div>
            <div class="tracking-resource-actions">
              <span class="tracking-state tracking-state-{{ $resource->status }}">{{ __('tracking.resource_status_'.$resource->status) }}</span>
              @if($canWriteTasks)
                <form method="post" class="tracking-resource-status" action="{{ route('tracking.resources.update', [$order->reference(), $resource->id]) }}">
                  @csrf @method('PATCH')
                  <label for="resource-status-{{ $resource->id }}" class="visually-hidden">{{ __('tracking.manual_status') }} {{ $resource->title }}</label>
                  <select id="resource-status-{{ $resource->id }}" name="status">
                    @foreach(\App\Http\Controllers\ProjectTrackingController::RESOURCE_STATUSES as $status)
                      <option value="{{ $status }}" @selected($resource->status === $status)>{{ __('tracking.resource_status_'.$status) }}</option>
                    @endforeach
                  </select>
                  <button class="btn subtle compact" type="submit">{{ __('tracking.save') }}</button>
                </form>
                <form method="post" action="{{ route('tracking.resources.destroy', [$order->reference(), $resource->id]) }}">
                  @csrf @method('DELETE')
                  <button class="btn subtle compact" data-track-confirm="{{ __('tracking.remove_confirm') }}" type="submit" aria-label="{{ __('tracking.remove') }} {{ $resource->title }}"><x-icon name="trash-2" size="15"/> {{ __('tracking.remove') }}</button>
                </form>
              @endif
            </div>
          </article>
        @endforeach
      </section>
    @endif
  @endforeach
  @if($resources->isEmpty())<div class="tracking-empty-inline"><x-icon name="terminal" size="25"/><p>{{ __('tracking.no_resources') }}</p></div>@endif
  @if($canWriteTasks && $resources->count() < 40)
    <details class="tracking-details" @if($errors->hasAny(['kind','url','measured_on','performance_score','lcp_ms','tbt_ms','ttfb_ms'])) open @endif>
      <summary><x-icon name="plus" size="17"/> {{ __('tracking.add_reference') }}</summary>
      <form method="post" action="{{ route('tracking.resources.store', $order->reference()) }}" class="tracking-form" data-tracking-resource-form>
        @csrf
        <label for="tracking-resource-kind">{{ __('tracking.type') }}</label>
        <select id="tracking-resource-kind" name="kind" required>
          @foreach(\App\Http\Controllers\ProjectTrackingController::RESOURCE_KINDS as $kind)
            <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ __('tracking.resource_'.$kind) }}</option>
          @endforeach
        </select>
        <label for="tracking-resource-title">{{ __('tracking.reference_title') }}</label>
        <input id="tracking-resource-title" name="title" maxlength="160" required value="{{ old('kind') ? old('title') : '' }}">
        <label for="tracking-resource-url">{{ __('tracking.reference_url') }}</label>
        <input type="url" id="tracking-resource-url" name="url" maxlength="2048" placeholder="https://" required value="{{ old('url') }}">
        <label for="tracking-resource-status">{{ __('tracking.manual_status') }}</label>
        <select id="tracking-resource-status" name="status" required>
          @foreach(\App\Http\Controllers\ProjectTrackingController::RESOURCE_STATUSES as $status)
            <option value="{{ $status }}" @selected(old('status') === $status)>{{ __('tracking.resource_status_'.$status) }}</option>
          @endforeach
        </select>
        <fieldset class="tracking-performance-fields" data-tracking-performance>
          <legend>{{ __('tracking.performance_fields') }}</legend>
          <label for="tracking-measured-on">{{ __('tracking.measured_on') }}</label>
          <input type="date" id="tracking-measured-on" name="measured_on" max="{{ now()->toDateString() }}" value="{{ old('measured_on', now()->toDateString()) }}">
          <div class="tracking-vital-inputs">
            @foreach(['performance_score'=>__('tracking.performance_score').' (%)','lcp_ms'=>'LCP (ms)','tbt_ms'=>'TBT (ms)','ttfb_ms'=>'TTFB (ms)'] as $field=>$label)
              <label for="tracking-{{ $field }}">{{ $label }}<input type="number" id="tracking-{{ $field }}" name="{{ $field }}" min="0" max="{{ $field === 'performance_score' ? 100 : 3600000 }}" step="1" value="{{ old($field) }}"></label>
            @endforeach
          </div>
        </fieldset>
        <small>{{ __('tracking.resource_security') }}</small>
        <button type="submit" class="btn primary"><x-icon name="plus" size="16"/> {{ __('tracking.add_reference') }}</button>
      </form>
    </details>
  @endif
</section>
