@php
  $siteFaviconLight=\App\Models\SiteBrandAsset::urlFor('favicon_light');
  $siteFaviconDark=\App\Models\SiteBrandAsset::urlFor('favicon_dark');
@endphp
<link rel="icon" type="image/png" href="{{ $siteFaviconLight }}" data-site-theme-icon
  data-light-href="{{ $siteFaviconLight }}" data-dark-href="{{ $siteFaviconDark }}">
<link rel="apple-touch-icon" href="{{ \App\Models\SiteBrandAsset::urlFor('touch_icon') }}">
<link rel="manifest" href="{{ route('localized.'.app()->getLocale().'.site.manifest') }}">
<script defer fetchpriority="low" src="{{ asset('js/site-identity-theme-icon.js') }}?v=2"></script>
