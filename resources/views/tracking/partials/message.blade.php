@php
  $mine = (int) $message->sender_id === (int) auth()->id();
  $displayName = $message->sender?->name ?? 'Participant';
  $roleLabel = $mine ? 'You' : ((int) $message->sender_id === (int) $order->seller_id ? 'Creator' : 'Customer');
  $avatarUrl = $message->sender?->profileAvatarUrl();
  $withdrawn = $message->tracking_withdrawn_at !== null;
  $canEdit = $mine && $message->tracking_managed && !$withdrawn && $order->serviceInquiry->status === 'open';
@endphp
<article id="tracking-message-{{ $message->id }}" data-message-id="{{ $message->id }}" data-message-version="{{ (int) $message->tracking_revision }}"
  class="tracking-chat-item {{ $mine ? 'is-own' : 'is-other' }}"
  aria-label="{{ $mine ? 'Your message' : $roleLabel . ' message from ' . $displayName }}">
  <span class="tracking-avatar" aria-hidden="true">
    @if($avatarUrl)
      <img src="{{ $avatarUrl }}" alt="" loading="lazy" referrerpolicy="no-referrer">
    @else
      {{ mb_strtoupper(mb_substr($displayName, 0, 1)) }}
    @endif
  </span>
  <div class="tracking-chat-body">
    <div class="tracking-chat-meta">
      <span class="tracking-chat-sender">
        <strong>{{ $displayName }}</strong>
        <small class="tracking-chat-role">{{ $roleLabel }}</small>
      </span>
    </div>
    <div class="tracking-chat-content policy-formatted-content">
      @if($withdrawn)<p class="tracking-v3-withdrawn">{{ __('tracking_v3.withdrawn') }}</p>
      @else{!! \App\Support\TrackingYouTubeContent::display($message->body, ($message->content_format ?? 'plain') === 'html') !!}@endif
    </div>
    @if(!$withdrawn && $message->trackingAttachments->isNotEmpty())
      <div class="tracking-chat-attachments" aria-label="Private message attachments">
        @foreach($message->trackingAttachments as $attachment)
          <a class="tracking-chat-file" href="{{ route('tracking.conversation.attachment', [$order->reference(), $attachment->public_id]) }}"
            data-chat-file-id="{{ $attachment->public_id }}" data-chat-file-name="{{ $attachment->original_name }}" download title="Download privately verified attachment">
            <x-icon name="paperclip" size="15"/>
            <span>{{ $attachment->original_name }}</span>
            <small>{{ number_format($attachment->bytes / 1024, 1) }} KB</small>
            <x-icon name="download" size="15"/>
          </a>
        @endforeach
      </div>
    @endif
    <div class="tracking-chat-footer">
      <time datetime="{{ $message->created_at->toAtomString() }}"
        title="{{ $message->created_at->format('d M Y · H:i T') }}">
        <x-icon name="clock" size="12"/>
        {{ $message->created_at->format('d M Y · H:i') }}
      </time>
      @if($message->tracking_edited_at && !$withdrawn)<small>{{ __('tracking_v3.edited') }}</small>@endif
      @if($canEdit)
        <div class="tracking-v3-message-actions">
          <button class="tracking-v3-icon" type="button" data-chat-edit data-url="{{ route('tracking.conversation.update',[$order->reference(),$message->id]) }}" aria-label="{{ __('tracking_v3.edit') }}" title="{{ __('tracking_v3.edit') }}"><x-icon name="pencil" size="15"/></button>
          <button class="tracking-v3-icon" type="button" data-chat-withdraw data-url="{{ route('tracking.conversation.withdraw',[$order->reference(),$message->id]) }}" aria-label="{{ __('tracking_v3.withdraw') }}" title="{{ __('tracking_v3.withdraw') }}"><x-icon name="trash-2" size="15"/></button>
          <textarea data-chat-edit-source hidden aria-hidden="true">{{ $message->body }}</textarea>
        </div>
      @endif
    </div>
  </div>
</article>

