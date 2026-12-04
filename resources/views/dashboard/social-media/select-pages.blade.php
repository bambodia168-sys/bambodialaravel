@extends('layouts.dashboard')
@section('title','Select authorized Pages')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Select Pages</h1><p>Choose authorized {{ ucfirst($provider) }} Pages to connect.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.pages') }}">Cancel</a></div>
<section class="panel smm-panel">
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.save-pages') }}">@csrf
@forelse($pages as $page)<label><input type="checkbox" name="pages[]" value="{{ $page['id'] }}"> <x-social-provider-icon :provider="$provider"/> {{ $page['name'] }}</label>
@empty<p>No eligible Pages were returned. Verify your Page permissions.</p>@endforelse
@if(count($pages))<button type="submit" class="btn primary">Connect selected Pages</button>@endif
</form>
</section>
@endsection
