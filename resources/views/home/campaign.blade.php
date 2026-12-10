@php
  $hc = $campaignSettings;
  $hcPreview = $campaignPreview ?? false;
@endphp
@if(!$hcPreview)
  @push('page-styles')
    <link rel="stylesheet" href="{{ asset('css/homepage-campaign.css') }}?v=2">
    <script defer src="{{ asset('js/homepage-campaign.js') }}?v=2"></script>
  @endpush
@endif
<section @if(!$hcPreview) id="bambodia-campaign" @endif class="hc-section" data-hc-root data-hc-preview="{{ $hcPreview?'1':'0' }}" data-hc-layout="{{ $hc['layout'] }}" data-hc-light="{{ $hc['light_palette'] }}" data-hc-dark="{{ $hc['dark_palette'] }}" data-hc-autoplay="{{ $hc['autoplay']?'1':'0' }}" data-hc-continuous="{{ $hc['continuous']?'1':'0' }}" data-hc-repeat="{{ $hc['repeat']?'1':'0' }}" data-hc-muted="{{ $hc['muted']?'1':'0' }}" aria-labelledby="{{ $hcPreview?'hc-preview-title':'hc-title' }}">
  <div class="container hc-inner">
    <div class="hc-grid">
      <div class="hc-copy">
        <span class="hc-kicker" data-hc-kicker>{{ $hc['kicker'] }}</span>
        <h2 id="{{ $hcPreview?'hc-preview-title':'hc-title' }}" data-hc-headline>{{ $hc['headline'] }}</h2>
        <p data-hc-description>{{ $hc['description'] }}</p>
        <div class="hc-actions">
          @if($hcPreview)
            <span class="hc-cta hc-primary" data-hc-primary>{{ $hc['guest_primary'] }}</span><span class="hc-cta hc-secondary" data-hc-secondary>{{ $hc['guest_secondary'] }}</span>
          @elseif(auth()->check())
            <a class="hc-cta hc-primary" href="{{ route('account') }}">{{ $hc['member_primary'] }} <x-icon name="user" size="16"/></a>
            <a class="hc-cta hc-secondary" href="{{ route('jobs') }}">{{ $hc['member_secondary'] }} <x-icon name="briefcase" size="16"/></a>
          @else
            <a class="hc-cta hc-primary" href="{{ route('register') }}">{{ $hc['guest_primary'] }} <x-icon name="user-plus" size="16"/></a>
            <a class="hc-cta hc-secondary" href="{{ route('login') }}">{{ $hc['guest_secondary'] }} <x-icon name="log-in" size="16"/></a>
          @endif
        </div>
      </div>
      <div class="hc-media" data-hc-media>
        <div class="hc-player">
          <div class="hc-screen configured-player configured-player--midnight" data-hc-player data-hc-engine="{{ $hc['player'] }}" @if(!$hcPreview && $hc['player']==='plyr') data-configured-player="plyr" data-configured-controls="progress time volume speed pip fullscreen" @endif>
            <video playsinline preload="none" @if($hc['muted']) muted @endif data-hc-video aria-label="Bambodia campaign video"></video>
            <div class="hc-start-screen" data-hc-start-screen>
              <img src="{{ \App\Models\SiteBrandAsset::urlFor('logo_dark') }}" alt="Bambodia" width="550" height="144" loading="lazy" decoding="async">
              <button class="hc-start" type="button" data-hc-start><x-icon name="play" size="24"/> Play campaign</button>
            </div>
            <div class="configured-player-recovery hc-recovery" data-player-recovery hidden><p>Video temporarily unavailable.</p><button type="button" class="btn subtle compact" data-player-retry>Retry video</button></div>
          </div>
          <div class="hc-toolbar" aria-label="Campaign playback controls">
            <div class="hc-timeline">
              <input type="range" data-hc-seek min="0" max="1000" value="0" step="1" aria-label="Seek video" disabled>
              <span class="hc-time" data-hc-time>0:00 / 0:00</span>
            </div>
            <button type="button" data-hc-toggle aria-label="Play" title="Play"><svg data-hc-play-icon width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg><svg data-hc-pause-icon width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" hidden><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg></button>
            <button type="button" data-hc-prev aria-label="Previous video" title="Previous video"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5v14M19 5 8 12l11 7z"/></svg></button>
            <button type="button" data-hc-next aria-label="Next video" title="Next video"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 5v14M5 5l11 7-11 7z"/></svg></button>
            <button type="button" data-hc-mute aria-label="Unmute" title="Unmute"><svg data-hc-sound width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9h4l5-4v14l-5-4H3zM15 9a4 4 0 0 1 0 6m3-9a8 8 0 0 1 0 12"/></svg><svg data-hc-silent width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M3 9h4l5-4v14l-5-4H3zM16 9l5 6m0-6-5 6"/></svg></button>
            <input type="range" class="hc-volume" data-hc-volume min="0" max="1" step=".05" value="1" aria-label="Volume">
            <span class="hc-control-spacer" aria-hidden="true"></span>
            <label class="hc-speed"><span class="sr-only">Playback speed</span><select data-hc-speed aria-label="Playback speed">@foreach([0.5,0.75,1,1.25,1.5,2] as $speed)<option value="{{ $speed }}" @selected($speed===1)>{{ $speed }}×</option>@endforeach</select></label>
            <button type="button" data-hc-pip aria-label="Picture in picture" title="Picture in picture" hidden><x-icon name="picture-in-picture" size="19"/></button>
            <button type="button" data-hc-fullscreen aria-label="Fullscreen" title="Fullscreen" hidden><x-icon name="maximize" size="19"/></button>
          </div>
        </div>
        <div data-hc-playlist hidden aria-hidden="true">
          @foreach($campaignAssets as $asset)
            <span data-hc-track data-src="{{ $hcPreview?$asset->previewUrl():route('home.campaign.video',$asset->public_id) }}" data-id="{{ $asset->public_id }}" data-name="{{ $asset->original_name }}" data-selected="{{ $loop->first?'true':'false' }}"></span>
          @endforeach
        </div>
        <p class="hc-status" data-hc-status role="status"></p>
        <noscript><p>JavaScript is required for continuous playlist playback.</p>@foreach($campaignAssets as $asset)<a href="{{ $hcPreview?$asset->previewUrl():route('home.campaign.video',$asset->public_id) }}">{{ $asset->original_name }}</a> @endforeach</noscript>
      </div>
    </div>
    <div class="hc-capabilities" aria-label="Bambodia marketplace capabilities">
      <span><x-icon name="package" size="18"/> Digital Products</span><span><x-icon name="users" size="18"/> Creator Portfolios</span><span><x-icon name="briefcase" size="18"/> Approved Jobs</span><span><x-icon name="shield" size="18"/> Account Workspaces</span>
    </div>
  </div>
</section>
