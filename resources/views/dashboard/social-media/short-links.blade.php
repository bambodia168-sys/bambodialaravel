@extends('layouts.dashboard')
@section('title','Short Links')
@section('content')
@include('dashboard.social-media.styles')
<style>
.smm-short-page{display:grid;gap:18px;min-width:0}
.smm-short-page .page-intro{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:0}
.smm-short-page .page-intro h1{margin:0 0 5px}
.smm-short-page .page-intro p{margin:0}
.smm-short-page .smm-panel{margin:0;padding:20px;min-width:0}
.smm-short-heading{display:flex;align-items:center;gap:12px;min-width:0}
.smm-short-heading h2{margin:0!important;font-weight:700}
.smm-short-heading p{margin:3px 0 0;font-size:.83rem;color:var(--muted)}
.smm-short-icon{width:40px;height:40px;flex:none;border:1px solid var(--line);border-radius:12px;background:var(--surface-2);display:inline-flex;align-items:center;justify-content:center;color:var(--text)}
.smm-short-page .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;white-space:nowrap}
.smm-short-create{display:grid;gap:12px;margin-top:16px}
.smm-short-create>label,.smm-short-url-label{font-size:.8rem;font-weight:650}
.smm-short-input-action{display:flex;align-items:stretch;gap:8px;min-width:0}
.smm-short-input-action>input{flex:1;width:0;min-width:0}
.smm-short-check{display:flex;align-items:flex-start;gap:8px;font-size:.85rem;line-height:1.45}
.smm-short-check input{width:auto;flex:none;margin:3px 0 0;accent-color:var(--accent)}
.smm-short-help{font-size:.79rem;line-height:1.55;color:var(--muted);margin:0}
.smm-short-list-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:16px}
.smm-short-result{font-size:.78rem;font-weight:600;color:var(--muted);background:var(--surface-2);border:1px solid var(--line);border-radius:7px;padding:5px 9px}
.smm-short-page .smm-filter{display:grid;grid-template-columns:minmax(0,1fr) minmax(118px,auto) auto auto;gap:8px;margin:0}
.smm-short-page .smm-filter input{width:100%;min-width:0;box-sizing:border-box}
.smm-short-note{display:flex;gap:8px;align-items:flex-start;padding:10px 12px;background:var(--surface-2);border:1px solid var(--line);border-radius:9px;margin:12px 0;color:var(--muted);font-size:.78rem;line-height:1.55}
.smm-short-note svg{flex:none;margin-top:1px}
.smm-short-list{display:grid;gap:10px}
.smm-short-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(180px,220px);gap:18px;padding:16px;border:1px solid var(--line);border-radius:12px;background:var(--surface);min-width:0}
.smm-short-row:hover{border-color:var(--accent)}
.smm-short-main{display:grid;gap:9px;min-width:0;align-content:start}
.smm-short-identity{display:flex;align-items:center;gap:8px;min-width:0}
.smm-short-identity h3{margin:0;font-size:.95rem;font-weight:700;overflow-wrap:anywhere}
.smm-short-identity .smm-short-icon{width:30px;height:30px;border-radius:8px}
.smm-short-destination{display:grid;gap:3px;min-width:0}
.smm-short-destination p{margin:0;font-size:.86rem;line-height:1.5;overflow-wrap:anywhere}
.smm-short-label{color:var(--muted);font-size:.72rem;font-weight:600}
.smm-short-url-label{display:block}
.smm-short-row input[readonly]{width:0;min-width:0;font-size:.83rem;padding:9px 10px!important;background:var(--surface-2)!important}
.smm-short-meta{display:grid;gap:9px;align-content:start;min-width:0;border-left:1px solid var(--line);padding-left:16px}
.smm-short-status{display:inline-flex;align-items:center;gap:6px;justify-self:start;font-size:.78rem;font-weight:700;border:1px solid var(--line);background:var(--surface-2);border-radius:6px;padding:4px 8px;line-height:1.4}
.smm-short-status:before{content:'';width:7px;height:7px;border-radius:50%;background:currentColor;flex:none}
.smm-short-status[data-state=active]{color:#166534;background:#f0fdf4;border-color:#bbf7d0}
.smm-short-status[data-state=unavailable]{color:#92400e;background:#fffbeb;border-color:#fde68a}
[data-theme=dark] .smm-short-status[data-state=active]{color:#86efac;background:#14291f;border-color:#365c43}
[data-theme=dark] .smm-short-status[data-state=unavailable]{color:#fde68a;background:#382d19;border-color:#705b30}
.smm-short-meta p{margin:0;font-size:.8rem;line-height:1.45;overflow-wrap:anywhere}
.smm-short-meta-line{display:flex;align-items:flex-start;gap:6px;color:var(--muted);font-size:.78rem;line-height:1.4}
.smm-short-meta-line svg{flex:none;margin-top:1px}
.smm-short-meta .smm-form{gap:8px}
.smm-short-row details{min-width:0}
.smm-short-row summary{cursor:pointer;font-size:.8rem;font-weight:600;color:var(--text);padding:5px 0}
.smm-short-row details[open]{padding-top:6px;border-top:1px solid var(--line)}
.smm-short-row details form{margin-top:6px}
.smm-short-row details input[type=password]{width:100%}
.smm-short-page :is(button,a,input,select,summary):focus-visible{outline:2px solid var(--accent);outline-offset:2px}
.smm-short-feedback{min-width:0;overflow-wrap:anywhere}
#short-copy-status{margin:0;font-size:.8rem;line-height:1.5;color:var(--text)}
#short-copy-status:empty{display:none}
.smm-short-feedback:empty{display:none}
.smm-short-row [data-short-copy][data-copied=true]{border-color:var(--accent);color:var(--accent)}
.smm-short-empty{display:grid;place-items:center;text-align:center;gap:8px;padding:30px 12px;color:var(--muted)}
.smm-short-empty h3,.smm-short-empty p{margin:0}
.smm-short-message{padding:12px 14px;border:1px solid var(--line);border-radius:10px;background:var(--surface);overflow-wrap:anywhere}
.smm-short-message p{margin:3px 0}
@media(max-width:900px){.smm-short-page .smm-panel{padding:15px}}
@media(max-width:760px){
.smm-short-page{gap:12px;padding-bottom:76px}
.smm-short-row{grid-template-columns:minmax(0,1fr);gap:12px;padding:13px}
.smm-short-meta{border-left:0;border-top:1px solid var(--line);padding:12px 0 0}
.smm-short-page .smm-filter{grid-template-columns:minmax(0,1fr) minmax(105px,auto)}
.smm-short-page .smm-filter input{grid-column:1/-1}
.smm-short-page .smm-filter a{grid-column:1/-1}
.smm-short-input-action{flex-wrap:wrap}
.smm-short-input-action>input,.smm-short-row input[readonly]{flex:1 1 100%;width:100%}
.smm-short-input-action>.btn{flex:1 1 auto}
.smm-short-feedback{padding-bottom:4px;scroll-margin:90px}
}
@media(prefers-reduced-motion:reduce){.smm-short-page *{scroll-behavior:auto}}
</style>

<div class="smm-short-page">
<div class="page-intro">
    <div><h1>Short Links</h1><p>Create, copy and manage your branded Bambodia URLs.</p></div>
    <a class="btn subtle" href="{{ route('dashboard.social-media.create') }}"><x-icon name="plus" size="17"/> Create Post</a>
</div>
@if($errors->any())<div class="smm-short-message" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if(session('status'))<div class="smm-short-message" role="status">{{ session('status') }}</div>@endif

<section class="panel smm-panel" aria-labelledby="short-create-heading">
    <div class="smm-short-heading">
        <span class="smm-short-icon" aria-hidden="true"><x-icon name="link" size="21"/></span>
        <div><h2 id="short-create-heading">Create short link</h2><p>Turn a public destination into a shareable branded URL.</p></div>
    </div>
    @if($canCreate)
    <form class="smm-form smm-short-create" method="post" action="{{ route('dashboard.social-media.short-links.store') }}">
        @csrf
        <label for="short-destination">Destination URL</label>
        <div class="smm-short-input-action">
            <input type="url" id="short-destination" name="url" value="{{ old('url') }}" maxlength="2048" placeholder="https://bambodia.com/product" required aria-describedby="short-create-help">
            <button class="btn primary" type="submit"><x-icon name="plus" size="17"/> Create link</button>
        </div>
        <label class="smm-short-check"><input type="checkbox" name="tracking_enabled" value="1" @checked(old('tracking_enabled'))> <span>Count redirect requests <span class="text-muted">(optional)</span></span></label>
        <p class="smm-short-help" id="short-create-help">Use public Bambodia URLs or approved external domains. Tracking counts requests, not unique people, and may include social media crawlers.</p>
    </form>
    @else
    <p class="smm-short-help" style="margin-top:12px">New link creation is disabled. Existing links can still be reviewed.</p>
    @endif
</section>

<section class="panel smm-panel" aria-labelledby="short-list-heading">
    <div class="smm-short-list-head">
        <div class="smm-short-heading">
            <span class="smm-short-icon" aria-hidden="true"><x-icon name="link" size="20"/></span>
            <div><h2 id="short-list-heading">Your short links</h2><p>Search and manage your saved URLs.</p></div>
        </div>
        <span class="smm-short-result" data-short-result-count>{{ number_format($links->total()) }} {{ $links->total() === 1 ? 'link' : 'links' }} found</span>
    </div>
    <form class="smm-filter" method="get" action="{{ route('dashboard.social-media.short-links.index') }}">
        <label class="sr-only" for="short-search">Search short links</label><input type="search" id="short-search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}" placeholder="Search destination or code">
        <label class="sr-only" for="short-status">Link status</label><select id="short-status" name="status"><option value="">All statuses</option><option value="active" @selected(($filters['status']??'')==='active')>Active</option><option value="inactive" @selected(($filters['status']??'')==='inactive')>Inactive</option></select>
        <button class="btn subtle" type="submit"><x-icon name="search" size="16"/> Search</button><a class="btn subtle" href="{{ route('dashboard.social-media.short-links.index') }}">Clear</a>
    </form>
    <div class="smm-short-note"><x-icon name="shield-check" size="17"/><span>Destinations and codes cannot be changed or deleted. Links referenced by saved posts are protected. Never disable a link shared outside Bambodia; external sharing cannot be detected.</span></div>
    <div class="smm-short-list">
    @forelse($links as $link)
    <article class="smm-short-row">
        <div class="smm-short-main smm-form">
            <div class="smm-short-identity"><span class="smm-short-icon" aria-hidden="true"><x-icon name="link" size="16"/></span><h3>{{ $link->code }}</h3></div>
            <div class="smm-short-destination"><span class="smm-short-label">Destination</span><p>{{ $link->original_url }}</p></div>
            <label class="smm-short-url-label" for="short-url-{{ $link->id }}">Short URL</label>
            <div class="smm-short-input-action">
                <input id="short-url-{{ $link->id }}" type="text" readonly value="{{ $link->publicUrl() }}">
                <button class="btn subtle" type="button" aria-label="Copy" data-short-copy="short-url-{{ $link->id }}"><x-icon name="copy" size="16"/> <span data-short-copy-label>Copy</span></button>
                @if($available[$link->id])<a class="btn subtle" href="{{ $link->publicUrl() }}" target="_blank" rel="noopener noreferrer"><x-icon name="external-link" size="16"/> Open link</a>@endif
            </div>
            <div class="smm-short-feedback" data-short-feedback></div>
        </div>
        <div class="smm-short-meta">
            <strong class="smm-short-status" data-state="{{ !$link->is_active ? 'inactive' : ($available[$link->id] ? 'active' : 'unavailable') }}">{{ $link->is_active ? ($available[$link->id] ? 'Active' : 'Redirect unavailable') : 'Inactive' }}</strong>
            <p>{{ $link->tracking_enabled ? number_format($link->click_count).' redirect requests' : 'Tracking disabled' }}</p>
            <small class="smm-short-meta-line"><x-icon name="clock" size="15"/> <span>Created {{ $link->created_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') }} (Cambodia)</span></small>
            @if($protected[$link->id])<small class="smm-short-meta-line"><x-icon name="shield-check" size="15"/> <span>Protected by saved post</span></small>@endif
            @if(!$link->is_active || !$protected[$link->id])
            <details><summary>{{ $link->is_active ? 'Disable link' : 'Restore link' }}</summary>
                <form class="smm-form" method="post" action="{{ route('dashboard.social-media.short-links.availability',$link->id) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="active" value="{{ $link->is_active ? '0' : '1' }}">
                    @if($link->is_active)<label class="smm-short-check"><input type="checkbox" name="unshared" value="1" required> <span>I confirm this link has never been shared outside Bambodia.</span></label>@endif
                    <label for="short-password-{{ $link->id }}">Confirm password</label><input id="short-password-{{ $link->id }}" type="password" name="password" autocomplete="current-password" required>
                    <button type="submit" class="btn subtle">{{ $link->is_active ? 'Disable' : 'Restore' }}</button>
                </form>
            </details>
            @endif
        </div>
    </article>
    @empty
    <div class="smm-short-empty"><span class="smm-short-icon" aria-hidden="true"><x-icon name="link" size="22"/></span><h3>No short links found.</h3><p>Try another search or create a new link above.</p></div>
    @endforelse
    </div>
    <p id="short-copy-status" role="status" aria-live="polite"></p>
    <x-pagination :paginator="$links" :always="false"/>
</section>
</div>
<script src="{{ asset('js/social-media-short-links.js') }}?v=55.5-ui" defer></script>
@endsection
