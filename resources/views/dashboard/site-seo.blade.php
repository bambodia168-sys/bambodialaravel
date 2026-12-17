@extends('layouts.dashboard')
@section('title','SEO Manager')
@push('head')
<link rel="stylesheet" href="{{ asset('css/seo-manager.css') }}?v=1">
<script defer src="{{ asset('js/seo-manager.js') }}?v=1"></script>
@endpush
@section('content')
<div class="page-intro">
  <h1>SEO Manager</h1>
  <p>Manage search visibility, public page metadata, social sharing and crawl discovery.</p>
</div>
<nav class="panel seo-tabs" aria-label="SEO manager sections">
  @foreach(\App\Support\SeoManager::TABS as $key=>$label)
    <a href="{{ route('dashboard.seo-settings',['tab'=>$key]) }}" @if($tab===$key) aria-current="page" class="seo-tab-active" @endif>{{ $label }}</a>
  @endforeach
</nav>
@if($tab==='general')
  <div class="seo-summary">
    <div class="panel seo-summary-card"><span>Public indexing</span><strong>{{ \App\Models\SiteSetting::setting('seo.default_robots')==='index,follow'?'Enabled':'Disabled' }}</strong><small>Private pages have protected indexing rules.</small></div>
    <div class="panel seo-summary-card"><span>Page overrides</span><strong>{{ $pages->total() }}</strong><a href="{{ route('dashboard.seo-settings',['tab'=>'pages']) }}">Manage pages</a></div>
    <div class="panel seo-summary-card"><span>Crawl discovery</span><strong>Dynamic sitemap</strong><a href="{{ route('dashboard.seo-settings',['tab'=>'sitemap']) }}">View inventory</a></div>
  </div>
  @include('dashboard.partials.site-settings-table',['heading'=>'Global SEO defaults','settingAction'=>route('dashboard.seo-settings.update')])
@elseif($tab==='pages')
  @include('dashboard.partials.seo-page-manager')
@elseif($tab==='social')
  <section class="panel seo-section">
    <div class="panel-head"><div><h2>Social sharing</h2><p>Open Graph and X cards use the page’s featured media first, then a page override or localized brand image.</p></div><a class="btn subtle" href="{{ route('dashboard.site-identity') }}">Manage brand images</a></div>
    <div class="seo-preview-pair">
      <article class="seo-preview-card seo-social-preview"><h3>Current default link card</h3><img src="{{ $sharingImage }}" alt="Current social sharing image" referrerpolicy="no-referrer"><strong>{{ $identity['title'] }}</strong><p>{{ $identity['description'] }}</p><small>{{ parse_url(config('app.url'),PHP_URL_HOST) }}</small></article>
      <article class="seo-preview-card"><h3>Sharing metadata</h3><dl class="seo-detail-list"><dt>Open Graph title</dt><dd>{{ $identity['title'] }}</dd><dt>Open Graph description</dt><dd>{{ $identity['description'] }}</dd><dt>Image</dt><dd>{{ $sharingImage }}</dd><dt>X card</dt><dd>{{ $sharingImage?'summary_large_image':'summary' }}</dd></dl><p>Link previews in Facebook, Telegram and X can differ or be cached. Recommended image size: 1200 × 630 px.</p></article>
    </div>
  </section>
  @include('dashboard.partials.site-settings-table',['heading'=>'Social configuration','definitions'=>array_intersect_key($definitions,array_flip(['seo.facebook_app_id','seo.default_og_image'])),'settingAction'=>route('dashboard.seo-settings.update')])
@elseif($tab==='schema')
  <section class="panel seo-section"><div class="panel-head"><div><h2>Structured data</h2><p>JSON-LD is generated from real public content. Private and noindex pages do not receive these entities.</p></div></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Schema type</th><th>Applies to</th></tr></thead><tbody>
      @foreach(['Organization'=>'Public indexable pages','WebSite'=>'Homepage','Product'=>'Published digital products (actual price and currency when present)','Service'=>'Public project, freelance and service listings','Article'=>'Published blog articles','BreadcrumbList'=>'Public content and marketplace pages'] as $type=>$meaning)<tr><td><strong>{{ $type }}</strong></td><td>{{ $meaning }}</td></tr>@endforeach
    </tbody></table></div>
    <p><a class="btn subtle" href="https://search.google.com/test/rich-results" target="_blank" rel="noopener noreferrer">Test rich results with Google</a></p>
  </section>
  @include('dashboard.partials.site-settings-table',['heading'=>'Schema configuration','definitions'=>array_intersect_key($definitions,array_flip(['seo.structured_data'])),'settingAction'=>route('dashboard.seo-settings.update')])
@elseif($tab==='sitemap')
  <section class="panel seo-section"><div class="panel-head"><div><h2>XML sitemap <span class="count">{{ count($entries) }}</span></h2><p>Live inventory from the same generator as the public sitemap. This is not a count of URLs indexed by Google.</p></div><a class="btn primary" href="{{ \App\Support\SeoIndexing::absolute('/sitemap.xml') }}" target="_blank" rel="noopener noreferrer">Open sitemap.xml</a></div>
    <div class="seo-detail-list"><strong>Endpoint</strong><a href="{{ \App\Support\SeoIndexing::absolute('/sitemap.xml') }}">{{ \App\Support\SeoIndexing::absolute('/sitemap.xml') }}</a><strong>Included</strong><span>Indexable published canonical URLs</span></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Canonical URL</th><th>Last modified</th></tr></thead><tbody>
      @forelse(array_slice($entries,0,100) as $entry)<tr><td class="seo-url"><a href="{{ $entry['url'] }}" target="_blank" rel="noopener noreferrer">{{ $entry['url'] }}</a></td><td>{{ $entry['lastmod'] ?? 'Not specified' }}</td></tr>@empty<tr><td colspan="2">No URLs currently qualify for discovery.</td></tr>@endforelse
    </tbody></table></div><p>Showing up to 100 URLs. The XML contains the complete generated inventory.</p>
  </section>
@elseif($tab==='robots')
  <section class="panel seo-section"><div class="panel-head"><div><h2>Robots.txt</h2><p>Managed crawler rules keep public discovery available. Private-page noindex protection remains separate.</p></div><a class="btn subtle" href="{{ \App\Support\SeoIndexing::absolute('/robots.txt') }}" target="_blank" rel="noopener noreferrer">Open robots.txt</a></div>
    <pre class="seo-code">{{ \App\Support\SeoManager::robotsText() }}</pre>
  </section>
  @include('dashboard.partials.site-settings-table',['heading'=>'Crawler directives','definitions'=>array_intersect_key($definitions,array_flip(['seo.block_ai_crawlers'])),'settingAction'=>route('dashboard.seo-settings.update')])
@elseif($tab==='redirects')
  <section class="panel seo-section"><div class="panel-head"><div><h2>Permanent redirects (301)</h2><p>Map obsolete, unmatched public paths to published sitemap URLs. Existing routes, private paths, external domains and redirect chains are not eligible.</p></div></div>
    <form method="post" action="{{ route('dashboard.seo.redirects.store') }}" class="seo-filter">
      @csrf
      <label>Old public path<input required maxlength="180" name="source" placeholder="/old-services"></label>
      <label>New canonical path or query<input required name="target" maxlength="180" list="seo-redirect-destinations" placeholder="/search?type=service"></label>
      <datalist id="seo-redirect-destinations">@foreach(array_slice($entries,0,500) as $entry)<option value="{{ $entry['key'] }}">@endforeach</datalist>
      <button type="submit" class="btn primary">Save redirect</button>
    </form>
    <p>Enter an existing managed source again to update its destination.</p>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Old path</th><th>Destination</th><th>Status</th><th>Action</th></tr></thead><tbody>
      @forelse($redirects as $rule)<tr><td class="seo-url">{{ $rule['source'] }}</td><td class="seo-url">{{ $rule['target'] }}</td><td>{{ in_array($rule['target'],array_column($entries,'key'),true)?'301':'Destination unavailable' }}</td><td><form method="post" action="{{ route('dashboard.seo.redirects.destroy') }}">@csrf @method('DELETE')<input type="hidden" name="source" value="{{ $rule['source'] }}"><button class="btn subtle compact" type="submit">Remove</button></form></td></tr>
      @empty<tr><td colspan="4">No custom redirects yet.</td></tr>@endforelse
    </tbody></table></div>
    <h3>Built-in marketplace redirects</h3><p>/marketplace and the previous products, projects, services, freelancers and supported category paths redirect to the matching search route. These protected compatibility rules remain in code.</p>
  </section>
@elseif($tab==='languages')
  <section class="panel seo-section"><div class="panel-head"><div><h2>Multilingual SEO</h2><p>Hreflang alternate links use enabled languages and respect canonical and noindex rules. Detail pages require explicit localized metadata.</p></div><a class="btn subtle" href="{{ route('dashboard.languages.index') }}">Manage languages</a></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Language</th><th>Code</th><th>Homepage equivalent</th><th>Metadata</th></tr></thead><tbody>
      @foreach($languages as $code)<tr><td>{{ \App\Models\SiteLanguage::CATALOG[$code] ?? $code }}</td><td>{{ $code }}</td><td><a href="{{ \App\Support\SeoIndexing::absolute('/','',$code) }}" target="_blank" rel="noopener noreferrer">/{{ $code }}</a></td><td><a href="{{ route('dashboard.seo-settings',['tab'=>'pages','language'=>$code]) }}">Manage overrides</a></td></tr>@endforeach
    </tbody></table></div><p>Homepage and discovery pages use localized site identity and translated interface text. For independent content, add translated page overrides in Page SEO.</p>
  </section>
  @include('dashboard.partials.site-settings-table',['heading'=>'Multilingual configuration','definitions'=>array_intersect_key($definitions,array_flip(['seo.hreflang'])),'settingAction'=>route('dashboard.seo-settings.update')])
@elseif($tab==='console')
  @include('dashboard.partials.seo-search-console')
@elseif($tab==='audit')
  <section class="panel seo-section"><div class="panel-head"><div><h2>SEO configuration audit <span class="count">{{ count($issues) }}</span></h2><p>Checks metadata overrides, canonical keys, sitemap eligibility, duplicate configured titles and descriptions, and default indexing. This is a configuration audit, not a full external website crawl.</p></div><a class="btn subtle" href="{{ route('dashboard.seo-settings',['tab'=>'audit']) }}">Run again</a></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Severity</th><th>Page / setting</th><th>Finding</th></tr></thead><tbody>
      @forelse($issues as $issue)<tr><td><span class="seo-severity seo-severity-{{ strtolower($issue['severity']) }}">{{ $issue['severity'] }}</span></td><td class="seo-url">{{ $issue['page'] }}</td><td>{{ $issue['message'] }}</td></tr>
      @empty<tr><td colspan="3">No configuration issues detected.</td></tr>@endforelse
    </tbody></table></div>
  </section>
@endif
@endsection
