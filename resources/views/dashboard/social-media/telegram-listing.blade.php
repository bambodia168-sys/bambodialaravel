@extends('layouts.dashboard')
@section('title','Publish listing to Telegram')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro smm-listings-intro"><div><h1><x-icon name="social-telegram" size="26"/> Publish to Telegram</h1><p>Preview an approved listing for the Bambodia Telegram Group.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.listings') }}">Back to Listings</a></div>
<section class="panel smm-panel">
<h2>{{ $item['title'] }}</h2>
<p><a href="https://t.me/bambodia" target="_blank" rel="noopener noreferrer">Bambodia · @bambodia</a> · {{ $item['type_label'] }} · {{ $item['public_id'] }}</p>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@unless($existing)
<div class="smm-telegram-media">@include('dashboard.social-media.listing-media',['item'=>$item])</div>
@endunless
@if(!$existing && $item['image_asset_id']!==null)
<p><strong>Telegram display:</strong> {{ $separate?'Photo + separate text':'Photo with caption' }} · <a href="{{ route('dashboard.social-media.listings.telegram.preview',['type'=>$item['type'],'publicId'=>$item['public_id'],'telegram_format'=>$separate?'caption':'separate']) }}">{{ $separate?'Use single caption instead':'Use photo + separate text (recommended)' }}</a></p>
@endif
<p class="smm-telegram-message">{{ $existing ? $existing->body : $item['body'] }}</p>
<p><a class="btn subtle" href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer">View listing on Bambodia</a></p>
@unless($existing)
<small class="text-muted">{{ $item['image_asset_id']!==null?($separate?'The photo will be sent first, followed by the reviewed text as a reply.':'The featured image from this approved listing will be uploaded with the caption.'):'No eligible listing photo is available; the message uses a text link preview when available.' }}</small>
@if($willShorten)<p class="text-muted">A branded Bambodia short URL will replace the listing URL when you confirm publication.</p>@endif
@endunless
@if($existing)
<p role="status">Publication status: {{ ucfirst($existing->status) }}.</p>
@if($existing->status==='published' && $existing->message_id)<a href="https://t.me/bambodia/{{ $existing->message_id }}" target="_blank" rel="noopener noreferrer">Open Telegram message</a>@else<p>Check the group manually. Automatic retries are blocked to prevent duplicate messages. @if($existing->message_id)<a href="https://t.me/bambodia/{{ $existing->message_id }}">View acknowledged message</a>@endif</p>@endif
@elseif($ready)
<form method="post" action="{{ route('dashboard.social-media.listings.telegram.publish',['type'=>$item['type'],'publicId'=>$item['public_id']]) }}" class="smm-form">@csrf
<input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
<input type="hidden" name="telegram_format" value="{{ $separate?'separate':'caption' }}">
<label><input type="checkbox" name="confirm" value="1" required> Confirm publishing this listing to the Bambodia Telegram Group.</label>
<button class="btn primary" type="submit"><x-icon name="social-telegram" size="20"/> Publish to Telegram</button>
</form>
@else
<p class="text-muted">Telegram publishing is not enabled or configured. Contact the site administrator.</p>
@endif
</section>
@endsection
