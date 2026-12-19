<div class="page-intro">
  <h1>Product Launch &amp; Readiness Center</h1>
  <p>Review the recorded licensing, cover and File Vault requirements before a product launch. This report does not publish products or verify payment and file integrity.</p>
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
  <p class="launch-note text-muted">Checks are based on saved records. File existence, content integrity, price and live checkout are not tested here. Passing these checks is not approval for publication or purchase. Status and release policies remain enforced by the existing workflows.</p>
  <div class="table-scroll">
    <table class="data-table launch-checklist">
      <thead><tr><th scope="col">Product</th><th scope="col">Listing status</th><th scope="col">Readiness</th><th scope="col">Recorded checks</th><th scope="col">Action</th></tr></thead>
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
            <td><a class="btn subtle" href="{{ route('dashboard.products.index', ['q'=>$product->public_id]) }}">Open inventory</a></td>
          </tr>
        @empty
          <tr><td colspan="5" class="empty-cell">No products match these filters.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  <x-pagination :paginator="$products"/>
</section>
