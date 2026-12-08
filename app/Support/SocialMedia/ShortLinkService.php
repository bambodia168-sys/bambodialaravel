<?php

namespace App\Support\SocialMedia;

use App\Models\{ShortLink, User};
use App\Support\UserManagementAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ShortLinkService
{
    private const LOCAL_HOSTS = ['bambodia.com', 'www.bambodia.com'];

    // No remote fetch, DNS lookup, proxy or user-supplied redirect parameter.
    // External hosts require explicit operator approval.
    public function validDestination(string $url): bool
    {
        if (strlen($url) > 2048 || preg_match('/[^\x21-\x7e]/', $url)
            || str_contains($url, '\\') || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $url)
            || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');
        if (!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $host)
            || !in_array($host, array_merge(self::LOCAL_HOSTS, config('short_links.external_hosts', [])), true)) {
            return false;
        }

        if (in_array($host, self::LOCAL_HOSTS, true)) {
            $path = rawurldecode($parts['path'] ?? '/');
            // Reject ambiguous encoded paths, dot segments and existing short links.
            if (preg_match('~(?:%|\\\\|//|(?:^|/)\.{1,2}(?:/|$))~', $path)
                || preg_match('~\A/s(?:/|$)~i', $path)) {
                return false;
            }
        }

        return true;
    }

    public function create(User $actor, string $url, bool $tracking = false): ShortLink
    {
        abort_unless(config('social_media.enabled') === true
            && config('short_links.creation_enabled') === true, 404);
        abort_unless(UserManagementAccess::allows($actor, 'social_media_manager'), 403);
        if (!$this->validDestination($url)) {
            throw ValidationException::withMessages(['url' => 'Enter an approved public HTTP or HTTPS destination.']);
        }

        $identity = ['created_by' => $actor->id, 'url_hash' => hash('sha256', $url), 'tracking_enabled' => $tracking];
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $code = '';
            $alphabet = '0123456789abcdefghijklmnopqrstuvwxyz';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            try {
                $link = ShortLink::query()->createOrFirst($identity, [
                    'code' => $code, 'original_url' => $url, 'is_active' => true,
                ]);
                if (!$link->is_active || !hash_equals($link->original_url, $url)) {
                    throw ValidationException::withMessages(['url' => 'This destination is unavailable for shortening.']);
                }
                return $link;
            } catch (UniqueConstraintViolationException) {
                // A competing code collision may be retried; never overwrite a link.
            }
        }
        throw new RuntimeException('Unable to allocate a unique short link.');
    }
}
