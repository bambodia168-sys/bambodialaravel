@extends('layouts.dashboard')
@section('title', 'Product Manager')
@push('head')
  <link rel="stylesheet" href="{{ asset('css/product-launch-readiness.css') }}?v=1">
@endpush
@section('content')
  <nav class="panel launch-tabs" aria-label="Product manager sections">
    <a class="btn {{ $tab === 'inventory' ? 'primary' : 'subtle' }}" @if($tab === 'inventory') aria-current="page" @endif href="{{ route('dashboard.products.index') }}">Product inventory</a>
    <a class="btn {{ $tab === 'readiness' ? 'primary' : 'subtle' }}" @if($tab === 'readiness') aria-current="page" @endif href="{{ route('dashboard.products.index', ['tab'=>'readiness']) }}">Launch &amp; readiness</a>
  </nav>
  @if($tab === 'readiness')
    @include('dashboard.partials.product-launch-readiness')
  @else
    @include('dashboard.partials.marketplace-manager', ['records' => $products])
  @endif
@endsection
