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
  <p class="launch-note text-muted">Draft owners can upload private originals before publication. Reviewers can screen, inspect and review rights while a release is pending; final release approval requires a published product. Checks are based on saved records, not file integrity, price or live checkout verification.</p>
  @if(in_array(auth()->user()->role,['admin','super_admin'],true))
    <div class="launch-links"><a class="btn subtle" href="{{ route('dashboard.licenses.index') }}">License Manager</a><a class="btn subtle" href="{{ route('dashboard.vault.index') }}">File Vault review</a></div>
  @endif
  <div class="table-scroll">
    <table class="data-table launch-checklist">
      <thead><tr><th scope="col">Product</th><th scope="col">Listing status</th><th scope="col">Readiness</th><th scope="col">Recorded checks</th><th scope="col">Release preparation &amp; next actions</th></tr></thead>
      <tbody>
        @forelse($products as $product)
          @php($report = $readiness[$product->id])
          <tr>
            <td><strong>{{ $product->title }}</strong><div class="text-muted mono">{{ $product->public_id }}</div></td>
            <td><span class="role-pill">{{ $statuses[$product->status] ?? ucfirst($product->status) }}</span></td>
            <td><span class="launch-status {{ count($report['blockers']) ? 'launch-attention' : 'launch-recorded' }}">{{ $report['state'] }}</span><div class="text-muted">{{ count($report['checks']) - count($report['blockers']) }}/{{ count($report['checks']) }} checks</div></td>
            <td><details><summary>{{ count($report['blockers']) ? count($report['blockers']).' recorded issues' : 'View passing checks' }}</summary><ul class="launch-checks">
              @foreach($report['checks'] as $label=>$passes)
                <li><span class="{{ $passes ? 'launch-pass' : 'launch-attention' }}">{{ $passes ? 'Pass' : 'Review' }}</span><span>{{ $label }}</span></li>
              @endforeach
            </ul></details></td>
            <td>
              <strong>{{ $report['release_stage'] }}</strong>
              <div class="text-muted">{{ $report['release_counts']['pending'] }} pending · {{ $report['release_counts']['approved'] }} approved · {{ $report['release_counts']['rejected'] + $report['release_counts']['disabled'] }} rejected/disabled</div>
              @if($report['pending_prepared'])<div class="text-muted">{{ $report['pending_prepared'] }} pending version(s) with recorded scan, rights review and inspection</div>@endif
              @if($report['next_actions'])<ul class="launch-checks">@foreach($report['next_actions'] as $action)<li>{{ $action }}</li>@endforeach</ul>@endif
              <div class="launch-links">
                <a class="btn subtle compact" href="{{ route('dashboard.products.index', ['q'=>$product->public_id]) }}">Open inventory</a>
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
