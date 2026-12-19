@extends('layouts.dashboard')
@section('title','Platform Automation Center')
@push('head')
  <link rel="stylesheet" href="{{ asset('css/role-dashboard-overview.css') }}?v=2">
  <link rel="stylesheet" href="{{ asset('css/product-launch-readiness.css') }}?v=1">
@endpush
@section('content')
<div class="container inner-page role-dashboard">
  <div class="page-intro"><h1>Platform Automation Center</h1><p>Review recent execution observations from the existing Bambodia scheduler.</p></div>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Scheduler monitoring</h2><a class="btn subtle" href="{{ route('dashboard') }}">Back to overview</a></div>
    @if(!$automation['available'])
      <p class="launch-note">The observation store is unavailable. This does not establish whether scheduled tasks are healthy.</p>
    @else
      @php
        $rows=collect($automation['rows']);
        $date=fn($value)=>$value ? \Carbon\CarbonImmutable::createFromTimestamp($value,config('app.timezone'))->format('d M Y H:i:s') : '—';
      @endphp
      <div class="launch-metrics">
        <div class="launch-metric"><span>Monitored scheduled tasks</span><strong>{{ $rows->count() }}</strong></div>
        <div class="launch-metric"><span>Last observed successful exit</span><strong>{{ $rows->where('status','Last exit successful')->count() }}</strong></div>
        <div class="launch-metric"><span>Failed or stale observation</span><strong>{{ $rows->whereIn('status',['Last exit failed','Stale observation'])->count() }}</strong></div>
        <div class="launch-metric"><span>Latest recorded task start</span><strong>{{ $date($automation['latest_start']) }}</strong></div>
      </div>
      <div class="table-scroll"><table class="data-table"><thead><tr><th>Scheduled task</th><th>Cadence</th><th>Observation</th><th>Started</th><th>Successful exit</th><th>Failed exit</th></tr></thead><tbody>
      @foreach($rows as $row)<tr><th scope="row">{{ $row['label'] }}<br><small>{{ ucfirst($row['group']) }}</small></th><td>{{ $row['cadence'] }}</td><td>{{ $row['status'] }}</td><td>{{ $date($row['started']) }}</td><td>{{ $date($row['success']) }}</td><td>{{ $date($row['failed']) }}</td></tr>@endforeach
      </tbody></table></div>
      <p class="launch-note text-muted">Times use {{ config('app.timezone') }}. Observations are retained for up to 30 days; no previous executions are reconstructed. A stale observation indicates missing recent telemetry, not proof of job failure. A successful process exit is not confirmation of provider, delivery, payment or backup health.</p>
    @endif
    <p class="launch-note">Monitoring is read-only, captures no command output, and does not alter job cadence, credentials, payment settings, campaign settings or feature controls. Jobs remain under the existing scheduler and approved workflows.</p>
  </section>
</div>
@endsection
