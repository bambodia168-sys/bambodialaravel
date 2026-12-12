@php
    $emailLayout = $emailLayout ?? \App\Support\EmailLayout::read();
    $header = $emailLayout['header'];
    $footer = $emailLayout['footer'];
    $logoUrl = $emailLogoPreview ?? \App\Support\EmailLayout::logoUrl($header);
    $footerLinks = \App\Support\EmailLayout::links($footer);
    [$messageBody, $messageHtml, $signoff] = \App\Support\EmailLayout::messageParts($copy, $footer);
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
      <tr><td align="{{ $header['align'] }}" style="padding:{{ $header['padding'] }}px 28px;background:{{ $header['background'] }};{{ $header['accent_enabled'] ? 'border-top:4px solid '.$header['accent'].';' : '' }};color:{{ $header['color'] }};border-radius:15px 15px 0 0;font-size:22px;font-weight:bold;text-align:{{ $header['align'] }}">
        @if($logoUrl && $header['arrangement'] === 'inline')
          <table role="presentation" cellspacing="0" cellpadding="0" align="{{ $header['align'] }}" style="max-width:100%;color:{{ $header['color'] }}">
            <tr>
              <td style="padding-right:14px;vertical-align:middle"><img src="{{ $logoUrl }}" width="{{ $header['logo_width'] }}" alt="{{ $header['name'] }}" style="max-width:100%;height:auto;border:0;display:block"></td>
              <td style="vertical-align:middle;text-align:left;font-size:22px;font-weight:bold;overflow-wrap:anywhere">{{ $header['name'] }}
                @if($header['tagline'] !== '')<div style="margin-top:6px;font-size:14px;font-weight:normal;line-height:1.4">{{ $header['tagline'] }}</div>@endif
              </td>
            </tr>
          </table>
        @else
          @if($logoUrl)
            <div style="margin:0 0 10px"><img src="{{ $logoUrl }}" width="{{ $header['logo_width'] }}" alt="{{ $header['name'] }}" style="max-width:100%;height:auto;border:0;display:inline-block"></div>
          @endif
          @if(! $logoUrl || $header['arrangement'] !== 'logo_only')
            <div>{{ $header['name'] }}</div>
            @if($header['tagline'] !== '')
              <div style="margin-top:6px;font-size:14px;font-weight:normal;line-height:1.4">{{ $header['tagline'] }}</div>
            @endif
          @endif
        @endif
      </td></tr>
      <tr><td style="padding:30px 28px">
        <h1 style="margin:0 0 20px;font-size:26px;line-height:1.25;color:#16253c">{{ $copy['heading'] }}</h1>
        @if(!empty($messageHtml))
          <div style="font-size:16px;line-height:1.6;color:#35465e">{!! $messageHtml !!}</div>
        @else
        @foreach(preg_split('/\R{2,}/', $messageBody) as $paragraph)
          <p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#35465e">{!! nl2br(e($paragraph)) !!}</p>
        @endforeach
        @endif
        @if($actionUrl && $copy['button'] !== '')
          <p style="margin:24px 0 0"><a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 20px;border-radius:9px;background:#b63908;color:#fff;font-size:16px;font-weight:bold;text-decoration:none">{{ $copy['button'] }}</a></p>
        @endif
      </td></tr>
      @if($signoff !== '')
      <tr><td style="border-top:1px solid #d5e0ef;padding:18px 28px;font-size:15px;line-height:1.6;color:#35465e">{!! nl2br(e($signoff)) !!}</td></tr>
      @endif
      <tr><td align="{{ $footer['align'] }}" style="border-top:1px solid #d5e0ef;padding:{{ $footer['padding'] }}px 28px;font-size:13px;line-height:1.6;background:{{ $footer['background'] }};color:{{ $footer['color'] }};text-align:{{ $footer['align'] }};border-radius:0 0 15px 15px">
        @if($footer['title'] !== '')
          <div style="font-weight:bold;font-size:15px;margin-bottom:8px">{{ $footer['title'] }}</div>
        @endif
        @if($footer['text'] !== '')
          <p style="margin:0 0 12px">{!! nl2br(e($footer['text'])) !!}</p>
        @endif
        <div>
          @foreach($footerLinks as $link)
            <a href="{{ $link['url'] }}" style="display:inline-block;margin:0 12px 8px 0;color:{{ $footer['link_color'] }};text-decoration:none;font-weight:600;white-space:nowrap"><img src="{{ rtrim(config('app.url'), '/') }}/images/email-icons/{{ $link['icon'] }}.png" width="16" height="16" alt="" style="display:inline-block;vertical-align:middle;border:0;margin-right:5px">{{ $link['label'] }}</a>
          @endforeach
        </div>
        @if(!empty($footer['social_links']))
          <div style="margin:8px 0 4px;padding-top:10px;border-top:1px solid #d5e0ef">
            @foreach($footer['social_links'] as $key => $url)
              <a href="{{ $url }}" aria-label="{{ \App\Support\EmailLayout::SOCIAL[$key] }}" style="display:inline-block;margin:0 12px 8px 0;color:{{ $footer['link_color'] }};text-decoration:none;white-space:nowrap"><img src="{{ rtrim(config('app.url'), '/') }}/images/email-icons/social-{{ $key }}.png" width="20" height="20" alt="{{ \App\Support\EmailLayout::SOCIAL[$key] }}" style="vertical-align:middle;border:0;{{ $footer['social_names'] ? 'margin-right:5px' : '' }}">@if($footer['social_names']){{ \App\Support\EmailLayout::SOCIAL[$key] }}@endif</a>
            @endforeach
          </div>
        @endif
        @if(!empty($footer['disclaimer']))
          <p style="margin:12px 0 0;padding-top:10px;border-top:1px solid #d5e0ef;font-size:12px;line-height:1.5">{!! nl2br(e($footer['disclaimer'])) !!}</p>
        @endif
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
