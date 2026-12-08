<?php

namespace App\Support\SocialMedia;

use App\Models\{ShortLink, SocialMediaPost, User};
use Illuminate\Validation\ValidationException;

final class PostLinkShortener
{
    public function __construct(private ShortLinkService $links) {}

    public function available(): bool
    {
        return config('social_media.enabled') === true
            && config('short_links.creation_enabled') === true
            && config('short_links.redirect_enabled') === true;
    }

    // Only explicit HTTP(S) tokens are considered. Unapproved or ambiguous URLs
    // remain verbatim; do not guess whether punctuation is part of a URL.
    public function shorten(User $actor, string $body): ?string
    {
        abort_unless($this->available(), 404);
        $result = preg_replace_callback('~(?<![\pL\pN_@])https?://[^\s<>"\x60]+~iu', function (array $match) use ($actor): string {
            $url = $match[0];
            if (preg_match('~[.,!?;:\x27)\]}]$~u', $url)
                || !$this->links->validDestination($url)) {
                return $url;
            }

            return $this->links->create($actor, $url)->publicUrl();
        }, $body);
        if (!is_string($result) || mb_strlen($result) > 3000) {
            throw ValidationException::withMessages(['body' => 'Shortened content exceeds the post limit. Edit the content and try again.']);
        }

        return $result === $body ? null : $result;
    }

    public function readyForPublication(SocialMediaPost $post, bool $lock = false): bool
    {
        // Manual branded links can also appear in original, unshortened text.
        preg_match_all('~(?i:https?://(?:www\.)?bambodia\.com)/s/([a-z0-9]{8})(?![a-zA-Z0-9])~', $post->publishingBody(), $matches);
        $codes = array_values(array_unique($matches[1]));
        if (!$codes) {
            return $post->publishing_body === null;
        }
        if (config('short_links.redirect_enabled') !== true) {
            return false;
        }
        // Serialize approval with availability updates; only used inside
        // existing publication transactions when the caller requests a lock.
        $query = ShortLink::query()->whereIn('code', $codes)->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $records = $query->get();
        return $records->count() === count($codes)
            && $records->every(fn (ShortLink $link) => $link->is_active && $this->links->validDestination($link->original_url));
    }

    // Called only within the existing draft save transaction and version lock.
    public function draftAttributes(User $actor, string $body, ?SocialMediaPost $previous, ?bool $automatic, string $intent): array
    {
        $wasAutomatic = (bool) $previous?->shorten_urls;
        $auto = $automatic ?? $wasAutomatic;
        $sameBody = $previous !== null && $previous->body === $body;

        if ($intent === 'original') {
            return ['publishing_body' => null, 'shorten_urls' => false];
        }
        if (!$this->available()) {
            abort_if($intent === 'shorten' || ($automatic === true && !$wasAutomatic), 404);
            // A flag change never silently alters an unchanged saved snapshot.
            return ['publishing_body' => $sameBody ? $previous->publishing_body : null,
                'shorten_urls' => $sameBody && $auto];
        }
        if ($wasAutomatic && !$auto && $intent !== 'shorten') {
            return ['publishing_body' => null, 'shorten_urls' => false];
        }
        if ($sameBody && $previous->publishing_body !== null && $intent !== 'shorten') {
            return ['publishing_body' => $previous->publishing_body, 'shorten_urls' => $auto];
        }
        return ['publishing_body' => ($auto || $intent === 'shorten') ? $this->shorten($actor, $body) : null,
            'shorten_urls' => $auto];
    }
}
