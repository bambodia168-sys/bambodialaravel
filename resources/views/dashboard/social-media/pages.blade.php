@extends('layouts.dashboard')
@section('title','Connected Pages')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Connected Pages</h1><p>Facebook Pages and LinkedIn Organization Pages only.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.overview') }}">Overview</a></div>
<section class="panel smm-panel"><h2>Page connections</h2><p class="text-muted">Provider authorization is not available in this foundation preview. No tokens are requested or stored through this interface.</p>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Platform</th><th>Page</th><th>Status</th><th>Expiration (Cambodia)</th></tr></thead><tbody>
@forelse($pages as $page)<tr><td>{{ ucfirst($page->provider) }}</td><td>{{ $page->name }}</td><td>{{ $page->disconnected_at ? 'Disconnected' : ($page->expires_at?->isPast() ? 'Expired' : ($page->verified_at ? 'Verified' : 'Unverified')) }}</td><td>{{ $page->expires_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') ?? 'Not available' }}</td></tr>@empty<tr><td colspan="4" class="empty-cell">No Pages connected.</td></tr>@endforelse
</tbody></table></div><x-pagination :paginator="$pages" :always="true"/>
</section>
@endsection
