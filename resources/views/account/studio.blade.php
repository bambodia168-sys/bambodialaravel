@extends('layouts.workspace')
@section('workspace','creator')
@section('title','Creator Studio')
@push('head')
  <link rel="stylesheet" href="{{ asset('css/creator-studio-analytics.css') }}?v=3">
  <link rel="stylesheet" href="{{ asset('css/product-launch-readiness.css') }}?v=1">
  <script defer src="{{ asset('js/creator-studio-analytics.js') }}?v=1"></script>
@endpush
@section('content')
<div class="container inner-page studio-dashboard">
  @include('account.partials.studio-performance')

  <div class="workspace-overview-grid" aria-label="Your creator activity">
    <x-workspace-metric label="Approved listings" :value="$stats['published']" icon="check" :href="route('studio.listings')" action="View listings"/>
    <x-workspace-metric label="Pending review" :value="$stats['pending']" icon="clipboard-check" :href="route('studio.listings')" action="Review status"/>
    <x-workspace-metric label="Drafts and rejections" :value="$stats['drafts']" icon="edit" :href="route('studio.listings')" action="Edit submissions"/>
    <x-workspace-metric label="Digital products" :value="$stats['products']" icon="package" :href="route('studio.products.index')" action="Manage products"/>
  </div>

  <section class="panel launch-panel" aria-labelledby="creator-readiness">
    <div class="panel-head"><div><h2 id="creator-readiness">Creator readiness checklist</h2><p>Review your own recorded profile and listing milestones.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Milestone</th><th>Current state</th><th>Next action</th></tr></thead><tbody>
      @foreach($creatorReadiness['milestones'] as $step)
        <tr><th scope="row">{{ $step['label'] }}</th><td>{{ $step['done'] ? 'Complete' : 'Needs attention' }}</td><td><a class="btn subtle compact" href="{{ route($step['route']) }}">{{ $step['action'] }}</a></td></tr>
      @endforeach
    </tbody></table></div>
    @if($creatorReadiness['products'])
      <div class="panel-head"><h3>Recent product launch checks</h3><a class="btn subtle compact" href="{{ route('studio.products.index') }}">Manage products</a></div>
      <div class="table-scroll"><table class="data-table"><thead><tr><th>Product</th><th>Recorded release checks</th></tr></thead><tbody>
        @foreach($creatorReadiness['products'] as $product)
          <tr><th scope="row">{{ $product['title'] }}</th><td>{{ $product['state'] }}@if($product['blockers'])<ul>@foreach($product['blockers'] as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>@endif</td></tr>
        @endforeach
      </tbody></table></div>
      <p class="launch-note text-muted">Up to five of your most recent draft, rejected or review-queue products. These are recorded checks, not a file-integrity or checkout certification.</p>
    @endif
    <p class="launch-note text-muted">Profile visibility is your choice. Completing the checklist does not automatically publish a profile, approve a listing or bypass any release checks.</p>
  </section>

  <section class="workspace-overview-block" aria-labelledby="creator-actions">
    <div class="workspace-section-head"><div><h2 id="creator-actions">Manage your work</h2>
      <p>Only your creator-owned resources are available here.</p></div></div>
    <div class="workspace-quick-actions">
      @if(\App\Models\FeatureFlag::isEnabled('creator_submissions'))
        <a class="btn primary" href="{{ route('builder', ['type'=>'product']) }}"><x-icon name="plus" size="17"/> Open Builder</a>
      @endif
      <a class="btn primary" href="{{ route('studio.products.index') }}"><x-icon name="package" size="17"/> Product Manager &amp; Releases</a>
      <a class="btn subtle" href="{{ route('studio.licenses.index') }}"><x-icon name="key-round" size="17"/> Product Licenses</a>
      <a class="btn subtle" href="{{ route('studio.listings') }}"><x-icon name="layers" size="17"/> Listings &amp; Services</a>
      <a class="btn subtle" href="{{ route('studio.media.index') }}"><x-icon name="image" size="17"/> Media Library</a>
      <a class="btn subtle" href="{{ route('studio.profile.edit') }}"><x-icon name="user" size="17"/> Creator Profile</a>
      <a class="btn subtle" href="{{ route('contracts.index') }}"><x-icon name="file-check" size="17"/> Contracts</a>
      @if($user->role==='freelancer')
        <a class="btn subtle" href="{{ route('jobs.applied') }}"><x-icon name="send" size="17"/> My Proposals</a>
        <a class="btn subtle" href="{{ route('resume.edit') }}"><x-icon name="file-text" size="17"/> Resume Builder</a>
      @endif
    </div>
  </section>

  <div class="workspace-overview-columns">
    <section class="panel" aria-labelledby="creator-recent">
      <div class="panel-head"><div><h2 id="creator-recent">Your recent submissions</h2>
        <p>Publication status is taken from your own listings.</p></div>
        <a class="btn subtle compact" href="{{ route('studio.listings') }}">View all</a></div>
      <div class="workspace-overview-list">
        @forelse($recentListings as $listing)
          <a class="workspace-overview-row" href="{{ $listing->builderUrl() }}">
            <span class="workspace-overview-row-main"><strong>{{ $listing->title }}</strong>
            <small>{{ ucfirst($listing->type) }} · {{ ucfirst($listing->status) }}</small></span>
            <span class="workspace-overview-row-action">Manage</span>
          </a>
        @empty<p class="workspace-overview-empty">Your submitted listings will appear here.</p>
        @endforelse
      </div>
    </section>
    <section class="panel" aria-labelledby="creator-messages">
      <div class="panel-head"><div><h2 id="creator-messages">Open client conversations</h2>
        <p>Private inquiries assigned to your creator account.</p></div>
        <a class="btn subtle compact" href="{{ route('studio.inquiries') }}">View all</a></div>
      <div class="workspace-overview-list">
        @forelse($openInquiries as $inquiry)
          <a class="workspace-overview-row" href="{{ route('inquiries.show',$inquiry) }}">
            <span class="workspace-overview-row-main"><strong>{{ $inquiry->subject }}</strong>
            <small>Open inquiry · {{ $inquiry->updated_at->format('d M Y') }}</small></span>
            <span class="workspace-overview-row-action">Reply</span>
          </a>
        @empty<p class="workspace-overview-empty">No client inquiries are currently open.</p>
        @endforelse
      </div>
    </section>
  </div>
  @include('account.partials.studio-projects')
  @include('account.partials.studio-tracking')
</div>
@endsection
