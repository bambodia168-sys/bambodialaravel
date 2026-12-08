@extends('layouts.dashboard')
@section('title','Select authorized destinations')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Select destinations</h1><p>Choose the authorized {{ $provider==='linkedin_member'?'LinkedIn Profile':($provider==='linkedin'?'LinkedIn Organization Pages':'Facebook Pages') }} to connect.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.pages') }}">Cancel</a></div>
<section class="panel smm-panel">
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.save-pages') }}">@csrf
@forelse($pages as $page)<label class="smm-page-row"><input type="checkbox" name="pages[]" value="{{ $page['id'] }}"> <x-social-provider-icon :provider="$provider==='linkedin_member'?'linkedin':$provider"/> {{ $page['name'] }}</label>
@empty<p>No eligible destinations were returned. Verify your provider permissions.</p>@endforelse
@if(count($pages))<button type="submit" class="btn primary">Connect selected destinations</button>@endif
</form>
</section>
@endsection
