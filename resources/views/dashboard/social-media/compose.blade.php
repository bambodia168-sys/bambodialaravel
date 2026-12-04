@extends('layouts.dashboard')
@section('title',$post ? 'View Post' : 'Create Post')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>{{ $post ? 'View Post' : 'Create Post' }}</h1><p>Prepare content for your organization Pages.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.posts') }}">All Posts</a></div>
<section class="panel smm-panel">
 @if(!$post || $post->status==='draft')
 @include('dashboard.social-media.form')
 @else
 <p>{{ \App\Models\SocialMediaPost::STATUSES[$post->status] ?? $post->status }}</p><p class="smm-body">{{ $post->body }}</p>
 @endif
 @if($post)
 <div class="smm-actions">
 <a class="btn subtle" href="{{ route('dashboard.social-media.media.index',$post) }}">Attachments</a>
 <a class="btn subtle" href="{{ route('dashboard.social-media.preview',$post) }}">Preview</a>
 <form method="post" action="{{ route('dashboard.social-media.duplicate',$post) }}">@csrf<button class="btn subtle" type="submit">Duplicate as draft</button></form>
 @if($post->status==='draft')<form method="post" action="{{ route('dashboard.social-media.destroy',$post) }}" onsubmit="return confirm('Delete this unpublished draft?')">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $post->version }}"><button class="btn subtle" type="submit">Delete draft</button></form>@endif
 </div>
 @endif
</section>
@endsection
