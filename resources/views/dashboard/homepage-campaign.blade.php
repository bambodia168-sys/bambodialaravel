@extends('layouts.dashboard')
@section('title','Homepage Campaign')
@push('head')
<link rel="stylesheet" href="{{ asset('css/homepage-campaign.css') }}?v=2">
<script defer src="{{ asset('js/homepage-campaign.js') }}?v=2"></script>
@endpush
@section('content')
<div class="page-intro hc-intro">
  <div><div class="eyebrow">Front Customizer</div><h1>Homepage Campaign</h1><p>Manage the homepage introduction and continuous video playlist. The existing sections remain until you publish an enabled campaign.</p></div>
  <a class="btn subtle" href="{{ route('dashboard.appearance') }}">Back to Appearance</a>
</div>
@if($errors->any())
  <section class="notice error" role="alert"><strong>Check campaign settings</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>
@endif
<section class="panel hc-admin">
  <div class="panel-head"><div><h2>Campaign configuration</h2><p>Currently: {{ $campaign->status() }}. Save Live applies the complete configuration.</p></div></div>
  <div class="hc-admin-grid">
    <form method="post" class="settings-form hc-fields" data-hc-form action="{{ route('dashboard.homepage-campaign.save') }}">
      @csrf
      <label>Campaign status<select name="enabled"><option value="1" @selected((string)old('enabled',(int)$draft['enabled'])==='1')>Enable</option><option value="0" @selected((string)old('enabled',(int)$draft['enabled'])==='0')>Disable — restore existing sections</option></select></label>
      <label>Eyebrow<input name="kicker" required maxlength="60" value="{{ old('kicker',$draft['kicker']) }}"></label>
      <label>Headline<textarea name="headline" required maxlength="180" rows="3">{{ old('headline',$draft['headline']) }}</textarea></label>
      <label>Description<textarea name="description" required maxlength="600" rows="3">{{ old('description',$draft['description']) }}</textarea></label>
      <div class="hc-pair">
        @foreach(\App\Support\HomepageCampaign::LABELS as $field=>$default)
          <label>{{ str_replace('_',' ',ucfirst($field)) }} button<input name="{{ $field }}" required maxlength="45" value="{{ old($field,$draft[$field]) }}"></label>
        @endforeach
      </div>
      <p class="hc-note">Guest buttons link to registration and sign in. Signed-in buttons link to account and jobs. Labels are editable; existing destinations stay fixed.</p>
      <label>Layout<select name="layout">@foreach(\App\Support\HomepageCampaign::LAYOUTS as $key=>$label)<option value="{{ $key }}" @selected(old('layout',$draft['layout'])===$key)>{{ $label }}</option>@endforeach</select></label>
      <div class="hc-pair">
        @foreach(['light','dark'] as $theme)
          <label>{{ ucfirst($theme) }} background<select name="{{ $theme }}_palette">@foreach(\App\Support\HomepageCampaign::PALETTES as $key=>$label)<option value="{{ $key }}" @selected(old($theme.'_palette',$draft[$theme.'_palette'])===$key)>{{ $label }}</option>@endforeach</select></label>
        @endforeach
      </div>
      <label>Video player<select name="player">@foreach(\App\Support\VideoPlayerSettings::TYPES as $key=>$label)<option value="{{ $key }}" @selected(old('player',$draft['player'])===$key)>{{ $label }}</option>@endforeach</select></label>
      <fieldset class="hc-fieldset"><legend>Campaign playlist</legend>
        <p class="hc-note">Select up to six eligible Media Library videos in playback order. Use the arrows to reorder. <a href="{{ route('dashboard.media.index') }}">Open Media Library</a>.</p>
        @for($i=0;$i<6;$i++)
          <div class="hc-slot">
            <label>Video {{ $i+1 }}<select name="video_ids[]" data-hc-slot><option value="">None</option>@foreach($assets as $asset)<option value="{{ $asset->public_id }}" data-preview="{{ $asset->previewUrl() }}" data-title="{{ $asset->original_name }}" @selected((string)old('video_ids.'.$i,$draft['video_ids'][$i]??'')===(string)$asset->public_id)>{{ $asset->original_name }} · {{ $asset->public_id }}</option>@endforeach</select></label>
            <div class="hc-order"><button class="btn subtle compact" type="button" data-hc-order="-1" aria-label="Move video {{ $i+1 }} up" @disabled($i===0)><x-icon name="arrow-up" size="16"/></button><button class="btn subtle compact" type="button" data-hc-order="1" aria-label="Move video {{ $i+1 }} down" @disabled($i===5)><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14m-7-7 7 7 7-7"/></svg></button></div>
          </div>
        @endfor
      </fieldset>
      <fieldset class="hc-fieldset"><legend>Playback</legend>
        @foreach(['autoplay'=>'Autoplay when visible','continuous'=>'Continuous play','repeat'=>'Repeat entire playlist','muted'=>'Mute by default'] as $key=>$label)
          <input type="hidden" name="{{ $key }}" value="0"><label class="hc-check"><input type="checkbox" name="{{ $key }}" value="1" @checked(old($key,$draft[$key]))> {{ $label }}</label>
        @endforeach
        <p class="hc-note">No campaign ads. Offscreen and hidden-tab playback pauses automatically (except explicitly opened fullscreen/PiP). Reduced-motion users start manually.</p>
      </fieldset>
      <label class="hc-check"><input type="checkbox" name="confirm" value="1"> I confirm the selected campaign videos may be viewed publicly.</label>
      <div class="hc-admin-actions"><button type="submit" class="btn primary">Save Live</button><a class="btn subtle" href="{{ route('home') }}" target="_blank" rel="noopener">View homepage</a></div>
    </form>
    <div class="hc-preview-column">
      <div class="hc-preview-head"><h2>Live preview</h2><button type="button" class="btn subtle compact" data-hc-preview-theme>Dark preview</button><button type="button" class="btn subtle compact" data-hc-mobile>Mobile preview</button><button type="button" class="btn subtle compact" data-hc-preview-account>Member preview</button></div>
      <div data-hc-preview-frame data-hc-force-theme="light">
        @include('home.campaign',['campaignSettings'=>$draft,'campaignAssets'=>$campaign->orderedAssets($draft['video_ids']),'campaignPreview'=>true])
      </div>
      <p class="hc-note">Preview uses the unified Bambo controls for your private selected videos. The selected Bambo or Plyr engine applies to the published campaign. The playlist stays internal.</p>
      <p class="hc-note" data-hc-dirty hidden>Unsaved changes. Save Live to publish.</p>
      <form method="get" action="{{ route('dashboard.homepage-campaign.index') }}" class="settings-form hc-fields"><label>Find Media Library videos<input name="media_q" maxlength="100" value="{{ $search }}" placeholder="Filename or public ID"></label><button type="submit" class="btn subtle">Find videos</button><p class="hc-note">Search before editing to avoid discarding unsaved changes. Selected and default videos remain available alongside up to 100 results.</p></form>
      <form method="post" action="{{ route('dashboard.homepage-campaign.reset') }}" class="hc-admin-actions">@csrf<button type="submit" class="btn subtle">Restore defaults</button><span class="hc-note">Restores editor only; does not publish.</span></form>
    </div>
  </div>
</section>
@endsection
