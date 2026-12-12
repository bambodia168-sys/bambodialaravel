@extends('layouts.workspace')
@section('workspace', 'admin')
@section('title', 'Email '.ucfirst($section).' Builder')
@push('head')
<link rel="stylesheet" href="{{ asset('css/email-configuration.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/email-layout-builder.css') }}?v=3">
<script src="{{ asset('js/email-layout-builder.js') }}?v=1" defer></script>
@endpush
@section('content')
<div class="container inner-page email-configuration email-builder email-layout-studio" data-email-layout-studio>
  <div class="email-builder-top">
    <div>
      <a class="email-builder-back" href="{{ route('dashboard.email-templates.index') }}">← Email Templates</a>
      <div class="eyebrow">Global email design</div>
      <h1>Email {{ ucfirst($section) }} Builder</h1>
      <p>Design once. Apply to future messages across the shared email templates.</p>
    </div>
    <div class="email-actions">
      <a class="btn subtle compact" href="{{ route('dashboard.email-templates.layout.edit', $section === 'header' ? 'footer' : 'header') }}">Email {{ $section === 'header' ? 'Footer' : 'Header' }} Builder</a>
      <a class="btn subtle compact" href="{{ route('dashboard.email-templates.layout.preview', $section) }}" target="_blank" rel="noopener">Open saved preview</a>
      <button type="submit" form="global-email-layout" class="btn primary compact">Save global {{ $section }}</button>
    </div>
  </div>
  <div class="layout-studio-grid">
    <div class="layout-controls">
      <form id="global-email-layout" class="panel email-edit-form layout-settings" method="post" enctype="multipart/form-data" action="{{ route('dashboard.email-templates.layout.save', $section) }}" data-preview-url="{{ route('dashboard.email-templates.layout.preview', $section) }}">
        @csrf
        @if($section === 'header')
          <section class="layout-section">
            <div class="layout-section-title"><span>01</span><div><h2>Brand identity</h2><p>Make the sender instantly recognizable.</p></div></div>
            <label>Display name <input name="name" maxlength="80" required value="{{ old('name', $settings['name']) }}"></label>
            <label>Tagline <input name="tagline" maxlength="160" value="{{ old('tagline', $settings['tagline']) }}" placeholder="Optional brand tagline"></label>
            <label>Logo source
              <select name="logo" data-logo-source>
                @foreach(['none' => 'Text only', 'site_icon' => 'Bambodia icon', 'logo_light' => 'Configured light logo', 'logo_dark' => 'Configured dark logo', 'custom' => 'Dedicated email logo'] as $key => $label)
                  <option value="{{ $key }}" @selected(old('logo', $settings['logo']) === $key)>{{ $label }}</option>
                @endforeach
              </select>
            </label>
            <div class="layout-logo-tile">
              <div class="layout-logo-thumb">
                <img data-logo-thumbnail src="{{ $logoUrls[$settings['logo']] ?? '' }}" alt="Selected email logo" @if(empty($logoUrls[$settings['logo']])) hidden @endif>
                <span data-logo-placeholder @if(!empty($logoUrls[$settings['logo']])) hidden @endif><x-icon name="image" size="24"/></span>
              </div>
              <div><strong data-logo-status>Logo preview</strong><p class="email-field-help" data-logo-help>PNG, JPEG or GIF. SVG and WebP site logos may not display in email clients.</p></div>
            </div>
            <div class="layout-upload-panel" data-custom-logo>
              <label class="layout-upload-label">Upload email logo
                <input type="file" name="logo_upload" accept="image/png,image/jpeg,image/gif" data-logo-upload>
              </label>
              <p class="email-field-help">Maximum 2 MB, 2000 × 2000 px. A transparent PNG is recommended. Selecting a file automatically switches to the dedicated email logo.</p>
              <label>Choose from Media Library
                <select name="media_id" data-media-select>
                  <option value="">No library image selected</option>
                  @foreach($logoChoices as $asset)
                    <option value="{{ $asset->public_id }}" data-preview="{{ $asset->previewUrl() }}" @selected(old('media_id') === $asset->public_id)>{{ $asset->original_name }} · {{ $asset->public_id }}</option>
                  @endforeach
                </select>
              </label>
              <p class="email-field-help">Showing up to 40 recent approved PNG, JPEG or GIF images owned by you. <a href="{{ route('dashboard.media.index') }}" target="_blank" rel="noopener">Open Media Library</a>.</p>
              <label class="email-opt-in"><input type="checkbox" name="publish_logo" value="1" @checked(old('publish_logo'))> I authorize publishing this image as a public email logo.</label>
              <p class="email-field-help">Save creates an independent public copy. Private library originals remain private and unchanged.</p>
            </div>
            @foreach($logoUrls as $key => $url)
              <span hidden data-logo-option="{{ $key }}" data-logo-url="{{ $url }}"></span>
            @endforeach
          </section>
          <section class="layout-section">
            <div class="layout-section-title"><span>02</span><div><h2>Composition</h2><p>Choose how your logo and name appear.</p></div></div>
            <label>Header arrangement
              <select name="arrangement">
                @foreach(['stacked'=>'Logo above brand name','inline'=>'Logo beside brand name','logo_only'=>'Logo only (name fallback)'] as $key => $label)
                  <option value="{{ $key }}" @selected(old('arrangement', $settings['arrangement']) === $key)>{{ $label }}</option>
                @endforeach
              </select>
            </label>
            <label>Logo width (pixels) <input name="logo_width" type="number" min="60" max="240" required value="{{ old('logo_width', $settings['logo_width']) }}"></label>
          </section>
        @else
          <section class="layout-section">
            <div class="layout-section-title"><span>01</span><div><h2>Footer content</h2><p>Make every message feel complete and trustworthy.</p></div></div>
            <label>Footer heading <input name="title" maxlength="100" value="{{ old('title', $settings['title']) }}" placeholder="Optional brand or support heading"></label>
            <label>Footer text <textarea name="text" maxlength="600" rows="5" placeholder="Copyright, company information or support message">{{ old('text', $settings['text']) }}</textarea></label>
            <label>Shared sign-off <textarea name="signoff" maxlength="300" rows="2">{{ old('signoff', $settings['signoff']) }}</textarea></label>
            <p class="email-field-help">Standard template sign-offs appear below the action button. Custom signatures are preserved.</p>
            <fieldset class="layout-links">
              <legend>Navigation links</legend>
              <div class="layout-footer-grid">
                @foreach($links as $key => [$label, $path])
                  <div class="layout-footer-item">
                    <label class="email-opt-in">
                      @if($key === 'home')<input type="checkbox" checked disabled>
                      @else<input name="links[]" value="{{ $key }}" type="checkbox" @checked(in_array($key, (array) old('links', $settings['links']), true))>@endif
                      {{ $label }}
                    </label>
                    <label>Display name <input name="navigation_labels[{{ $key }}]" maxlength="40" value="{{ old('navigation_labels.'.$key, $settings['navigation_labels'][$key] ?? $label) }}"></label>
                  </div>
                @endforeach
              </div>
            </fieldset>
            <fieldset class="layout-links">
              <legend>Social media</legend>
              <input type="hidden" name="social_names" value="0">
              <label class="email-opt-in"><input type="checkbox" name="social_names" value="1" @checked(old('social_names', $settings['social_names']))> Show social platform names</label>
              <div class="layout-footer-grid">
                @foreach(\App\Support\EmailLayout::SOCIAL as $key => $label)
                  <label class="layout-footer-item"><span class="layout-social-label"><img src="{{ asset('images/email-icons/social-'.$key.'.svg') }}" width="24" height="24" alt=""> {{ $label }}</span>
                    <input name="social_links[{{ $key }}]" maxlength="500" type="url" value="{{ old('social_links.'.$key, $settings['social_links'][$key] ?? '') }}" placeholder="https://">
                  </label>
                @endforeach
              </div>
              <p class="email-field-help">Only configured HTTPS links appear. SVG-designed icons use compatible PNGs in email.</p>
            </fieldset>
            <label>Global email disclaimer <textarea name="disclaimer" maxlength="1500" rows="4" placeholder="Optional confidentiality or intended-recipient notice">{{ old('disclaimer', $settings['disclaimer']) }}</textarea></label>
            <p class="email-field-help">Applied to each email using this shared footer; leave blank to hide.</p>
            <div class="layout-custom-links">
              <h3>Custom footer menu items</h3>
              <p class="email-field-help">Add up to six links with a matching SVG-designed icon. Empty rows are ignored. Use a local path or HTTPS address.</p>
              @for($i = 0; $i < 6; $i++)
                @php
                  $item = old('custom_links.'.$i, $settings['custom_links'][$i] ?? []);
                  $item = is_array($item) ? array_filter($item, 'is_string') : [];
                @endphp
                <details @if(!empty($item['label']) || !empty($item['url'])) open @endif class="layout-links">
                  <summary>Menu item {{ $i + 1 }} @if(!empty($item['label'])) — {{ $item['label'] }} @endif</summary>
                  <label>Menu label <input name="custom_links[{{ $i }}][label]" maxlength="40" value="{{ $item['label'] ?? '' }}" placeholder="About us"></label>
                  <label>Destination <input name="custom_links[{{ $i }}][url]" maxlength="500" value="{{ $item['url'] ?? '' }}" placeholder="/about"></label>
                  <label>Icon <select name="custom_links[{{ $i }}][icon]">
                    @foreach(\App\Support\EmailLayout::ICONS as $icon)
                      <option value="{{ $icon }}" @selected(($item['icon'] ?? 'link') === $icon)>{{ ucfirst($icon) }}</option>
                    @endforeach
                  </select></label>
                </details>
              @endfor
            </div>
            <p class="email-field-help">Required marketing unsubscribe links remain independent of these settings.</p>
          </section>
        @endif
        <section class="layout-section">
          <div class="layout-section-title"><span>{{ $section === 'header' ? '03' : '02' }}</span><div><h2>Visual style</h2><p>Start with a palette, then fine-tune your colors.</p></div></div>
          <div class="layout-presets" role="group" aria-label="Color presets">
            @foreach(['Navy & gold'=>['#111f36','#ff9b51','#ff9b51'], 'Clean white'=>['#ffffff','#16253c','#334f77'], 'Midnight'=>['#0b1220','#ffffff','#a8c5ed']] as $label => [$bg,$fg,$accent])
              <button type="button" class="layout-preset" data-palette-bg="{{ $bg }}" data-palette-fg="{{ $fg }}" data-palette-accent="{{ $accent }}">
                <span class="layout-preset-swatch" style="background:{{ $bg }};color:{{ $fg }};border-bottom:3px solid {{ $accent }}">Aa</span>
                {{ $label }}
              </button>
            @endforeach
          </div>
          <div class="email-form-columns layout-color-grid">
            @foreach(['background'=>'Background color','color'=>'Text color'] + ($section === 'header' ? ['accent'=>'Accent color'] : ['link_color'=>'Link color']) as $field => $label)
              <label>{{ $label }}
                <span class="layout-color-field"><input name="{{ $field }}" type="color" required value="{{ old($field, $settings[$field]) }}"><output data-color-value="{{ $field }}">{{ old($field, $settings[$field]) }}</output></span>
              </label>
            @endforeach
          </div>
          @if($section === 'header')
            <label class="email-opt-in"><input type="checkbox" name="accent_enabled" value="1" @checked(old('accent_enabled', $settings['accent_enabled']))> Show accent stripe</label>
          @endif
          <div class="email-form-columns">
            <label>Alignment
              <select name="align">
                @foreach(['left','center','right'] as $alignment)
                  <option value="{{ $alignment }}" @selected(old('align', $settings['align']) === $alignment)>{{ ucfirst($alignment) }}</option>
                @endforeach
              </select>
            </label>
            <label>Vertical spacing (px) <input name="padding" type="number" min="12" max="40" required value="{{ old('padding', $settings['padding']) }}"></label>
          </div>
        </section>
        <div class="email-actions">
          <button type="submit" class="btn primary compact">Save global {{ $section }}</button>
          <button type="submit" class="btn subtle compact" formaction="{{ route('dashboard.email-templates.layout.preview', $section) }}" formtarget="_blank" data-draft-preview>Preview unsaved changes</button>
        </div>
      </form>
      <section class="panel email-builder-card">
        <details class="email-delete">
          <summary>Restore default {{ $section }}</summary>
          <p>Only the saved global {{ $section }} settings will be reset. Previously delivered messages remain unchanged.</p>
          <form method="post" action="{{ route('dashboard.email-templates.layout.reset', $section) }}">
            @csrf @method('DELETE')
            <button class="btn danger compact">Restore default</button>
          </form>
        </details>
      </section>
    </div>
    <aside class="panel layout-preview-panel">
      <div class="layout-preview-head">
        <div><h2>Email preview</h2><p>Actual shared email renderer · no message sent</p></div>
        <div class="email-actions" role="group" aria-label="Preview size">
          <button type="button" class="btn subtle compact" data-preview-width="desktop" aria-pressed="true">Desktop</button>
          <button type="button" class="btn subtle compact" data-preview-width="mobile" aria-pressed="false">Mobile</button>
        </div>
      </div>
      <div class="layout-preview-state" role="status" data-preview-status>Loading saved design…</div>
      <div class="layout-preview-stage" data-preview-stage>
        <iframe title="Global email design preview" sandbox data-preview-frame></iframe>
      </div>
      <div class="layout-preview-note"><strong>Global design</strong><p>Changes apply to future emails using the shared renderer. SMTP sender details, individual template content and previously sent emails are not modified.</p></div>
    </aside>
  </div>
</div>
@endsection
