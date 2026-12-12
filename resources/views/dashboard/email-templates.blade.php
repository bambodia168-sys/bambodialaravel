@extends('layouts.workspace')
@section('workspace', 'admin')
@section('title', 'Email Templates')
@push('head')
<link rel="stylesheet" href="{{ asset('css/system-configuration.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('css/email-configuration.css') }}?v=3">
@endpush
@section('content')
<div class="container inner-page email-configuration">
  <div class="email-builder-top email-catalog-top">
  <div class="page-intro">
    <div class="eyebrow">System Configuration</div>
    <h1>Email Templates</h1>
    <p>Manage the emails Bambodia sends for purchases, accounts, and marketplace activity.</p>
  </div>
    <div class="email-actions email-catalog-actions" aria-label="Email configuration actions">
      <a class="btn subtle compact" href="{{ route('dashboard.smtp.index') }}" title="SMTP Setup" aria-label="SMTP Setup"><x-icon name="mail" size="18"/> SMTP</a>
      <a class="btn subtle compact" href="{{ route('dashboard.email-campaigns.index') }}" title="Email Campaigns" aria-label="Email Campaigns"><x-icon name="send" size="18"/> Campaigns</a>
      <a class="btn subtle compact" href="{{ route('dashboard.email-templates.layout.edit', 'header') }}" title="Header Builder" aria-label="Header Builder"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/></svg> Header</a>
      <a class="btn subtle compact" href="{{ route('dashboard.email-templates.layout.edit', 'footer') }}" title="Footer Builder" aria-label="Footer Builder"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 15h18"/></svg> Footer</a>
    </div>
  </div>
  <div class="email-transport panel">
    <div>
      <strong>{{ $deliveryReady ? 'Mail transport configured' : 'Mail transport needs setup' }}</strong>
      <p>{{ $deliveryReady ? 'Use a test email to confirm delivery to your inbox.' : 'Transactional emails wait in the queue until mail delivery is configured.' }}</p>
    </div>
  </div>
  <div class="email-transport panel">
    <div>
      <strong>Global email header and footer</strong>
      <p>Customize the shared branding and footer once for all email templates.</p>
    </div>
  </div>
  <section class="panel">
    <div class="panel-head">
      <h2>Templates <span class="count">{{ $templates->total() }}</span></h2>
      <form class="email-actions" method="get">
        <label class="email-filter-label" for="email-template-search">Search templates</label>
        <input id="email-template-search" class="table-select" name="q" maxlength="100" value="{{ $search }}" placeholder="Search templates">
        <label class="email-filter-label" for="email-template-category">Category</label>
        <select id="email-template-category" name="category" class="table-select">
          <option value="">All categories</option>
          @foreach($categories as $option)<option @selected($category === $option)>{{ $option }}</option>@endforeach
        </select>
        <label class="email-filter-label" for="email-template-connection">Connection</label>
        <select id="email-template-connection" name="connection" class="table-select">
          <option value="">All connections</option>
          @foreach(['connected' => 'Connected', 'required' => 'Required', 'not_connected' => 'Not connected', 'workflow_required' => 'Workflow required', 'unverified' => 'Unverified'] as $key => $label)
            <option value="{{ $key }}" @selected($connection === $key)>{{ $label }}</option>
          @endforeach
        </select>
        <label class="email-filter-label" for="email-template-per-page">Per page</label>
        <select id="email-template-per-page" name="per_page" class="table-select">
          @foreach([10, 25, 50, 100] as $size)<option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>@endforeach
        </select>
        <button class="btn subtle compact">Filter</button>
      </form>
    </div>
    <div class="table-scroll">
      <table class="data-table email-table">
        <thead><tr><th scope="col">Template</th><th scope="col">Category</th><th scope="col">Connection</th><th scope="col">Status</th><th scope="col">Configure</th></tr></thead>
        <tbody>
          @forelse($templates as $event => $template)
            <tr>
              <td><strong>{{ $template['label'] }}</strong><p>{{ $template['subject'] }}</p></td>
              <td>{{ $template['category'] }}</td>
              <td><span class="role-pill">{{ match($template['connection']) { 'connected' => 'Connected', 'required' => 'Required', 'not_connected' => 'Not connected', 'workflow_required' => 'Workflow required', default => 'Unverified' } }}</span></td>
              <td>
                @if($event === \App\Support\EmailTemplates::VERIFY)
                  <span class="role-pill">Required</span>
                @elseif(in_array($template['connection'], ['workflow_required', 'not_connected'], true))
                  <span class="role-pill">Draft only</span>
                @else
                  @include('dashboard.system-toggle', ['action' => route('dashboard.email-templates.status', $event), 'enabled' => $template['enabled'], 'label' => $template['label']])
                @endif
              </td>
              <td>
                <a class="icon-button" href="{{ route('dashboard.email-templates.edit', $event) }}" aria-label="Configure {{ $template['label'] }}">
                  <x-icon name="settings" size="18"/>
                </a>
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="empty-cell">No templates match your search.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    <x-pagination :paginator="$templates"/>
  </section>
  <section class="panel">
    <div class="panel-head">
      <div><h2>Recent delivery</h2><p>{{ $counts['queued'] ?? 0 }} queued · {{ $counts['sent'] ?? 0 }} accepted · {{ $counts['failed'] ?? 0 }} failed</p></div>
    </div>
    <div class="table-scroll">
      <table class="data-table">
        <thead><tr><th scope="col">Template</th><th scope="col">Delivery</th><th scope="col">Queued</th><th scope="col">Accepted</th><th scope="col">Action</th></tr></thead>
        <tbody>
          @forelse($deliveries as $delivery)
            <tr>
              <td>{{ \App\Support\EmailTemplates::defaults($delivery->event)['label'] ?? $delivery->event }}</td>
              <td><span class="role-pill">{{ ucfirst($delivery->status) }}</span></td>
              <td>{{ $delivery->created_at->format('d M Y H:i') }}</td>
              <td>{{ $delivery->sent_at?->format('d M Y H:i') ?? '—' }}</td>
              <td>
                @if($delivery->status === 'failed')
                  <form method="post" action="{{ route('dashboard.email-templates.retry', $delivery->id) }}">
                    @csrf
                    <button class="btn subtle compact">Retry</button>
                  </form>
                @endif
              </td>
            </tr>
          @empty
            <tr><td colspan="5" class="empty-cell">New delivery activity will appear here.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

</div>
@endsection
