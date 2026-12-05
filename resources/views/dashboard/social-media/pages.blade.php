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
 @if($provider===\App\Models\SocialMediaPage::MEMBER_PROVIDER)<p class="text-muted">Private to your administrator account. Connection only; profile publishing is not enabled.</p>@endif
 @if(config('social_media.oauth_enabled') && $canPublish && $configured)
 <form method="post" action="{{ route('dashboard.social-media.connect',$provider) }}" class="smm-form">@csrf
 @if($provider==='facebook')
 <label for="facebook-user-token">Facebook User Access Token</label>
 <input id="facebook-user-token" name="credential_key" type="password" autocomplete="off" spellcheck="false" required maxlength="8192">
 <small class="text-muted">Use a valid User Token from a Meta app you are authorized to use, with Page permissions. Select multiple eligible Pages. Tokens can expire or be revoked.</small>
 @endif
 <label for="password-{{ $provider }}">Confirm your password</label><input id="password-{{ $provider }}" name="password" type="password" autocomplete="current-password" required>
 <button class="btn primary" type="submit">{{ $provider==='facebook'?'Find Facebook Pages':'Connect '.$label }}</button></form>
 @else
 <p class="text-muted">{{ !$canPublish ? 'Publishing permission required' : (!config('social_media.oauth_enabled') ? 'Connection not enabled' : 'Provider configuration required') }}</p>
 <button class="btn subtle" type="button" disabled>Connect {{ $label }}</button>
 <small class="text-muted">Secure provider configuration and authorization are required before connecting.</small>
 @endif
</article>
@endforeach
<article class="smm-connection-card">
 <h3 class="smm-provider"><x-social-provider-icon provider="facebook"/> Facebook Profile</h3>
 <p class="text-muted">Manual sharing only. Automatic personal-profile publishing is not supported by the Pages API.</p>
</article>
</div>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Platform</th><th>Page</th><th>Status</th><th>Expiration (Cambodia)</th><th>Action</th></tr></thead><tbody>
@forelse($pages as $page)<tr><td><span class="smm-provider"><x-social-provider-icon :provider="$page->iconProvider()"/> {{ $page->providerLabel() }}</span></td><td>{{ $page->name }}</td><td>{{ $page->disconnected_at ? 'Disconnected' : ($page->expires_at?->isPast() ? 'Expired' : ($page->verified_at ? 'Connected' : 'Unverified')) }}</td><td>{{ $page->expires_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') ?? 'Not available' }}</td><td>
@if($canPublish && (config('social_media.oauth_enabled') || !$page->disconnected_at))
<details class="smm-account-menu">
<summary class="btn subtle" aria-label="Actions for {{ $page->name }}" title="Account actions"><svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg></summary>
<div class="smm-account-menu-content">
@if(config('social_media.oauth_enabled'))
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.connect',$page->provider) }}">@csrf
<input type="hidden" name="reconnect_page_id" value="{{ $page->id }}">
@if($page->provider==='facebook')
<label for="token-{{ $page->id }}">New Facebook User Token</label>
<input id="token-{{ $page->id }}" name="credential_key" type="password" autocomplete="off" spellcheck="false" required maxlength="8192">
@endif
<label class="sr-only" for="reconnect-{{ $page->id }}">Confirm password to reconnect</label>
<input id="reconnect-{{ $page->id }}" type="password" name="password" autocomplete="current-password" placeholder="Confirm password" required>
<button class="btn subtle" type="submit">Reconnect</button></form>
@endif
@if(!$page->disconnected_at && \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish'))<form class="smm-form" method="post" action="{{ route('dashboard.social-media.disconnect',$page) }}">@csrf<label for="disconnect-{{ $page->id }}" class="sr-only">Confirm password</label><input id="disconnect-{{ $page->id }}" type="password" name="password" autocomplete="current-password" placeholder="Confirm password" required><button type="submit" class="btn subtle">Disconnect</button></form>@endif
</div></details>@endif</td></tr>@empty<tr><td colspan="5" class="empty-cell">No Pages connected.</td></tr>@endforelse
</tbody></table></div><x-pagination :paginator="$pages" :always="false"/>
</section>
@endsection
