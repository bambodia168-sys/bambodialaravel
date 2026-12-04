@extends('layouts.dashboard')
@section('title','Social Media Manager')
@section('content')
<div class="page-intro">
 <div><h1>Social Media Manager</h1><p>Manage Facebook and LinkedIn Page posts.</p></div>
 <a class="btn primary" href="{{ route('dashboard.social-media.pages') }}"><x-icon name="link" size="17"/> Connect Page</a>
</div>
@include('dashboard.social-media.styles')
<div class="smm-metrics">
 @foreach(['draft'=>'Drafts','scheduled'=>'Scheduled','published'=>'Published','unconfirmed'=>'Unconfirmed','failed'=>'Failed'] as $key=>$label)
 <a class="panel smm-metric" href="{{ route('dashboard.social-media.posts',['status'=>$key]) }}"><span>{{ $label }}</span><strong>{{ $counts[$key] ?? 0 }}</strong></a>
 @endforeach
</div>
<section class="panel smm-panel"><h2>Connected Pages</h2>
 @forelse($pages as $page)<p class="smm-provider"><x-social-provider-icon :provider="$page->iconProvider()"/> <strong>{{ $page->name }}</strong> <span class="text-muted">{{ $page->providerLabel() }}</span></p>
 @empty<p class="text-muted">No connected Pages yet.</p>@endforelse
 <a class="btn subtle" href="{{ route('dashboard.social-media.pages') }}">Manage Pages</a> <a class="btn subtle" href="{{ route('dashboard.social-media.listings') }}">Browse listings</a></section>
<section class="panel smm-panel"><h2>Recent publication history</h2>
 @include('dashboard.social-media.table')
 <a class="btn subtle" href="{{ route('dashboard.social-media.posts') }}">All posts</a>
</section>
@endsection
