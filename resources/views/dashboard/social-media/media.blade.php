@extends('layouts.dashboard')
@section('title','Post attachments')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Post attachments</h1><p>Up to four photos, or one MP4 video.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.show',$post) }}">Back to post</a></div>
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section class="panel smm-panel"><h2>Selected media</h2>
@forelse($attachments as $item)
<div class="smm-actions">
@if($item->mime==='video/mp4')<video controls preload="metadata" style="max-width:220px" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}"></video>@else<img alt="Selected post photo" style="max-width:150px;max-height:120px;object-fit:contain" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}">@endif
@if($post->status==='draft')<form method="post" action="{{ route('dashboard.social-media.media.destroy',[$post,$item]) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $post->version }}"><button class="btn subtle">Remove</button></form>@endif
</div>
@empty<p class="text-muted">No media attached.</p>@endforelse
@if($post->status==='draft')
<form method="post" enctype="multipart/form-data" action="{{ route('dashboard.social-media.media.store',$post) }}" class="smm-form">@csrf<input type="hidden" name="version" value="{{ $post->version }}"><label for="upload">Upload photo or video</label><input id="upload" type="file" name="upload" accept="image/jpeg,image/png,video/mp4" required><button class="btn primary">Attach file</button></form>
@endif
</section>
@if($post->status==='draft')
<section class="panel smm-panel" aria-label="Media Library"><h2>Media Library</h2>
<p class="text-muted">Choose approved media. Each selected item is attached to your saved draft.</p>
<form method="get" class="smm-filter">
<label for="q" class="sr-only">Search approved media</label><input id="q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search approved media">
<label for="media-type" class="sr-only">Media type</label><select id="media-type" name="media_type"><option value="" @selected($mediaType==='')>All media</option><option value="photo" @selected($mediaType==='photo')>Photos</option><option value="video" @selected($mediaType==='video')>Videos</option></select>
<button class="btn subtle" type="submit">Search</button><a class="btn subtle" href="{{ route('dashboard.social-media.media.index',$post) }}">Reset</a>
</form>
<div class="smm-library-grid">
@forelse($assets as $asset)
<article class="smm-library-item">
@if($asset->mime_type==='video/mp4')<video controls preload="none" src="{{ $asset->previewUrl() }}"></video>@else<img alt="" loading="lazy" src="{{ $asset->previewUrl() }}">@endif
<strong title="{{ $asset->original_name }}">{{ $asset->original_name }}</strong><small class="text-muted">{{ $asset->mime_type==='video/mp4'?'Video':'Photo' }}</small>
<form method="post" action="{{ route('dashboard.social-media.media.store',$post) }}">@csrf<input type="hidden" name="version" value="{{ $post->version }}"><input type="hidden" name="asset_id" value="{{ $asset->id }}"><input type="hidden" name="return_to" value="composer"><button class="btn subtle" type="submit"><x-icon name="plus" size="16"/> Attach</button></form>
</article>
@empty<p class="text-muted">No approved media found.</p>@endforelse
</div>
<x-pagination :paginator="$assets" :always="true"/>
</section>
@endif
@endsection
