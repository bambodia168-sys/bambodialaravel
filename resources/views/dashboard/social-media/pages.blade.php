@extends('layouts.dashboard')
@section('title','Connected Pages')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Connected Pages</h1><p>Manage Facebook Pages, LinkedIn Organization Pages and your LinkedIn Profile.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.overview') }}">Overview</a></div>
<section class="panel smm-panel"><h2>Page connections</h2>
@php
 $canPublish = \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish');
@endphp
<div class="smm-connection-grid">
@foreach(['facebook'=>'Facebook Page','linkedin'=>'LinkedIn Organization Page','linkedin_member'=>'LinkedIn Profile'] as $provider=>$label)
@php
 $configured=false;
 try {
     $authorization=app(\App\Support\SocialMedia\PageAuthorization::class);
     if($provider==='facebook') $authorization->facebookVersion(); else $authorization->settings($provider);
     $configured=true;
 } catch (\RuntimeException $e) {}
@endphp
<article class="smm-connection-card">
 <h3 class="smm-provider"><x-social-provider-icon :provider="$provider===\App\Models\SocialMediaPage::MEMBER_PROVIDER?'linkedin':$provider"/>{{ $label }}</h3>
 @if($provider===\App\Models\SocialMediaPage::MEMBER_PROVIDER)<p class="text-muted">Private to your administrator account. {{ config('social_media.linkedin_member_publishing_enabled') ? (config('social_media.video_enabled')&&config('social_media.linkedin_member_video_enabled')?('Publish text, one photo or one MP4 up to '.rtrim(rtrim(number_format(\App\Support\SocialMedia\PublicationBatch::memberVideoMaxBytes()/1048576,2,'.',''),'0'),'.').' MiB.'):'Publish text or one photo.') : 'Connection only; profile publishing is not enabled.' }}</p>@endif
 @if(config('social_media.oauth_enabled') && $canPublish && $configured)
 <form method="post" action="{{ route('dashboard.social-media.connect',$provider) }}" class="smm-form">@csrf
 @if($provider==='facebook')
 <label for="facebook-token-type">Connection method</label>
 <select id="facebook-token-type" name="token_type"><option value="user">User Access Token — discover Pages</option><option value="page">Page Access Token — connect one Page</option></select>
 <label for="facebook-user-token">Facebook Access Token</label>
 <input id="facebook-user-token" name="credential_key" type="password" autocomplete="off" spellcheck="false" required maxlength="8192">
 <small class="text-muted">Use a long-lived User Token to discover Pages, or a Page Token from the configured Meta app. Matching User Tokens are extended when possible. Saved Page tokens are reused until expired or revoked.</small>
 @endif
 <label for="password-{{ $provider }}">Confirm your password</label><input id="password-{{ $provider }}" name="password" type="password" autocomplete="current-password" required>
 <button class="btn primary" type="submit">{{ $provider==='facebook'?'Verify & find Pages':'Connect '.$label }}</button></form>
 @else
 <p class="text-muted">{{ !$canPublish ? 'Publishing permission required' : (!config('social_media.oauth_enabled') ? 'Connection not enabled' : 'Provider configuration required') }}</p>
 <button class="btn subtle" type="button" disabled>Connect {{ $label }}</button>
 <small class="text-muted">Secure provider configuration and authorization are required before connecting.</small>
 @endif
</article>
@endforeach
@if(config('telegram_listings.composer_enabled'))
<article class="smm-connection-card">
<h3 class="smm-provider"><x-social-provider-icon provider="telegram"/> Telegram Group</h3>
<p><a href="https://t.me/bambodia" target="_blank" rel="noopener noreferrer">Bambodia · @bambodia</a></p>
<p class="text-muted">Uses the existing server-configured bot. Text or one photo, Publish now only. No new token is needed.</p>
@if($canPublish && app(\App\Support\SocialMedia\TelegramListingPublisher::class)->composerAvailable())
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.connect-telegram') }}">@csrf
<label for="telegram-password">Confirm your password</label><input id="telegram-password" type="password" name="password" autocomplete="current-password" required>
<button type="submit" class="btn primary">Connect Telegram Group</button></form>
@endif
</article>
@endif
<article class="smm-connection-card">
 <h3 class="smm-provider"><x-social-provider-icon provider="facebook"/> Facebook Profile</h3>
 <p class="text-muted">Manual sharing only. Automatic personal-profile publishing is not supported by the Pages API.</p>
</article>
</div>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Platform</th><th>Page</th><th>Status</th><th>Expiration (Cambodia)</th><th>Action</th></tr></thead><tbody>
@forelse($pages as $page)<tr><td><span class="smm-provider"><x-social-provider-icon :provider="$page->iconProvider()"/> {{ $page->providerLabel() }}</span></td><td>{{ $page->name }}</td><td>{{ $page->disconnected_at ? 'Disconnected' : ($page->expires_at?->isPast() ? 'Expired' : ($page->verified_at ? 'Connected' : 'Unverified')) }}</td><td>{{ $page->expires_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') ?? ($page->provider==='facebook'&&$page->token_expiry_verified&&!$page->disconnected_at?'No fixed expiration (verified)':'Not verified') }}</td><td>
@if($page->provider==='telegram')<small class="text-muted">Managed using the Telegram Group connection above.</small>
@elseif($canPublish && (config('social_media.oauth_enabled') || !$page->disconnected_at))
<button type="button" class="smm-account-trigger" id="smm-actions-trigger-{{ $page->id }}" popovertarget="smm-actions-{{ $page->id }}" aria-label="Actions for {{ $page->name }}" title="Account actions"><x-icon name="more-vertical" size="20"/></button>
<div popover="auto" class="smm-account-popover" id="smm-actions-{{ $page->id }}" data-smm-account-popover aria-labelledby="smm-actions-trigger-{{ $page->id }}">
    <span class="smm-account-popover-label">Account actions</span>
    @if(config('social_media.oauth_enabled'))
    <button type="button" class="smm-account-option" data-smm-open-dialog="smm-reconnect-{{ $page->id }}"><x-icon name="refresh-cw" size="18"/> Reconnect</button>
    @endif
    @unless($page->disconnected_at)
    <button type="button" class="smm-account-option smm-account-danger" data-smm-open-dialog="smm-disconnect-{{ $page->id }}"><x-icon name="unlink" size="18"/> Disconnect</button>
    @endunless
</div>
@if(config('social_media.oauth_enabled'))
<dialog class="smm-account-dialog" id="smm-reconnect-{{ $page->id }}" data-smm-account-dialog data-smm-return-focus="smm-actions-trigger-{{ $page->id }}" aria-labelledby="smm-reconnect-title-{{ $page->id }}">
    <div class="smm-account-dialog-header"><span class="smm-account-dialog-symbol"><x-icon name="refresh-cw" size="22"/></span><button type="button" class="smm-account-close" data-smm-close-dialog aria-label="Close reconnect dialog"><x-icon name="x" size="20"/></button></div>
    <h3 id="smm-reconnect-title-{{ $page->id }}">Reconnect account</h3>
    <p class="smm-account-description">Renew authorization for this connected destination.</p>
    <div class="smm-account-identity"><x-social-provider-icon :provider="$page->iconProvider()"/><div><strong>{{ $page->name }}</strong><small>{{ $page->providerLabel() }}</small></div></div>
    <form class="smm-form" method="post" action="{{ route('dashboard.social-media.connect',$page->provider) }}">
        @csrf
        <input type="hidden" name="reconnect_page_id" value="{{ $page->id }}">
        @if($page->provider==='facebook')
        <label for="token-type-{{ $page->id }}">Connection method</label>
        <select id="token-type-{{ $page->id }}" name="token_type"><option value="user">User Access Token</option><option value="page">Page Access Token</option></select>
        <label for="token-{{ $page->id }}">New Facebook Access Token</label>
        <input id="token-{{ $page->id }}" name="credential_key" type="password" autocomplete="off" spellcheck="false" required maxlength="8192" autofocus>
        @endif
        <label for="reconnect-{{ $page->id }}">Confirm your Bambodia password</label>
        <input id="reconnect-{{ $page->id }}" type="password" name="password" autocomplete="current-password" required @if($page->provider!=='facebook') autofocus @endif>
        <div class="smm-account-dialog-actions"><button type="button" class="btn subtle" data-smm-close-dialog>Cancel</button><button class="btn primary" type="submit">Reconnect</button></div>
    </form>
</dialog>
@endif
@unless($page->disconnected_at)
<dialog class="smm-account-dialog" id="smm-disconnect-{{ $page->id }}" data-smm-account-dialog data-smm-return-focus="smm-actions-trigger-{{ $page->id }}" aria-labelledby="smm-disconnect-title-{{ $page->id }}">
    <div class="smm-account-dialog-header"><span class="smm-account-dialog-symbol smm-account-danger"><x-icon name="unlink" size="22"/></span><button type="button" class="smm-account-close" data-smm-close-dialog aria-label="Close disconnect dialog"><x-icon name="x" size="20"/></button></div>
    <h3 id="smm-disconnect-title-{{ $page->id }}">Disconnect account?</h3>
    <p class="smm-account-description">Remove the saved connection from Bambodia. This does not revoke access at the provider.</p>
    <div class="smm-account-identity"><x-social-provider-icon :provider="$page->iconProvider()"/><div><strong>{{ $page->name }}</strong><small>{{ $page->providerLabel() }}</small></div></div>
    <form class="smm-form" method="post" action="{{ route('dashboard.social-media.disconnect',$page) }}">
        @csrf
        <label for="disconnect-{{ $page->id }}">Confirm your Bambodia password</label>
        <input id="disconnect-{{ $page->id }}" type="password" name="password" autocomplete="current-password" required autofocus>
        <div class="smm-account-dialog-actions"><button type="button" class="btn subtle" data-smm-close-dialog>Cancel</button><button type="submit" class="btn smm-account-destructive">Disconnect</button></div>
    </form>
</dialog>
@endunless
@endif</td></tr>@empty<tr><td colspan="5" class="empty-cell">No Pages connected.</td></tr>@endforelse
</tbody></table></div><x-pagination :paginator="$pages" :always="false"/>
</section>
@once
<script>
(function () {
    'use strict';
    const menus = document.querySelectorAll('[data-smm-account-popover]');
    function position(menu) {
        const trigger = document.getElementById(menu.getAttribute('aria-labelledby'));
        if (!trigger) return;
        const rect = trigger.getBoundingClientRect();
        const width = menu.offsetWidth || 204;
        const height = menu.offsetHeight || 112;
        const edge = 10;
        const x = Math.max(edge, Math.min(rect.right - width, document.documentElement.clientWidth - width - edge));
        const below = rect.bottom + 6;
        const y = below + height <= window.innerHeight - edge ? below : Math.max(edge, rect.top - height - 6);
        menu.style.left = x + 'px';
        menu.style.top = y + 'px';
    }
    menus.forEach(function (menu) {
        menu.addEventListener('beforetoggle', function (event) { if (event.newState === 'open') position(menu); });
        menu.addEventListener('toggle', function (event) { if (event.newState === 'open') position(menu); });
        menu.querySelectorAll('[data-smm-open-dialog]').forEach(function (button) {
            button.addEventListener('click', function () {
                const dialog = document.getElementById(button.dataset.smmOpenDialog);
                if (!dialog || typeof dialog.showModal !== 'function') return;
                if (menu.matches(':popover-open')) menu.hidePopover();
                dialog.showModal();
            });
        });
    });
    function dismissMenus() {
        menus.forEach(function (menu) { if (menu.matches(':popover-open')) menu.hidePopover(); });
    }
    window.addEventListener('resize', dismissMenus);
    document.addEventListener('scroll', dismissMenus, true);
    document.querySelectorAll('[data-smm-account-dialog]').forEach(function (dialog) {
        dialog.querySelectorAll('[data-smm-close-dialog]').forEach(function (button) {
            button.addEventListener('click', function () { dialog.close(); });
        });
        dialog.addEventListener('close', function () {
            dialog.querySelectorAll('form').forEach(function (form) { form.reset(); });
            const trigger = document.getElementById(dialog.dataset.smmReturnFocus);
            if (trigger) trigger.focus({preventScroll:true});
        });
    });
})();
</script>
@endonce
@endsection
