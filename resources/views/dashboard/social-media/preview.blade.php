@extends('layouts.dashboard')
@section('title','Publication preview')
@section('content')
@include('dashboard.social-media.styles')
<div class="page-intro"><div><h1>Publication preview</h1><p>Review saved content, destinations and publication results.</p></div><a class="btn subtle" href="{{ route('dashboard.social-media.show',$post) }}">Back to post</a></div>
<section class="panel smm-panel"><h2>Post content</h2><p class="smm-body">{{ $post->publishingBody() }}</p>
@if($post->publishing_body!==null)
<details><summary>Original post content</summary><p class="smm-body">{{ $post->body }}</p></details>
@endif
@if(!app(\App\Support\SocialMedia\PostLinkShortener::class)->readyForPublication($post))
<p role="alert">Saved short links are unavailable. Review the draft or restore short-link availability before publication.</p>
@endif
@if($attachments->isNotEmpty())
<div class="smm-review-media {{ $attachments->count()===1?'smm-review-media-single':'' }}" aria-label="Attached media">
@foreach($attachments as $item)
 @if($item->mime==='video/mp4')
 <video controls playsinline preload="metadata" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}"></video>
 @else
 <a class="smm-review-photo" href="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}" data-smm-expand-photo aria-label="View photo {{ $loop->iteration }} full screen">
 <img alt="Post photo {{ $loop->iteration }}" src="{{ route('dashboard.social-media.media.preview',[$post,$item]) }}">
 <span class="smm-review-expand"><x-icon name="maximize-2" size="18"/> Full screen</span>
 </a>
 @endif
@endforeach
</div>
@if($attachments->contains(fn($item)=>$item->mime!=='video/mp4'))
<dialog class="smm-photo-dialog" id="smm-photo-dialog" aria-labelledby="smm-photo-dialog-title">
 <header class="smm-photo-dialog-header"><h2 id="smm-photo-dialog-title">Media preview</h2><form method="dialog"><button type="submit" class="smm-photo-close" aria-label="Close full-screen preview" autofocus><x-icon name="x" size="24"/> Close</button></form></header>
 <div class="smm-photo-dialog-content"><img id="smm-full-photo" alt="Expanded post photo"></div>
</dialog>
<script>
(function(){
 const dialog=document.getElementById('smm-photo-dialog'), image=document.getElementById('smm-full-photo');
 if(!dialog||!image||typeof dialog.showModal!=='function')return;
 let opener=null;
 document.querySelectorAll('[data-smm-expand-photo]').forEach(link=>link.addEventListener('click',event=>{
  if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey||event.button!==0)return;
  event.preventDefault();
  opener=link;image.src=link.href;image.alt=link.querySelector('img').alt;
  dialog.showModal();
 }));
 dialog.addEventListener('close',()=>{image.removeAttribute('src');if(opener){opener.focus();opener=null;}});
})();
</script>
@endif
@endif
</section>
<section class="panel smm-panel"><h2>Destinations</h2>@forelse($pages as $page)<p><x-social-provider-icon :provider="$page->iconProvider()"/> {{ $page->name }} · {{ $page->providerLabel() }} · {{ !$page->verified_at||$page->disconnected_at||$page->expires_at?->isPast()?'Connection unavailable':'Saved destination' }}</p>@empty<p>No Pages selected.</p>@endforelse</section>
<section class="panel smm-panel"><h2>Publication</h2>
@if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@php
$mayPublish=\App\Support\UserManagementAccess::allows(auth()->user(),'social_media_publish');
$hasMember=$pages->contains('provider','linkedin_member');
$hasTelegram=$pages->contains('provider','telegram');
$telegramBatch=app(\App\Support\SocialMedia\PublicationBatch::class);
$telegramCaptionError=$hasTelegram?$telegramBatch->telegramRejection($post):null;
$telegramSeparateReady=$hasTelegram&&$attachments->count()===1&&$telegramBatch->telegramRejection($post,'now',true)===null;
$telegramRejection=$telegramSeparateReady?null:$telegramCaptionError;
$hasVideo=$attachments->contains('mime','video/mp4');
$videoReady=!$hasVideo || (config('social_media.video_enabled') && $attachments->count()===1);
// The preview controller already scopes personal destinations to the authenticated owner.
$memberRejection=null;
if($hasMember){
    if(!config('social_media.linkedin_member_publishing_enabled'))$memberRejection='LinkedIn profile publishing requires separate provider acceptance.';
    elseif(!$pages->where('provider','linkedin_member')->every(fn($page)=>$page->verified_at&&!$page->disconnected_at&&$page->expires_at?->isFuture()))$memberRejection='LinkedIn profile requires your own verified, unexpired connection.';
    else $memberRejection=app(\App\Support\SocialMedia\PublicationBatch::class)->memberMediaRejection($post);
}
$memberReady=$memberRejection===null;
$shortLinksReady=app(\App\Support\SocialMedia\PostLinkShortener::class)->readyForPublication($post);
@endphp
@if($post->status==='draft' && $mayPublish && config('social_media.live_publishing_enabled') && $videoReady && $memberReady && $telegramRejection===null && $shortLinksReady && $pages->isNotEmpty() && $pages->count()===count($post->page_ids??[]))
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.confirm',$post) }}">@csrf
<input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
<label><input type="radio" name="mode" value="now" @checked($hasTelegram || old('mode','now')!=='scheduled' || !config('social_media.scheduled_publishing_enabled'))> Publish now</label>
@if(config('social_media.scheduled_publishing_enabled') && !$hasTelegram)
<label><input type="radio" name="mode" value="scheduled" @checked(old('mode')==='scheduled')> Schedule post</label>
<label for="scheduled_at">Publication date and time (Cambodia)</label>
<input type="datetime-local" id="scheduled_at" name="scheduled_at" min="{{ now()->addMinute()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i') }}" max="{{ now()->addDays(90)->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i') }}" value="{{ old('scheduled_at') }}">
<small class="text-muted">Cambodia time (UTC+7). Choose a future time within 90 days and before any selected connection expires. Each destination is processed separately when due.</small>
@endif
@if($hasTelegram)<p class="text-muted">Telegram supports Publish now for this batch. Each destination receives the approved saved content separately.</p>@endif
@if($telegramSeparateReady)
<fieldset><legend>Telegram display</legend>
@if($telegramCaptionError===null)<label><input type="radio" name="telegram_format" value="caption" @checked(old('telegram_format')==='caption')> Photo with caption (one message)</label>@endif
<label><input type="radio" name="telegram_format" value="separate" @checked(old('telegram_format','separate')!=='caption'||$telegramCaptionError!==null)> Photo + separate text (recommended)</label>
<p class="text-muted">Two linked messages: actual photo first, then the exact saved text as a reply. Telegram controls display width. Other destinations are unchanged.</p>
</fieldset>
@endif
<label><input type="checkbox" name="confirm" value="1" required> I approve the exact saved content and all listed Pages for public publication.</label>
<label for="confirm-password">Confirm password</label><input id="confirm-password" type="password" name="password" autocomplete="current-password" required>
<button class="btn primary">Confirm publication</button></form>
@elseif($post->status==='draft')<p class="text-muted">{{ !config('social_media.live_publishing_enabled') ? 'Preview only: live publishing is disabled. Nothing will be sent to a provider.' : (!$videoReady ? 'Video publishing is not enabled or the attachment is invalid.' : ($telegramRejection ?? ($hasMember && !$memberReady ? $memberRejection : 'Publishing permission and available destinations are required.'))) }}</p>@endif
@foreach($publications as $publication)<div class="smm-actions"><strong>{{ $publication->page?->name }}</strong><span>{{ $publication->status==='scheduled'&&$publication->mode==='now'?'Queued for publishing':ucfirst($publication->status) }}</span>
@if($publication->status==='failed' && $publication->page?->provider==='facebook' && in_array($publication->result_code,['facebook_token_expired','facebook_token_invalid','facebook_permission_rejected','page_authorization_rejected'],true))
<small class="text-muted">{{ $publication->result_code==='facebook_token_expired'?'Facebook token expired.':($publication->result_code==='facebook_permission_rejected'?'Facebook publishing permission rejected.':'Facebook authorization could not be verified.') }} <a href="{{ route('dashboard.social-media.pages') }}">Reconnect the affected Page.</a> Do not resend to destinations that already succeeded.</small>
@endif<span>{{ $publication->scheduled_at?->timezone('Asia/Phnom_Penh')->format('d M Y H:i') }}</span>
@if(($publication->provider_post_id || ($publication->page?->provider==='facebook' && $publication->provider_video_id)) && $publication->status==='published')<a class="btn subtle" rel="noopener noreferrer" target="_blank" href="{{ $publication->page?->provider==='facebook' ? 'https://www.facebook.com/'.($publication->provider_post_id ?? $publication->provider_video_id) : ($publication->page?->provider==='telegram' ? 'https://t.me/bambodia/'.rawurlencode($publication->provider_post_id) : 'https://www.linkedin.com/feed/update/'.rawurlencode($publication->provider_post_id).'/') }}">View published post</a>@endif
@if($publication->status==='processing')<small class="text-muted">Video uploaded. Waiting for provider processing. Do not submit again.</small>@endif
@if($publication->status==='failed' && in_array($publication->result_code,['video_validation_rejected','video_processing_failed','video_identity_rejected','video_status_rejected','member_video_disabled','video_disabled'],true))<small class="text-muted">Video publication rejected or disabled. Review the video format and connection before creating a new draft.</small>@endif
@if($publication->page?->provider==='linkedin_member' && $publication->status==='unconfirmed')<small class="text-muted">Check your LinkedIn feed manually. Do not resend an unconfirmed post.</small>@endif
@if($publication->page?->provider==='telegram' && preg_match('/^[1-9][0-9]{0,19}$/D',(string)($publication->processing_state['photo_id']??'')))<a class="btn subtle" target="_blank" rel="noopener noreferrer" href="https://t.me/bambodia/{{ $publication->processing_state['photo_id'] }}">View acknowledged Telegram photo</a>@endif
@if($publication->page?->provider==='telegram' && $publication->status==='unconfirmed')<small class="text-muted">Check the Telegram group manually. Do not resend an unconfirmed post.</small>@endif
@if($mayPublish && !in_array($publication->page?->provider,['linkedin_member','telegram'],true) && $publication->status==='unconfirmed')<form method="post" action="{{ route('dashboard.social-media.check',[$post,$publication]) }}">@csrf<button class="btn subtle">Check status</button></form>@endif
</div>@endforeach
@if($mayPublish && $publications->isNotEmpty() && $publications->every(fn($p)=>($p->status==='scheduled' && !$p->claimed_at)||($p->status==='processing' && ($p->processing_state['stage']??null)==='linkedin_wait')))
@if(!$hasTelegram && config('social_media.scheduled_publishing_enabled') && config('social_media.live_publishing_enabled') && $pages->count()===count($post->page_ids??[]) && $publications->every(fn($p)=>$p->status==='scheduled' && !$p->claimed_at && (int)$p->approved_by===(int)auth()->id()))<form class="smm-form" method="post" action="{{ route('dashboard.social-media.reschedule',$post) }}">@csrf<label for="new-date">New Cambodia publication time</label><input id="new-date" name="scheduled_at" type="datetime-local" min="{{ now()->addMinute()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i') }}" max="{{ now()->addDays(90)->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i') }}" required><small class="text-muted">Choose a future time before any destination token expires.</small><label for="reschedule-password">Confirm password</label><input id="reschedule-password" type="password" name="password" autocomplete="current-password" required><button class="btn subtle">Reschedule</button></form>@endif
<form class="smm-form" method="post" action="{{ route('dashboard.social-media.cancel',$post) }}">@csrf<label for="cancel-password">Confirm password</label><input id="cancel-password" type="password" name="password" autocomplete="current-password" required><button class="btn subtle">Cancel publication</button></form>
@endif
</section>
@endsection
