@php
  $footerBackground = app(\App\Support\FooterBackground::class);
@endphp
@foreach(['light','dark'] as $footerTheme)
@if($footerSettings = $footerBackground->live($footerTheme))
@php
$desktop=$footerBackground->imageUrl($footerSettings,$footerTheme,'desktop');
$mobile=$footerBackground->imageUrl($footerSettings,$footerTheme,'mobile')??$desktop;
@endphp
<div class="fb-public fb-surface fb-{{ $footerTheme }}" aria-hidden="true" data-fb-type="{{ $footerSettings['type'] }}" data-fb-preset="{{ $footerSettings['preset'] }}" data-fb-tone="{{ $footerBackground->tone($footerSettings,$footerTheme) }}" data-fb-revision="{{ $footerBackground->revision($footerSettings) }}" data-fb-animate="{{ $footerSettings['animate']?'1':'0' }}" data-fb-effects="{{ $footerSettings['effects_enabled']?'1':'0' }}" data-fb-effect-style="{{ $footerSettings['effect_style'] }}" style="--fb-base:{{ $footerBackground->gradient($footerSettings,$footerTheme) }};--fb-overlay:{{ $footerSettings['overlay_color'] }};--fb-opacity:{{ $footerSettings['overlay_opacity']/100 }};--fb-desktop:{{ $desktop?'url('.$desktop.')':'none' }};--fb-mobile:{{ $mobile?'url('.$mobile.')':'none' }};--fb-position:{{ $footerSettings['desktop_position'] }};--fb-mobile-position:{{ $footerSettings['mobile_position'] }}">
@if($footerSettings['effects_enabled']) @include('layouts.partials.footer-effects') @endif
</div>
@endif
@endforeach
