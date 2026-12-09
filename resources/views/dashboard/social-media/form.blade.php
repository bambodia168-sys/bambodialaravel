@php
 $smmPendingKey = (string) old('listing_media', $listing['composer_media_key'] ?? '');
 $smmPendingImage = !empty($listing) && $smmPendingKey === ($listing['composer_media_key'] ?? null) ? $listing['image'] : null;
 $smmEditorBody = (string) old('body',$post?->body ?? ($initialBody ?? ''));
 $smmAutoShorten = (bool) old('shorten_urls',$post?->shorten_urls ?? true);
 $smmShortenerAvailable = app(\App\Support\SocialMedia\PostLinkShortener::class)->available();
 $smmSavedDraft = $post !== null && $smmEditorBody === $post->body
     && (!session()->hasOldInput('shorten_urls') || $smmAutoShorten === (bool) $post->shorten_urls);
 $smmSavedShortened = $smmSavedDraft && $post->publishing_body !== null;
 $smmPreviewBody = $smmSavedShortened ? $post->publishingBody() : $smmEditorBody;
@endphp
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<div class="smm-composer smm-composer-layout" data-smm-composer>
<form id="smm-draft-form" class="smm-form smm-editor-column" method="post" action="{{ $post ? route('dashboard.social-media.update',$post) : route('dashboard.social-media.store') }}">
 @csrf
 <input type="hidden" name="listing_media" value="{{ $smmPendingKey }}" data-smm-listing-media>
 @if($post) @method('PATCH') <input type="hidden" name="version" value="{{ $post->version }}"> @endif
 <div class="smm-editor-heading"><label for="smm-body">Post content</label><span class="text-muted">Draft editor</span></div>
@if(!empty($listing))<div class="smm-listing-selected"><strong>{{ $listing['title'] }}</strong><small>{{ $listing['type_label'] }} · {{ $listing['public_id'] }}</small><a href="{{ $listing['url'] }}" target="_blank" rel="noopener noreferrer">View listing</a></div>@endif
<div class="smm-toolbar" role="group" aria-label="Post text editor toolbar">
@php
 $smmToolbarGroups = [
    'History'=>['undo'=>['Undo','undo'],'redo'=>['Redo','redo']],
    'Text styles'=>['bold'=>['Bold','bold'],'italic'=>['Italic','italic'],'underline'=>['Underline','underline'],'strike'=>['Strikethrough','strikethrough'],'clear'=>['Clear text styling','eraser']],
    'Paragraphs'=>['bullets'=>['Bullet list','list'],'numbered'=>['Numbered list','list-ordered'],'quote'=>['Quote','quote'],'indent'=>['Indent','indent'],'outdent'=>['Outdent','outdent']],
    'Insert'=>['link'=>['Insert link','link'],'hashtag'=>['Hashtag','hash'],'emoji'=>['Emoji','smile']],
 ];
@endphp
@foreach($smmToolbarGroups as $group=>$commands)
<div class="smm-toolbar-group" role="group" aria-label="{{ $group }}">
@foreach($commands as $command=>[$label,$glyph])
<button type="button" data-smm-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}" @if(in_array($command,['undo','redo'])) disabled @endif>
@if(in_array($command,['quote','indent','outdent','hashtag','emoji','undo','redo'],true))
<svg aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
@switch($command)
@case('undo')<path d="M9 5 4 10l5 5M4 10h10a5 5 0 0 1 0 10h-2"/>@break
@case('redo')<path d="m15 5 5 5-5 5m5-5H10a5 5 0 0 0 0 10h2"/>@break
@case('quote')<path d="M3 14c0-5 2-8 6-9M3 12h7v7H3zm11 2c0-5 2-8 6-9m-6 7h7v7h-7z"/>@break
@case('indent')<path d="M3 5h18M10 10h11M10 14h11M3 19h18M3 9l4 3-4 3"/>@break
@case('outdent')<path d="M3 5h18M10 10h11M10 14h11M3 19h18m4-10-4 3 4 3"/>@break
@case('hashtag')<path d="M5 9h16M3 15h16M11 3 7 21M17 3l-4 18"/>@break
@case('emoji')<circle cx="12" cy="12" r="9"/><path d="M8 14c2 3 6 3 8 0M9 9h.01M15 9h.01"/>@break
@endswitch
</svg>
@else<x-icon :name="$glyph" size="20"/>@endif
</button>
@endforeach
@if($group==='Insert')<button type="button" data-smm-picker aria-expanded="false" title="Insert listing" aria-label="Insert listing"><x-icon name="package" size="20"/></button>@endif
</div>
@endforeach
</div>
<div class="smm-editor-tools" data-smm-tools hidden>
<label for="smm-tool-value" data-smm-tool-label>Insert text</label><input id="smm-tool-value" type="text" maxlength="1000"><button type="button" class="btn subtle" data-smm-tool-insert>Insert</button><button type="button" class="btn subtle" data-smm-tool-cancel>Cancel</button>
</div>
<div class="smm-picker" data-smm-picker-panel hidden data-search-url="{{ route('dashboard.social-media.listings.search') }}">
<div class="smm-editor-heading"><strong>Insert a listing</strong><button type="button" class="btn subtle smm-picker-close" data-smm-picker-close aria-label="Close listing picker"><x-icon name="x" size="16"/></button></div>
<p class="text-muted smm-picker-help">Insert listing details, public link and a featured photo from the approved listing when available. Choose longer listing text below if you plan to use separate Telegram photo and text; otherwise use the compact photo caption.</p>
<label><input type="checkbox" data-smm-full-listing-text> Insert longer listing text (for separate Telegram photo and text)</label>
<div class="smm-filter"><label for="smm-picker-q" class="sr-only">Search listings</label><input id="smm-picker-q" type="search" maxlength="100" placeholder="Search title or ID"><label for="smm-picker-type" class="sr-only">Listing type</label><select id="smm-picker-type"><option value="">All types</option>@foreach(\App\Support\SocialMedia\ListingContent::TYPES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><button type="button" class="btn subtle" data-smm-search>Search</button></div>
<div data-smm-results aria-live="polite"></div><div class="smm-actions"><button type="button" class="btn subtle" data-smm-prev disabled>Previous</button><button type="button" class="btn subtle" data-smm-next disabled>Next</button></div>
</div>
 <textarea id="smm-body" name="body" maxlength="3000" aria-describedby="smm-counter smm-editor-note" required placeholder="Write your post, including any website link…">{{ old('body',$post?->body ?? ($initialBody ?? '')) }}</textarea>
 <small id="smm-editor-note" class="text-muted">Paragraphs, headings, lists and line breaks are preserved in the saved publishing text. Native rich-text styles vary by platform; optional Unicode emphasis is not native bold or italic.</small>
 <small id="smm-counter" class="text-muted">{{ mb_strlen(old('body',$post?->body ?? ($initialBody ?? ''))) }} / 3000</small>
 @if($smmShortenerAvailable)
 <input type="hidden" name="shorten_urls" value="0">
 <label><input type="checkbox" name="shorten_urls" value="1" @checked($smmAutoShorten)> Automatically shorten approved URLs</label>
 <small class="text-muted">Links are detected and shortened when you save or review. Original text stays editable. Unapproved or ambiguous URLs stay unchanged.</small>
 @endif
 @if($post?->publishing_body!==null && (!$post->shorten_urls || !$smmShortenerAvailable))
 <button class="btn subtle" type="submit" name="intent" value="original">Use original URLs &amp; save</button>
 @endif
 <div class="smm-composer-actionbar">
 <button class="btn subtle" type="submit" name="intent" value="save"><x-icon name="check-circle" size="17"/> Save draft</button>
 <button class="btn primary" type="submit" name="intent" value="review"><x-icon name="eye" size="17"/> {{ $post ? 'Review saved post' : 'Save & review' }}</button>
 </div>
 <p class="text-muted smm-sidebar-hint">Review saves the current draft first. Publication still requires explicit confirmation.</p>
 @unless(config('social_media.live_publishing_enabled'))<small class="text-muted">Preview mode: live publishing is disabled.</small>@endunless
 </form>
 <aside class="smm-destinations smm-composer-sidebar" aria-label="Post settings">
 @include('dashboard.social-media.attachment-sidebar')
 <fieldset class="smm-pages smm-sidebar-card"><legend>{{ config('telegram_listings.composer_enabled') ? 'Destinations' : 'Destination Pages' }}</legend>
 @if($pages->isNotEmpty())<label for="smm-page-filter" class="sr-only">Search destination Pages</label><input id="smm-page-filter" data-smm-page-filter type="search" placeholder="Search Pages" autocomplete="off"><small class="text-muted" id="smm-destination-count" data-smm-destination-count aria-live="polite">{{ $pages->filter(fn($page)=>in_array($page->id,(array)old('page_ids',$post?->page_ids ?? []),false))->count() }} / 30 selected</small>@endif
 <div class="smm-page-list">
 @forelse($pages as $page)
 <label class="smm-page-row" data-smm-destination><input form="smm-draft-form" type="checkbox" name="page_ids[]" value="{{ $page->id }}" @checked(in_array($page->id,(array)old('page_ids',$post?->page_ids ?? []),false))> <x-social-provider-icon :provider="$page->iconProvider()"/> <span class="smm-destination-label"><strong>{{ $page->name }}</strong><small class="text-muted">{{ $page->providerLabel() }}{{ $page->provider==='linkedin_member'?(config('social_media.linkedin_member_publishing_enabled')?(config('social_media.video_enabled')&&config('social_media.linkedin_member_video_enabled')?' · text / one photo / one MP4':' · text / one photo'):' · publishing pending'):($page->provider==='telegram'?' · text / one photo · publish now':'') }}</small></span></label>
 @empty <p class="text-muted">Connect a Page before publishing. You can save a draft without a destination.</p>@endforelse
 </div>
 <p class="text-muted" data-smm-no-destinations hidden>No matching Pages.</p>
 <a class="btn subtle" href="{{ route('dashboard.social-media.pages') }}">Connected Pages</a>
 </fieldset>
 <section class="smm-live-preview" aria-labelledby="smm-live-preview-title">
 <div class="smm-editor-heading"><h2 id="smm-live-preview-title">Live post preview</h2><small class="text-muted">Draft preview</small></div>
 <div class="smm-preview-identity"><span class="smm-preview-avatar"><x-icon name="package" size="21"/></span><div><strong>Post preview</strong><small class="text-muted">Draft · Not published</small></div></div>
 @php $smmSavedMediaCount = isset($attachments) ? $attachments->count() : 0; @endphp
 <div class="smm-live-media" data-smm-live-media data-saved-count="{{ $smmSavedMediaCount }}">
 <div class="smm-live-media-heading"><x-icon name="image" size="17"/><span data-smm-live-media-status aria-live="polite">{{ $smmSavedMediaCount ? $smmSavedMediaCount.' saved attachment'.($smmSavedMediaCount===1?'':'s') : 'No saved attachments' }}{{ $smmPendingKey ? ' · 1 pending' : '' }}</span></div>
 @if($smmSavedMediaCount)
 <div class="smm-live-media-grid">
 @foreach($attachments as $item)
 @if($item->mime==='video/mp4')
 <video data-smm-saved-live-media controls playsinline preload="metadata" aria-label="Attached post video" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}"></video>
 @else
 <img data-smm-saved-live-media alt="Attached post photo {{ $loop->iteration }}" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}">
 @endif
 @endforeach
 </div>
 @endif
 <img data-smm-pending-live-image alt="Pending listing photo" class="smm-pending-live-image" @if($smmPendingImage) src="{{ $smmPendingImage }}" @else hidden @endif>
 <small class="text-muted" data-smm-live-media-empty @if($smmSavedMediaCount || $smmPendingKey) hidden @endif>Text-only post · no photo or video selected.</small>
 <small class="text-muted" data-smm-live-media-pending @unless($smmPendingKey) hidden @endunless>Selected listing photo will be attached when you save or review.</small>
 <small class="text-muted" data-smm-live-media-error hidden role="status">A media preview could not load. Check Attachments before publishing.</small>
 </div>
 <p class="smm-body" data-smm-live-preview data-smm-saved-draft="{{ $smmSavedDraft ? '1' : '0' }}" data-smm-saved-shortened="{{ $smmSavedShortened ? '1' : '0' }}">{{ $smmPreviewBody }}</p>
 <p class="text-muted" data-smm-preview-empty @if(trim($smmPreviewBody)!=='') hidden @endif>Your post will appear here as you write.</p>
 <small class="text-muted" data-smm-preview-note aria-live="polite">{{ $smmSavedShortened ? 'Saved publishing text · Short URLs applied.' : ($smmSavedDraft ? 'Saved publishing text.' : ($smmShortenerAvailable && $smmAutoShorten ? 'Approved URLs will be shortened when you save or review.' : 'Unsaved text preview.')) }}</small>
 </section>
 </aside>
</div>
@if($post)
<div class="smm-secondary-actions">
 <form method="post" action="{{ route('dashboard.social-media.duplicate',$post) }}" data-smm-saved-action>@csrf<button class="btn subtle" type="submit"><x-icon name="copy" size="17"/> Duplicate as draft</button></form>
 <form method="post" action="{{ route('dashboard.social-media.destroy',$post) }}" data-smm-saved-action onsubmit="return confirm('Delete this unpublished draft?')">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $post->version }}"><button class="btn subtle smm-account-danger" type="submit"><x-icon name="trash-2" size="17"/> Delete draft</button></form>
</div>
@endif
@once<script src="{{ asset('js/social-media-composer.js') }}?v=7.19.1" defer></script>@endonce
