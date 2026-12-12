@php
$emailLayout = $emailLayout ?? \App\Support\EmailLayout::read();
[$messageBody, $messageHtml, $signoff] = \App\Support\EmailLayout::messageParts($copy, $emailLayout['footer']);
@endphp
{!! $emailLayout['header']['name'] !!}
@if($emailLayout['header']['tagline'] !== '')
{!! $emailLayout['header']['tagline'] !!}
@endif

{!! $copy['heading'] !!}

{!! $messageBody !!}
@if($actionUrl && $copy['button'] !== '')

{!! $copy['button'] !!}
{!! $actionUrl !!}
@endif

@if($signoff !== '')
{!! $signoff !!}

@endif
@if($emailLayout['footer']['title'] !== '')
{!! $emailLayout['footer']['title'] !!}
@endif
@if($emailLayout['footer']['text'] !== '')
{!! $emailLayout['footer']['text'] !!}

@endif
@foreach(\App\Support\EmailLayout::links($emailLayout['footer']) as $link)
{!! $link['label'] !!}: {!! $link['url'] !!}
@endforeach
@foreach($emailLayout['footer']['social_links'] ?? [] as $key => $url)
{!! \App\Support\EmailLayout::SOCIAL[$key] !!}: {!! $url !!}
@endforeach
@if(!empty($emailLayout['footer']['disclaimer']))

{!! $emailLayout['footer']['disclaimer'] !!}
@endif
@if($unsubscribeUrl)

Unsubscribe from marketplace news
{!! $unsubscribeUrl !!}
@endif
