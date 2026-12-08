@extends('layouts.dashboard')
@section('title','Listings')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Listings</h1><p>Choose a public Bambodia listing to promote on connected Pages.</p></div><a class="btn primary" href="{{ route('dashboard.social-media.create') }}"><x-icon name="edit" size="17"/> Create Post</a></div>
<section class="panel smm-panel">
<form method="get" class="smm-filter"><label for="smm-listings-q" class="sr-only">Search listings</label><input id="smm-listings-q" name="q" maxlength="100" value="{{ $filters['q'] }}" placeholder="Search title or listing ID"><label for="smm-listings-type" class="sr-only">Listing type</label><select id="smm-listings-type" name="type"><option value="">All listing types</option>@foreach(\App\Support\SocialMedia\ListingContent::TYPES as $key=>$label)<option value="{{ $key }}" @selected($filters['type']===$key)>{{ $label }}</option>@endforeach</select><button type="submit" class="btn subtle">Search</button><a class="btn subtle" href="{{ route('dashboard.social-media.listings') }}">Reset</a></form>
<div class="smm-listing-grid">
@forelse($result['items'] as $item)
<article class="smm-listing-card">
@if($item['image'])<img src="{{ $item['image'] }}" alt="" loading="lazy">@else<div class="smm-listing-placeholder"><x-icon name="package" size="28"/></div>@endif
<div class="smm-listing-info"><small class="text-muted">{{ $item['type_label'] }} · {{ $item['public_id'] }}</small><h2>{{ $item['title'] }}</h2><p>{{ $item['description'] }}</p><div class="smm-actions"><a class="btn primary" href="{{ $item['compose_url'] }}"><x-icon name="edit" size="16"/> Create post</a><a class="btn subtle" href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer">View listing</a>@if(config('telegram_listings.enabled') && \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish'))<a class="btn subtle" href="{{ route('dashboard.social-media.listings.telegram.preview',['type'=>$item['type'],'publicId'=>$item['public_id']]) }}"><x-icon name="social-telegram" size="20"/> Telegram</a>@endif</div></div>
</article>
@empty<p class="text-muted">No eligible listings on this page. Try another search or listing type.</p>@endforelse
</div>
<div class="smm-actions">
@if($filters['page']>1)<a class="btn subtle" href="{{ route('dashboard.social-media.listings',array_merge($filters,['page'=>$filters['page']-1])) }}">Previous</a>@endif
<span>Page {{ $filters['page'] }}</span>
@if($result['has_more']&&$filters['page']<10000)<a class="btn subtle" href="{{ route('dashboard.social-media.listings',array_merge($filters,['page'=>$filters['page']+1])) }}">Next</a>@endif
</div>
</section>
@endsection
