@extends('layouts.workspace')
@section('workspace','creator')
@section('title','Review invoice delivery')
@push('head')
<link rel="stylesheet" href="{{ asset('css/native-invoices.css') }}?v=3">
@endpush
@section('content')
@php($document=$preview['document'])
<div class="container inner-page invoice-workspace">
 <div class="page-intro"><h1>Review invoice delivery</h1><p>Send a secure account link to the original verified recipient only.</p></div>
 <section class="panel invoice-panel">
  <p class="invoice-notice">{{ $preview['kind']==='void'?'VOID — NOT PAYABLE':'ISSUED DOCUMENT' }} · Delivery request {{ $preview['sequence'] }} of 3</p>
  @include('invoices.document-fields',['document'=>$document])
  <p class="hint">The email contains no attachment, amount or void reason. The recipient must sign in to view the current document. Confirmation queues delivery; it does not immediately send email.</p>
  <form method="post" action="{{ route('studio.invoices.deliver',$document['invoice_id']) }}" class="invoice-form invoice-delivery-form">
    @csrf
    <input type="hidden" name="expected_version" value="{{ $preview['version'] }}">
    <input type="hidden" name="request_id" value="{{ $requestId }}">
    <label class="invoice-confirm"><input type="checkbox" name="confirm" value="1" required> I authorize delivery to the verified recipient.</label>
    <div class="invoice-actions"><button class="btn primary" type="submit">Queue delivery</button><a class="btn subtle" href="{{ route('studio.invoices.show',$document['invoice_id']) }}">Cancel</a></div>
  </form>
 </section>
</div>
@endsection
