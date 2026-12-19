@extends('layouts.dashboard')
@section('title','Marketplace Intelligence Center')
@push('head')
  <link rel="stylesheet" href="{{ asset('css/role-dashboard-overview.css') }}?v=2">
  <link rel="stylesheet" href="{{ asset('css/admin-dashboard-filters.css') }}?v=1">
  <link rel="stylesheet" href="{{ asset('css/product-launch-readiness.css') }}?v=1">
@endpush
@section('content')
<div class="container inner-page role-dashboard">
  <div class="page-intro"><h1>Marketplace Intelligence Center</h1><p>Understand public catalog coverage, recorded customer interest and search outcomes.</p></div>
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Reporting scope</h2><a class="btn subtle" href="{{ route('dashboard') }}">Back to overview</a></div>
    <div class="launch-links" role="group" aria-label="Marketplace type">
      @foreach(\App\Support\AdminDashboardFilters::TYPES as $key=>$label)
        <a class="btn {{ $filters->type===$key ? 'primary' : 'subtle' }}" @if($filters->type===$key) aria-current="true" @endif href="{{ route('dashboard',['tab'=>'marketplace-intelligence','type'=>$key,'period'=>$filters->period]) }}">{{ $label }}</a>
      @endforeach
    </div>
    <div class="launch-links" role="group" aria-label="Reporting period">
      @foreach(\App\Support\AdminDashboardFilters::PERIODS as $key=>$label)
        <a class="btn {{ $filters->period===$key ? 'primary' : 'subtle' }}" @if($filters->period===$key) aria-current="true" @endif href="{{ route('dashboard',['tab'=>'marketplace-intelligence','type'=>$filters->type,'period'=>$key]) }}">{{ $label }}</a>
      @endforeach
      <span class="text-muted">{{ $filters->rangeLabel() }}</span>
    </div>
    <div class="launch-metrics">
      @foreach(['public'=>'Public listings today','creators'=>'Distinct creators with public listings','saves'=>'Saved records created in period','inquiries'=>'Inquiry records created in period'] as $key=>$label)
        <div class="launch-metric"><span>{{ $label }}</span><strong>{{ number_format($insights[$key]) }}</strong></div>
      @endforeach
    </div>
    <p class="launch-note text-muted">Inventory is a current snapshot. Saved records and inquiries count creation within the period for currently public listings; removed saves and delisted listings are not counted. Neither is a unique visitor count.</p>
  </section>
  <section class="panel launch-panel" aria-labelledby="demand-by-type">
    <div class="panel-head"><h2 id="demand-by-type">Supply and observed interest</h2></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Listing type</th><th>Public listings</th><th>Creators</th><th>Saved records</th><th>Inquiries</th></tr></thead><tbody>
      @foreach($insights['rows'] as $type=>$row)
        <tr><th scope="row">{{ \App\Support\AdminDashboardFilters::TYPES[$type] }}</th><td>{{ $row['public'] }}</td><td>{{ $row['creators'] }}</td><td>{{ $row['saves'] }}</td><td>{{ $row['inquiries'] }}</td></tr>
      @endforeach
    </tbody></table></div>
  </section>
  @php
    $search=$insights['search'];
    $counts=$search['totals'];
    $keywords=$counts['keyword_found']+$counts['keyword_empty'];
    $total=array_sum($counts);
  @endphp
  <section class="panel launch-panel" aria-labelledby="search-outcomes-title">
    <div class="panel-head"><h2 id="search-outcomes-title">Search outcomes</h2><span class="text-muted">{{ $search['range'] }}</span></div>
    @if(!$search['available'])
      <p class="launch-note">Search telemetry is currently unavailable on this cache configuration.</p>
    @elseif($total===0)
      <p class="launch-note">No retained search measurements in this scope yet. Counters begin after deployment and are not reconstructed from past requests.</p>
    @else
      <div class="launch-metrics">
        <div class="launch-metric"><span>Observed search requests</span><strong>{{ number_format($total) }}</strong></div>
        <div class="launch-metric"><span>Keyword requests</span><strong>{{ number_format($keywords) }}</strong></div>
        <div class="launch-metric"><span>Keyword requests with no results</span><strong>{{ number_format($counts['keyword_empty']) }}</strong></div>
        <div class="launch-metric"><span>Keyword no-result rate</span><strong>{{ $keywords ? number_format(100*$counts['keyword_empty']/$keywords,1).'%' : '—' }}</strong></div>
      </div>
      <div class="table-scroll"><table class="data-table"><thead><tr><th>Search scope</th><th>Keyword: results</th><th>Keyword: no results</th><th>Browse: results</th><th>Browse: no results</th></tr></thead><tbody>
        @foreach($search['rows'] as $type=>$row)<tr><th scope="row">{{ $type==='all' ? 'All-type search' : \App\Support\AdminDashboardFilters::TYPES[$type] }}</th><td>{{ $row['keyword_found'] }}</td><td>{{ $row['keyword_empty'] }}</td><td>{{ $row['browse_found'] }}</td><td>{{ $row['browse_empty'] }}</td></tr>@endforeach
      </tbody></table></div>
    @endif
    <p class="launch-note text-muted">Best-effort, first-page GET requests processed by the application, including automated traffic. Cache-served requests may be absent. Fixed daily counters use an atomic cache store (Redis or database), with a bounded ring of daily slots and a reporting window of at most {{ $search['retention_days'] }} days. Expired slots are excluded and reused; cache clearing may reset counts. No search text, IP address, customer, session, cookie or device identifier is stored by these counters; unscoped searches are not attributed to an individual type.</p>
  </section>
  @if($insights['orders'] !== null)
    @include('dashboard.partials.marketplace-intelligence',['marketplaceIntelligence'=>$insights['orders']])
  @endif
  <section class="panel launch-panel">
    <div class="panel-head"><h2>Category coverage</h2><span class="text-muted">Up to 12 active categories with the smallest public inventory</span></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Category</th><th>Type</th><th>Direct public listings</th></tr></thead><tbody>
      @forelse($insights['categories'] as $category)
        <tr><td>{{ $category->name }}</td><td>{{ \App\Support\AdminDashboardFilters::TYPES[$category->type] }}</td><td>{{ $category->listings_count }}</td></tr>
      @empty<tr><td colspan="3" class="empty-cell">No active categories in this scope.</td></tr>@endforelse
    </tbody></table></div>
    <p class="launch-note text-muted">Counts directly assigned listings, not child-category totals or evidence of demand. Review categories before deciding to recruit or publish more inventory.</p>
  </section>
</div>
@endsection
