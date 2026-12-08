@extends('layouts.dashboard')
@section('title',$post ? 'View Post' : 'Create Post')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>{{ $post ? 'View Post' : 'Create Post' }}</h1><p>Prepare content for your connected Facebook and LinkedIn destinations{{ config('telegram_listings.composer_enabled') ? ' and Telegram Group' : '' }}.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.posts') }}">All Posts</a></div>
<section class="panel smm-panel">
 @if(!$post || $post->status==='draft')
 @include('dashboard.social-media.form')
 @else
 <div class="smm-composer smm-composer-layout">
 <div class="smm-editor-column">
 <p>{{ \App\Models\SocialMediaPost::STATUSES[$post->status] ?? $post->status }}</p><p class="smm-body">{{ $post->publishingBody() }}</p>
 @if($post->publishing_body!==null)<details><summary>Original post content</summary><p class="smm-body">{{ $post->body }}</p></details>@endif
 <div class="smm-composer-actionbar"><a class="btn primary" href="{{ route('dashboard.social-media.preview',$post) }}">Review saved post</a><form method="post" action="{{ route('dashboard.social-media.duplicate',$post) }}">@csrf<button class="btn subtle" type="submit">Duplicate as draft</button></form></div>
 </div>
 <aside class="smm-composer-sidebar" aria-label="Post settings">@include('dashboard.social-media.attachment-sidebar')</aside>
 </div>
 @endif
</section>
@endsection
