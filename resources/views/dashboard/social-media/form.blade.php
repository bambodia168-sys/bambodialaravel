@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<form class="smm-form smm-composer" method="post" action="{{ $post ? route('dashboard.social-media.update',$post) : route('dashboard.social-media.store') }}">
 @csrf
 @if($post) @method('PATCH') <input type="hidden" name="version" value="{{ $post->version }}"> @endif
 <div class="smm-editor-column">
 <div class="smm-editor-heading"><label for="smm-body">Post content</label><span class="text-muted">Draft editor</span></div>
@if(!empty($listing))<div class="smm-listing-selected"><strong>{{ $listing['title'] }}</strong><small>{{ $listing['type_label'] }} · {{ $listing['public_id'] }}</small><a href="{{ $listing['url'] }}" target="_blank" rel="noopener noreferrer">View listing</a></div>@endif
<div class="smm-toolbar" role="group" aria-label="Post text editor toolbar">
@foreach(['undo'=>'Undo','redo'=>'Redo','bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','strike'=>'Strikethrough','bullets'=>'Bullet list','numbered'=>'Numbered list','quote'=>'Quote','indent'=>'Indent','outdent'=>'Outdent','link'=>'Insert link','hashtag'=>'Hashtag','emoji'=>'Emoji','clear'=>'Clear text styling'] as $command=>$label)
<button type="button" data-smm-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}" @if(in_array($command,['undo','redo'])) disabled @endif><span aria-hidden="true">@switch($command)@case('undo')↶@break @case('redo')↷@break @case('bold')<strong>B</strong>@break @case('italic')<em>I</em>@break @case('underline')<u>U</u>@break @case('strike')<s>S</s>@break @case('bullets')• ≡@break @case('numbered')1. ≡@break @case('quote')❝@break @case('indent')→≡@break @case('outdent')←≡@break @case('link')<x-icon name="link" size="17"/>@break @case('hashtag')#@break @case('emoji')☺@break @default Tx @endswitch</span></button>
@endforeach
<button type="button" data-smm-picker aria-expanded="false"><x-icon name="package" size="17"/> Insert listing</button>
</div>
<div class="smm-editor-tools" data-smm-tools hidden>
<label for="smm-tool-value" data-smm-tool-label>Insert text</label><input id="smm-tool-value" type="text" maxlength="1000"><button type="button" class="btn subtle" data-smm-tool-insert>Insert</button><button type="button" class="btn subtle" data-smm-tool-cancel>Cancel</button>
</div>
<div class="smm-picker" data-smm-picker-panel hidden data-search-url="{{ route('dashboard.social-media.listings.search') }}">
<div class="smm-editor-heading"><strong>Insert a listing</strong><button type="button" class="btn subtle smm-picker-close" data-smm-picker-close aria-label="Close listing picker"><x-icon name="x" size="16"/></button></div>
<p class="text-muted smm-picker-help">Add a prepared post with listing details and its public link. You can edit the inserted content.</p>
<div class="smm-filter"><label for="smm-picker-q" class="sr-only">Search listings</label><input id="smm-picker-q" type="search" maxlength="100" placeholder="Search title or ID"><label for="smm-picker-type" class="sr-only">Listing type</label><select id="smm-picker-type"><option value="">All types</option>@foreach(\App\Support\SocialMedia\ListingContent::TYPES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><button type="button" class="btn subtle" data-smm-search>Search</button></div>
<div data-smm-results aria-live="polite"></div><div class="smm-actions"><button type="button" class="btn subtle" data-smm-prev disabled>Previous</button><button type="button" class="btn subtle" data-smm-next disabled>Next</button></div>
</div>
 <textarea id="smm-body" name="body" maxlength="3000" aria-describedby="smm-counter smm-editor-note" required placeholder="Write your post, including any website link…">{{ old('body',$post?->body ?? ($initialBody ?? '')) }}</textarea>
 <small id="smm-editor-note" class="text-muted">Social posts use plain text. Emphasis uses optional Unicode characters; appearance and accessibility vary by platform.</small>
 <small id="smm-counter" class="text-muted">{{ mb_strlen(old('body',$post?->body ?? ($initialBody ?? ''))) }} / 3000</small>
 <div class="smm-actions"><button class="btn primary" type="submit">Save draft</button></div>
 <p class="text-muted">{{ $post ? 'Save content changes before attaching media or reviewing the saved post.' : 'Save your draft to attach media in this builder.' }}</p>
 @unless(config('social_media.live_publishing_enabled'))<small class="text-muted">Preview mode: live publishing is disabled.</small>@endunless
 </div>
 <aside class="smm-destinations" aria-label="Destination Pages">
 <fieldset class="smm-pages"><legend>Destination Pages</legend>
 @if($pages->isNotEmpty())<label for="smm-page-filter" class="sr-only">Search destination Pages</label><input id="smm-page-filter" data-smm-page-filter type="search" placeholder="Search Pages" autocomplete="off"><small class="text-muted" id="smm-destination-count" data-smm-destination-count aria-live="polite">{{ $pages->filter(fn($page)=>in_array($page->id,(array)old('page_ids',$post?->page_ids ?? []),false))->count() }} / 30 selected</small>@endif
 <div class="smm-page-list">
 @forelse($pages as $page)
 <label class="smm-page-row" data-smm-destination><input type="checkbox" name="page_ids[]" value="{{ $page->id }}" @checked(in_array($page->id,(array)old('page_ids',$post?->page_ids ?? []),false))> <x-social-provider-icon :provider="$page->iconProvider()"/> {{ $page->name }} <span class="text-muted">({{ $page->providerLabel() }}{{ $page->provider==='linkedin_member'?' · publishing pending':'' }})</span></label>
 @empty <p class="text-muted">Connect a Page before publishing. You can save a draft without a destination.</p>@endforelse
 </div>
 <p class="text-muted" data-smm-no-destinations hidden>No matching Pages.</p>
 <a class="btn subtle" href="{{ route('dashboard.social-media.pages') }}">Connected Pages</a>
 </fieldset>
 <section class="smm-live-preview" aria-labelledby="smm-live-preview-title">
 <div class="smm-editor-heading"><h2 id="smm-live-preview-title">Live post preview</h2><small class="text-muted">Text only</small></div>
 <div class="smm-preview-identity"><span class="smm-preview-avatar"><x-icon name="package" size="21"/></span><div><strong>Post preview</strong><small class="text-muted">Draft · Not published</small></div></div>
 <p class="smm-body" data-smm-live-preview>{{ old('body',$post?->body ?? ($initialBody ?? '')) }}</p>
 <p class="text-muted" data-smm-preview-empty @if(trim((string)old('body',$post?->body ?? ($initialBody ?? '')))!=='') hidden @endif>Your post will appear here as you write.</p>
 <small class="text-muted">Illustrative text preview. Media and exact saved content are reviewed separately.</small>
 </section>
 </aside>
</form>

@once<script src="{{ asset('js/social-media-composer.js') }}" defer></script>@endonce
