<section class="panel invoice-panel" aria-label="Sealed invoice document">
  <h2>{{ $invoice['status']==='void' ? 'Void invoice document' : 'Issued invoice document' }}</h2>
  <p class="invoice-notice">{{ $invoice['status']==='void' ? 'VOID — ORIGINAL DOCUMENT PRESERVED — NOT A TAX INVOICE' : 'SEALED DOCUMENT — NOT A TAX INVOICE' }}</p>
  @include('invoices.document-fields',['document'=>$document])
  <p class="hint">Original document information is frozen at issuance. Invoice delivery is separate.</p>
  @if($voidHistory)
    <dl class="invoice-document-meta">
      <div class="invoice-field"><dt>Voided at (UTC)</dt><dd>{{ $voidHistory->voided_at->utc()->toIso8601String() }}</dd></div>
      <div class="invoice-field"><dt>Void reason</dt><dd>{{ $voidHistory->reason }}</dd></div>
    </dl>
    <p class="invoice-notice">VOID — NOT PAYABLE. The original financial amount is preserved for history.</p>
  @endif
  @if($pdfAvailable)
    <div class="invoice-actions"><a class="btn primary" href="{{ route($studio?'studio.invoices.pdf':'account.invoices.pdf',$invoice['id']) }}">{{ $invoice['status']==='void'?'Download void PDF':'Download invoice PDF' }}</a></div>
  @elseif($pdfEnabled)
    <p class="hint">PDF is not available yet.</p>
  @endif
</section>
<section class="panel invoice-panel" aria-label="Current order payment state">
  <h2>Current order payment state</h2>
  <p class="invoice-state"><span class="role-pill">{{ str_replace('_',' ',ucfirst($invoice['payment_state'])) }}</span>@if($invoice['overdue'])<span>Overdue</span>@endif</p>
  @if($invoice['payment_state']==='review_required')<p class="invoice-notice">Source needs review. No collectible amount is asserted.</p>@endif
  @if($invoice['status']==='void')<p class="invoice-notice">This invoice is void. Order payment information remains separate.</p>@endif
  <p class="hint">This status is derived from the linked order, not the sealed invoice document. An invoice is not proof of payment.</p>
  <div class="invoice-actions"><a class="btn subtle" href="{{ route($studio?'studio.orders.show':'account.orders.show',$invoice['reference']) }}">View linked order</a></div>
</section>
