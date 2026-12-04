@extends('layouts.dashboard')
@section('title','Connected Pages')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Connected Pages</h1><p>Facebook Pages and LinkedIn Organization Pages only.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.overview') }}">Overview</a></div>
<section class="panel smm-panel"><h2>Page connections</h2>@if(config('social_media.oauth_enabled') && \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish'))
<div class="smm-grid">
@foreach(['facebook'=>'Facebook','linkedin'=>'LinkedIn'] as $provider=>$label)
<form method="post" action="{{ route('dashboard.social-media.connect',$provider) }}" class="smm-form">@csrf
<label for="password-{{ $provider }}">Confirm your password</label><input id="password-{{ $provider }}" name="password" type="password" autocomplete="current-password" required>
<button type="submit" class="btn primary"><x-social-provider-icon :provider="$provider"/> Connect with {{ $label }}</button>
</form>
@endforeach
</div>
@else<p class="text-muted">Provider authorization is disabled or requires publishing permission.</p>@endif
<div class="table-scroll"><table class="data-table"><thead><tr><th>Platform</th><th>Page</th><th>Status</th><th>Expiration (Cambodia)</th><th>Action</th></tr></thead><tbody>
@forelse($pages as $page)<tr><td>{{ ucfirst($page->provider) }}</td><td>{{ $page->name }}</td><td>{{ $page->disconnected_at ? 'Disconnected' : ($page->expires_at?->isPast() ? 'Expired' : ($page->verified_at ? 'Verified' : 'Unverified')) }}</td><td>{{ $page->expires_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') ?? 'Not available' }}</td><td>@if(!$page->disconnected_at && \App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish'))<form method="post" action="{{ route('dashboard.social-media.disconnect',$page) }}">@csrf<label for="disconnect-{{ $page->id }}" class="sr-only">Confirm password</label><input id="disconnect-{{ $page->id }}" type="password" name="password" autocomplete="current-password" placeholder="Confirm password" required><button type="submit" class="btn subtle">Disconnect</button></form>@endif</td></tr>@empty<tr><td colspan="5" class="empty-cell">No Pages connected.</td></tr>@endforelse
</tbody></table></div><x-pagination :paginator="$pages" :always="true"/>
</section>
@endsection
