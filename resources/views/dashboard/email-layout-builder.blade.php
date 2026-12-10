@extends('layouts.workspace')
@section('workspace', 'admin')
@section('title', 'Email '.ucfirst($section).' Builder')
@push('head')
<link rel="stylesheet" href="{{ asset('css/email-configuration.css') }}?v=2">
@endpush
@section('content')
<div class="container inner-page email-configuration email-builder">
  <div class="email-builder-top">
    <div>
      <a class="email-builder-back" href="{{ route('dashboard.email-templates.index') }}">← Email Templates</a>
      <h1>Email {{ ucfirst($section) }} Builder</h1>
      <p>Global settings for all platform email templates. Saving applies to future messages; previously delivered emails are unchanged.</p>
    </div>
    <div class="email-actions">
      <a class="btn subtle compact" href="{{ route('dashboard.email-templates.layout.edit', $section === 'header' ? 'footer' : 'header') }}">Email {{ $section === 'header' ? 'Footer' : 'Header' }} Builder</a>
      <a class="btn subtle compact" href="{{ route('dashboard.email-templates.layout.preview', $section) }}" target="_blank" rel="noopener">Preview saved</a>
      <button type="submit" form="global-email-layout" class="btn primary compact">Save global {{ $section }}</button>
    </div>
  </div>
  <div class="email-builder-columns">
    <form id="global-email-layout" class="panel email-edit-form" method="post" action="{{ route('dashboard.email-templates.layout.save', $section) }}">
      @csrf
      @if($errors->any())
        <ul class="email-builder-errors" role="alert">
          @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
      @endif
      @if($section === 'header')
        <label>Display name <input name="name" maxlength="80" required value="{{ old('name', $settings['name']) }}"></label>
        <label>Tagline <input name="tagline" maxlength="160" value="{{ old('tagline', $settings['tagline']) }}"></label>
        <label>Logo
          <select name="logo">
            @foreach(['none' => 'Text only', 'logo_light' => 'Use configured light logo', 'logo_dark' => 'Use configured dark logo'] as $key => $label)
              <option value="{{ $key }}" @selected(old('logo', $settings['logo']) === $key)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <p class="email-field-help">Uses the uploaded site logo when a public PNG, JPEG or GIF is available. Otherwise the brand name remains visible. SVG is not reliable in email clients.</p>
        <label>Logo width (pixels) <input name="logo_width" type="number" min="60" max="240" required value="{{ old('logo_width', $settings['logo_width']) }}"></label>
      @else
        <label>Footer text <textarea name="text" maxlength="600" rows="5">{{ old('text', $settings['text']) }}</textarea></label>
        <fieldset class="email-edit-form">
          <legend>Navigation links</legend>
          <p class="email-field-help">Home remains available. Choose additional public destinations. Marketing unsubscribe links are always preserved when required.</p>
          <label class="email-opt-in"><input type="checkbox" checked disabled> Home</label>
          @foreach($links as $key => [$label, $path])
            @continue($key === 'home')
            <label class="email-opt-in"><input name="links[]" value="{{ $key }}" type="checkbox" @checked(in_array($key, (array) old('links', $settings['links']), true))> {{ $label }}</label>
          @endforeach
        </fieldset>
      @endif
      <div class="email-form-columns">
        <label>Background color <input name="background" type="color" required value="{{ old('background', $settings['background']) }}"></label>
        <label>Text color <input name="color" type="color" required value="{{ old('color', $settings['color']) }}"></label>
        @if($section === 'footer')
          <label>Link color <input name="link_color" type="color" required value="{{ old('link_color', $settings['link_color']) }}"></label>
        @endif
      </div>
      <label>Alignment
        <select name="align">
          @foreach(['left','center','right'] as $alignment)
            <option value="{{ $alignment }}" @selected(old('align', $settings['align']) === $alignment)>{{ ucfirst($alignment) }}</option>
          @endforeach
        </select>
      </label>
      <div class="email-actions">
        <button type="submit" class="btn primary compact">Save global {{ $section }}</button>
        <button type="submit" class="btn subtle compact" formaction="{{ route('dashboard.email-templates.layout.preview', $section) }}" formtarget="_blank" rel="noopener">Preview unsaved changes</button>
      </div>
    </form>
    <aside class="email-builder-sidebar">
      <section class="panel email-builder-card">
        <h2>Shared email layout</h2>
        <p>Header and footer are configured here once. Each individual Email Editor continues to manage its own subject, heading, message and action button.</p>
        <p class="email-field-help">The header display name does not change SMTP sender details or existing subject placeholders.</p>
      </section>
      <section class="panel email-builder-card">
        <h2>Restore default</h2>
        <details class="email-delete">
          <summary>Restore default {{ $section }}</summary>
          <p>Only the saved global {{ $section }} settings will be removed.</p>
          <form method="post" action="{{ route('dashboard.email-templates.layout.reset', $section) }}">
            @csrf @method('DELETE')
            <button class="btn danger compact">Restore default</button>
          </form>
        </details>
      </section>
    </aside>
  </div>
</div>
@endsection
