@extends('layouts.workspace')
@section('workspace','creator')
@section('title','Creator Product Manager')
@section('content')
<div class="container inner-page">
  <div class="page-intro"><div class="eyebrow">Creator Studio · Digital Products</div><h1>Product Manager</h1>
    <p>Create and manage digital product listings. Products need a valid image from your library and an active Regular License before submission.</p></div>
  <section class="panel">
    <div class="panel-head">
      <h2>My products <span class="count">{{ $products->total() }}</span></h2>
      <div class="toolbar-actions">
        <a class="btn subtle" href="{{ route('studio.media.index') }}">Media Library</a>
        @if(\App\Models\FeatureFlag::isEnabled('creator_submissions'))<a class="btn primary" href="{{ route('builder', ['type' => 'product']) }}">Create product</a>@endif
      </div>
    </div>
    <div class="workspace-queue-toolbar">
      <nav class="workspace-queue-tabs" aria-label="Your products by status">
        @foreach(['all'=>'All','draft'=>'Draft','pending'=>'Pending','in_review'=>'In Review','published'=>'Published','rejected'=>'Rejected','archived'=>'Archived'] as $value=>$label)
          <a href="{{ route('studio.products.index',array_merge(request()->except('status','page'),$value==='all'?[]:['status'=>$value])) }}"
             class="{{ $status===$value?'is-active':'' }}" @if($status===$value)aria-current="page"@endif>
            {{ $label }} <span>{{ $value==='all'?$counts->sum()-(int)$counts->get('archived',0):(int)$counts->get($value,0) }}</span>
          </a>
        @endforeach
      </nav>
      <form method="get" role="search" class="table-search" aria-label="Search your product catalog">
        @if($status!=='all')<input type="hidden" name="status" value="{{ $status }}">@endif
        <input name="q" value="{{ $search }}" maxlength="120" aria-label="Find your product" placeholder="Product title or ID">
        <button type="submit" class="btn subtle compact">Search</button>
        @if($search!=='')<a class="btn subtle compact" href="{{ route('studio.products.index',$status==='all'?[]:['status'=>$status]) }}">Clear</a>@endif
      </form>
    </div>
    <div class="table-scroll"><table class="data-table">
      <thead><tr><th>Product ID</th><th>Title</th><th>License</th><th>Preview</th><th>Status</th><th>Submitted</th><th>Action</th></tr></thead>
      <tbody>
        @forelse($products as $product)
          <tr>
            <td class="mono"><a class="listing-row-link" href="{{ $product->builderUrl() }}">{{ $product->public_id }}</a></td><td><a class="listing-title-link" href="{{ $product->builderUrl() }}">{{ $product->title }}</a></td>
            <td><div class="creator-product-license-lines">
              @if($product->licenseDefinition)
                <span>Regular: {{ $product->licenseDefinition->name }}</span>
                @if($product->licenseDefinition->status === 'active')
                  <a href="{{ $product->licenseDefinition->publicUrl() }}" target="_blank" rel="noopener noreferrer"><x-icon name="external-link" size="13"/> Read Regular terms</a>
                @endif
              @else <span class="text-muted">Regular: Not selected</span> @endif
              @if($product->extendedLicenseDefinition && $product->extended_price !== null)
                <span>Extended: {{ $product->extendedLicenseDefinition->name }}</span>
                @if($product->extendedLicenseDefinition->status === 'active')
                  <a href="{{ $product->extendedLicenseDefinition->publicUrl() }}" target="_blank" rel="noopener noreferrer"><x-icon name="external-link" size="13"/> Read Extended terms</a>
                @endif
              @endif
            </div></td>
            <td>@if($product->coverAsset)<img class="media-thumb" src="{{ $product->coverAsset->previewUrl() }}" alt="{{ $product->coverAsset->alt_text }}" width="52" height="52">@else<span class="text-muted">Not selected</span>@endif</td>
            <td><span class="role-pill">{{ ($product->status === 'in_review' ? 'In Review' : ucfirst($product->status)) }}</span></td><td>{{ $product->created_at->format('d M Y') }}</td>
            <td>
              <x-row-action-menu :id="'creator-product-'.$product->id" :label="$product->title">
                <a href="{{ $product->builderUrl() }}"><x-icon name="edit" size="16"/> {{ in_array($product->status,['draft','rejected'],true) ? 'Edit in builder' : 'Details' }}</a>
                @if($product->status === 'published')
                  <a href="{{ $product->publicUrl() }}"><x-icon name="eye" size="16"/> View</a>
                  <a href="{{ route('studio.vault.index', $product) }}"><x-icon name="archive" size="16"/> Releases</a>
                @endif
                <x-marketplace-owner-lifecycle :record="$product" :menu-id="'creator-product-'.$product->id" manager="products" :triggers="true"/>
              </x-row-action-menu>
              <x-marketplace-owner-lifecycle :record="$product" :menu-id="'creator-product-'.$product->id" manager="products"/>
            </td>
          </tr>
        @empty<tr><td class="empty-cell" colspan="7">No digital products have been created.</td></tr>@endforelse
      </tbody>
    </table></div>
    <x-pagination :paginator="$products"/>
  </section>
</div>
@endsection
