@php($emailLayout = $emailLayout ?? \App\Support\EmailLayout::read())
{!! $emailLayout['header']['name'] !!}
@if($emailLayout['header']['tagline'] !== '')
{!! $emailLayout['header']['tagline'] !!}
@endif

{!! $copy['heading'] !!}

{!! $copy['body'] !!}
@if($actionUrl && $copy['button'] !== '')

{!! $copy['button'] !!}
{!! $actionUrl !!}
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
@if($unsubscribeUrl)

Unsubscribe from marketplace news
{!! $unsubscribeUrl !!}
@endif
