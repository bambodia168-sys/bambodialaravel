@extends('layouts.workspace')
@section('workspace','account')
@section('title','Product versions and updates')
@section('content')
<div class="container inner-page">
  <div class="page-intro"><h1>{{ $license->product->title }}</h1><p>Licensed versions and updates. Every download is checked against your active license, verified payment where required, and the approved file’s integrity.</p>
    <p><a class="btn subtle compact" href="{{ route('account.downloads') }}">Back to My Downloads</a></p>
  </div>
  <section class="panel">
    <div class="panel-head"><h2>Version history</h2></div>
    <div class="table-scroll"><table class="data-table"><thead><tr><th>Version</th><th>Platform</th><th>Release notes</th><th>File size</th><th>Action</th></tr></thead><tbody>
      @forelse($versions as $release)
      <tr><td><strong>{{ $release->version }}</strong>@if($release->id===$license->product_file_version_id)<div class="text-muted">Original licensed release</div>@endif</td>
      <td>{{ \App\Support\ProductVault::TARGETS[$release->target] ?? $release->target }}</td>
      <td>{{ $release->release_notes }}</td><td>{{ number_format($release->byte_size/1048576,2) }} MiB</td>
      <td>@if($release->isApproved() && \App\Support\ProductVault::availablePath($release->storage_path,(int)$release->byte_size))
        <a class="btn primary compact" href="{{ route('account.downloads.version.file',[$entitlement,$release]) }}">Download</a>
        @else<span class="text-muted">Unavailable</span>@endif</td></tr>
      @empty<tr><td colspan="5">No currently approved releases.</td></tr>@endforelse
    </tbody></table></div>
    <x-pagination :paginator="$versions"/>
  </section>
  <p class="hint">Updates do not replace your earlier release. A release may be blocked if malware screening or rights approval expires; support renewal is independent of the installation license.</p>
</div>
@endsection
