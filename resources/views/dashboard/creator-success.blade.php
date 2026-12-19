@extends('layouts.dashboard')
@section('title','Creator Success Center')
@push('head')
  <link rel="stylesheet" href="{{ asset('css/role-dashboard-overview.css') }}?v=2">
  <link rel="stylesheet" href="{{ asset('css/product-launch-readiness.css') }}?v=1">
@endpush
@section('content')
<div class="container inner-page role-dashboard">
  <div class="page-intro"><h1>Creator Success Center</h1><p>Monitor onboarding, creator profiles and publication readiness across the freelancer marketplace.</p></div>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Creator onboarding and activation</h2><a class="btn subtle" href="{{ route('dashboard') }}">Back to overview</a></div>
    <div class="launch-links" role="group" aria-label="Reporting period">
      @foreach(\App\Support\AdminDashboardFilters::PERIODS as $key=>$label)
        <a class="btn {{ $filters->period===$key ? 'primary' : 'subtle' }}" @if($filters->period===$key) aria-current="true" @endif href="{{ route('dashboard',['tab'=>'creator-success','period'=>$key]) }}">{{ $label }}</a>
      @endforeach
      <span class="text-muted">{{ $filters->rangeLabel() }}</span>
    </div>
    <div class="launch-metrics">
      @foreach(['active'=>'Active freelancers','verified'=>'Email-verified active freelancers','profile_record'=>'Creator profile records','profile_complete'=>'Profiles with headline and biography','public_profiles'=>'Profiles voluntarily made public','creators_with_listings'=>'Freelancers with a public listing'] as $key=>$label)
        <div class="launch-metric"><span>{{ $label }}</span><strong>{{ number_format($success[$key]) }}</strong></div>
      @endforeach
      <div class="launch-metric"><span>Public listing participation</span><strong>{{ $success['creator_listing_share'] === null ? '—' : number_format($success['creator_listing_share'],1).'%' }}</strong></div>
    </div>
    <p class="launch-note text-muted">Current snapshot of active freelancer accounts; excludes administrators. Profile completeness means recorded headline and biography, not approval or identity verification. Public visibility remains optional.</p>
  </section>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Creator application pipeline</h2><a class="btn subtle" href="{{ route('dashboard.creator-applications') }}">Review applications</a></div>
    <div class="launch-metrics">
      <div class="launch-metric"><span>Pending applications today</span><strong>{{ $success['pending_total'] }}</strong></div>
      <div class="launch-metric"><span>Pending with no record update in 7 days</span><strong>{{ $success['pending_older'] }}</strong></div>
    </div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Current decision</th><th>Application records created in period</th></tr></thead><tbody>
      @foreach($success['applications'] as $status=>$count)<tr><th scope="row">{{ ucfirst($status) }}</th><td>{{ $count }}</td></tr>@endforeach
    </tbody></table></div>
    <p class="launch-note text-muted">Application records retain current status, and resubmissions may update an existing record. Counts are not historical decision transitions. Aged pending counts use the last record update, not measured reviewer response time.</p>
  </section>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Creator marketplace participation</h2><a class="btn subtle" href="{{ route('dashboard.products.index',['tab'=>'readiness']) }}">Product launch readiness</a></div>
    <div class="launch-metrics">
      <div class="launch-metric"><span>Draft and rejected listings</span><strong>{{ $success['drafts'] }}</strong></div>
      <div class="launch-metric"><span>Listings in review queues</span><strong>{{ $success['review'] }}</strong></div>
    </div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Marketplace type</th><th>Available public listings today</th></tr></thead><tbody>
      @foreach($success['public_types'] as $type=>$count)<tr><th scope="row">{{ \App\Support\AdminDashboardFilters::TYPES[$type] }}</th><td>{{ $count }}</td></tr>@endforeach
    </tbody></table></div>
    <p class="launch-note text-muted">Listings owned by active freelancers only. No application decision, profile or marketplace status is changed by this report.</p>
  </section>
</div>
@endsection
