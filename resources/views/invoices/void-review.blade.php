@extends('layouts.workspace')
@section('workspace','creator')
@section('title','Review invoice void')
@push('head')
<link rel="stylesheet" href="{{ asset('css/native-invoices.css') }}?v=3">
@endpush
@section('content')
@php($document=$preview['document'])
<div class="container inner-page invoice-workspace">
 <div class="page-intro"><h1>Review invoice void</h1><p>This operation is permanent. The linked order and payment state are not changed.</p></div>
 <section class="panel invoice-panel">
  <p class="invoice-notice">VOID REVIEW — NOT YET VOID</p>
  @include('invoices.document-fields',['document'=>$document])
  <dl class="invoice-document-meta"><div class="invoice-field"><dt>Void reason (visible to recipient)</dt><dd>{{ $preview['reason'] }}</dd></div></dl>
  <p class="hint">The original invoice number, amount and PDF are preserved. No refund, cancellation or email is initiated.</p>
  <form method="post" action="{{ route('studio.invoices.void',$document['invoice_id']) }}" class="invoice-form invoice-void-form">
    @csrf
    <input type="hidden" name="reason" value="{{ $preview['reason'] }}">
    <input type="hidden" name="expected_version" value="{{ $preview['version'] }}">
    <input type="hidden" name="request_id" value="{{ $requestId }}">
    <label class="invoice-confirm"><input type="checkbox" name="confirm" value="1" required> I authorize permanent voiding of this invoice.</label>
    <div class="invoice-actions"><button class="btn subtle" type="submit">Confirm void</button><a class="btn subtle" href="{{ route('studio.invoices.show',$document['invoice_id']) }}">Cancel</a></div>
  </form>
 </section>
</div>
@endsection
