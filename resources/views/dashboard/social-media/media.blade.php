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
@if($post->status==='draft')<section class="panel smm-panel"><h2>Media Library</h2><form method="get" class="smm-actions"><label for="q" class="sr-only">Search approved media</label><input id="q" name="q" value="{{ $search }}" maxlength="100" placeholder="Search approved media"><button class="btn subtle">Search</button></form>
<div class="table-scroll"><table class="data-table"><thead><tr><th>Preview</th><th>Name</th><th>Action</th></tr></thead><tbody>
@forelse($assets as $asset)<tr><td>@if($asset->mime_type==='video/mp4')<video controls preload="none" style="width:110px" src="{{ $asset->previewUrl() }}"></video>@else<img alt="" style="width:85px" src="{{ $asset->previewUrl() }}">@endif</td><td>{{ $asset->original_name }}</td><td><form method="post" action="{{ route('dashboard.social-media.media.store',$post) }}">@csrf<input type="hidden" name="version" value="{{ $post->version }}"><input type="hidden" name="asset_id" value="{{ $asset->id }}"><button class="btn subtle">Attach</button></form></td></tr>@empty<tr><td colspan="3">No approved media found.</td></tr>@endforelse
</tbody></table></div><x-pagination :paginator="$assets" :always="true"/></section>@endif
@endsection
