      <section class="tracking-panel tracking-conversation-panel v3-chat-float" id="{{ $windowId }}" data-v3-chat data-chat-topic="0" aria-labelledby="{{ $windowId }}-title"
        data-topic-url="{{ route('tracking.conversation.topics', $order->reference()) }}" data-conversation-url="{{ route('tracking.conversation.messages', $order->reference()) }}">
        <div class="tracking-panel-heading v4-chat-header" data-chat-drag tabindex="0" aria-label="{{ __('tracking_v3.move_chat') }}">
          <div>
            
            <h2 id="{{ $windowId }}-title" data-chat-title>{{ __('tracking_v3.general_chat') }}</h2>
            <p>{{ __('tracking_v3.private_short') }}</p>
          </div>
          <span class="tracking-chat-count" data-chat-counter aria-label="{{ $messageTotal }} {{ $messageTotal === 1 ? 'message' : 'messages' }}">
            <x-icon name="message" size="15"/>
            <span data-chat-count>{{ $messageTotal }}</span>
            <span data-chat-count-label>{{ $windowId === 'tracking-topic-template' ? '' : ($messageTotal === 1 ? 'message' : 'messages') }}</span>
          </span>
          <div class="v4-chat-actions">
          <button type="button" class="tracking-v3-icon" data-chat-directory-toggle aria-label="{{ __('tracking_v3.topics') }}" title="{{ __('tracking_v3.topics') }}"><x-icon name="list" size="19"/></button>
          <button type="button" class="tracking-v3-icon" data-chat-minimize aria-label="{{ __('tracking_v3.minimize_chat') }}" title="{{ __('tracking_v3.minimize_chat') }}"><x-icon name="minus" size="19"/></button>
          <button type="button" class="tracking-v3-icon" data-chat-maximize aria-label="{{ __('tracking_v3.resize_chat') }}" title="{{ __('tracking_v3.resize_chat') }}"><x-icon name="maximize" size="17"/></button>
          <button type="button" class="tracking-v3-icon v3-chat-close" data-v3-chat-close aria-label="{{ __('tracking_v3.close') }}" title="{{ __('tracking_v3.close') }}"><x-icon name="x" size="21"/></button>
          </div>
        </div>
        <div class="tracking-chat-presence">
          <span class="tracking-presence-avatars" aria-hidden="true">
            <span>{{ mb_strtoupper(mb_substr($order->buyer_name ?: 'C',0,1)) }}</span>
            <span>{{ mb_strtoupper(mb_substr($order->seller_name ?: 'F',0,1)) }}</span>
          </span>
          <span><strong>{{ $order->buyer_name }}</strong> and <strong>{{ $order->seller_name }}</strong>
            </span>
        </div>
        <div class="tracking-chat-history">
          <button type="button" class="btn subtle compact" data-chat-older @if(!$hasEarlierMessages) hidden @endif>
            <x-icon name="history" size="15"/> {{ __('tracking.load_earlier') }}
          </button>
          <div class="tracking-chat-thread" data-chat-thread role="log" aria-label="{{ __('tracking.chat_title') }}"
            aria-relevant="additions" aria-live="polite"
            data-first-id="{{ $messages->first()?->id ?? 0 }}"
            data-last-id="{{ $messages->last()?->id ?? 0 }}">
            @forelse($messages as $message)
              @include('tracking.partials.message', ['message' => $message, 'order' => $order])
            @empty
              <div class="tracking-chat-empty" data-chat-empty>
                <x-icon name="message" size="24"/>
                <strong>{{ __('tracking.chat_empty') }}</strong>
                <p>{{ __('tracking.chat_empty_help') }}</p>
              </div>
            @endforelse
          </div>
        </div>
        <p class="v4-chat-archived" data-chat-archived hidden role="status">{{ __('tracking_v3.archived_chat') }}</p>
        @if($inquiry->status === 'open')
          <form method="post" action="{{ route('tracking.conversation.send', $order->reference()) }}"
            data-edit-label="{{ __('tracking_v3.editing') }}" data-save-label="{{ __('tracking_v3.save_edit') }}" data-send-label="{{ __('tracking.send_message') }}"
            data-confirm-withdraw="{{ __('tracking_v3.confirm_withdraw') }}" data-draft-first="{{ __('tracking_v3.draft_first') }}" data-remove-label="{{ __('tracking_v3.remove_file') }}"
            enctype="multipart/form-data" class="tracking-chat-compose" data-tracking-chat-form data-ticket-form>
            @csrf
            <div class="tracking-chat-compose-title">
              <button type="button" class="v4-format-toggle" data-chat-format aria-expanded="false"><x-icon name="pencil" size="16"/> {{ __('tracking_v3.formatting') }}</button>
              <small>{{ __('tracking_v3.attach_short') }}</small>
            </div>
            <div class="v3-chat-edit-banner" data-chat-edit-banner hidden><strong>{{ __('tracking_v3.editing') }}</strong><button type="button" class="btn subtle compact" data-chat-cancel-edit>{{ __('tracking_v3.cancel_edit') }}</button></div>
            <div class="v3-existing-files" data-chat-existing-files hidden></div>
            @include('support.editor', ['editorId' => $windowId.'-editor', 'minimum' => 2,
              'editorValue' => '', 'allowCredentialButton' => false])
            <div class="tracking-chat-attach-preview" data-chat-attachment-names hidden></div>
            <div class="tracking-compose-footer">
              <small class="v4-attachment-help" title="{{ __('tracking.attachment_limits') }}">{{ __('tracking_v3.attach_short') }}</small>
              <div class="tracking-compose-buttons">
                <input id="{{ $windowId }}-attachments" type="file" name="attachments[]" multiple
                  accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,image/jpeg,image/png,image/webp,image/gif,application/pdf,text/plain"
                  data-chat-attachments class="tracking-file-input">
                <button type="button" class="btn subtle" data-chat-attach-button>
                  <x-icon name="paperclip" size="17"/> {{ __('tracking.attachment') }}
                </button>
                <button class="btn primary" type="submit" data-chat-submit>
                  <x-icon name="send" size="16"/> <span data-chat-submit-label>{{ __('tracking.send_message') }}</span>
                </button>
              </div>
            </div>
            <p class="tracking-chat-error" data-chat-error role="alert" hidden></p>
            <p class="tracking-chat-success" data-chat-success role="status" hidden></p>
          </form>
        @else
          <p class="tracking-muted">{{ __('tracking.chat_closed') }}</p>
        @endif
        <button type="button" class="v4-chat-resize" data-chat-resize aria-label="{{ __('tracking_v3.resize_chat') }}" title="{{ __('tracking_v3.resize_chat') }}">⌟</button>
      </section>

