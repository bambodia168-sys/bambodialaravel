@extends('layouts.dashboard')
@section('title','Short Links')
@section('content')
@include('dashboard.social-media.styles')
<style>
.smm-short-list{display:grid;gap:10px}
.smm-short-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(155px,auto);gap:14px;padding:14px;border:1px solid var(--line);border-radius:10px;background:var(--surface);min-width:0}
.smm-short-row h3{margin:0;font-size:.95rem}
.smm-short-row p{margin:4px 0;overflow-wrap:anywhere}
.smm-short-row .smm-form{gap:8px}
.smm-short-row input[readonly]{width:100%;min-width:0}
.smm-short-row details{min-width:0}
.smm-short-row summary{cursor:pointer;color:var(--text);padding:6px 0}
.smm-short-row summary:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-short-meta{display:grid;gap:5px;align-content:start;min-width:0}
@media(max-width:760px){.smm-short-row{grid-template-columns:minmax(0,1fr)}}
</style>
<div class="page-intro"><div><h1>Short Links</h1><p>Create and manage your branded Bambodia links.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.create') }}">Create Post</a></div>
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
<section class="panel smm-panel">
<h2>Create short link</h2>
@if($canCreate)
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.short-links.store') }}">
@csrf
<label for="short-destination">Destination URL</label>
<input type="url" id="short-destination" name="url" value="{{ old('url') }}" maxlength="2048" placeholder="https://bambodia.com/product" required>
<label><input type="checkbox" name="tracking_enabled" value="1" @checked(old('tracking_enabled'))> Count redirect requests (optional)</label>
<small class="text-muted">Use public Bambodia URLs or approved external domains. Tracking counts requests, not unique people, and may include social media crawlers.</small>
<div class="smm-actions"><button class="btn primary" type="submit"><x-icon name="link" size="17"/> Create link</button></div>
</form>
@else
<p class="text-muted">New link creation is disabled. Existing links can still be reviewed.</p>
@endif
</section>
<section class="panel smm-panel">
<h2>Your short links</h2>
<form class="smm-filter" method="get" action="{{ route('dashboard.social-media.short-links.index') }}">
<label class="sr-only" for="short-search">Search short links</label><input type="search" id="short-search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}" placeholder="Search destination or code">
<label class="sr-only" for="short-status">Link status</label><select id="short-status" name="status"><option value="">All statuses</option><option value="active" @selected(($filters['status']??'')==='active')>Active</option><option value="inactive" @selected(($filters['status']??'')==='inactive')>Inactive</option></select>
<button class="btn subtle" type="submit">Search</button><a class="btn subtle" href="{{ route('dashboard.social-media.short-links.index') }}">Clear</a>
</form>
<p class="text-muted">Destinations and codes cannot be changed or deleted. Links referenced by saved posts are protected. Links shared outside Bambodia cannot be detected; never disable one that has been shared.</p>
<div class="smm-short-list">
@forelse($links as $link)
<article class="smm-short-row">
<div class="smm-form">
<h3><x-icon name="link" size="17"/> {{ $link->code }}</h3>
<p>{{ $link->original_url }}</p>
<label for="short-url-{{ $link->id }}">Short URL</label>
<input id="short-url-{{ $link->id }}" type="text" readonly value="{{ $link->publicUrl() }}">
<div class="smm-actions"><button class="btn subtle" type="button" data-short-copy="short-url-{{ $link->id }}"><x-icon name="copy" size="17"/> Copy</button>
@if($available[$link->id])<a class="btn subtle" href="{{ $link->publicUrl() }}" target="_blank" rel="noopener noreferrer">Open link</a>@endif
</div>
<small class="text-muted">Created {{ $link->created_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') }} (Cambodia)</small>
</div>
<div class="smm-short-meta">
<strong>{{ $link->is_active ? ($available[$link->id] ? 'Active' : 'Redirect unavailable') : 'Inactive' }}</strong>
<span>{{ $link->tracking_enabled ? number_format($link->click_count).' redirect requests' : 'Tracking disabled' }}</span>
@if($protected[$link->id])<small class="text-muted">Protected by saved post</small>@endif
@if(!$link->is_active || !$protected[$link->id])
<details><summary>{{ $link->is_active ? 'Disable link' : 'Restore link' }}</summary>
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.short-links.availability',$link->id) }}">
@csrf @method('PATCH')
<input type="hidden" name="active" value="{{ $link->is_active ? '0' : '1' }}">
@if($link->is_active)<label><input type="checkbox" name="unshared" value="1" required> I confirm this link has never been shared outside Bambodia.</label>@endif
<label for="short-password-{{ $link->id }}">Confirm password</label><input id="short-password-{{ $link->id }}" type="password" name="password" autocomplete="current-password" required>
<button type="submit" class="btn subtle">{{ $link->is_active ? 'Disable' : 'Restore' }}</button>
</form>
</details>
@endif
</div>
</article>
@empty
<p class="text-muted">No short links found.</p>
@endforelse
</div>
<p id="short-copy-status" role="status" aria-live="polite"></p>
<x-pagination :paginator="$links" :always="false"/>
</section>
<script src="{{ asset('js/social-media-short-links.js') }}?v=55.3" defer></script>
@endsection
