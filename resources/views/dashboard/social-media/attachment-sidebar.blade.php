<section class="smm-sidebar-card" aria-labelledby="smm-attachments-title" data-smm-attachment-panel>
 <div class="smm-editor-heading"><h2 id="smm-attachments-title">Attachments</h2><span class="text-muted" data-smm-attachment-count>{{ isset($attachments) ? $attachments->count() : 0 }} attached</span></div>
 @if(isset($attachments) && $attachments->isNotEmpty())
 <div class="smm-sidebar-attachments">
 @foreach($attachments as $item)
 <figure>
 @if($item->mime==='video/mp4')<video controls preload="metadata" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}"></video>@else<img alt="Attached post photo" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}">@endif
 @if($post->status==='draft')
 <form method="post" action="{{ route('dashboard.social-media.media.destroy',[$post,$item]) }}" data-smm-saved-action>@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $post->version }}"><button type="submit" class="smm-remove-attachment" aria-label="Remove attachment {{ $loop->iteration }}" title="Remove attachment"><x-icon name="x" size="16"/></button></form>
 @endif
 </figure>
 @endforeach
 </div>
 @else<p class="text-muted smm-sidebar-hint" data-smm-no-media @if(!empty($smmPendingKey)) hidden @endif>No media attached. Text-only posts are supported.</p>@endif
 @if(!$post || $post->status==='draft')
 <div data-smm-pending-media data-saved-count="{{ isset($attachments) ? $attachments->count() : 0 }}" @if(empty($smmPendingKey)) hidden @endif class="smm-pending-media">
 <img data-smm-pending-image alt="Selected listing photo" @if(!empty($smmPendingImage)) src="{{ $smmPendingImage }}" @else hidden @endif>
 <strong data-smm-pending-title>{{ $listing['title'] ?? 'Selected listing photo' }}</strong>
 <small class="text-muted">Pending attachment · saved when you save or review the draft.</small>
 <button type="button" class="btn subtle" data-smm-remove-pending>Remove pending photo</button>
 </div>
 @endif
 <p class="text-muted smm-sidebar-hint" role="status" data-smm-listing-media-notice @unless(in_array($listing['media_status']??null,['pending','unapproved'],true)) hidden @endunless>{{ ($listing['media_status']??null)==='pending'?'Featured photo is awaiting Media Library approval.':(($listing['media_status']??null)==='unapproved'?'Featured photo is not approved for publication.':'') }}</p>
 @if(!$post || $post->status==='draft')
 <p class="text-muted smm-sidebar-hint">Up to four JPEG or PNG photos (5 MB each), or one MP4 video.</p>
 @unless(config('social_media.video_enabled'))<p class="text-muted smm-sidebar-hint">Video publishing is currently disabled.</p>@endunless
 @if($post)
 <div class="smm-media-source">
 <button type="button" class="btn subtle" data-smm-upload-toggle aria-expanded="false" aria-controls="smm-upload-panel"><x-icon name="upload-cloud" size="18"/> Upload media</button>
 <a class="btn subtle" data-smm-saved-action href="{{ route('dashboard.social-media.media.index',$post) }}"><x-icon name="image" size="18"/> Browse Media Library</a>
 </div>
 <form id="smm-upload-panel" class="smm-form smm-upload-panel" hidden method="post" enctype="multipart/form-data" action="{{ route('dashboard.social-media.media.store',$post) }}" data-smm-saved-action>@csrf
 <input type="hidden" name="version" value="{{ $post->version }}"><input type="hidden" name="return_to" value="composer">
 <label for="smm-upload">Choose a photo or video</label><input id="smm-upload" type="file" name="upload" accept="image/jpeg,image/png,video/mp4" required>
 <button class="btn primary" type="submit">Attach file</button>
 </form>
 @else
 <p class="text-muted smm-sidebar-hint">Save the draft before uploading media.</p>
 <button class="btn subtle" form="smm-draft-form" type="submit" name="intent" value="media"><x-icon name="image" size="18"/> Save &amp; browse Media Library</button>
 @endif
 @endif
</section>
