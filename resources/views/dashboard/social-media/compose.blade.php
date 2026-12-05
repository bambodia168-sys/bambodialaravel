@extends('layouts.dashboard')
@section('title',$post ? 'View Post' : 'Create Post')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>{{ $post ? 'View Post' : 'Create Post' }}</h1><p>Prepare content for your connected Facebook and LinkedIn destinations.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.posts') }}">All Posts</a></div>
<section class="panel smm-panel">
 @if(!$post || $post->status==='draft')
 @include('dashboard.social-media.form')
 @else
 <p>{{ \App\Models\SocialMediaPost::STATUSES[$post->status] ?? $post->status }}</p><p class="smm-body">{{ $post->body }}</p>
 @endif
</section>
@if(!$post || $post->status==='draft')
<section class="panel smm-panel" aria-label="Media Library">
 <h2>Media Library</h2>
 <p class="text-muted">{{ $post ? 'Choose approved photos or video below. Save any content changes before attaching.' : 'Browse recent approved media. Save your draft first to attach photos or video without leaving this builder.' }}</p>
 @if($post)<form method="get" class="smm-filter" action="{{ route('dashboard.social-media.show',$post) }}"><label class="sr-only" for="smm-media-q">Search Media Library</label><input id="smm-media-q" name="media_q" maxlength="100" value="{{ $mediaSearch }}" placeholder="Search approved media"><button class="btn subtle" type="submit">Search</button><a class="btn subtle" href="{{ route('dashboard.social-media.show',$post) }}">Reset</a></form>@endif
 <div class="smm-library-grid">
 @forelse($mediaAssets as $asset)
 <article class="smm-library-item">
 @if($asset->mime_type==='video/mp4')<video controls preload="none" src="{{ $asset->previewUrl() }}"></video>@else<img alt="" loading="lazy" src="{{ $asset->previewUrl() }}">@endif
 <span>{{ $asset->original_name }}</span>
 @if($post)<form method="post" action="{{ route('dashboard.social-media.media.store',$post) }}">@csrf<input type="hidden" name="version" value="{{ $post->version }}"><input type="hidden" name="asset_id" value="{{ $asset->id }}"><input type="hidden" name="return_to" value="composer"><button class="btn subtle" type="submit">Attach</button></form>@endif
 </article>
 @empty<p class="text-muted">No approved media found.</p>@endforelse
 </div>
 @if($post)<x-pagination :paginator="$mediaAssets" :always="false"/><a class="btn subtle" href="{{ route('dashboard.social-media.media.index',$post) }}">Browse Media Library</a>@endif
</section>
@endif
@if($post)
<section class="panel smm-panel">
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
</section>
@endif
@endsection
