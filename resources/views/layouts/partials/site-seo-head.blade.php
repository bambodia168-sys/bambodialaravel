@php
  $siteName=\App\Models\SiteSetting::setting('identity.name');
  $locale=app()->getLocale();
  $identity=\App\Support\SiteIdentity::metadata($locale);
  $home=request()->routeIs('home', 'localized.*.home');
  $seoPage=\App\Models\SiteSeoPage::forRequest(request());
  if ($home && $seoPage && $seoPage->locale !== $locale) {
    $seoPage=null;
  }
  $requestedTitle=trim($__env->yieldContent('title',''));
  $pageTitle=$seoPage?->title
    ?: (!$home && $requestedTitle!=='' && $requestedTitle!==$siteName ? $requestedTitle.' · '.$siteName : $identity['title']);
  $requestedDescription=trim($__env->yieldContent('meta_description',''));
  $pageDescription=$seoPage?->description
    ?: ($requestedDescription!=='' ? $requestedDescription : $identity['description']);
  $privatePath=!\App\Support\SeoIndexing::isPublicRoute(request());
  $robots=\App\Support\SeoIndexing::robots(request(), $seoPage, $__env->yieldContent('seo_noindex') === '1');
  $canonical=(!$privatePath ? $seoPage?->canonical_url : null)
    ?: \App\Support\SeoIndexing::canonical(request(), trim($__env->yieldContent('canonical_path','')) ?: null);
  $facebookAppId=trim(\App\Models\SiteSetting::setting('seo.facebook_app_id'));
  $keywords=$seoPage?->keywords ?: \App\Models\SiteSetting::setting('seo.default_keywords');
  $ogImage=trim($__env->yieldContent('social_image',''))
    ?: ($seoPage?->og_image_url ?: \App\Support\SiteIdentity::sharingImage($locale));
  $alternates=\App\Support\SeoIndexing::alternates(request(), $canonical, $robots);
  $schema=(!$privatePath && $robots === 'index,follow') ? \App\Support\SeoStructuredData::graph(request(), $canonical, $pageTitle, $pageDescription, $ogImage, ($listing??null) instanceof \App\Models\MarketplaceListing ? $listing : null, ($entry??null) instanceof \App\Models\ContentEntry ? $entry : null) : [];
@endphp
<title>{{ $pageTitle }}</title>
<meta name="description" content="{{ $pageDescription }}">
<meta name="robots" content="{{ $robots }}">
@if($keywords!=='')<meta name="keywords" content="{{ $keywords }}">@endif
<link rel="canonical" href="{{ $canonical }}">
@if(!$privatePath && preg_match('/\A[0-9]{1,32}\z/', $facebookAppId))
<meta property="fb:app_id" content="{{ $facebookAppId }}">
@endif
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:title" content="{{ $pageTitle }}">
<meta property="og:description" content="{{ $pageDescription }}">
<meta property="og:url" content="{{ $canonical }}">
@if($ogImage!=='')<meta property="og:image" content="{{ $ogImage }}">@endif
<meta name="twitter:card" content="{{ $ogImage!==''?'summary_large_image':'summary' }}">
<meta name="twitter:title" content="{{ $pageTitle }}">
<meta name="twitter:description" content="{{ $pageDescription }}">
@if($ogImage!=='')<meta name="twitter:image" content="{{ $ogImage }}">@endif
@foreach($alternates as $language => $alternate)
<link rel="alternate" hreflang="{{ $language }}" href="{{ $alternate }}">
@endforeach
@if($schema)
<script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
@endif
