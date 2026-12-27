<form class="tracking-form tracking-admin-form" method="post" action="{{ $resource ? route('dashboard.tracking.resources.update',[$order->reference(),$resource->id]) : route('dashboard.tracking.resources.store',$order->reference()) }}">
  @csrf
  @if($resource) @method('PATCH') @endif
  <label>{{ __('tracking.reference_title') }}<input name="title" required maxlength="160" value="{{ $resource?->title }}"></label>
  <label>{{ __('tracking.type') }}<select name="kind" required>
    @foreach(\App\Http\Controllers\ProjectTrackingController::RESOURCE_KINDS as $kind)
      <option value="{{ $kind }}" @selected(($resource?->kind??'repository')===$kind)>{{ __('tracking.resource_'.$kind) }}</option>
    @endforeach
  </select></label>
  <label class="tracking-admin-span">{{ __('tracking.reference_url') }}<input name="url" type="url" required maxlength="2048" placeholder="https://" value="{{ $resource?->url }}"></label>
  <label>{{ __('tracking.manual_status') }}<select name="status" required>
    @foreach(\App\Http\Controllers\ProjectTrackingController::RESOURCE_STATUSES as $status)
      <option value="{{ $status }}" @selected(($resource?->status??'reference')===$status)>{{ __('tracking.resource_status_'.$status) }}</option>
    @endforeach
  </select></label>
  <details class="tracking-admin-span" @if($resource?->kind==='performance') open @endif>
    <summary>{{ __('tracking.resource_performance') }}</summary>
    <div class="tracking-admin-form tracking-form tracking-admin-perform">
      <label>{{ __('tracking.measured_on') }}<input type="date" name="measured_on" max="{{ now()->toDateString() }}" value="{{ $resource?->measured_on }}"></label>
      <label>{{ __('tracking.performance_score') }}<input type="number" name="performance_score" min="0" max="100" value="{{ $resource?->performance_score }}"></label>
      @foreach(['lcp_ms'=>'LCP (ms)','tbt_ms'=>'TBT (ms)','ttfb_ms'=>'TTFB (ms)'] as $field=>$label)
        <label>{{ $label }}<input type="number" name="{{ $field }}" min="0" max="3600000" value="{{ $resource?->{$field} }}"></label>
      @endforeach
    </div>
  </details>
  <button class="btn primary" type="submit">{{ $resource ? __('tracking_admin.save') : __('tracking_admin.add_resource') }}</button>
</form>
