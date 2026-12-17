<section class="panel seo-section">
  <div class="panel-head"><div><h2>Google Search Console</h2><p>Read-only reporting from the verified property. Google data may be delayed; local sitemap totals are not Google indexing totals.</p></div><a class="btn subtle" href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer">Open Search Console</a></div>
  @if($console['state']==='not_configured')
    <div class="seo-notice"><strong>Connection not configured</strong><p>Enable the Search Console API in Google Cloud, grant a dedicated service account access to the verified domain property, and configure its private JSON file on the server. Do not paste credentials into this dashboard.</p><p>Server variables: <code>SEARCH_CONSOLE_CREDENTIALS</code> (absolute private file path) and <code>SEARCH_CONSOLE_PROPERTY</code> (for example, sc-domain:bambodia.com).</p></div>
  @elseif($console['state']==='unavailable')
    <div class="seo-notice"><strong>Connection unavailable</strong><p>Check the configured property, service account permissions, API enablement and server connectivity. No metrics are fabricated.</p></div>
  @else
    <p>{{ $consoleProperty }} · {{ $console['start'] }} – {{ $console['end'] }} · updated {{ $console['updated'] }}</p>
    @if(empty($console['totals']))<p>No completed search analytics rows were returned for this period.</p>@endif
    <div class="seo-summary">
      @foreach(['clicks'=>'Clicks','impressions'=>'Impressions','ctr'=>'CTR','position'=>'Average position'] as $key=>$label)
        <div class="seo-summary-card panel"><span>{{ $label }}</span><strong>{{ isset($console['totals'][$key]) ? ($key==='ctr' ? number_format($console['totals'][$key]*100,2).'%' : number_format($console['totals'][$key],$key==='position'?1:0)) : '—' }}</strong></div>
      @endforeach
    </div>
    <h3>Top pages</h3>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Page</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Position</th></tr></thead><tbody>
    @forelse($console['pages'] as $row)<tr><td class="seo-url">{{ $row['keys'][0] ?? 'Unknown' }}</td><td>{{ $row['clicks'] ?? '—' }}</td><td>{{ $row['impressions'] ?? '—' }}</td><td>{{ isset($row['ctr'])?number_format($row['ctr']*100,2).'%':'—' }}</td><td>{{ isset($row['position'])?number_format($row['position'],1):'—' }}</td></tr>
    @empty<tr><td colspan="5">No page rows returned.</td></tr>@endforelse
    </tbody></table></div>
    <h3>Submitted sitemaps</h3>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Sitemap</th><th>Last downloaded</th><th>Errors</th><th>Warnings</th></tr></thead><tbody>
    @forelse($console['sitemaps'] as $map)<tr><td class="seo-url">{{ $map['path'] ?? 'Unknown' }}</td><td>{{ $map['lastDownloaded'] ?? 'Pending' }}</td><td>{{ $map['errors'] ?? '—' }}</td><td>{{ $map['warnings'] ?? '—' }}</td></tr>
    @empty<tr><td colspan="4">No submitted sitemap records returned.</td></tr>@endforelse
    </tbody></table></div>
    <h3>Google URL inspection</h3>
    <form method="post" action="{{ route('dashboard.seo.console.inspect') }}" class="seo-filter">@csrf
      <label>Published sitemap URL<input name="url" required maxlength="400" type="url" list="seo-inspection-urls" placeholder="{{ config('app.url') }}/"></label>
      <datalist id="seo-inspection-urls">@foreach(array_slice($entries,0,500) as $entry)<option value="{{ $entry['url'] }}">@endforeach</datalist>
      <button type="submit" class="btn primary">Inspect indexed version</button>
    </form>
    @if($inspection=session('seo_inspection'))
      @if($inspection['state']==='connected')
      <dl class="seo-detail-list"><dt>URL</dt><dd>{{ $inspection['url'] }}</dd><dt>Verdict</dt><dd>{{ $inspection['verdict'] }}</dd><dt>Coverage</dt><dd>{{ $inspection['coverage'] }}</dd><dt>Last crawl</dt><dd>{{ $inspection['last_crawl'] ?? 'Not reported' }}</dd><dt>Google canonical</dt><dd>{{ $inspection['google_canonical'] ?? 'Not reported' }}</dd><dt>User canonical</dt><dd>{{ $inspection['user_canonical'] ?? 'Not reported' }}</dd></dl>
      @else<p>Google could not inspect the URL. Verify access and try again later.</p>@endif
    @endif
  @endif
</section>
