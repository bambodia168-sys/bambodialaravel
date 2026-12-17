@php $entry=$seoEntry??null; @endphp
<div class="settings-form" style="padding:0;border:0">
  <label>Canonical public path and query (without language prefix)
    <input name="path" required maxlength="180" list="seo-priority-paths" placeholder="/search?type=service"
      value="{{ $entry?->path??'' }}">
  </label>
  <label>Language
    <select name="locale" required>
      @foreach(\App\Http\Middleware\SetLocale::SUPPORTED as $code)
        <option value="{{ $code }}" @selected(($entry?->locale??'en')===$code)>{{ strtoupper($code) }}</option>
      @endforeach
    </select>
  </label>
  <p class="seo-help">Use a suggested landing page, or an exact public canonical path. For individual listings include the complete ?= identifier.</p>
  <label>SEO title <input name="title" required minlength="4" maxlength="180" value="{{ $entry?->title??'' }}"></label>
  <label>Description <textarea name="description" required minlength="12" maxlength="320" rows="3">{{ $entry?->description??'' }}</textarea></label>
  <label>Keywords (optional) <input name="keywords" maxlength="400" value="{{ $entry?->keywords??'' }}"></label>
  <label>Canonical URL (optional; leave blank for automatic self-canonical) <input type="url" name="canonical_url" maxlength="400" placeholder="https://example.com/page" value="{{ $entry?->canonical_url??'' }}"></label>
  <label>Social preview image (optional, HTTPS) <input type="url" name="og_image_url" maxlength="400" value="{{ $entry?->og_image_url??'' }}"></label>
  <label>Indexing
    <select name="is_indexable"><option value="1" @selected($entry?->is_indexable??true)>Index / Follow</option><option value="0" @selected($entry && !$entry->is_indexable)>Noindex / Nofollow</option></select>
  </label>
  <label>Status
    <select name="is_active"><option value="1" @selected($entry?->is_active??true)>Active</option><option value="0" @selected($entry && !$entry->is_active)>Inactive</option></select>
  </label>
</div>

<div class="seo-preview-pair" data-seo-preview data-site="{{ rtrim(config('app.url'),'/') }}" data-fallback-image="{{ $sharingImage ?? '' }}">
  <div class="seo-preview-card">
    <h3>Search result preview</h3>
    <div class="seo-preview-url" data-preview-url>{{ config('app.url') }}</div>
    <strong class="seo-search-title" data-preview-title>{{ $entry?->title ?? 'Your search title' }}</strong>
    <p data-preview-description>{{ $entry?->description ?? 'Your page description appears here.' }}</p>
    <small data-preview-length>Enter title and description</small>
  </div>
  <div class="seo-preview-card seo-social-preview">
    <h3>Social link preview</h3>
    <img alt="Social preview image" referrerpolicy="no-referrer" data-preview-image src="{{ $entry?->og_image_url ?: ($sharingImage ?? '') }}">
    <strong data-preview-title>{{ $entry?->title ?? 'Your social title' }}</strong>
    <p data-preview-description>{{ $entry?->description ?? 'Your link description appears here.' }}</p>
  </div>
</div>
