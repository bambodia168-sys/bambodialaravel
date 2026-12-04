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
 <hr class="smm-divider">
 <h2>Attachments</h2>
 <p class="text-muted">Up to four JPEG or PNG photos (5 MB each), or one MP4 video.</p>
 <div class="smm-attachment-grid">
 @foreach($attachments as $item)
 <figure>
 @if($item->mime==='video/mp4')<video controls preload="metadata" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}"></video>
 @else<img alt="Attached post photo" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}">@endif
 </figure>
 @endforeach
 </div>
 @if($post->status==='draft')
 <form class="smm-form" method="post" enctype="multipart/form-data" action="{{ route('dashboard.social-media.media.store',$post) }}">@csrf
 <input type="hidden" name="version" value="{{ $post->version }}"><input type="hidden" name="return_to" value="composer">
 <label for="smm-upload">Upload media</label><input id="smm-upload" type="file" name="upload" accept="image/jpeg,image/png,video/mp4" required>
 <div class="smm-actions"><button type="submit" class="btn subtle"><x-icon name="image" size="17"/> Attach file</button><a class="btn subtle" href="{{ route('dashboard.social-media.media.index',$post) }}">Browse Media Library</a></div>
 </form>
 @endif
 <hr class="smm-divider">
 <div class="smm-actions">
 <a class="btn subtle" href="{{ route('dashboard.social-media.media.index',$post) }}">Manage attachments</a>
 <a class="btn primary" href="{{ route('dashboard.social-media.preview',$post) }}">Review saved post</a>
 <form method="post" action="{{ route('dashboard.social-media.duplicate',$post) }}">@csrf<button class="btn subtle" type="submit">Duplicate as draft</button></form>
 @if($post->status==='draft')<form method="post" action="{{ route('dashboard.social-media.destroy',$post) }}" onsubmit="return confirm('Delete this unpublished draft?')">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $post->version }}"><button class="btn subtle" type="submit">Delete draft</button></form>@endif
 </div>
 @endif
</section>
@endsection
