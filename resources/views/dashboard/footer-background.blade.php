@extends('layouts.dashboard')
@section('title','Footer Background')
@push('head')
<link rel="stylesheet" href="{{ asset('css/footer-background.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/footer-background-admin.css') }}?v=1">
<script defer src="{{ asset('js/footer-background.js') }}?v=1"></script>
@endpush
@section('content')
<div class="page-intro fb-page-intro">
  <div><div class="eyebrow">Front Customizer</div><h1>Footer Background</h1><p>Customize the global footer background independently for light and dark themes.</p></div>
  <a class="btn subtle" href="{{ route('dashboard.appearance') }}">Back to Appearance</a>
</div>
<div class="fb-manager" data-fb-manager data-theme-mode="{{ $theme }}">
<nav class="fb-theme-nav" aria-label="Footer theme">
@foreach(['light'=>'Light mode','dark'=>'Dark mode'] as $key=>$label)
<a class="btn {{ $theme===$key?'primary':'subtle' }}" href="{{ route('dashboard.footer-background.index',['theme'=>$key]) }}" @if($theme===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
@if($errors->any())<section class="notice error" role="alert"><strong>Check the background settings</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel">
<div class="panel-head"><div><h2>{{ ucfirst($theme) }} background</h2><p>Choose a background and select Save Live to apply it across the site. The existing footer stays unchanged until you save.</p></div></div>
<div class="fb-manager-grid fb-panel-body">
<form method="post" class="settings-form fb-fields" data-fb-form action="{{ route('dashboard.footer-background.save',$theme) }}">
@csrf
<label>Background type<select name="type">@foreach(['preset'=>'Premium preset','solid'=>'Solid color','gradient'=>'Custom gradient','image'=>'WebP image'] as $key=>$label)<option value="{{ $key }}" @selected(old('type',$draft['type'])===$key)>{{ $label }}</option>@endforeach</select></label>
<label data-fb-group="preset">Premium preset<select name="preset">@foreach(\App\Support\FooterBackground::PRESETS as $key=>$preset)<option value="{{ $key }}" data-colors="{{ implode(',',$preset[$theme==='dark'?2:1]) }}" @selected(old('preset',$draft['preset'])===$key)>{{ $footer->label($key,$theme) }}</option>@endforeach</select></label>
<div class="fb-pair" data-fb-group="color"><label>Background color<input type="color" name="color1" value="{{ old('color1',$draft['color1']) }}"></label><label data-fb-group="gradient">Second color<input type="color" name="color2" value="{{ old('color2',$draft['color2']) }}"></label></div>
<label data-fb-group="gradient">Gradient angle <input type="number" name="angle" min="0" max="360" value="{{ old('angle',$draft['angle']) }}"></label>
<div class="fb-fields" data-fb-group="image">
<p class="fb-manager-note">Choose site-managed JPEG, PNG or WebP images. Save Live produces optimized WebP files (up to 300 KiB each). Original Media Library files remain private. <a href="{{ route('dashboard.media.index') }}">Open Media Library to upload</a>.</p>
@foreach(['desktop'=>'Desktop image','mobile'=>'Mobile image (optional)'] as $device=>$label)
<label>{{ $label }}<select name="{{ $device }}_id"><option value="">Select image</option>@foreach($assets as $asset)<option value="{{ $asset->id }}" data-preview="{{ $asset->previewUrl() }}" @selected((string)old($device.'_id',$draft[$device.'_id'])===(string)$asset->id)>{{ $asset->original_name }} · {{ $asset->public_id }}</option>@endforeach</select></label>
<label>{{ ucfirst($device) }} position<select name="{{ $device }}_position">@foreach(\App\Support\FooterBackground::POSITIONS as $position)<option value="{{ $position }}" @selected(old($device.'_position',$draft[$device.'_position'])===$position)>{{ ucfirst($position) }}</option>@endforeach</select></label>
@endforeach
</div>
<div class="fb-pair" data-fb-group="overlay"><label>Overlay color<input type="color" name="overlay_color" value="{{ old('overlay_color',$draft['overlay_color']) }}"></label><label>Overlay opacity (%)<input type="number" name="overlay_opacity" min="0" max="85" value="{{ old('overlay_opacity',$draft['overlay_opacity']) }}"></label></div>
<input type="hidden" name="animate" value="0"><label class="fb-check"><input type="checkbox" name="animate" value="1" @checked(old('animate',$draft['animate']))> Subtle decorative animation</label>
<div class="fb-pair">
<label>Premium decorative effects<select name="effects_enabled"><option value="0" @selected((string)old('effects_enabled',(int)$draft['effects_enabled'])==='0')>Disable</option><option value="1" @selected((string)old('effects_enabled',(int)$draft['effects_enabled'])==='1')>Enable</option></select></label>
<label data-fb-effect-style>Effect style<select name="effect_style">@foreach(\App\Support\FooterBackground::EFFECTS as $key=>$label)<option value="{{ $key }}" @selected(old('effect_style',$draft['effect_style'])===$key)>{{ $label }}</option>@endforeach</select></label>
</div>
<p class="fb-manager-note">Optional decorative accents sit behind the footer content. Custom gradients and images retain a readability layer. Animation applies only to the decorative layer. Reduced-motion preferences are respected.</p>
<label class="fb-check" data-fb-group="image"><input type="checkbox" name="confirm" value="1"> I confirm the selected images may be used publicly.</label>
<div class="fb-actions"><button class="btn primary" type="submit" data-fb-go-live>Save Live</button><a class="btn subtle" href="{{ url('/') }}" target="_blank" rel="noopener">View homepage</a></div>
</form>
<div class="fb-preview-column">
<div class="fb-preview-head"><h2>Live preview</h2><button type="button" class="btn subtle compact" data-fb-mobile aria-pressed="false">Mobile preview</button></div>
<div class="fb-preview fb-surface fb-{{ $theme }}" data-fb-preview data-fb-type="{{ $draft['type'] }}" data-fb-animate="{{ $draft['animate']?'1':'0' }}" data-fb-effects="{{ $draft['effects_enabled']?'1':'0' }}" data-fb-effect-style="{{ $draft['effect_style'] }}" data-fb-tone="{{ $footer->tone($draft,$theme) }}" style="--fb-base:{{ $footer->gradient($draft,$theme) }};--fb-overlay:{{ $draft['overlay_color'] }};--fb-opacity:{{ $draft['overlay_opacity']/100 }}">
@include('layouts.partials.footer-effects')
<div class="fb-preview-columns">
<div><span class="fb-preview-logo"><img class="fb-logo-light" src="{{ \App\Models\SiteBrandAsset::urlFor('logo_light') }}" alt="{{ \App\Models\SiteSetting::setting('identity.name') }}"><img class="fb-logo-dark" src="{{ \App\Models\SiteBrandAsset::urlFor('logo_dark') }}" alt="{{ \App\Models\SiteSetting::setting('identity.name') }}"></span><span>Author</span><span>Blog</span><span>Browse Creators</span><span>Contact</span></div>
<div><strong>Marketplace</strong><span>Projects</span><span>Products</span><span>Freelance</span><span>Services</span><span>Jobs</span></div>
<div><strong>For Users</strong><span>Client Account</span><span>Creator Account</span><span>Support Center</span><span>Email Support</span></div>
<div><strong>Legal &amp; Policies</strong><span>Policy Center</span><span>Cookie Policy</span><span>Privacy Policy</span><span>Terms of Service</span></div>
</div>
<div class="fb-preview-bottom"><span>© {{ date('Y') }} {{ \App\Models\SiteSetting::setting('identity.name') }} · All Rights Reserved.</span><span class="fb-preview-social">@foreach(\App\Models\SiteSocialLink::query()->where('is_active',true)->orderBy('sort_order')->orderBy('id')->get() as $social)<x-icon :name="$social->iconName()" size="20"/>@endforeach</span></div>
</div>
<p class="fb-manager-note">Illustrative four-column preview; actual public links and logo assets are retained.</p>
<p class="fb-manager-note" data-fb-dirty hidden>Unsaved changes. Select Save Live to apply.</p>
<form method="get" action="{{ route('dashboard.footer-background.index') }}" class="settings-form fb-fields fb-media-search"><input type="hidden" name="theme" value="{{ $theme }}"><label>Find Media Library images<input type="search" name="media_q" value="{{ $search }}" maxlength="100" placeholder="Filename or media ID"></label><button class="btn subtle compact" type="submit">Find images</button></form>
<p class="fb-manager-note">Showing up to 50 recent matching site-managed images plus selected images. Search before editing to avoid discarding unsaved changes.</p>
</div>
</div>
</section>
<section class="panel fb-publication"><div class="panel-head"><div><h2>Current live background</h2><p>Current live background: {{ $footer->liveLabel($theme) }}</p><p>Decorative effects: {{ $live && $live['effects_enabled'] ? \App\Support\FooterBackground::EFFECTS[$live['effect_style']] : 'Disabled' }}</p></div></div>
<div class="fb-panel-body fb-publication-body">
<form method="post" class="fb-reset-form" action="{{ route('dashboard.footer-background.reset',$theme) }}">@csrf<button class="btn subtle" type="submit">Restore defaults</button></form>
<p class="fb-manager-note">Restore defaults loads the recommended colors into the editor. Select Save Live to apply them.</p>
</div>
</section>
</div>
@endsection
