@extends('layouts.main')
@section('title', 'Builder Studio')
@section('content')
@php
  use App\Support\MarketplaceManagement;

  $types = [
    'product'=>['label'=>'Product','icon'=>'package','text'=>'Licensed digital products and original source files'],
    'project'=>['label'=>'Project','icon'=>'layers','text'=>'Present your project with scope and deliverables'],
    'service'=>['label'=>'Service','icon'=>'wrench','text'=>'Offer a professional service to customers'],
    'freelance'=>['label'=>'Freelance','icon'=>'briefcase','text'=>'Showcase your professional freelance offer'],
    'job'=>['label'=>'Job','icon'=>'file-text','text'=>'Publish a job brief and receive proposals'],
  ];
  $editing = $record !== null;
  $isProduct = $type === 'product';
  $isJob = $type === 'job';
  $managed = $managerMode !== null;
  $termsAlreadyAccepted = !$managed && $editing && \App\Support\BuilderSubmissionTerms::hasAccepted(
    (int) auth()->id(), $type, (int) $record->id, $termsSha256
  );
  $back = $managed ? MarketplaceManagement::indexUrl($type) : ($isJob ? route('jobs.mine') : ($isProduct ? route('studio.products.index') : route('studio.listings')));
  $action = $managed ? route('builder.manage.update', ['type' => $type, 'publicId' => $record->public_id]) : ($isJob
    ? ($editing ? url('/builder?='.$record->public_id) : route('jobs.store'))
    : ($isProduct
      ? ($editing ? route('studio.products.update',$record) : route('studio.products.store'))
      : ($editing ? route('studio.listings.update',$record) : route('studio.listings.store'))));
  $mediaUrl = function ($asset) use ($managerMode, $editing, $ownerId, $type, $record) {
    if ($managerMode === 'preview' || ($managerMode === 'manage' && (int) $asset->user_id !== $ownerId)) {
      return route('dashboard.marketplace.asset', ['type' => $type, 'publicId' => $record->public_id, 'mediaId' => $asset->public_id]);
    }
    return $editing && (int) $asset->user_id !== $ownerId
      ? route('media.preview', ['publicId' => $asset->public_id, 'listing_type' => $type, 'listing' => $record->public_id])
      : $asset->previewUrl();
  };
  $productCover = $managed && $isProduct ? $assets->firstWhere('id', $record->cover_media_id) : null;
  $statusLabel = $editing ? (MarketplaceManagement::STATUSES[$record->status] ?? ucfirst($record->status)) : null;
  $shareUrl = $editing
    ? ($record->status === 'published' ? $record->publicUrl() : ($managed ? MarketplaceManagement::builderUrl($record, true) : url('/builder?='.$record->public_id)))
    : null;
  $selectedKind = old('featured_kind', $record?->featured_kind ?? 'none');
  $selectedMedia = old('featured_media_id', $record?->featured_media_id);
  $selectedColor = old('featured_color', $record?->featured_color ?: '#c2410c');
  $selectedYoutube = old('featured_youtube_url', $record?->featured_youtube_id
    ? 'https://www.youtube.com/watch?v='.$record->featured_youtube_id : '');
  $returnTo = $editing ? '/builder?='.$record->public_id : ($type ? '/builder?type='.$type : '/builder');
  $previousHtml = old('description_html', $record?->description_html);
  $previousText = old('description', $record?->description ?? '');
@endphp
<div class="container inner-page builder-studio" data-builder-studio data-builder-readonly="{{ $canEdit ? '0' : '1' }}" data-editor-preview-url="{{ route('builder.content.preview') }}">
  @if($type !== null)
    <section class="studio-landing-hero studio-editor-hero" aria-labelledby="studio-editor-heading">
      <span class="studio-landing-shield" aria-hidden="true"><x-icon name="shield" size="256"/></span>
      <div class="studio-landing-hero-content">
        <span class="studio-landing-eyebrow"><x-icon name="shield" size="16"/> Creative workspace</span>
        <h1 id="studio-editor-heading">Builder Studio</h1>
        <p>{{ $managed ? 'Manage this listing from the '.$types[$type]['label'].' Manager.' : ($editing ? 'Review and manage your '.$types[$type]['label'].' submission.' : 'Create a professional '.$types[$type]['label'].' in one focused workspace.') }}</p>
      </div>
    </section>
  @else
    <section class="studio-landing-hero" aria-labelledby="studio-landing-heading">
      <span class="studio-landing-shield" aria-hidden="true"><x-icon name="shield" size="256"/></span>
      <div class="studio-landing-hero-content">
        <span class="studio-landing-eyebrow"><x-icon name="shield" size="16"/> Creative workspace</span>
        <h1 id="studio-landing-heading">Builder Studio</h1>
        <p>One professional place to create products, projects, services, freelance offers and job posts.</p>
      </div>
    </section>
  @endif


  <nav class="studio-types" aria-label="Builder content type">
    @foreach($types as $key=>$meta)
      @continue($managed || !in_array($key, $allowedTypes, true))
      <a class="studio-type {{ $type===$key?'is-active':'' }}"
         href="{{ route('builder',['type'=>$key]) }}"
         @if($type===$key)aria-current="page"@endif>
        <x-icon :name="$meta['icon']" size="18"/><span>{{ $meta['label'] }}</span>
      </a>
    @endforeach
    @if($type === null)
      <a class="studio-landing-website" href="{{ route('home') }}">
        <x-icon name="globe" size="17"/> Website
      </a>
    @else
      <div class="studio-type-actions" role="group" aria-label="Builder tools">
        @if($canEdit && !$managed)
          <button type="button" class="studio-tool-action" data-modal-open="studio-ai-draft" @disabled(!$aiDraftReady)
                  title="{{ $aiDraftReady ? 'Write a draft with AI; review before applying' : 'AI provider not enabled by administrator' }}">
            <x-icon name="sparkles" size="17"/> AI Draft
          </button>
        @endif
        <button type="button" class="studio-tool-action" data-builder-preview-toggle>
          <x-icon name="eye" size="17"/> Preview
        </button>
        <a class="studio-tool-action" href="{{ $back }}"><x-icon name="folders" size="17"/> {{ $managed ? 'Back to manager' : 'My Content' }}</a>
        <a class="studio-tool-action" href="{{ route('home') }}"><x-icon name="globe" size="17"/> Website</a>
      </div>
    @endif
  </nav>

  @if($publishedLegalPolicies->isNotEmpty())
    <nav class="studio-landing-guide" aria-label="Published platform policies" style="margin:1rem 0;padding:1rem 1.25rem">
      <strong>Platform policies and legal terms</strong>
      <div style="display:flex;gap:.75rem;flex-wrap:wrap;margin-top:.5rem">
        @foreach($publishedLegalPolicies as $legalPolicy)
          <a href="{{ $legalPolicy->publicUrl() }}" target="_blank" rel="noopener noreferrer">{{ $legalPolicy->title }}</a>
        @endforeach
      </div>
    </nav>
  @endif

  @if($type === null)
    @if(count($allowedTypes) === 0)
      <div class="studio-empty panel">
        <h2>Choose your access</h2><p>Creator approval is required for marketplace offers. Clients can create job posts from eligible accounts.</p>
        <a href="{{ route('account') }}" class="btn primary">My account</a>
      </div>
    @else
      <div class="studio-choice-grid">
        @foreach($types as $key=>$meta)
          @continue(!in_array($key, $allowedTypes, true))
          <a class="studio-choice" href="{{ route('builder',['type'=>$key]) }}">
            <span class="studio-choice-icon"><x-icon :name="$meta['icon']" size="24"/></span>
            <strong>{{ $meta['label'] }}</strong>
            <span class="studio-choice-description">{{ $meta['text'] }}</span>
            <span class="studio-choice-link">Create {{ strtolower($meta['label']) }}</span>
          </a>
        @endforeach
      </div>
    @endif

    <section class="studio-landing-guide" aria-labelledby="studio-guide-heading">
      <header class="studio-landing-guide-heading">
        <span class="eyebrow">Discover the marketplace</span>
        <h2 id="studio-guide-heading">What can you create?</h2>
        <p>Choose the right listing type for your work. Every submission is reviewed before becoming visible to the public.</p>
      </header>
      @php
        $guides = [
          'product' => 'Share original digital downloads, such as software, templates, design resources or other licensed files. Buyers receive only the usage rights stated in the approved product license, not ownership of your intellectual property.',
          'project' => 'Present a completed project or a clearly scoped proposal. Explain your objectives, process, deliverables and examples of your work to help potential clients understand what you can build.',
          'service' => 'Offer a defined professional service, with a clear description of the work, expected outcomes and pricing. Customers can review your offer and contact you through the platform’s inquiry process.',
          'freelance' => 'Showcase your independent skills and specialist expertise. Describe the type of assignments you accept, your working approach and the value you can deliver to prospective clients.',
          'job' => 'Post an opportunity with its responsibilities, requirements and optional budget. Eligible freelancers can review approved job listings and submit proposals for your consideration.',
        ];
      @endphp
      <div class="studio-landing-guide-grid">
        @foreach($types as $key=>$meta)
          <article class="studio-landing-guide-item">
            <div class="studio-landing-guide-icon"><x-icon :name="$meta['icon']" size="20"/></div>
            <div>
              <h3>{{ $meta['label'] }}</h3>
              <p>{{ $guides[$key] }}</p>
            </div>
          </article>
        @endforeach
      </div>

      <section class="studio-landing-license" aria-labelledby="studio-license-heading">
        <div class="studio-landing-license-header">
          <span class="studio-landing-license-icon"><x-icon name="shield" size="23"/></span>
          <div>
            <span class="eyebrow">Product licensing</span>
            <h2 id="studio-license-heading">Choose the rights that fit your use</h2>
            <p>Products use administrator-reviewed license terms. The permissions and restrictions in the published license determine what a buyer can do with the files.</p>
          </div>
        </div>
        <div class="studio-landing-license-grid">
          <article class="studio-landing-license-option">
            <h3><x-icon name="file-check" size="19"/> Regular License</h3>
            <p>Generally suited to one project or end product under the specific product’s published permissions. Reuse, redistribution and commercial restrictions depend on those written terms.</p>
          </article>
          <article class="studio-landing-license-option">
            <h3><x-icon name="shield" size="19"/> Extended License</h3>
            <p>Designed for products whose published terms grant broader commercial or monetized use. Extended rights are not assumed: only the permissions expressly stated in the selected license apply.</p>
          </article>
        </div>
        <p class="studio-landing-license-note"><x-icon name="shield" size="17"/> After verified purchases become available, the platform is intended to generate the corresponding product license automatically. Checkout and automatic license delivery are not currently enabled.</p>
      </section>
    </section>
  @else
    <div class="studio-section-heading">
      <div>
        <span class="eyebrow">{{ $types[$type]['label'] }} / {{ $editing ? 'Management' : 'New submission' }}</span>
        <h2>{{ $editing ? ($canEdit ? 'Edit ' : 'Preview ').$types[$type]['label'] : 'Create '.$types[$type]['label'] }}</h2>
        @if($editing)<p>Public ID <span class="mono">{{ $record->public_id }}</span> · {{ $statusLabel }}</p>@endif
      </div>
      @if($editing)<span class="studio-status">{{ $statusLabel }}</span>@endif
    </div>

    @if($managed && $errors->any())
      @foreach($errors->all() as $error)<p class="notice" role="alert">{{ $error }}</p>@endforeach
    @endif
    @if(!$canEdit)
      <div class="notice">{{ $managed ? 'Read-only preview.' : 'You can inspect this submission but cannot change it directly.' }}</div>
    @endif

    <div class="studio-columns">
      <div class="studio-primary">
        @if($managerMode === 'preview' && $productCover)
          <section class="studio-card" aria-label="Product cover">
            <img class="media-dialog-preview" src="{{ $mediaUrl($productCover) }}" alt="{{ $productCover->alt_text }}">
          </section>
        @endif
        <form id="studio-listing-form" data-builder-form method="post" action="{{ $action }}" class="studio-form">
          @csrf
          @if($editing)@method('PATCH')@endif
          <input type="hidden" name="builder_mode" value="1">
          @if(!$editing && !$isJob && !$isProduct)<input type="hidden" name="type" value="{{ $type }}">@endif
          @if($managed)
            <input type="hidden" name="expected_owner" value="{{ $ownerId }}">
            <input type="hidden" name="expected_revision" value="{{ MarketplaceManagement::revision($record) }}">
          @else
            <input type="hidden" name="terms_sha256" value="{{ $termsSha256 }}">
          @endif
          <fieldset>
            <section class="studio-card" aria-labelledby="studio-basic-title">
              <div class="studio-card-heading">
                <div><span class="studio-step">01</span><h3 id="studio-basic-title">Basic information</h3></div>
                <span class="studio-step-caption">Essential details</span>
              </div>
              <div class="studio-field">
                <label for="studio-title">{{ $isJob ? 'Job title' : $types[$type]['label'].' title' }} <span class="studio-required">*</span></label>
                <div class="studio-title-control">
                  <input id="studio-title" name="title" type="text" @readonly(!$canEdit)
                         minlength="{{ $isJob ? 8 : 4 }}" maxlength="180" required
                         value="{{ old('title',$record?->title ?? '') }}"
                         placeholder="Write a clear and professional title">
                  <button type="button" class="studio-copy-control" data-builder-copy-url
                          @if($shareUrl)data-copy-url="{{ $shareUrl }}" title="Copy full {{ $record->status === 'published' ? 'public' : 'builder' }} URL" @else disabled title="Save your {{ strtolower($types[$type]['label']) }} to generate its full URL" @endif
                          aria-label="Copy full listing URL"><x-icon name="copy" size="18"/></button>
                </div>
                <small class="studio-copy-feedback" data-copy-feedback aria-live="polite">{{ $editing ? 'Copy the full item URL using the icon at the end of the title.' : 'A copyable URL is generated once your submission has been saved.' }}</small>
                @error('title')<small class="builder-field-error">{{ $message }}</small>@enderror
              </div>
              <div class="studio-form-grid">
                <div class="studio-field">
                  <label for="studio-category">{{ $isJob ? 'Job category' : 'Marketplace category' }}</label>
                  @if($isJob)
                    <select name="category" id="studio-category" required @disabled(!$canEdit)>
                      @foreach($jobCategoryChoices as $categoryValue => $categoryLabel)
                        <option value="{{ $categoryValue }}" @selected(old('category',$record?->category)===$categoryValue)>{{ $categoryLabel }}</option>
                      @endforeach
                    </select>
                  @else
                    <select name="category_id" id="studio-category" @disabled(!$canEdit)>
                      <option value="">Uncategorized</option>
                      @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string)old('category_id',$record?->category_id)===(string)$category->id)>{{ $category->parent ? $category->parent->name.' / ' : '' }}{{ $category->name }}</option>
                      @endforeach
                    </select>
                  @endif
                </div>
                @unless($isProduct)
                <div class="studio-field">
                  <label for="studio-price">{{ $isJob ? 'Budget' : 'Listed price' }} (USD, optional)</label>
                  <input id="studio-price" name="{{ $isJob ? 'budget' : 'price' }}" type="number" @readonly(!$canEdit) min="0" max="9999999999.99" step="0.01"
                         value="{{ old($isJob ? 'budget' : 'price',$isJob ? $record?->budget : $record?->price) }}"
                         placeholder="0.00">
                </div>
                @endunless
              </div>
              @if($isProduct)
                <div class="studio-field">
                  <label for="studio-live-preview-url">Live Preview URL (optional)</label>
                  <input id="studio-live-preview-url" name="preview_url" type="url"
                    inputmode="url" autocomplete="url" maxlength="500" @readonly(!$canEdit)
                    value="{{ old('preview_url',$record?->preview_url) }}"
                    placeholder="https://example.com/demo">
                  <small class="hint">Only public HTTPS links are accepted. A Live Preview button appears on the product card when you provide a link; this does not enable checkout.</small>
                  @error('preview_url')<small class="builder-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="studio-release-fields">
                  <div class="studio-field">
                    <label for="studio-software-version">Version</label>
                    <input id="studio-software-version" name="software_version" type="text"
                      maxlength="48" placeholder="1.0.0" @readonly(!$canEdit)
                      value="{{ old('software_version',$record?->software_version) }}">
                    @error('software_version')<small class="builder-field-error">{{ $message }}</small>@enderror
                  </div>
                  <div class="studio-field">
                    <label for="studio-software-published">Published Date</label>
                    <input id="studio-software-published" name="software_published_on" type="date" max="{{ now()->toDateString() }}"
                      value="{{ old('software_published_on',$record?->software_published_on?->format('Y-m-d')) }}" @readonly(!$canEdit)>
                    @error('software_published_on')<small class="builder-field-error">{{ $message }}</small>@enderror
                  </div>
                  <div class="studio-field">
                    <label for="studio-software-updated">Updated Date</label>
                    <input id="studio-software-updated" name="software_updated_on" type="date" max="{{ now()->toDateString() }}"
                      value="{{ old('software_updated_on',$record?->software_updated_on?->format('Y-m-d')) }}" @readonly(!$canEdit)>
                    @error('software_updated_on')<small class="builder-field-error">{{ $message }}</small>@enderror
                  </div>
                </div>
                <p class="hint">Provide your script's release version and dates. Updated Date must not be earlier than Published Date. These are creator-reported release details, not verified automatic-update events.</p>
              @endif
            </section>

            <section class="studio-card" aria-labelledby="studio-editor-title">
              <div class="studio-card-heading">
                <div><span class="studio-step">02</span><h3 id="studio-editor-title">{{ $isJob ? 'Job description' : 'Description & details' }} <span class="studio-required">*</span></h3></div>
                <span class="studio-step-caption"></span>
              </div>
              <div class="studio-editor" data-studio-editor>
                <div class="studio-editor-toolbar" data-editor-toolbar hidden role="toolbar" aria-label="Rich text formatting">
                  <select class="studio-editor-format" data-editor-block aria-label="Paragraph format">
                    <option value="p">Paragraph</option>
                    <option value="h2">Heading 2</option>
                    <option value="h3">Heading 3</option>
                    <option value="h4">Heading 4</option>
                    <option value="blockquote">Blockquote</option>
                    <option value="pre">Preformatted</option>
                  </select>
                  @foreach([
                    ['bold','bold','Bold'],['italic','italic','Italic'],['underline','underline','Underline'],
                    ['strikeThrough','strikethrough','Strikethrough'],['superscript','superscript','Superscript'],
                    ['subscript','subscript','Subscript'],['insertUnorderedList','list','Bullet list'],
                    ['insertOrderedList','list-ordered','Numbered list'],['outdent','outdent','Decrease indent'],
                    ['indent','indent','Increase indent'],['justifyLeft','align-left','Align left'],
                    ['justifyCenter','align-center','Align center'],['justifyRight','align-right','Align right'],
                    ['justifyFull','align-justify','Justify text']
                  ] as [$command,$icon,$label])
                    <button type="button" class="studio-editor-icon" data-editor-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}"><x-icon :name="$icon" size="17"/></button>
                  @endforeach
                  <button type="button" class="studio-editor-icon" data-editor-action="youtube" title="Embed YouTube video" aria-label="Embed YouTube video"><x-icon name="video" size="17"/></button>
                  <button type="button" class="studio-editor-icon" data-editor-action="link" title="Insert hyperlink" aria-label="Insert hyperlink"><x-icon name="link" size="17"/></button>
                  <button type="button" class="studio-editor-icon" data-editor-command="unlink" title="Remove hyperlink" aria-label="Remove hyperlink"><x-icon name="unlink" size="17"/></button>
                  <button type="button" class="studio-editor-icon" data-editor-action="table" title="Insert table" aria-label="Insert table"><x-icon name="table" size="17"/></button>
                  <button type="button" class="studio-editor-icon" data-editor-action="rule" title="Insert horizontal rule" aria-label="Insert horizontal rule"><x-icon name="minus" size="17"/></button>
                  <label class="studio-editor-color" title="Text color" aria-label="Text color"><x-icon name="palette" size="17"/><input data-editor-color="foreColor" type="color" value="#c2410c" aria-label="Text color"></label>
                  <label class="studio-editor-color" title="Highlight color" aria-label="Highlight color"><x-icon name="highlighter" size="17"/><input data-editor-color="hiliteColor" type="color" value="#fff1a8" aria-label="Highlight color"></label>
                  @foreach([['undo','undo','Undo'],['redo','redo','Redo'],['removeFormat','eraser','Clear formatting']] as [$command,$icon,$label])
                    <button type="button" class="studio-editor-icon" data-editor-command="{{ $command }}" title="{{ $label }}" aria-label="{{ $label }}"><x-icon :name="$icon" size="17"/></button>
                  @endforeach
                  <button type="button" class="studio-editor-icon" data-editor-action="source" title="Edit HTML source safely" aria-label="Edit HTML source"><x-icon name="code" size="17"/></button>
                  <button type="button" class="studio-editor-icon" data-editor-action="apply-source" title="Apply sanitized HTML" aria-label="Apply sanitized HTML" hidden><x-icon name="check" size="17"/></button>
                </div>
                <div class="studio-editor-surface" data-editor-surface contenteditable="true" role="textbox"
                     aria-label="Formatted description" aria-multiline="true" spellcheck="true"
                     data-placeholder="Describe the scope, benefits, deliverables and requirements" hidden>
                  @if($previousHtml){!! \App\Support\BuilderContent::sanitize($previousHtml) !!}@else{!! nl2br(e($previousText)) !!}@endif
                </div>
                <textarea data-editor-fallback name="description" rows="10" @readonly(!$canEdit)
                          minlength="{{ $isJob ? 70 : 40 }}" maxlength="10000" required
                          placeholder="Describe the scope, benefits, deliverables and requirements">{{ $previousText }}</textarea>
                <input type="hidden" data-editor-html name="description_html" value="{{ $previousHtml }}">
                <textarea class="studio-editor-source" data-editor-source aria-label="Edit HTML source" @readonly(!$canEdit) spellcheck="false" maxlength="100000" hidden></textarea>
                <p class="studio-editor-source-status" data-editor-source-status role="status" aria-live="polite" hidden></p>
                <div class="studio-editor-footer">
                  <button type="button" class="studio-editor-resize-handle" data-editor-resize-handle
                    title="Drag vertically or use arrow keys to resize editor" aria-label="Drag or use arrow keys to expand the text editor">
                    <x-icon name="grip-horizontal" size="19"/><span>Resize editor</span>
                  </button>
                  <span data-editor-counter>0 / 10,000</span>
                </div>
              </div>
              <small class="hint">At least {{ $isJob ? 70 : 40 }} characters. Paste a YouTube link to preview it, or use the HTML button to edit source safely. HTML and video embeds are sanitized on the server before preview and save.</small>
              @error('description')<small class="builder-field-error">{{ $message }}</small>@enderror
            </section>

            <section class="studio-card" aria-labelledby="studio-featured-title">
              <div class="studio-card-heading">
                <div><span class="studio-step">03</span><h3 id="studio-featured-title">Featured media</h3></div>
                <span class="studio-step-caption">Cover your {{ strtolower($types[$type]['label']) }}</span>
              </div>
              <p class="studio-help">Choose an image, animated GIF, uploaded video, YouTube link, or solid color. Uploaded files stay private until attached to approved content.</p>
              <div class="studio-media-types" role="group" aria-label="Featured media type">
                @foreach([
                  'none'=>['label'=>'None','icon'=>'slash'],
                  'image'=>['label'=>'Image','icon'=>'image'],
                  'video'=>['label'=>'Video','icon'=>'video'],
                  'youtube'=>['label'=>'YouTube','icon'=>'youtube'],
                  'animated'=>['label'=>'Animate','icon'=>'sparkles'],
                  'color'=>['label'=>'Color','icon'=>'palette']
                ] as $kind=>$meta)
                  <label class="studio-media-option">
                    <input type="radio" name="featured_kind" value="{{ $kind }}" @checked($selectedKind === $kind) @disabled(!$canEdit)>
                    <span><x-icon :name="$meta['icon']" size="17"/>{{ $meta['label'] }}</span>
                  </label>
                @endforeach
              </div>
              <div class="studio-media-chooser" data-featured-media-select>
                <div class="studio-field">
                  <label for="studio-featured-media">Select attached media or a file from your library</label>
                  <select id="studio-featured-media" name="featured_media_id" data-featured-media @disabled(!$canEdit)>
                    <option value="">Choose media</option>
                    @foreach($assets as $asset)
                      
                      <option value="{{ $asset->id }}" data-media-mime="{{ $asset->mime_type }}" data-media-url="{{ $mediaUrl($asset) }}"
                              data-media-alt="{{ $asset->alt_text }}" @selected((string)$selectedMedia===(string)$asset->id)>
                        {{ $asset->alt_text }} · {{ $asset->public_id }} ({{ strtoupper(explode('/',$asset->mime_type)[1] ?? 'media') }})
                      </option>
                    @endforeach
                  </select>
                </div>
                @if($canEdit && !$managed)<button class="studio-tool-action" type="button" data-modal-open="studio-media-upload"><x-icon name="upload" size="16"/> Upload new media</button>@endif
                <small class="hint">Files uploaded here are available to select immediately.</small>
              </div>
              <div class="studio-field studio-media-youtube" data-featured-youtube-wrap hidden>
                <label for="studio-youtube-url">YouTube video URL (HTTPS)</label>
                <input id="studio-youtube-url" type="url" name="featured_youtube_url"
                  data-featured-youtube-url inputmode="url" autocomplete="off" maxlength="2048"
                  placeholder="https://www.youtube.com/watch?v=XXXXXXXXXXX"
                  value="{{ $selectedYoutube }}" @disabled(!$canEdit)>
                <small class="hint">A normal YouTube link, Shorts, or youtu.be URL. The public player uses the privacy-enhanced YouTube embed.</small>
                @error('featured_youtube_url')<small class="builder-field-error">{{ $message }}</small>@enderror
              </div>
              <div class="studio-field studio-media-color" data-featured-color-wrap>
                <label for="studio-color">Featured background color</label>
                <div class="studio-color-control">
                  <input id="studio-color" name="featured_color" type="color" data-featured-color @disabled(!$canEdit)
                         value="{{ preg_match('/^#[a-fA-F0-9]{6}$/',$selectedColor) ? $selectedColor : '#c2410c' }}">
                  <span data-featured-color-label>{{ $selectedColor }}</span>
                </div>
              </div>
              <div class="studio-featured-drop" @if($canEdit)
                data-featured-drop data-upload-url="{{ route('builder.media.store') }}"
                data-listing-type="{{ $type }}" data-listing-reference="{{ $record?->public_id }}"
                data-managed="{{ $managed ? '1' : '0' }}"
              @endif>
                <div class="studio-featured-preview" data-featured-preview aria-label="Selected featured media preview">
                  <span><x-icon name="image" size="25"/> Featured media preview</span>
                </div>
                @if($canEdit)
                  <div class="studio-featured-drop-action" data-featured-upload-action hidden>
                    <span aria-hidden="true">Drag &amp; Drop</span><span aria-hidden="true">|</span>
                    <button class="studio-tool-action" type="button" data-featured-upload-button aria-label="Upload featured media">
                      <x-icon name="upload" size="16"/> Upload
                    </button>
                    <input type="file" data-featured-upload-input accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" hidden>
                  </div>
                @endif
              </div>
              @if($canEdit)
                <p class="hint studio-featured-upload-status" data-featured-upload-status role="status" aria-live="polite" hidden></p>
              @endif
              @error('featured_media_id')<small class="builder-field-error">{{ $message }}</small>@enderror
              <div class="studio-gallery" data-builder-gallery>
                <div class="studio-gallery-heading">
                  <div>
                    <h4>Images & screenshots</h4>
                    <p class="hint">Choose up to eight images from your Media Library. Upload screenshots here without leaving the builder. New uploads can be used immediately.</p>
                  </div>
                  @if($canEdit && !$managed)<button type="button" class="studio-tool-action" data-modal-open="studio-media-upload"><x-icon name="upload" size="17"/> Upload screenshots</button>@endif
                </div>
                <button type="button" class="studio-tool-action" data-gallery-library-toggle hidden aria-expanded="false"><x-icon name="image" size="17"/> <span data-gallery-library-label>Choose from library</span></button>
                <div class="studio-gallery-grid" data-gallery-grid>
                  @if($canEdit)<input type="hidden" name="gallery_present" value="1">@endif
                  @if($assets->whereIn('mime_type',['image/jpeg','image/png','image/webp','image/gif'])->isEmpty())
                    <p class="studio-gallery-empty" data-gallery-empty>No screenshots yet. Upload original images here and they will remain private until review.</p>
                  @endif
                  @foreach($assets as $asset)
                    @continue(!in_array($asset->mime_type, ['image/jpeg','image/png','image/webp','image/gif'], true))
                    <label class="studio-gallery-item">
                      <input type="checkbox" name="gallery_media_ids[]" value="{{ $asset->id }}"
                        @checked(in_array((int)$asset->id, array_map('intval', old('gallery_media_ids', $record?->gallery_media_ids ?? []))))
                        @disabled(!$canEdit)>
                      <img src="{{ $mediaUrl($asset) }}" alt="{{ $asset->alt_text }}" loading="lazy">
                      <span>{{ $asset->alt_text }}</span>
                      
                    </label>
                  @endforeach
                </div>
                <p class="hint" data-gallery-count>Up to eight images and screenshots can be attached to this {{ strtolower($types[$type]['label']) }}.</p>
                @error('gallery_media_ids')<small class="builder-field-error">{{ $message }}</small>@enderror
              </div>
            </section>

            @if($isProduct)
              <section class="studio-card" aria-labelledby="studio-license-title">
                <div class="studio-card-heading">
                  <div><span class="studio-step">04</span><h3 id="studio-license-title">Product license</h3></div>
                  <span class="studio-step-caption">License options & pricing</span>
                </div>
                <p class="studio-help">Set the selling price for each license tier. Link each tier to a published, administrator-reviewed license definition. A different license may grant different usage rights. Select explicitly typed terms for new launches; unclassified legacy terms need administrator review. Read the actual terms before assigning them.</p>
                <div class="studio-license-tiers">
                  <div class="studio-license-tier">
                    <h4><x-icon name="file-check" size="19"/> Regular License</h4>
                    <p class="hint">{{ \App\Models\LicenseDefinition::tierDescription('regular') }}</p>
                    <div class="studio-field">
                      <label for="studio-license">Regular License definition</label>
                      <select id="studio-license" name="license_definition_id" data-license-definition-select="regular" @disabled(!$canEdit)>
                        <option value="">Choose an active definition</option>
                        @foreach($regularLicenses as $license)
                          <option value="{{ $license->id }}" data-license-definition-url="{{ $license->publicUrl() }}"
                            data-license-definition-summary="{{ \Illuminate\Support\Str::limit($license->permissions, 180) }}"
                            @selected((string)old('license_definition_id',$record?->license_definition_id)===(string)$license->id)>{{ $license->name }} · v{{ $license->version }}{{ $license->tier === null ? ' (unclassified — review needed)' : '' }}</option>
                        @endforeach
                      </select>
                      <div class="studio-definition-preview">
                        <a href="#" target="_blank" rel="noopener noreferrer" data-license-definition-preview="regular" hidden><x-icon name="external-link" size="15"/> Read published Regular License terms</a>
                        <p class="hint" data-license-definition-description="regular"></p>
                      </div>
                      @if($regularLicenses->isEmpty())<p class="hint">No approved Regular License definitions. Ask an administrator to review and publish one.</p>@endif
                      @error('license_definition_id')<small class="builder-field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="studio-field">
                      <label for="studio-regular-price">Regular License price (USD)</label>
                      <input id="studio-regular-price" name="regular_price" type="number" min="0" step="0.01" max="9999999999.99"
                        value="{{ old('regular_price',$record?->regular_price ?? $record?->price) }}" placeholder="0.00" @readonly(!$canEdit)>
                      @error('regular_price')<small class="builder-field-error">{{ $message }}</small>@enderror
                    </div>
                  </div>
                  <div class="studio-license-tier">
                    <h4><x-icon name="shield" size="19"/> Extended License</h4>
                    <p class="hint">{{ \App\Models\LicenseDefinition::tierDescription('extended') }}</p>
                    <div class="studio-field">
                      <label for="studio-extended-license">Extended License definition</label>
                      <select id="studio-extended-license" name="extended_license_definition_id" data-license-definition-select="extended" @disabled(!$canEdit)>
                        <option value="">No Extended License offered</option>
                        @foreach($extendedLicenses as $license)
                          <option value="{{ $license->id }}" data-license-definition-url="{{ $license->publicUrl() }}"
                            data-license-definition-summary="{{ \Illuminate\Support\Str::limit($license->permissions, 180) }}"
                            @selected((string)old('extended_license_definition_id',$record?->extended_license_definition_id)===(string)$license->id)>{{ $license->name }} · v{{ $license->version }}{{ $license->tier === null ? ' (unclassified — review needed)' : '' }}</option>
                        @endforeach
                      </select>
                      <div class="studio-definition-preview">
                        <a href="#" target="_blank" rel="noopener noreferrer" data-license-definition-preview="extended" hidden><x-icon name="external-link" size="15"/> Read published Extended License terms</a>
                        <p class="hint" data-license-definition-description="extended"></p>
                      </div>
                      @if($extendedLicenses->isEmpty())<p class="hint">No approved Extended License definitions. Admin must publish one before the extended option can be used.</p>@endif
                      @error('extended_license_definition_id')<small class="builder-field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="studio-field">
                      <label for="studio-extended-price">Extended License price (USD, optional)</label>
                      <input id="studio-extended-price" name="extended_price" type="number" min="0" step="0.01" max="9999999999.99"
                        value="{{ old('extended_price',$record?->extended_price) }}" placeholder="0.00" @readonly(!$canEdit)>
                      @error('extended_price')<small class="builder-field-error">{{ $message }}</small>@enderror
                    </div>
                  </div>
                </div>
                <div class="studio-field">
                  <label for="studio-cover">Required static product preview</label>
                  <select id="studio-cover" name="cover_media_id" @disabled(!$canEdit)>
                    <option value="">Select a static image</option>
                    @foreach($assets as $asset)
                      @if(in_array($asset->mime_type,['image/jpeg','image/png','image/webp'],true))
                        <option value="{{ $asset->id }}" @selected((string)old('cover_media_id',$record?->cover_media_id)===(string)$asset->id)>{{ $asset->alt_text }} · {{ $asset->public_id }}</option>
                      @endif
                    @endforeach
                  </select>
                </div>
                <p class="hint">Lifetime license validity and six-month standard support are separate. License definitions govern permitted use; support has its own expiry. A static preview and an active Regular License definition are required for publication. Automatic paid issuance requires verified checkout.</p>
              </section>
            @endif

            @unless($isJob)
              @include('builder.partials.supplemental-terms')
            @endunless

            @if(!$managed && (($editing && $isJob && $record->status === 'draft')))
              <section class="studio-final-action">
                <label for="studio-next-status">Next action</label>
                <select id="studio-next-status" name="status" @disabled(!$canEdit)>
                  <option value="draft" @selected(old('status','draft')==='draft')>Save draft</option>
                  <option value="pending" @selected(old('status','draft')==='pending')>Submit for review</option>
                </select>
              </section>
            @endif
          </fieldset>
          @if($canEdit && !$managed)
            <div class="studio-accept-block">
              @if($termsAlreadyAccepted)
                <p class="hint">Current submission terms already accepted for this listing.</p>
              @else
                <label class="studio-accept-check">
                  <input type="checkbox" name="accept_terms" value="1" data-builder-terms-check @required(!$isProduct)>
                  <span>I have reviewed and accept the Bambodia submission terms for this {{ strtolower($types[$type]['label']) }}. @if($isProduct) Required only to submit for review. @endif</span>
                </label>
              @endif
              <button type="button" class="studio-tool-action" data-builder-terms-open>
                <x-icon name="shield" size="17"/> {{ $termsAlreadyAccepted ? 'Read terms' : 'Read and accept terms' }}
              </button>
              @error('accept_terms')<small class="builder-field-error">{{ $message }}</small>@enderror
            </div>
          @endif
          <div class="studio-submit-bar">
            <span><x-icon name="shield-check" size="17"/> Your work is protected by account ownership and content review.</span>
            <div class="studio-submit-actions">
              <a class="studio-tool-action" href="{{ $back }}">{{ $canEdit ? 'Cancel' : 'Close preview' }}</a>
              @if($canEdit)
                @if($isProduct && !$managed)
                  <button class="studio-tool-action" type="submit" name="status" value="draft"><x-icon name="save" size="17"/> Save Draft</button>
                  <button class="btn primary" type="submit" name="status" value="pending"><x-icon name="clipboard-check" size="17"/> Submit for Review</button>
                @else
                  <button class="btn primary" type="submit"><x-icon name="save" size="17"/> {{ $isProduct ? 'Save product' : ($editing ? 'Save changes' : 'Submit for review') }}</button>
                @endif
              @endif
            </div>
          </div>
        </form>
        @if($isProduct && !$managed)
          <section class="studio-card studio-product-original" aria-labelledby="studio-original-title">
            <div class="studio-card-heading">
              <div><span class="studio-step">06</span><h3 id="studio-original-title">Original downloadable product</h3></div>
              <span class="studio-step-caption">Private file vault</span>
            </div>
            @if(!$editing)
              <p>Save your product as a draft first. Then open the private release uploader for original files up to 1 GiB.</p>
            @elseif($canEdit)
              <p>Upload originals privately: archives, Office documents, PDF, text, audio, video and images. Files remain private until rights review, malware screening and administrator approval have passed.</p>
              @php
                $releaseDraft = $record->original_release_draft ?? [];
                $releaseValue = fn ($key, $default = null) => old($key, old('original_release_draft.'.$key, $releaseDraft[$key] ?? $default));
                $releaseCheckbox = fn ($key, $default) => session()->hasOldInput('version')
                    ? (bool) old($key, false) : (bool) old('original_release_draft.'.$key, $releaseDraft[$key] ?? $default);
              @endphp
              <p class="hint">Save Draft retains these release details. A selected file is not saved until you upload it privately; uploaded files remain in version history.</p>
              <form method="post" data-original-release-draft action="{{ route('builder.product.files.store',$record) }}" enctype="multipart/form-data" class="studio-original-upload" data-release-upload="{{ route('studio.vault.upload.start',$record) }}">
                @csrf
                <div class="studio-form-grid">
                  <div class="studio-field"><label for="studio-archive-version">Version</label><input id="studio-archive-version" type="text" name="version" pattern="[0-9]+\.[0-9]+\.[0-9]+" maxlength="32" placeholder="1.0.0" value="{{ $releaseValue('version') }}" required></div>
                  <div class="studio-field"><label for="studio-archive-file">Original file (1 GiB maximum)</label><input id="studio-archive-file" type="file" name="artifact" accept="{{ \App\Support\ProductVault::accept() }}" required></div>
                </div>
                <div class="studio-field"><label for="studio-archive-target">Platform / architecture</label><select id="studio-archive-target" name="target">@foreach(\App\Support\ProductVault::TARGETS as $key=>$label)<option value="{{ $key }}" @selected($releaseValue('target', 'universal') === $key)>{{ $label }}</option>@endforeach</select></div>
<label class="check-label"><input type="checkbox" name="shared_update" value="1" @checked($releaseCheckbox('shared_update', true))> Include this approved release for existing verified purchasers under the same product license.</label>
                <div class="studio-field"><label for="studio-archive-notes">Release notes</label><textarea id="studio-archive-notes" name="release_notes" rows="3" minlength="20" maxlength="3000" required>{{ $releaseValue('release_notes') }}</textarea></div>
                <div class="studio-field"><label for="studio-archive-rights">Ownership, distribution rights and provenance</label><textarea id="studio-archive-rights" name="rights_evidence" rows="4" minlength="30" maxlength="3000" required>{{ $releaseValue('rights_evidence') }}</textarea></div>
                <div class="studio-field"><label for="studio-archive-rights-url">Evidence URL (optional HTTPS)</label><input id="studio-archive-rights-url" name="rights_source_url" type="url" maxlength="500" placeholder="https://" value="{{ $releaseValue('rights_source_url') }}"></div>
                <label class="studio-accept-check"><input type="checkbox" name="rights_attested" value="1" @checked($releaseCheckbox('rights_attested', false)) required><span>I own or am authorized to distribute all contents under the approved product license.</span></label>
                <progress data-release-progress hidden max="1" value="0" style="width:100%"></progress><p class="hint" role="status" aria-live="polite" data-release-status></p><button type="button" class="btn subtle" data-release-cancel hidden>Cancel incomplete upload</button>
                <script defer src="{{ asset('js/product-release-upload.js') }}?v=1"></script>
                @foreach(['version','target','shared_update','release_notes','rights_evidence','rights_source_url','rights_attested'] as $field)
                  @error('original_release_draft.'.$field)<small class="builder-field-error">{{ $message }}</small>@enderror
                @endforeach
                <script defer src="{{ asset('js/builder-original-release-draft.js') }}?v=1"></script>
                <div class="studio-submit-actions">
                  <button type="submit" class="btn primary"><x-icon name="upload" size="17"/> Upload original privately</button>
                  <button type="submit" class="studio-tool-action" form="studio-listing-form" name="status" value="draft" data-save-original-draft hidden><x-icon name="save" size="17"/> Save release draft</button>
                </div>
              </form>
            @else
              <p>This product is already submitted or published. Existing files remain review-controlled. Use the secure release manager where permitted.</p>
              @if($record->status==='published')<a class="studio-tool-action" href="{{ route('studio.vault.index',$record) }}">Manage approved releases</a>@endif
            @endif
            @if($editing)
              <div class="studio-original-history">
                <h4>Uploaded file versions</h4>
                @forelse($productVersions as $file)
                  <div><span class="mono">v{{ $file->version }}</span> · {{ $file->original_filename }} <span>{{ ucfirst($file->status) }} · Rights: {{ ucfirst($file->rights_review_status) }} · Malware: {{ ucfirst($file->malware_scan_status) }}</span></div>
                @empty
                  <p class="hint">No original product files uploaded.</p>
                @endforelse
              </div>
            @endif
          </section>
        @endif
      </div>

      <aside class="studio-aside" aria-label="Builder tools and publishing guidance">
        <section class="studio-aside-card">
          <span class="eyebrow">Workspace summary</span>
          <h3>{{ $editing ? $record->title : 'New '.$types[$type]['label'] }}</h3>
          <dl class="studio-summary">
            <div><dt>Type</dt><dd>{{ $types[$type]['label'] }}</dd></div>
            <div><dt>Status</dt><dd>{{ $statusLabel ?? 'Not saved' }}</dd></div>
            <div><dt>Visibility</dt><dd>Private until approved</dd></div>
          </dl>
          @if($editing && $record->status === 'published')<a class="studio-tool-action" href="{{ $record->publicUrl() }}"><x-icon name="external-link" size="16"/> View published page</a>@endif
        </section>
        <section class="studio-aside-card">
          <span class="eyebrow">Publishing checklist</span>
          <h3>Ready to publish?</h3>
          <div class="studio-checklist">
            <div><x-icon name="check-circle" size="18"/> Clear title and description</div>
            <div><x-icon name="image" size="18"/> Preview images and screenshots</div>
            <div><x-icon name="shield" size="18"/> Follow platform policies</div>
            <div><x-icon name="clipboard-check" size="18"/> Administrator review</div>
          </div>
          <p class="hint">Creating a listing or job does not charge a customer, enable checkout or fund escrow.</p>
        </section>
        @if(!$managed && $editing && $isProduct && $record->status==='published')
          <a class="studio-tool-action" href="{{ route('studio.vault.index',$record) }}"><x-icon name="archive" size="17"/> Manage secure file releases</a>
        @endif
        @if(!$managed && $editing && $isJob)
          <a class="studio-tool-action" href="{{ route('jobs.proposals',$record) }}"><x-icon name="users" size="17"/> Review job proposals</a>
        @endif
      </aside>
    </div>

    <section class="studio-preview-panel" data-studio-preview hidden aria-label="Draft preview">
      <div class="studio-card-heading"><h3>Editor preview</h3><button type="button" class="studio-tool-action" data-builder-preview-toggle><x-icon name="x" size="16"/> Close</button></div>
      <h2 data-preview-title></h2>
      <div data-preview-description class="studio-preview-description"></div>
      <p class="hint">Preview only. Content remains private until reviewed and published.</p>
    </section>


    <link rel="stylesheet" href="{{ asset('css/builder-terms-readable.css') }}?v=1">
    <dialog id="studio-terms-popup" class="studio-upload-dialog studio-terms-dialog" aria-labelledby="studio-terms-dialog-heading">
      <div class="studio-card-heading">
        <div><x-icon name="shield" size="22"/><h3 id="studio-terms-dialog-heading">Bambodia submission terms</h3></div>
        <button type="button" class="studio-editor-icon" data-builder-terms-close aria-label="Close terms"><x-icon name="x" size="19"/></button>
      </div>
      <div class="studio-terms-policy-scroll" aria-label="Published submission terms">
        <div class="studio-terms-intro">
          <strong>Builder submission agreement</strong>
          <p>{{ \App\Support\BuilderSubmissionTerms::basis() }}</p>
        </div>
        @forelse($termsPublications as $publication)
          <section class="studio-terms-document" aria-labelledby="studio-terms-policy-{{ $publication->id }}">
            <header class="studio-terms-document-head">
              <h4 id="studio-terms-policy-{{ $publication->id }}">{{ $publication->title }}</h4>
              <span class="studio-terms-revision">Revision {{ $publication->revision }}</span>
            </header>
            <div class="studio-terms-body">
              {!! \App\Support\BuilderSubmissionTerms::renderPublication($publication) !!}
            </div>
          </section>
        @empty
          <p class="hint">There is no current administrator-published Terms or Commerce policy snapshot. The Bambodia Builder submission rules above still apply.</p>
        @endforelse
      </div>
      <p class="hint">This records an agreement to the identified submission rules. It does not represent a verified legal e-signature or authorize payments.</p>
      <div class="studio-submit-actions">
        <button type="button" class="studio-tool-action" data-builder-terms-close>Cancel</button>
        @unless($termsAlreadyAccepted)
          <button type="button" class="btn primary" data-builder-terms-accept><x-icon name="check-circle" size="17"/> Accept terms</button>
        @endunless
      </div>
    </dialog>
    @if($canEdit)
      <link rel="stylesheet" href="{{ asset('css/builder-featured-upload.css') }}?v=1">
      <script defer src="{{ asset('js/builder-featured-upload.js') }}?v=1"></script>
    @endif
    @if($canEdit && !$managed)
      @include('builder.ai-draft-dialog')
      <script defer src="{{ asset('js/ai-draft-studio.js') }}?v=2"></script>
    @endif
    <dialog id="studio-media-upload" class="studio-upload-dialog">
      <form method="post" action="{{ route('builder.media.store') }}" enctype="multipart/form-data" data-builder-media-form>
        @csrf
        <input type="hidden" name="return_to" value="{{ $returnTo }}">
        <div class="studio-card-heading"><h3>Upload media or screenshots</h3><button type="button" class="studio-editor-icon" data-modal-close title="Close"><x-icon name="x" size="19"/></button></div>
        <p>Files stay private until used in published content. Static image: 4 MB · GIF: 8 MB · MP4/WebM: 20 MB.</p>
        <div class="studio-field">
          <label for="studio-upload-file">Image, screenshots, animation or video</label>
          <input id="studio-upload-file" name="image" type="file" data-builder-upload-files accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" required>
          <small class="hint">You can select multiple files when JavaScript is available; each is stored in your Media Library.</small>
        </div>
        <div class="studio-field">
          <label for="studio-upload-alt">Description</label>
          <input id="studio-upload-alt" name="alt_text" type="text" minlength="4" maxlength="180" required>
        </div>
        <p class="hint" role="status" data-builder-upload-status aria-live="polite"></p>
        <div class="studio-submit-actions"><button class="studio-tool-action" type="button" data-modal-close>Cancel</button><button class="btn primary" type="submit"><x-icon name="upload" size="16"/> Upload privately</button></div>
      </form>
    </dialog>
  @endif
</div>
@endsection
