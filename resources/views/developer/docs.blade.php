@extends('layouts.workspace')
@section('workspace','developer')
@section('title','Developer API Documentation')
@section('content')
<div class="page-intro"><div class="eyebrow">Integrations & Credentials</div><h1>API documentation</h1><p>Authenticated Bambodia API endpoints and scoped project tracking actions.</p></div>
<section class="panel api-docs">
  <div class="panel-head"><div><h2>Authentication</h2><p>Tokens are created in the Developer Dashboard and expire after 7, 30 or 90 days.</p></div><a class="btn subtle" href="{{ route('developer.index') }}">Manage tokens</a></div>
  <div class="api-docs-body">
    <p>Send the token using an HTTPS request header:</p>
    <pre><code>Authorization: Bearer YOUR_BAMBODIA_ACCESS_TOKEN
Accept: application/json</code></pre>
    <p>Only <strong>Super Admin</strong> accounts can issue credentials. Passwords, secret token hashes, and unpublished listings are never returned.</p>
    <h3>GET /api/v1/account</h3>
    <p>Scope: <code>account.read</code>. Returns the account's public ID, name, email, role and selected language.</p>
    <h3>GET /api/v1/listings</h3>
    <p>Scope: <code>listings.read</code>. Returns a read-only list of published marketplace records, limited to 10 per page. Use <code>?page=2</code> for subsequent pages.</p>
    <h3 id="project-tracking-api">Project tracking API</h3>
    <p>Issue a new token with <code>projects.read</code> and optionally <code>projects.write</code>. Existing tokens do not inherit these permissions. All requests require an active Super Admin and enabled commerce. Only verified service, project and freelance orders qualify.</p>
    <p><code>GET /api/v1/project-tracking</code> lists up to 12 projects per page; filter by <code>q</code>, <code>filter</code> (all, followups, unmanaged, archived) or <code>status</code>. <code>GET /api/v1/project-tracking/{reference}</code> reads a project, checklist, resources and oversight. Neither endpoint returns payment proofs, private conversation or one-time notes.</p>
    <p>With <code>projects.write</code>, use the following routes under <code>/api/v1/project-tracking/{reference}</code>:</p>
    <ul>
      <li><code>POST /record</code>, <code>PATCH /record</code>: state (monitoring, action_required, resolved), priority (low, normal, high, urgent), optional follow_up_on (YYYY-MM-DD) and note (up to 3000 characters).</li>
      <li><code>DELETE /record</code> archives oversight; <code>PATCH /record/restore</code> restores it, without deleting the underlying order.</li>
      <li><code>POST /tasks</code>, <code>PATCH /tasks/{id}</code>, <code>DELETE /tasks/{id}</code>: title, status (planned, in_progress, completed), optional due_on. Tasks are locked during review and after acceptance.</li>
      <li><code>POST /resources</code>, <code>PATCH /resources/{id}</code>, <code>DELETE /resources/{id}</code>: kind, title, HTTPS url, status; performance references also require measured_on and at least one metric (performance_score, lcp_ms, tbt_ms, ttfb_ms). Same delivery lock applies.</li>
      <li><code>POST /notifications</code>: audience (customer, creator, both), title (max 180), message (max 500). Sends an actual participant notification; use deliberately.</li>
    </ul>
    <p>Oversight actions are audited. Invalid or inaccessible projects return 404, conflicting/locked updates 409 and validation errors 422. @if(config('commerce.enabled'))<a href="{{ route('dashboard.tracking.index') }}">Open Admin Project Tracking</a>@endif</p>
    <h3>Responses</h3>
    <p><code>200</code> success, <code>401</code> missing/invalid/expired/revoked token, <code>403</code> missing permission, <code>429</code> rate limit exceeded.</p>
    <p>The API is limited to 30 requests per minute per throttle key. Requests must use HTTPS in real deployments. Never embed access tokens in frontend source, browser URLs or shared documentation.</p>
  </div>
</section>
@endsection
