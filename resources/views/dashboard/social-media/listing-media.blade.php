@if($item['image'])
<img src="{{ $item['image'] }}" alt="{{ $item['title'] }}" loading="lazy" decoding="async">
@elseif($item['video'])
<video src="{{ $item['video'] }}" preload="metadata" muted controls playsinline aria-label="{{ $item['title'] }}"></video>
@elseif($item['youtube'])
<img src="https://i.ytimg.com/vi/{{ $item['youtube'] }}/hqdefault.jpg" alt="{{ $item['title'] }}" loading="lazy" referrerpolicy="no-referrer">
@else
<div class="smm-listing-placeholder" @if($item['color']) style="background:{{ $item['color'] }}" @endif><x-icon name="package" size="28"/><small>{{ ($item['media_status']??null)==='pending'?'Featured photo awaiting approval':(($item['media_status']??null)==='unapproved'?'Featured photo not approved':'No featured image') }}</small></div>
@endif
