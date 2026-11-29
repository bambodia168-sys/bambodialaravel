@extends('layouts.workspace')
@section('workspace','creator')
@section('title','Review invoice issuance')
@push('head')
<link rel="stylesheet" href="{{ asset('css/native-invoices.css') }}?v=3">
@endpush
@section('content')
@php($document=$preview['document'])
<div class="container inner-page invoice-workspace">
  <div class="page-intro"><h1>Review invoice issuance</h1><p>Confirm the permanent document before making it visible to your recipient.</p></div>
  <section class="panel invoice-panel">
    <p class="invoice-notice">PRIVATE REVIEW — NUMBER ASSIGNED ON ISSUANCE — NOT A TAX INVOICE</p>
    @include('invoices.document-fields',['document'=>$document])
    <p class="hint">The invoice number and issuance time are assigned only after successful confirmation. The original amount and participant display names will be sealed. Issuing does not collect payment or send email.</p>
    @if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form method="post" action="{{ route('studio.invoices.issue',$document['invoice_id']) }}" class="invoice-form invoice-issue-form">
      @csrf
      <input type="hidden" name="expected_version" value="{{ $preview['version'] }}">
      <input type="hidden" name="request_id" value="{{ $requestId }}">
      <label class="invoice-confirm"><input type="checkbox" name="confirm" value="1" required> I confirm this document is correct and authorize permanent issuance.</label>
      <div class="invoice-actions"><button class="btn primary" type="submit">Issue invoice</button><a class="btn subtle" href="{{ route('studio.invoices.show',$document['invoice_id']) }}">Cancel</a></div>
    </form>
  </section>
</div>
@endsection
