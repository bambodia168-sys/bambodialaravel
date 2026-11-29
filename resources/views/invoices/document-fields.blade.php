<dl class="invoice-parties">
  <div class="invoice-field"><dt>Issued by (display name)</dt><dd>{{ $document['issuer']['display_name'] }}</dd></div>
  <div class="invoice-field"><dt>Bill to (display name)</dt><dd>{{ $document['recipient']['display_name'] }}</dd></div>
</dl>
<dl class="invoice-document-meta">
  <div class="invoice-field"><dt>Order reference</dt><dd>{{ $document['order_reference'] }}</dd></div>
  <div class="invoice-field"><dt>Due date</dt><dd>{{ $document['due_on'] ?? 'Not set' }}</dd></div>
  @if(isset($document['invoice_number']))
    <div class="invoice-field"><dt>Invoice number</dt><dd class="invoice-document-number">{{ $document['invoice_number'] }}</dd></div>
    <div class="invoice-field"><dt>Issued at (UTC)</dt><dd>{{ $document['issued_at'] }}</dd></div>
  @endif
</dl>
<div class="table-scroll" role="region" aria-label="Sealed invoice line items" tabindex="0"><table class="data-table">
<thead><tr><th>Description</th><th>Quantity</th><th>Amount</th></tr></thead>
<tbody>@foreach($document['items'] as $item)<tr><td>{{ $item['description'] }}</td><td>{{ $item['quantity'] }}</td><td>{{ $document['currency'] }} {{ $item['line_total'] }}</td></tr>@endforeach</tbody>
</table></div>
<p class="invoice-total">Total: {{ $document['currency'] }} {{ $document['total'] }}</p>
