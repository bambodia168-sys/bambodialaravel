@php
    $emailLayout = $emailLayout ?? \App\Support\EmailLayout::read();
    $header = $emailLayout['header'];
    $footer = $emailLayout['footer'];
    $logoUrl = \App\Support\EmailLayout::logoUrl($header);
    $footerLinks = \App\Support\EmailLayout::links($footer);
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $copy['subject'] }}</title>
</head>
<body style="margin:0;background:#eef3f9;color:#16253c;font-family:Arial,Helvetica,sans-serif">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef3f9">
  <tr><td align="center" style="padding:28px 12px">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#fff;border:1px solid #d5e0ef;border-radius:16px">
      <tr><td align="{{ $header['align'] }}" style="padding:25px 28px;background:{{ $header['background'] }};color:{{ $header['color'] }};border-radius:15px 15px 0 0;font-size:22px;font-weight:bold;text-align:{{ $header['align'] }}">
        @if($logoUrl)
          <div style="margin:0 0 10px"><img src="{{ $logoUrl }}" width="{{ $header['logo_width'] }}" alt="{{ $header['name'] }}" style="max-width:100%;height:auto;border:0;display:inline-block"></div>
        @endif
        <div>{{ $header['name'] }}</div>
        @if($header['tagline'] !== '')
          <div style="margin-top:6px;font-size:14px;font-weight:normal;line-height:1.4">{{ $header['tagline'] }}</div>
        @endif
      </td></tr>
      <tr><td style="padding:30px 28px">
        <h1 style="margin:0 0 20px;font-size:26px;line-height:1.25;color:#16253c">{{ $copy['heading'] }}</h1>
        @if(!empty($copy['body_html']))
          <div style="font-size:16px;line-height:1.6;color:#35465e">{!! $copy['body_html'] !!}</div>
        @else
        @foreach(preg_split('/\R{2,}/', $copy['body']) as $paragraph)
          <p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#35465e">{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
        @endif
        @if($actionUrl && $copy['button'] !== '')
          <p style="margin:24px 0 0"><a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 20px;border-radius:9px;background:#b63908;color:#fff;font-size:16px;font-weight:bold;text-decoration:none">{{ $copy['button'] }}</a></p>
        @endif
      </td></tr>
      <tr><td align="{{ $footer['align'] }}" style="border-top:1px solid #d5e0ef;padding:18px 28px;font-size:13px;line-height:1.6;background:{{ $footer['background'] }};color:{{ $footer['color'] }};text-align:{{ $footer['align'] }};border-radius:0 0 15px 15px">
        @if($footer['text'] !== '')
          <p style="margin:0 0 12px">{!! nl2br(e($footer['text'])) !!}</p>
        @endif
        <div>
          @foreach($footerLinks as $link)
            <a href="{{ $link['url'] }}" style="display:inline-block;margin:0 12px 5px 0;color:{{ $footer['link_color'] }}">{{ $link['label'] }}</a>
          @endforeach
        </div>
        @if($unsubscribeUrl)
          <p style="margin:8px 0 0">You're receiving this because you signed up for marketplace news.
          <a href="{{ $unsubscribeUrl }}" style="color:{{ $footer['link_color'] }}">Unsubscribe</a></p>
        @endif
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
