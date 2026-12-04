@extends('layouts.dashboard')
@section('title','Publication preview')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Publication preview</h1><p>Review saved content and destinations. Nothing has been published.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.show',$post) }}">Back to post</a></div>
<section class="panel smm-panel"><h2>Post content</h2><p class="smm-body">{{ $post->body }}</p><div class="smm-actions">@foreach($attachments as $item)@if($item->mime==='video/mp4')<video controls preload="metadata" style="max-width:240px" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}"></video>@else<img alt="Post photo" style="max-width:180px" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}">@endif @endforeach</div></section>
<section class="panel smm-panel"><h2>Destinations</h2>@forelse($pages as $page)<p><x-social-provider-icon :provider="$page->provider"/> {{ $page->name }} · Public · {{ $page->disconnected_at||$page->expires_at?->isPast()?'Connection unavailable':'Saved destination' }}</p>@empty<p>No Pages selected.</p>@endforelse<p>Publication time: not confirmed. Publishing remains disabled in this preview.</p></section>
@endsection
