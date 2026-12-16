@extends($studio ? 'layouts.workspace' : 'layouts.dashboard')
@if($studio)
@section('workspace', $accountMedia ? 'account' : 'creator')
@endif
@section('title','Media Library')
@section('content')
@php($videoSettings = $assets->contains(fn ($asset) => str_starts_with($asset->mime_type, 'video/')) ? \App\Support\VideoPlayerSettings::read() : null)
<link rel="stylesheet" href="{{ asset('css/media-library-video.css') }}?v=2">
<script defer src="{{ asset('js/media-library-video.js') }}?v=3"></script>
<div class="{{ $studio ? 'container inner-page' : '' }}">
  <div class="page-intro"><div class="eyebrow">Your media workspace</div><h1>Media Library</h1>
    <p>Upload JPEG, PNG, WebP, GIF animation, MP4 or WebM. Media stays private until attached to published content. Admins manage all media; other users manage their own files.</p></div>
  <section class="panel">
    <div class="panel-head"><h2>Images and videos <span class="count">{{ $assets->total() }}</span></h2>
      <a class="btn primary" href="{{ route($routePrefix.'.create') }}"><x-icon name="upload" size="17"/> Drag &amp; Drop | Upload</a>
    </div>
    <div class="table-scroll">
      <table class="data-table"><thead><tr><th>Preview</th><th>Public ID</th><th>Asset / description</th>@unless($studio)<th>Owner</th>@endunless<th>Products</th><th>Action</th></tr></thead>
        <tbody>
          @forelse($assets as $asset)
          <tr>
            <td>
              @if(str_starts_with($asset->mime_type,'video/'))
                <button class="media-video-thumb-trigger" type="button"
                  data-modal-open="media-{{ $asset->id }}"
                  aria-label="Preview video: {{ $asset->original_name }}"
                  title="Preview {{ $asset->original_name }}">
                  <video class="media-video-thumb-frame" data-media-video-thumb
                    data-media-source="{{ $asset->previewUrl() }}#t=0.15"
                    muted playsinline preload="none" aria-hidden="true"></video>
                  <span class="media-video-thumb-play" aria-hidden="true"><x-icon name="play" size="16"/></span>
                  <span class="media-video-thumb-type" aria-hidden="true">{{ $asset->mime_type === 'video/webm' ? 'WEBM' : 'MP4' }}</span>
                </button>
              @else
                <img class="media-thumb" src="{{ $asset->previewUrl() }}" alt="{{ $asset->alt_text }}" loading="lazy" width="56" height="56">
              @endif
            </td>
            <td class="mono">{{ $asset->public_id }}</td>
            <td><strong>{{ $asset->original_name }}</strong><div class="text-muted">{{ $asset->alt_text }}</div><div class="text-muted">{{ $asset->width && $asset->height ? $asset->width.' × '.$asset->height.' · ' : '' }}{{ number_format($asset->bytes / 1024) }} KB</div></td>
            @unless($studio)<td>{{ $asset->owner?->name }}</td>@endunless
            <td>{{ $asset->cover_listings_count }}</td>
            <td>
              <x-row-action-menu :id="'media-'.$asset->id" :label="$asset->original_name"><button type="button" data-modal-open="media-{{ $asset->id }}"><x-icon name="settings" size="16"/> Configure</button></x-row-action-menu>
              <dialog id="media-{{ $asset->id }}" class="config-dialog wide-dialog media-editor-dialog">
                <div class="dialog-heading"><h2>{{ $asset->original_name }}</h2><p>ID {{ $asset->public_id }} · {{ $asset->mime_type }}</p></div>
                @if(str_starts_with($asset->mime_type,'video/'))
                  <x-configured-video :media="$asset" :title="$asset->original_name" :settings="$videoSettings" private library/>
                  <p class="media-player-footnote" data-player-status>
                    Private preview. Only authorized users can watch unpublished media.
                  </p>
                @else
                  <img class="media-dialog-preview" src="{{ $asset->previewUrl() }}"
                    alt="{{ $asset->alt_text }}" loading="lazy">
                @endif
                
                @if($studio || in_array(auth()->user()->role,['super_admin','admin'],true))
                <form method="post" action="{{ route($routePrefix.'.update', $asset) }}">
                  @csrf @method('PATCH')
                  <label for="alt-{{ $asset->id }}">Accessible {{ str_starts_with($asset->mime_type, 'video/') ? 'video' : 'image' }} description</label>
                  <input id="alt-{{ $asset->id }}" name="alt_text" value="{{ $asset->alt_text }}" maxlength="180">
                  <div class="dialog-actions"><button class="btn primary" type="submit">Save media details</button></div>
                </form>
                @endif
                @if($asset->cover_listings_count === 0 && !$asset->featuredListings()->exists() && !$asset->featuredJobs()->exists())
                  <form method="post" action="{{ route($routePrefix.'.destroy', $asset) }}">
                    @csrf @method('DELETE')
                    <div class="dialog-actions"><button class="btn subtle" type="button" data-modal-close>Cancel</button><button class="btn danger" type="submit">Delete unused media</button></div>
                  </form>
                @else
                  <p class="hint">This media is linked to a product, listing or job; deletion is disabled.</p>
                  <div class="dialog-actions"><button class="btn subtle" type="button" data-modal-close>Close</button></div>
                @endif
              </dialog>
            </td>
          </tr>
          @empty
          <tr><td class="empty-cell" colspan="{{ $studio ? 5 : 6 }}">No media has been uploaded.</td></tr>
          @endforelse
        </tbody></table>
    </div><x-pagination :paginator="$assets"/>
  </section>
</div>
@endsection
