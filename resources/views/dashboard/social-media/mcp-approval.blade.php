<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="referrer" content="no-referrer"><title>Bambodia MCP scheduling approval</title>
<style>body{font:16px system-ui,sans-serif;max-width:850px;margin:2rem auto;padding:0 1rem;background:#f5f7fa;color:#172235}section,article{background:white;padding:1rem;margin:1rem 0;border:1px solid #d7dce5;border-radius:12px}textarea,input[type=password]{width:100%;box-sizing:border-box;padding:.6rem}button{padding:.7rem 1rem;background:#183d66;color:white;border:0;border-radius:8px;cursor:pointer}pre{white-space:pre-wrap;overflow-wrap:anywhere}code{overflow-wrap:anywhere}@media(prefers-color-scheme:dark){body{background:#101827;color:#e7edf6}section,article{background:#172235;border-color:#334155}}</style></head>
<body><main><h1>Social Media MCP approval</h1><p>Review future publication times and destinations. Approval does not schedule or publish any posts.</p>
@if(isset($error))<p role="alert">{{ $error }}</p>@endif
@if(isset($receipt))
<section><h2>Approval issued</h2><p>Copy this one-time reference into your scheduling request. Do not share your account password. Expires {{ $receipt['expires_at'] }}.</p><pre>{{ $receipt['approval_ref'] }}</pre><p>No posts scheduled.</p></section>
@elseif(isset($preview))
<section><h2>Review {{ count($preview['items']) }} draft(s)</h2>
@foreach($preview['items'] as $item)
<article><h3>Draft #{{ $item['post_id'] }} · version {{ $item['version'] }}</h3><p>{{ $item['scheduled_at_local'] }} (Cambodia) · {{ $item['scheduled_at_utc'] }} UTC</p><pre>{{ $item['body'] }}</pre><ul>
@foreach($item['destinations'] as $destination)<li>{{ $destination['name'] }} — {{ $destination['provider'] }}</li>@endforeach
</ul><p>{{ count($item['attachments']) }} saved attachment(s)</p>
@foreach($item['attachments'] as $attachment)<p>{{ $attachment['mime'] }} · {{ $attachment['bytes'] }} bytes · <a href="{{ route('dashboard.social-media.media.preview',[$item['post_id'],$attachment['id']]) }}" target="_blank" rel="noopener noreferrer">Inspect attachment</a></p>@endforeach
</article>
@endforeach
<form method="post" action="{{ route('dashboard.social-media.mcp.approve') }}">@csrf
<input type="hidden" name="items_json" value="{{ $itemsJson }}"><input type="hidden" name="preview_digest" value="{{ $preview['preview_digest'] }}">
<p><label><input type="checkbox" name="confirm" value="1" required> I reviewed these exact drafts, destinations and times, and authorize this schedule.</label></p>
<p><label>Current account password<input name="password" type="password" autocomplete="current-password" required></label></p><button type="submit">Issue approval reference</button></form></section>
@else
<section><h2>Review a schedule</h2><form method="post" action="{{ route('dashboard.social-media.mcp.review') }}">@csrf
<label>Schedule items JSON (from MCP preview)<textarea name="items_json" rows="9" required maxlength="16000" placeholder='[{"post_id":1,"version":1,"scheduled_at":"2026-12-25T09:00"}]'></textarea></label><p><button type="submit">Review schedule</button></p></form></section>
@endif
<p><a href="{{ route('dashboard.social-media.mcp.index') }}">Start new review</a> · <a href="{{ route('dashboard.social-media.posts') }}">Social Media Manager</a></p></main></body></html>
