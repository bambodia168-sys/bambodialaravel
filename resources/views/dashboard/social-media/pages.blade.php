@extends('layouts.dashboard')
@section('title','Connected Pages')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Connected Pages</h1><p>Facebook Pages and LinkedIn Organization Pages only.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.overview') }}">Overview</a></div>
<section class="panel smm-panel"><h2>Page connections</h2>
@if($errors->any())<div class="notice error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@php
 $canPublish = \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish');
@endphp
<div class="smm-connection-grid">
@foreach(['facebook'=>'Facebook Page','linkedin'=>'LinkedIn Organization Page'] as $provider=>$label)
@php
 $configured=false;
 try { app(\App\Support\SocialMedia\PageAuthorization::class)->settings($provider); $configured=true; } catch (\RuntimeException $e) {}
@endphp
<article class="smm-connection-card">
 <h3 class="smm-provider"><x-social-provider-icon :provider="$provider"/>{{ $label }}</h3>
 @if(config('social_media.oauth_enabled') && $canPublish && $configured)
 <form method="post" action="{{ route('dashboard.social-media.connect',$provider) }}" class="smm-form">@csrf
 <label for="password-{{ $provider }}">Confirm your password</label><input id="password-{{ $provider }}" name="password" type="password" autocomplete="current-password" required>
 <button class="btn primary" type="submit">Connect {{ $label }}</button></form>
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
<article class="smm-connection-card">
 <h3 class="smm-provider"><x-social-provider-icon provider="linkedin"/> LinkedIn Profile</h3>
 <p class="text-muted">Personal-profile connection requires a separate member authorization integration. Not available in this release.</p>
</article>
</div>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Platform</th><th>Page</th><th>Status</th><th>Expiration (Cambodia)</th><th>Action</th></tr></thead><tbody>
@forelse($pages as $page)<tr><td><span class="smm-provider"><x-social-provider-icon :provider="$page->provider"/> {{ ucfirst($page->provider) }}</span></td><td>{{ $page->name }}</td><td>{{ $page->disconnected_at ? 'Disconnected' : ($page->expires_at?->isPast() ? 'Expired' : ($page->verified_at ? 'Verified' : 'Unverified')) }}</td><td>{{ $page->expires_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') ?? 'Not available' }}</td><td>@if(!$page->disconnected_at && \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish'))<form method="post" action="{{ route('dashboard.social-media.disconnect',$page) }}">@csrf<label for="disconnect-{{ $page->id }}" class="sr-only">Confirm password</label><input id="disconnect-{{ $page->id }}" type="password" name="password" autocomplete="current-password" placeholder="Confirm password" required><button type="submit" class="btn subtle">Disconnect</button></form>@endif</td></tr>@empty<tr><td colspan="5" class="empty-cell">No Pages connected.</td></tr>@endforelse
</tbody></table></div><x-pagination :paginator="$pages" :always="false"/>
</section>
@endsection
