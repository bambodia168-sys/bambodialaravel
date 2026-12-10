@extends('layouts.dashboard')
@section('title',$group==='appearance'?'Appearance':'Basic Settings')
@section('content')
<div class="page-intro">
<div class="eyebrow">{{ $group==='appearance'?'Front Customizer':'System Configuration' }}</div>
<h1>{{ $group==='appearance'?'Appearance':'Basic Settings' }}</h1>
<p>Each configuration below is connected to actual page rendering, locale selection or the public support contact. Changes are stored in the database.</p></div>
@if($group !== 'appearance' && auth()->user()->role === 'super_admin')
<section class="panel">
  <div class="panel-head">
    <div><h2>SMTP Setup</h2><p>Configure email delivery for Bambodia notifications.</p></div>
    <div class="smtp-settings-actions">
      <a class="btn subtle compact" href="{{ route('dashboard.smtp.index') }}"><x-icon name="mail" size="16"/> Open SMTP Setup</a>
    </div>
  </div>
</section>
@endif
<section class="panel"><div class="panel-head"><h2>Configuration <span class="count">{{ count($definitions) + ($group === 'appearance' ? 3 : 0) }}</span></h2></div>
<div class="table-scroll"><table class="data-table">
<thead><tr><th>Setting</th><th>Purpose</th><th>Current value</th><th>Action</th></tr></thead><tbody>
@if($group === 'appearance')
@php
  $heroBackground = app(\App\Support\HomeHeroBackground::class);
  $heroLiveLabels = [];
  foreach (['light','dark'] as $heroTheme) {
      $heroLive = $heroBackground->read($heroTheme,'live');
      $heroLiveLabels[$heroTheme] = $heroLive['type'] === 'preset'
          ? \App\Support\HomeHeroBackground::PRESETS[$heroLive['preset']][0]
          : ucfirst($heroLive['type'] === 'image' ? 'WebP image' : $heroLive['type']);
  }
@endphp
<tr data-hb-appearance-row>
  <td><strong>Homepage Hero Background</strong></td>
  <td>Manage premium presets, colors and optimized images independently for light and dark mode.</td>
  <td><div class="settings-preview">Light: {{ $heroLiveLabels['light'] }}</div><div class="settings-preview">Dark: {{ $heroLiveLabels['dark'] }}</div></td>
  <td><x-row-action-menu id="setting-hero-background" label="Homepage Hero Background">
    <a href="{{ route('dashboard.hero-background.index') }}"><x-icon name="settings" size="16"/> Configure hero background</a>
  </x-row-action-menu></td>
</tr>
@php
  $footerBackground = app(\App\Support\FooterBackground::class);
@endphp
<tr data-fb-appearance-row>
<td><strong>Footer Background</strong></td><td>Manage the global footer surface and decorative effects for each theme.</td>
<td><div class="settings-preview">Light: {{ $footerBackground->liveLabel('light') }}</div><div class="settings-preview">Dark: {{ $footerBackground->liveLabel('dark') }}</div></td>
<td><x-row-action-menu id="setting-footer-background" label="Footer Background"><a href="{{ route('dashboard.footer-background.index') }}"><x-icon name="settings" size="16"/> Configure footer background</a></x-row-action-menu></td>
</tr>
<tr data-hc-appearance-row>
  <td><strong>Homepage Campaign</strong></td><td>Manage the cinematic homepage campaign, video playlist and account actions.</td>
  <td><span class="settings-preview">{{ app(\App\Support\HomepageCampaign::class)->status() }}</span></td>
  <td><x-row-action-menu id="setting-homepage-campaign" label="Homepage Campaign"><a href="{{ route('dashboard.homepage-campaign.index') }}"><x-icon name="settings" size="16"/> Configure homepage campaign</a></x-row-action-menu></td>
</tr>
@endif
@foreach($definitions as $key=>$definition)
@php
  $value=(string)($saved[$key]??$definition['default']);
  $fieldId='setting-'.str_replace('.','-',$key);
@endphp
<tr>
<td><strong>{{ $definition['label'] }}</strong></td><td>{{ $definition['description'] }}</td>
<td>
@if($definition['type']==='bool')<span class="role-pill">{{ $value==='1'?'On':'Off' }}</span>
@else<span class="settings-preview">{{ $value!==''?$value:'Not configured' }}</span>@endif
</td>
<td><x-row-action-menu :id="'setting-'.$fieldId" :label="$definition['label']"><button type="button" data-modal-open="{{ $fieldId }}"><x-icon name="settings" size="16"/> Configure</button></x-row-action-menu>
<dialog class="config-dialog wide-dialog" id="{{ $fieldId }}">
<form method="post" action="{{ $group==='appearance'?route('dashboard.appearance.update'):route('dashboard.system-settings.update') }}">
@csrf @method('PATCH')<input type="hidden" name="key" value="{{ $key }}">
<h2>{{ $definition['label'] }}</h2><p>{{ $definition['description'] }}</p>
<label for="{{ $fieldId }}-value">Configuration</label>
@if($definition['type']==='bool')
  <select id="{{ $fieldId }}-value" name="value"><option value="1" @selected($value==='1')>On</option><option value="0" @selected($value==='0')>Off</option></select>
@elseif($definition['type']==='select')
  <select id="{{ $fieldId }}-value" name="value">@foreach($definition['options'] as $option)<option value="{{ $option }}" @selected($value===$option)>{{ $option }}</option>@endforeach</select>
@elseif($definition['type']==='email')
  <input id="{{ $fieldId }}-value" name="value" type="email" value="{{ $value }}" maxlength="{{ $definition['max'] }}" placeholder="Optional official contact email">
@elseif($definition['max']>200)
  <textarea id="{{ $fieldId }}-value" name="value" rows="5" maxlength="{{ $definition['max'] }}" required>{{ $value }}</textarea>
@else
  <input id="{{ $fieldId }}-value" name="value" maxlength="{{ $definition['max'] }}" value="{{ $value }}" required>
@endif
<div class="dialog-actions"><button type="button" class="btn subtle" data-modal-close>Cancel</button><button type="submit" class="btn primary">Save configuration</button></div>
</form></dialog></td>
</tr>
@endforeach
</tbody></table></div>
</section>
@endsection
