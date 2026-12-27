@props(['user' => null, 'public' => false, 'size' => 19, 'alt' => '', 'lazy' => false])
@php
  $avatarUrl = $user?->profileAvatarUrl($public);
  $thumbnailUrl = $avatarUrl && $public && \App\Support\Media\AvatarThumbnail::fileFor($user?->userProfile?->avatar_path)
      ? route('media.avatar-thumbnail', $user->public_id) : null;
@endphp
<span class="profile-avatar" data-profile-avatar>
  <span class="profile-avatar-fallback" data-profile-avatar-fallback aria-hidden="true" @if($avatarUrl) hidden @endif>
    <x-icon name="user" :size="$size"/>
  </span>
  @if($avatarUrl)
    <img src="{{ $avatarUrl }}" alt="{{ $alt }}" class="profile-avatar-photo"
         @if($thumbnailUrl) srcset="{{ $thumbnailUrl }} 1x" @endif decoding="async" @if($lazy) loading="lazy" @endif data-profile-avatar-image>
  @endif
</span>
