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

.smm-table-counts,.smm-table-bulk,.smm-table-pagination,.smm-table-go,.smm-table-url{display:flex;align-items:center;gap:6px;min-width:0;flex-wrap:wrap}
.smm-table-counts{font-size:.78rem;color:var(--muted)}
.smm-table-filters{display:grid;grid-template-columns:minmax(0,1fr) auto auto auto auto;gap:7px}
.smm-table-filters input,.smm-table-filters select{min-width:0;width:100%}
.smm-table-nav{display:flex;align-items:center;gap:8px 12px;flex-wrap:wrap;padding:9px 0;font-size:.76rem}
.smm-table-range{color:var(--muted);margin-right:auto}
.smm-table-bulk .btn,.smm-table-go .btn{min-height:32px;padding:5px 9px;font-size:.76rem}
.smm-table-bulk .btn:disabled{opacity:.45;cursor:not-allowed}
.smm-table-pagination a,.smm-table-pagination span{display:inline-flex;align-items:center;justify-content:center;min-width:29px;min-height:30px;padding:4px 7px;border:1px solid var(--line);border-radius:6px;color:var(--text);text-decoration:none}
.smm-table-pagination .smm-current-page{border-color:var(--accent);color:var(--accent);font-weight:700}
.smm-table-pagination .smm-page-disabled{opacity:.5}
.smm-table-go input{width:65px;min-width:0;padding:5px!important}
.smm-table-wrap{overflow-x:auto;border:1px solid var(--line);border-radius:10px;max-width:100%;min-width:0}
.smm-links-table{width:100%;min-width:870px;table-layout:fixed;border-collapse:collapse;font-size:.78rem;background:var(--surface);color:var(--text)}
.smm-col-select{width:36px}.smm-col-code{width:85px}.smm-col-destination{width:22%}.smm-col-short{width:23%}.smm-col-status{width:100px}.smm-col-tracking{width:85px}.smm-col-created{width:82px}.smm-col-protection{width:100px}.smm-col-actions{width:42px}
.smm-links-table th{font-weight:700;text-align:left;background:var(--surface-2);color:var(--muted);font-size:.73rem;padding:10px 7px}
.smm-links-table td{padding:8px 7px;border-top:1px solid var(--line);vertical-align:middle;min-width:0}
.smm-links-table tr.smm-short-row{display:table-row;border:0;border-radius:0;padding:0;background:var(--surface)}
.smm-links-table tbody tr[data-short-row]:hover,.smm-links-table tr[data-selected=true]{background:var(--surface-2)}
.smm-links-table input[type=checkbox]{width:15px;height:15px;accent-color:var(--accent);margin:0;vertical-align:middle}
.smm-code{font-size:.79rem;overflow-wrap:anywhere}
.smm-table-ellipsis{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.smm-table-url{flex-wrap:nowrap}
.smm-links-table .smm-table-url input[readonly]{width:0;flex:1;min-width:0;padding:6px!important;font-size:.73rem;border-radius:5px}
.smm-table-icon{display:inline-flex;align-items:center;justify-content:center;flex:none;width:30px;height:30px;border:1px solid var(--line);background:var(--surface-2);color:var(--text);border-radius:6px;cursor:pointer}
.smm-table-icon:hover,.smm-table-icon[data-copied=true]{border-color:var(--accent);color:var(--accent)}
.smm-table-muted,.smm-table-date small{color:var(--muted)}
.smm-table-date{display:block;line-height:1.4}.smm-table-date small{display:block}
.smm-table-protected{display:inline-flex;align-items:center;gap:4px;font-size:.73rem}.smm-table-protected svg{flex:none}
.smm-links-table .smm-short-status{font-size:.69rem;white-space:normal;padding:3px 5px}
.smm-mobile-protected{display:none}
.smm-short-dialog{width:min(440px,calc(100vw - 28px));max-height:85vh;overflow:auto;border:1px solid var(--line);border-radius:14px;background:var(--surface);color:var(--text);padding:18px;box-shadow:0 20px 60px #0004}
.smm-short-dialog::backdrop{background:#0007}
.smm-dialog-head{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;margin-bottom:12px}
.smm-dialog-head h3,.smm-dialog-head p{margin:0}.smm-dialog-head p{font-size:.8rem;color:var(--muted)}
.smm-dialog-actions{display:grid;gap:7px}.smm-dialog-actions .btn{justify-content:flex-start}
.smm-dialog-detail{display:grid;gap:4px;margin:12px 0}.smm-dialog-detail dt{font-weight:650;font-size:.75rem;color:var(--muted)}.smm-dialog-detail dd{margin:0 0 5px;overflow-wrap:anywhere;font-size:.85rem}.smm-dialog-detail input{width:100%}
.smm-dialog-availability{border-top:1px solid var(--line);padding-top:10px;margin-top:10px}.smm-dialog-availability summary{cursor:pointer;font-weight:600}.smm-dialog-availability form{margin-top:8px}
.smm-short-dialog [hidden]{display:none!important}
@media(max-width:900px){.smm-table-filters{grid-template-columns:minmax(0,1fr) 1fr 1fr}.smm-table-filters input{grid-column:1/-1}}
@media(max-width:760px){.smm-links-table{min-width:0}.smm-links-table .smm-hide-mobile,.smm-col-destination,.smm-col-tracking,.smm-col-created,.smm-col-protection{display:none}.smm-col-code{width:73px}.smm-col-short{width:auto}.smm-col-select{width:29px}.smm-col-status{width:69px}.smm-col-actions{width:35px}.smm-links-table td,.smm-links-table th{padding:7px 4px}.smm-mobile-protected{display:block;font-size:.65rem;color:var(--muted)}.smm-table-nav{gap:7px}.smm-table-range{width:100%}.smm-table-bulk{width:100%}.smm-table-filters .btn{min-height:34px}.smm-table-pagination{max-width:100%}.smm-table-go{margin-left:auto}.smm-table-url{gap:3px}.smm-table-icon{width:26px;height:29px}}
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

<section class="panel smm-panel smm-short-table-panel" aria-labelledby="short-list-heading">
    <div class="smm-short-list-head">
        <div class="smm-short-heading">
            <span class="smm-short-icon" aria-hidden="true"><x-icon name="link" size="20"/></span>
            <div><h2 id="short-list-heading">Your short links</h2><p>Search, filter and manage your saved branded URLs.</p></div>
        </div>
        <div class="smm-table-counts"><span>{{ number_format($total) }} total</span><span class="smm-short-result" data-short-result-count>{{ number_format($links->total()) }} {{ $links->total() === 1 ? 'link' : 'links' }} found</span></div>
    </div>
    <form class="smm-table-filters" method="get" action="{{ route('dashboard.social-media.short-links.index') }}">
        <label class="sr-only" for="short-search">Search short links</label><input type="search" id="short-search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}" placeholder="Search destination, code or short URL">
        <label class="sr-only" for="short-status">Link status</label><select id="short-status" name="status"><option value="">All statuses</option><option value="active" @selected(($filters['status']??'')==='active')>Active</option><option value="inactive" @selected(($filters['status']??'')==='inactive')>Inactive</option><option value="protected" @selected(($filters['status']??'')==='protected')>Protected</option></select>
        <label class="sr-only" for="short-tracking">Tracking</label><select id="short-tracking" name="tracking"><option value="">All tracking</option><option value="enabled" @selected(($filters['tracking']??'')==='enabled')>Enabled</option><option value="disabled" @selected(($filters['tracking']??'')==='disabled')>Disabled</option></select>
        <button class="btn subtle" type="submit"><x-icon name="search" size="16"/> Search</button><a class="btn subtle" href="{{ route('dashboard.social-media.short-links.index') }}">Clear</a>
    </form>
    <p class="smm-short-note"><x-icon name="shield-check" size="16"/><span>Destinations and codes are immutable. Saved-post links are protected. Never disable a link shared outside Bambodia.</span></p>
    @php($pageStart = max(1, min($links->currentPage() - 2, $links->lastPage() - 4)))
    @php($pageEnd = min($links->lastPage(), $pageStart + 4))
    @foreach(['top','bottom'] as $position)
    @if($position==='bottom')
    </div>
    @endif
    <div class="smm-table-nav" aria-label="{{ ucfirst($position) }} table controls">
        <div class="smm-table-range">Showing {{ $links->firstItem() ?? 0 }}–{{ $links->lastItem() ?? 0 }} of {{ number_format($links->total()) }}</div>
        @if($position==='top')
        <div class="smm-table-bulk">
            <span data-short-selection aria-live="polite">0 selected</span>
            <button type="button" class="btn subtle" data-short-bulk="copy" disabled>Copy selected</button>
            <button type="button" class="btn subtle" data-short-bulk="export" disabled>Export selected</button>
            <button type="button" class="btn subtle" data-short-bulk="clear" disabled>Clear selection</button>
        </div>
        @endif
        <nav class="smm-table-pagination" aria-label="{{ ucfirst($position) }} pagination">
            @if($links->onFirstPage())<span class="smm-page-disabled" aria-disabled="true">Previous</span>@else<a href="{{ $links->previousPageUrl() }}" rel="prev">Previous</a>@endif
            @for($page=$pageStart;$page<=$pageEnd;$page++)
                @if($page===$links->currentPage())<span class="smm-current-page" aria-current="page">{{ $page }}</span>@else<a href="{{ $links->url($page) }}">{{ $page }}</a>@endif
            @endfor
            @if($links->hasMorePages())<a href="{{ $links->nextPageUrl() }}" rel="next">Next</a>@else<span class="smm-page-disabled" aria-disabled="true">Next</span>@endif
        </nav>
        <form method="get" action="{{ route('dashboard.social-media.short-links.index') }}" class="smm-table-go">
            @foreach(['q','status','tracking'] as $key)
                @if(!empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif
            @endforeach
            <label for="short-go-{{ $position }}">Go to</label><input id="short-go-{{ $position }}" type="number" name="page" min="1" max="{{ $links->lastPage() }}" value="{{ $links->currentPage() }}" required><button class="btn subtle" type="submit">Go</button>
        </form>
    </div>
    @if($position==='top')
    <div class="smm-table-wrap">
        <table class="smm-links-table" aria-label="Your short links">
            <colgroup><col class="smm-col-select"><col class="smm-col-code"><col class="smm-col-destination"><col class="smm-col-short"><col class="smm-col-status"><col class="smm-col-tracking"><col class="smm-col-created"><col class="smm-col-protection"><col class="smm-col-actions"></colgroup>
            <thead><tr>
                <th scope="col"><input type="checkbox" data-short-select-all aria-label="Select all links on this page" @disabled($links->isEmpty())></th>
                <th scope="col">Code</th><th scope="col" class="smm-hide-mobile">Destination</th><th scope="col" class="smm-short-url-cell">Short URL</th><th scope="col">Status</th><th scope="col" class="smm-hide-mobile">Tracking</th><th scope="col" class="smm-hide-mobile">Created</th><th scope="col" class="smm-hide-mobile">Protection</th><th scope="col"><span class="sr-only">Actions</span></th>
            </tr></thead>
            <tbody>
            @forelse($links as $link)
            <tr class="smm-short-row" data-short-row>
                <td><input type="checkbox" data-short-select value="{{ $link->id }}" aria-label="Select {{ $link->code }}"></td>
                <td><strong class="smm-code">{{ $link->code }}</strong><small class="smm-mobile-protected">@if($protected[$link->id]) Protected @endif</small></td>
                <td class="smm-hide-mobile"><span class="smm-table-ellipsis" title="{{ $link->original_url }}">{{ $link->original_url }}</span></td>
                <td class="smm-short-url-cell"><div class="smm-table-url"><input aria-label="Short URL for {{ $link->code }}" id="short-url-{{ $link->id }}" type="text" readonly value="{{ $link->publicUrl() }}" title="{{ $link->publicUrl() }}"><button class="smm-table-icon" type="button" aria-label="Copy" title="Copy short URL" data-short-copy="short-url-{{ $link->id }}"><x-icon name="copy" size="15"/><span class="sr-only" data-short-copy-label>Copy</span></button></div><div class="smm-short-feedback" data-short-feedback></div></td>
                <td><strong class="smm-short-status" data-state="{{ !$link->is_active ? 'inactive' : ($available[$link->id] ? 'active' : 'unavailable') }}">{{ $link->is_active ? ($available[$link->id] ? 'Active' : 'Redirect unavailable') : 'Inactive' }}</strong></td>
                <td class="smm-hide-mobile"><span class="smm-table-muted">{{ $link->tracking_enabled ? number_format($link->click_count).' requests' : 'Disabled' }}</span></td>
                <td class="smm-hide-mobile"><span class="smm-table-date">{{ $link->created_at?->timezone('Asia/Phnom_Penh')->format('d M Y') }}<small>{{ $link->created_at?->timezone('Asia/Phnom_Penh')->format('H:i') }}</small></span></td>
                <td class="smm-hide-mobile">@if($protected[$link->id])<span class="smm-table-protected" title="Protected by saved post"><x-icon name="shield-check" size="15"/> Protected<span class="sr-only"> by saved post</span></span>@else<span class="smm-table-muted">Unprotected</span>@endif</td>
                <td><button type="button" class="smm-table-icon smm-more" data-short-actions="short-actions-{{ $link->id }}" aria-label="Actions for {{ $link->code }}" aria-haspopup="dialog" title="Actions"><svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg></button></td>
            </tr>
            @empty
            <tr><td colspan="9"><div class="smm-short-empty"><x-icon name="link" size="22"/><h3>No short links found.</h3><p>Try another search or create a new link above.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    @endif
    @endforeach
    <p id="short-copy-status" role="status" aria-live="polite"></p>
    @foreach($links as $link)
    <dialog class="smm-short-dialog" id="short-actions-{{ $link->id }}" aria-labelledby="short-actions-label-{{ $link->id }}">
        <div class="smm-dialog-head"><div><h3 id="short-actions-label-{{ $link->id }}">Link {{ $link->code }}</h3><p>Manage this short link</p></div><button type="button" class="smm-table-icon" data-short-close aria-label="Close actions">✕</button></div>
        <div class="smm-dialog-actions">
            <button class="btn subtle" type="button" data-short-details aria-expanded="false">View details</button>
            <button class="btn subtle" type="button" data-short-copy="short-url-{{ $link->id }}"><x-icon name="copy" size="16"/> <span data-short-copy-label>Copy</span></button>
            @if($available[$link->id])<a class="btn subtle" href="{{ $link->publicUrl() }}" target="_blank" rel="noopener noreferrer">Open link</a><a class="btn subtle" href="{{ $link->original_url }}" target="_blank" rel="noopener noreferrer">Open destination</a>@endif
        </div>
        <p data-short-dialog-feedback role="status" aria-live="polite" class="smm-short-help"></p>
        <div data-short-detail-panel hidden>
            <dl class="smm-dialog-detail">
                <dt>Destination</dt><dd>{{ $link->original_url }}</dd>
                <dt>Short URL</dt><dd><input id="short-detail-url-{{ $link->id }}" aria-label="Full short URL" readonly value="{{ $link->publicUrl() }}"></dd>
                <dt>Status</dt><dd>{{ !$link->is_active ? 'Inactive' : ($available[$link->id] ? 'Active' : 'Redirect unavailable') }}</dd>
                <dt>Tracking</dt><dd>{{ $link->tracking_enabled ? number_format($link->click_count).' redirect requests' : 'Tracking disabled' }}</dd>
                <dt>Created (Cambodia)</dt><dd>{{ $link->created_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') }}</dd>
                <dt>Protection</dt><dd>{{ $protected[$link->id] ? 'Protected by saved post' : 'No saved-post reference detected' }}</dd>
            </dl>
        </div>
        @if(!$link->is_active || !$protected[$link->id])
        <details class="smm-dialog-availability"><summary>{{ $link->is_active ? 'Disable link' : 'Restore link' }}</summary>
            <form class="smm-form" method="post" action="{{ route('dashboard.social-media.short-links.availability',$link->id) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="active" value="{{ $link->is_active ? '0' : '1' }}">
                @if($link->is_active)<label class="smm-short-check"><input type="checkbox" name="unshared" value="1" required> <span>I confirm this link has never been shared outside Bambodia.</span></label>@endif
                <label for="short-password-{{ $link->id }}">Confirm password</label><input id="short-password-{{ $link->id }}" type="password" name="password" autocomplete="current-password" required>
                <button type="submit" class="btn subtle">{{ $link->is_active ? 'Disable' : 'Restore' }}</button>
            </form>
        </details>
        @endif
    </dialog>
    @endforeach
</section>
</div>
<script src="{{ asset('js/social-media-short-links.js') }}?v=55.8-table" defer></script>
@endsection
