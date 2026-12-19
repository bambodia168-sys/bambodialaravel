<section class="role-dashboard-section" aria-labelledby="marketplace-intelligence-title">
  <div class="role-dashboard-heading"><div>
    <h2 id="marketplace-intelligence-title">Marketplace Intelligence</h2>
    <p>Order outcomes for the selected creation period and listing type.</p>
  </div></div>
  <div class="panel launch-panel">
    <div class="launch-metrics">
      @foreach(['placed'=>'Orders created','paid'=>'Orders with verified paid attempt','completed'=>'Paid & completed orders','delivery_pending'=>'Paid delivery pending'] as $key=>$label)
        <div class="launch-metric"><span>{{ $label }}</span><strong>{{ number_format($marketplaceIntelligence[$key]) }}</strong></div>
      @endforeach
      <div class="launch-metric"><span>Verified paid / created orders</span><strong>{{ $marketplaceIntelligence['paid_rate'] === null ? '—' : number_format($marketplaceIntelligence['paid_rate'], 1).'%' }}</strong></div>
    </div>
    <p class="launch-note text-muted">Current recorded outcomes, not visitor or cart conversion, revenue, or historical payment events. Only verified paid attempts count (live payments in production); delivery pending is a subset of completed paid orders. No customer-level data is displayed.</p>
    <div class="launch-links"><a class="btn subtle" href="{{ route('dashboard.orders.index') }}">Open order records</a></div>
  </div>
</section>
