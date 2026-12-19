@extends('layouts.dashboard')
@section('title','Customer Growth & Retention Center')
@push('head')
  <link rel="stylesheet" href="{{ asset('css/role-dashboard-overview.css') }}?v=2">
  <link rel="stylesheet" href="{{ asset('css/product-launch-readiness.css') }}?v=1">
@endpush
@section('content')
<div class="container inner-page role-dashboard">
  <div class="page-intro"><h1>Customer Growth &amp; Retention Center</h1><p>Measure customer registrations, account activation and observed repeat purchasing using existing platform records.</p></div>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Customer account overview</h2><a class="btn subtle" href="{{ route('dashboard') }}">Back to overview</a></div>
    <div class="launch-links" role="group" aria-label="Reporting period">
      @foreach(\App\Support\AdminDashboardFilters::PERIODS as $key=>$label)
        <a class="btn {{ $filters->period===$key ? 'primary' : 'subtle' }}" @if($filters->period===$key) aria-current="true" @endif href="{{ route('dashboard',['tab'=>'customer-growth','period'=>$key]) }}">{{ $label }}</a>
      @endforeach
      <span class="text-muted">{{ $filters->rangeLabel() }}</span>
    </div>
    <div class="launch-metrics">
      @foreach(['accounts'=>'Customer and subscriber accounts','active'=>'Active accounts today','verified'=>'Active email-verified accounts today','registered'=>'Registrations in period','activated'=>'Registrations now active and verified'] as $key=>$label)
        <div class="launch-metric"><span>{{ $label }}</span><strong>{{ number_format($growth[$key]) }}</strong></div>
      @endforeach
      <div class="launch-metric"><span>Registration activation share</span><strong>{{ $growth['activation_rate'] === null ? '—' : number_format($growth['activation_rate'],1).'%' }}</strong></div>
    </div>
    <p class="launch-note text-muted">All marketplace types combined. Roles, active status and verification are current snapshots, not historical status transitions. Activation share is the proportion of registrations in the period currently active and email verified.</p>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Current role</th><th>Accounts today</th></tr></thead><tbody>
      <tr><th scope="row">Customer</th><td>{{ number_format($growth['roles']['customer']) }}</td></tr>
      <tr><th scope="row">Subscriber</th><td>{{ number_format($growth['roles']['subscriber']) }}</td></tr>
    </tbody></table></div>
  </section>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Registration trend</h2><span class="text-muted">{{ $growth['trend']['interval'] }}</span></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Period starting</th><th>Registrations</th></tr></thead><tbody>
      @foreach($growth['trend']['buckets'] as $bucket)
        <tr><th scope="row">{{ $bucket['label'] }}</th><td>{{ number_format($bucket['count']) }}</td></tr>
      @endforeach
    </tbody></table></div>
  </section>
  @if($growth['buyers'] !== null)
    <section class="panel launch-panel">
      <div class="panel-head"><h2>Buyer retention</h2><a class="btn subtle" href="{{ route('dashboard.orders.index',['status'=>'completed']) }}">View marketplace orders</a></div>
      <div class="launch-metrics">
        @foreach(['buyers'=>'Distinct purchasing accounts','orders'=>'Verified completed orders','first_time'=>'First-time purchasing accounts','returning'=>'Returning purchasing accounts','repeat_in_period'=>'Accounts with two or more completed orders in period'] as $key=>$label)
          <div class="launch-metric"><span>{{ $label }}</span><strong>{{ number_format($growth['buyers'][$key]) }}</strong></div>
        @endforeach
        @foreach(['returning_share'=>'Returning buyer share','repeat_share'=>'In-period repeat purchase share'] as $key=>$label)
          <div class="launch-metric"><span>{{ $label }}</span><strong>{{ $growth['buyers'][$key] === null ? '—' : number_format($growth['buyers'][$key],1).'%' }}</strong></div>
        @endforeach
      </div>
      <p class="launch-note text-muted">Purchases are currently completed orders with a verified paid attempt and a recorded completion date, using current customer/subscriber roles. Refunded or cancelled orders are excluded. Returning buyers have a qualifying order completed before the selected period; shares use distinct buyers in the period as the denominator. These are not churn or revenue estimates.</p>
    </section>
  @endif
  @if($growth['marketing'] !== null)
    <section class="panel launch-panel">
      <div class="panel-head"><h2>Consent-qualified audience and reminder health</h2></div>
      <div class="launch-metrics">
        <div class="launch-metric"><span>Active verified customers / subscribers opted in today</span><strong>{{ number_format($growth['marketing']['reachable']) }}</strong></div>
        <div class="launch-metric"><span>Configured email transport</span><strong>{{ $growth['marketing']['delivery_ready'] ? 'Configured' : 'Not ready' }}</strong></div>
      </div>
      <div class="table-scroll"><table class="data-table"><thead><tr><th>Reminder</th><th>Current template</th><th>Queued</th><th>Sending</th><th>Sent</th><th>Failed</th><th>Skipped</th></tr></thead><tbody>
        @foreach($growth['marketing']['rows'] as $row)<tr><th scope="row">{{ $row['label'] }}</th><td>{{ $row['enabled'] ? 'Enabled' : 'Disabled' }}</td>@foreach(['queued','sending','sent','failed','skipped'] as $status)<td>{{ number_format($row[$status]) }}</td>@endforeach</tr>@endforeach
      </tbody></table></div>
      <p class="launch-note text-muted">Reminder records created within the period for current customer/subscriber accounts, grouped by their current state. Sent means accepted by the configured transport, not opened or delivered to an inbox. This report is read-only; no emails are queued, no template settings are changed, and no consent is modified.</p>
    </section>
  @endif
</div>
@endsection
