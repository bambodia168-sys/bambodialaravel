@extends('layouts.dashboard')
@section('title','Homepage Hero Background')
@push('head')
<link rel="stylesheet" href="{{ asset('css/home-hero-background.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('css/home-hero-background-admin.css') }}?v=1">
<script defer src="{{ asset('js/home-hero-background.js') }}?v=3"></script>
@endpush
@section('content')
<div class="page-intro hb-page-intro">
  <div><div class="eyebrow">Front Customizer</div><h1>Hero Background</h1><p>Customize the homepage background independently for light and dark themes.</p></div>
  <a class="btn subtle" href="{{ route('dashboard.appearance') }}">Back to Appearance</a>
</div>
<div class="hb-manager" data-hb-manager data-theme-mode="{{ $theme }}">
<nav class="hb-theme-nav" aria-label="Hero theme">
@foreach(['light'=>'Light mode','dark'=>'Dark mode'] as $key=>$label)
<a class="btn {{ $theme===$key?'primary':'subtle' }}" href="{{ route('dashboard.hero-background.index',['theme'=>$key]) }}" @if($theme===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
@if($errors->any())<section class="notice error" role="alert"><strong>Check the background settings</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel">
<div class="panel-head"><div><h2>{{ ucfirst($theme) }} background</h2><p>Choose a background and select Save Live to apply it immediately.</p></div></div>
<div class="hb-manager-grid hb-panel-body">
<form method="post" class="settings-form hb-fields" data-hb-form action="{{ route('dashboard.hero-background.save',$theme) }}">
@csrf
<input type="hidden" name="intent" value="save_live">
<label>Background type<select name="type">@foreach(['preset'=>'Premium preset','solid'=>'Solid color','gradient'=>'Custom gradient','image'=>'WebP image'] as $key=>$label)<option value="{{ $key }}" @selected(old('type',$draft['type'])===$key)>{{ $label }}</option>@endforeach</select></label>
<label data-hb-group="preset">Premium preset<select name="preset">@foreach(\App\Support\HomeHeroBackground::PRESETS as $key=>$preset)<option value="{{ $key }}" data-colors="{{ implode(',',$preset[$theme==='dark'?2:1]) }}" @selected(old('preset',$draft['preset'])===$key)>{{ $preset[0] }}</option>@endforeach</select></label>
<div class="hb-pair" data-hb-group="color"><label>Background color<input type="color" name="color1" value="{{ old('color1',$draft['color1']) }}"></label><label data-hb-group="gradient">Second color<input type="color" name="color2" value="{{ old('color2',$draft['color2']) }}"></label></div>
<label data-hb-group="gradient">Gradient angle <input type="number" name="angle" min="0" max="360" value="{{ old('angle',$draft['angle']) }}"></label>
<div class="hb-fields" data-hb-group="image">
<p class="hb-manager-note">Choose site-managed JPEG, PNG or WebP images. Save Live produces optimized WebP files (up to 300 KiB each). Original Media Library files remain private. <a href="{{ route('dashboard.media.index') }}">Open Media Library to upload</a>.</p>
@foreach(['desktop'=>'Desktop image','mobile'=>'Mobile image (optional)'] as $device=>$label)
<label>{{ $label }}<select name="{{ $device }}_id"><option value="">Select image</option>@foreach($assets as $asset)<option value="{{ $asset->id }}" data-preview="{{ $asset->previewUrl() }}" @selected((string)old($device.'_id',$draft[$device.'_id'])===(string)$asset->id)>{{ $asset->original_name }} · {{ $asset->public_id }}</option>@endforeach</select></label>
<label>{{ ucfirst($device) }} position<select name="{{ $device }}_position">@foreach(\App\Support\HomeHeroBackground::POSITIONS as $position)<option value="{{ $position }}" @selected(old($device.'_position',$draft[$device.'_position'])===$position)>{{ ucfirst($position) }}</option>@endforeach</select></label>
@endforeach
</div>
<div class="hb-pair"><label>Overlay color<input type="color" name="overlay_color" value="{{ old('overlay_color',$draft['overlay_color']) }}"></label><label>Overlay opacity (%)<input type="number" name="overlay_opacity" min="0" max="85" value="{{ old('overlay_opacity',$draft['overlay_opacity']) }}"></label></div>
<input type="hidden" name="animate" value="0"><label class="hb-check"><input type="checkbox" name="animate" value="1" @checked(old('animate',$draft['animate']))> Subtle background animation</label>
<div class="hb-pair">
<label>Premium decorative effects<select name="effects_enabled"><option value="0" @selected((string)old('effects_enabled',(int)$draft['effects_enabled'])==='0')>Disable</option><option value="1" @selected((string)old('effects_enabled',(int)$draft['effects_enabled'])==='1')>Enable</option></select></label>
<label data-hb-effect-style>Effect style<select name="effect_style">@foreach(\App\Support\HomeHeroBackground::EFFECTS as $key=>$label)<option value="{{ $key }}" @selected(old('effect_style',$draft['effect_style'])===$key)>{{ $label }}</option>@endforeach</select></label>
</div>
<p class="hb-manager-note">Optional decorative accents sit behind the content without replacing the selected background. The existing animation switch controls their motion as well. Reduced-motion preferences are respected.</p>
<label class="hb-check" data-hb-group="image"><input type="checkbox" name="confirm" value="1"> I confirm the selected images may be used publicly.</label>
<div class="hb-actions"><button class="btn primary" type="submit" data-hb-go-live>Save Live</button><a class="btn subtle" href="{{ url('/') }}" target="_blank" rel="noopener">View homepage</a></div>
</form>
<div class="hb-preview-column">
<div class="hb-preview-head"><h2>Live preview</h2><button type="button" class="btn subtle compact" data-hb-mobile aria-pressed="false">Mobile preview</button></div>
<div class="hb-preview hb-surface hb-{{ $theme }}" data-hb-preview data-hb-type="{{ $draft['type'] }}" data-hb-animate="{{ $draft['animate']?'1':'0' }}" data-hb-effects="{{ $draft['effects_enabled']?'1':'0' }}" data-hb-effect-style="{{ $draft['effect_style'] }}" style="--hb-base:{{ $hero->gradient($draft,$theme) }};--hb-overlay:{{ $draft['overlay_color'] }};--hb-opacity:{{ $draft['overlay_opacity']/100 }}">
@include('home.hero-effects')
<div class="hb-preview-inner"><strong>{{ \App\Models\SiteSetting::setting('appearance.hero_title_en') }}</strong><small>{{ \App\Models\SiteSetting::setting('appearance.hero_intro_en') }}</small><div class="hb-preview-search"><span>Search the marketplace</span><b>Explore marketplace</b></div><small>Digital products · Projects · Services · Freelance</small></div>
</div>
<p class="hb-manager-note" data-hb-dirty hidden>Unsaved changes. Select Save Live to apply.</p>
<form method="get" action="{{ route('dashboard.hero-background.index') }}" class="settings-form hb-fields hb-media-search"><input type="hidden" name="theme" value="{{ $theme }}"><label>Find Media Library images<input type="search" name="media_q" value="{{ $search }}" maxlength="100" placeholder="Filename or media ID"></label><button class="btn subtle compact" type="submit">Find images</button></form>
<p class="hb-manager-note">Showing up to 50 recent matching site-managed images plus selected images. Search before editing to avoid discarding unsaved changes.</p>
</div>
</div>
</section>
<section class="panel hb-publication"><div class="panel-head"><div><h2>Current live background</h2><p>Current live type: {{ ucfirst($live['type']) }} @if($live['type']==='preset') · {{ \App\Support\HomeHeroBackground::PRESETS[$live['preset']][0] }}@endif</p><p>Decorative effects: {{ $live['effects_enabled'] ? \App\Support\HomeHeroBackground::EFFECTS[$live['effect_style']] : 'Disabled' }}</p></div></div>
<div class="hb-panel-body hb-publication-body">
<form method="post" class="hb-reset-form" action="{{ route('dashboard.hero-background.reset',$theme) }}">@csrf<button class="btn subtle" type="submit">Restore defaults</button></form>
<p class="hb-manager-note">Restore defaults loads the recommended colors into the editor. Select Save Live to apply them.</p>
</div>
</section>
</div>
@endsection
