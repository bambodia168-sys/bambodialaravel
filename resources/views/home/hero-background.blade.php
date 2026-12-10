@php
    $heroBackground=app(\App\Support\HomeHeroBackground::class);
@endphp
@foreach(\App\Support\HomeHeroBackground::THEMES as $heroTheme)
  @php
    $heroSettings=$heroBackground->read($heroTheme,'live');
    $desktop=$heroBackground->imageUrl($heroSettings,$heroTheme,'desktop');
    $mobile=$heroBackground->imageUrl($heroSettings,$heroTheme,'mobile')??$desktop;
  @endphp
  <div aria-hidden="true" class="hb-public hb-surface hb-{{ $heroTheme }}" data-hb-type="{{ $heroSettings['type'] }}" data-hb-preset="{{ $heroSettings['preset'] }}" data-hb-animate="{{ $heroSettings['animate']?'1':'0' }}" data-hb-revision="{{ $heroBackground->revision($heroSettings) }}" data-hb-effects="{{ $heroSettings['effects_enabled']?'1':'0' }}" data-hb-effect-style="{{ $heroSettings['effect_style'] }}"
    style="--hb-base:{{ $heroBackground->gradient($heroSettings,$heroTheme) }};--hb-desktop:{{ $desktop?'url('.$desktop.')':'none' }};--hb-mobile:{{ $mobile?'url('.$mobile.')':'none' }};--hb-position:{{ $heroSettings['desktop_position'] }};--hb-mobile-position:{{ $heroSettings['mobile_position'] }};--hb-overlay:{{ $heroSettings['overlay_color'] }};--hb-opacity:{{ $heroSettings['overlay_opacity']/100 }}">
    @if($heroSettings['effects_enabled'])
      @include('home.hero-effects')
    @endif
  </div>
@endforeach
