<div class="page-intro">
  <h1>Product Launch &amp; Readiness Center</h1>
  <p>Prepare catalog metadata and private releases before launch; distinguish pending file review from final release approval. No product or release is changed by this report.</p>
</div>
<section class="panel launch-panel" aria-labelledby="launch-summary-title">
  <div class="panel-head"><h2 id="launch-summary-title">Catalog overview</h2><span class="text-muted">All non-deleted products</span></div>
  <div class="launch-metrics">
    @foreach(['total'=>'Product records','draft'=>'Drafts','review'=>'Awaiting review','public'=>'Public catalog eligible'] as $key=>$label)
      <div class="launch-metric"><span>{{ $label }}</span><strong>{{ number_format($launchSummary[$key]) }}</strong></div>
    @endforeach
  </div>
  <div class="launch-links">
    <a class="btn subtle" href="{{ route('dashboard.products.index', ['tab'=>'readiness','status'=>'draft']) }}">Drafts</a>
    <a class="btn subtle" href="{{ route('dashboard.products.index', ['tab'=>'readiness','status'=>'review_queue']) }}">Review queue</a>
    <a class="btn subtle" href="{{ route('dashboard.products.index', ['tab'=>'readiness','status'=>'published']) }}">Published records</a>
  </div>
</section>
<section class="panel launch-panel" aria-labelledby="launch-checklist-title">
  <div class="panel-head">
    <h2 id="launch-checklist-title">Product readiness checklist <span class="count">{{ $products->total() }}</span></h2>
    <form class="table-search" method="get" action="{{ route('dashboard.products.index') }}">
      <input type="hidden" name="tab" value="readiness">
      @if($owner !== null)<input type="hidden" name="owner" value="{{ $owner }}">@endif
      @if($category !== null)<input type="hidden" name="category" value="{{ $category }}">@endif
      <input name="q" value="{{ $search }}" placeholder="Search title or public ID" aria-label="Search products" maxlength="120">
      <select class="table-select" name="status" aria-label="Filter product status">
        @foreach($statuses as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach
      </select>
      <button class="btn subtle" type="submit">Filter</button>
      <a class="btn subtle" href="{{ route('dashboard.products.index', ['tab'=>'readiness']) }}">Reset</a>
    </form>
  </div>
  <p class="launch-note text-muted">Draft owners can upload private originals before publication. Reviewers can screen, inspect and review rights while a release is pending; final release approval requires a published product. Catalog and release checks are advisory and based on saved records. Use Check files on one product to verify cover availability and the newest eligible original. No checks bypass review or confirm live checkout.</p>
  @if(in_array(auth()->user()->role,['admin','super_admin'],true))
    <div class="launch-links"><a class="btn subtle" href="{{ route('dashboard.licenses.index') }}">License Manager</a><a class="btn subtle" href="{{ route('dashboard.vault.index') }}">File Vault review</a></div>
  @endif
  <div class="table-scroll">
    <table class="data-table launch-checklist">
      <thead><tr><th scope="col">Product</th><th scope="col">Listing status</th><th scope="col">Catalog preparation</th><th scope="col">Recorded release readiness</th><th scope="col">Release preparation &amp; next actions</th></tr></thead>
      <tbody>
        @forelse($products as $product)
          @php($report = $readiness[$product->id])
          <tr>
            <td><strong>{{ $product->title }}</strong><div class="text-muted mono">{{ $product->public_id }}</div></td>
            <td><span class="role-pill">{{ $statuses[$product->status] ?? ucfirst($product->status) }}</span></td>
            <td>
              @php($catalog = $report['catalog_preparation'])
              @php($catalogPassed = count(array_filter($catalog)))
              <span class="launch-status {{ $catalogPassed === count($catalog) ? 'launch-recorded' : 'launch-attention' }}">{{ $catalogPassed }}/{{ count($catalog) }} catalog checks</span>
              <details><summary>View catalog checklist</summary><ul class="launch-checks">
                @foreach($catalog as $label=>$passes)
                  <li><span class="{{ $passes ? 'launch-pass' : 'launch-attention' }}">{{ $passes ? 'Pass' : 'Review' }}</span><span>{{ $label }}</span></li>
                @endforeach
              </ul></details>
              <div class="text-muted">Owner: {{ $product->creator?->name ?? 'Unavailable' }}</div>
            </td>
            <td><span class="launch-status {{ count($report['blockers']) ? 'launch-attention' : 'launch-recorded' }}">{{ $report['state'] }}</span><div class="text-muted">{{ count($report['checks']) - count($report['blockers']) }}/{{ count($report['checks']) }} recorded checks</div><details><summary>{{ count($report['blockers']) ? count($report['blockers']).' recorded issues' : 'View passing checks' }}</summary><ul class="launch-checks">
              @foreach($report['checks'] as $label=>$passes)
                <li><span class="{{ $passes ? 'launch-pass' : 'launch-attention' }}">{{ $passes ? 'Pass' : 'Review' }}</span><span>{{ $label }}</span></li>
              @endforeach
            </ul></details></td>
            <td>
              <strong>{{ $report['release_stage'] }}</strong>
              <div class="text-muted">{{ $report['release_counts']['pending'] }} pending · {{ $report['release_counts']['approved'] }} approved · {{ $report['release_counts']['rejected'] + $report['release_counts']['disabled'] }} rejected/disabled</div>
              @if($report['pending_prepared'])<div class="text-muted">{{ $report['pending_prepared'] }} pending version(s) with recorded scan, rights review and inspection</div>@endif
              @if($report['next_actions'])<ul class="launch-checks">@foreach($report['next_actions'] as $action)<li>{{ $action }}</li>@endforeach</ul>@endif
              @if($checkedProductId === $product->id && $fileCheck)<x-launch-file-check :check="$fileCheck"/>@endif
              <div class="launch-links">
                <a class="btn subtle compact" href="{{ route('dashboard.products.index', ['q'=>$product->public_id]) }}">Open inventory</a>
                @if(in_array(auth()->user()->role,['admin','super_admin'],true))
                  <a class="btn subtle compact" href="{{ route('dashboard.products.index',['tab'=>'readiness','q'=>$product->public_id,'preflight'=>$product->public_id]) }}">Check files</a>
                  <a class="btn subtle compact" href="{{ route('dashboard.vault.index',['status'=>'all','product'=>$product->public_id]) }}">Review this vault</a>
                @endif
                @if((int)auth()->id()===(int)$product->user_id && auth()->user()->isCreator())
                  <a class="btn subtle compact" href="{{ route('studio.vault.index',$product) }}">Open my releases</a>
                @endif
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="empty-cell">No products match these filters.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <x-pagination :paginator="$products"/>
</section>
