@extends('layouts.dashboard')
@section('title','Security Dashboard · Security Center')
@section('content')
<div class="page-intro"><h1>Security Center</h1><p>Monitor recorded security activity, investigate alerts and review access controls.</p></div>
<nav class="panel" aria-label="Security Center sections">
  <div class="panel-head user-manager-heading-actions">
    @foreach($sections as $key=>$label)
      <a href="{{ route('security.index',['section'=>$key]) }}" class="btn {{ $section===$key?'primary':'subtle' }}" @if($section===$key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
  </div>
</nav>
<div class="metrics" style="margin-top:20px">
  <div class="metric"><span><x-icon name="activity"/> Events in past 24 hours</span><strong>{{ number_format($eventsToday) }}</strong></div>
  <div class="metric"><span><x-icon name="shield"/> Failed logins in past 24 hours</span><strong>{{ number_format($failedLoginsToday) }}</strong></div>
  <div class="metric"><span><x-icon name="key"/> Unexpired, non-revoked API tokens</span><strong>{{ number_format($activeTokens) }}</strong></div>
  <div class="metric"><span><x-icon name="alert-triangle"/> Alerts awaiting review</span>
    <strong>{{ number_format($openAlerts) }}</strong><small>{{ number_format($alertsToday) }} generated in the past 24 hours</small>
  </div>
</div>
@if($section==='overview')
  <section class="panel" style="margin-top:20px">
    <div class="panel-head">
      <div><h2>Security signals · last seven calendar days</h2><p>Actual recorded events, by day in the application timezone. Failed attempts do not by themselves establish that an attack occurred.</p></div>
      <a class="btn subtle" href="{{ route('security.index',['section'=>'audit','category'=>'auth','period'=>'7']) }}">Investigate authentication</a>
    </div>
    <div class="table-scroll"><table class="data-table">
      <thead><tr><th>Recorded signal</th>@foreach($signals['days'] as $date=>$counts)<th>{{ \Carbon\Carbon::parse($date)->format('d M') }}</th>@endforeach<th>Total</th></tr></thead>
      <tbody>
        @foreach($signals['types'] as $event=>$label)
          <tr><td><a href="{{ route('security.index',['section'=>'audit','event'=>$event,'period'=>'7']) }}">{{ $label }}</a></td>
            @php $total=0; @endphp
            @foreach($signals['days'] as $counts)
              @php $total+=$counts[$event]; @endphp
              <td>{{ number_format($counts[$event]) }}</td>
            @endforeach
            <td><strong>{{ number_format($total) }}</strong></td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  </section>
@endif
@if(in_array($section,['overview','alerts'],true))
  @include('security.alert-center')
@endif
@if(in_array($section,['overview','audit'],true))
  @include('security.audit-explorer')
@endif
@if($section==='access')
  @include('security.access-posture')
@endif
@endsection
