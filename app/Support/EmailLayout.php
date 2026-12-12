<?php

namespace App\Support;

use App\Models\SiteBrandAsset;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

final class EmailLayout
{
    public const ICONS = ['home', 'marketplace', 'support', 'policies', 'link'];
    public const SOCIAL = ['facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'telegram' => 'Telegram', 'instagram' => 'Instagram', 'x' => 'X'];
    public const SECTIONS = ['header', 'footer'];
    public const LINKS = [
        'home' => ['Home', '/'],
        'marketplace' => ['Marketplace', '/search'],
        'support' => ['Support Center', '/support-center'],
        'policies' => ['Policies', '/policy-center'],
    ];

    public static function key(string $section): string
    {
        if (! in_array($section, self::SECTIONS, true)) {
            throw new \InvalidArgumentException('Unknown email layout section.');
        }

        return 'mail.layout.'.$section;
    }

    public static function defaults(string $section): array
    {
        self::key($section);

        return $section === 'header'
            ? ['name' => (string) config('app.name'), 'tagline' => '', 'background' => '#111f36',
                'color' => '#ff9b51', 'align' => 'left', 'logo' => 'none', 'logo_width' => 160, 'logo_path' => '', 'arrangement' => 'stacked',
                'accent' => '#ff9b51', 'accent_enabled' => false, 'padding' => 25]
            : ['text' => '', 'background' => '#ffffff', 'color' => '#475b76', 'link_color' => '#334f77',
                'align' => 'left', 'links' => ['home'], 'title' => '', 'padding' => 18, 'custom_links' => [], 'navigation_labels' => [], 'social_links' => [],
                'social_names' => true, 'disclaimer' => '', 'signoff' => "Best regards,\nThe Bambodia Team"];
    }

    public static function read(): array
    {
        $keys = array_map(self::key(...), self::SECTIONS);
        $saved = Schema::hasTable('site_settings')
            ? SiteSetting::query()->whereIn('key', $keys)->pluck('value', 'key')->all()
            : [];
        $layout = [];
        foreach (self::SECTIONS as $section) {
            $value = json_decode((string) ($saved[self::key($section)] ?? ''), true);
            $layout[$section] = self::normalize($section, is_array($value) ? $value : []);
        }

        return $layout;
    }

    public static function normalize(string $section, array $value): array
    {
        $defaults = self::defaults($section);
        $result = $defaults;
        foreach (['background', 'color', 'link_color', 'accent'] as $field) {
            if (isset($defaults[$field]) && is_string($value[$field] ?? null)
                && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value[$field])) {
                $result[$field] = $value[$field];
            }
        }
        if (in_array($value['align'] ?? null, ['left', 'center', 'right'], true)) {
            $result['align'] = $value['align'];
        }
        if (is_numeric($value['padding'] ?? null)) {
            $result['padding'] = max(12, min(40, (int) $value['padding']));
        }
        if ($section === 'header') {
            $result['accent_enabled'] = ($value['accent_enabled'] ?? false) === true || ($value['accent_enabled'] ?? null) === '1';
            if (in_array($value['arrangement'] ?? null, ['stacked', 'inline', 'logo_only'], true)) {
                $result['arrangement'] = $value['arrangement'];
            }
            if (is_string($value['logo_path'] ?? null) && preg_match('~\Aemail-branding/[a-f0-9]{48}\.(png|jpg|gif)\z~', $value['logo_path'])) {
                $result['logo_path'] = $value['logo_path'];
            }
            foreach (['name' => 80, 'tagline' => 160] as $field => $max) {
                if (is_string($value[$field] ?? null)) {
                    $result[$field] = mb_substr(trim($value[$field]), 0, $max);
                }
            }
            if ($result['name'] === '') {
                $result['name'] = $defaults['name'];
            }
            if (in_array($value['logo'] ?? null, ['none', 'logo_light', 'logo_dark', 'custom', 'site_icon'], true)) {
                $result['logo'] = $value['logo'];
            }
            if (is_numeric($value['logo_width'] ?? null)) {
                $result['logo_width'] = max(60, min(240, (int) $value['logo_width']));
            }
        } else {
            if (is_string($value['title'] ?? null)) {
                $result['title'] = mb_substr(trim($value['title']), 0, 100);
            }
            if (is_string($value['text'] ?? null)) {
                $result['text'] = mb_substr(trim($value['text']), 0, 600);
            }
            foreach (array_slice(is_array($value['custom_links'] ?? null) ? $value['custom_links'] : [], 0, 6) as $link) {
                if (! is_array($link)) continue;
                $label = $link['label'] ?? null;
                $url = $link['url'] ?? null;
                $icon = $link['icon'] ?? 'link';
                if (! is_string($label) || trim($label) === '' || ! is_string($url) || ! self::validLink($url)) continue;
                $result['custom_links'][] = ['label' => mb_substr(trim($label), 0, 40), 'url' => $url,
                    'icon' => in_array($icon, self::ICONS, true) ? $icon : 'link'];
            }
            foreach (self::LINKS as $key => [$label, $path]) {
                $name = $value['navigation_labels'][$key] ?? null;
                if (is_string($name) && trim($name) !== '') $result['navigation_labels'][$key] = mb_substr(trim($name), 0, 40);
            }
            foreach (self::SOCIAL as $key => $label) {
                $url = $value['social_links'][$key] ?? null;
                if (is_string($url) && str_starts_with($url, 'https://') && self::validLink($url)) $result['social_links'][$key] = $url;
            }
            $result['social_names'] = in_array($value['social_names'] ?? true, [true, 1, '1'], true);
            foreach (['disclaimer' => 1500, 'signoff' => 300] as $field => $max) {
                if (is_string($value[$field] ?? null)) $result[$field] = mb_substr(trim($value[$field]), 0, $max);
            }
            if (is_array($value['links'] ?? null)) {
                $result['links'] = array_values(array_filter(array_keys(self::LINKS),
                    fn (string $key) => $key === 'home' || in_array($key, $value['links'], true)));
            }
        }

        return $result;
    }

    public static function links(array $footer): array
    {
        $links = [];
        foreach ($footer['links'] as $key) {
            [$label, $path] = self::LINKS[$key];
            $links[] = ['label' => $footer['navigation_labels'][$key] ?? $label, 'url' => rtrim(config('app.url'), '/').$path, 'icon' => $key];
        }

        foreach ($footer['custom_links'] ?? [] as $link) {
            if (self::validLink($link['url'])) {
                $links[] = [...$link, 'url' => str_starts_with($link['url'], '/') ? rtrim(config('app.url'), '/').$link['url'] : $link['url']];
            }
        }
        return $links;
    }

    /**
     * Move only a recognized terminal catalog sign-off. Never rewrite saved copy
     * or strip arbitrary customized signatures or formatted message content.
     */
    public static function messageParts(array $copy, array $footer): array
    {
        $body = $copy['body'];
        $html = $copy['body_html'] ?? null;
        $brand = preg_quote((string) config('app.name'), '~');
        $separator = $html ? '(?:\R)+' : '(?:\R){2,}';
        $pattern = '~'.$separator.'Best regards,\h*\RThe (?:'.$brand.'|Bambodia) team\h*\z~iu';
        if (! preg_match($pattern, $body, $match, PREG_OFFSET_CAPTURE)) {
            return [$body, $html, ''];
        }
        $closing = trim($match[0][0]);
        if ($html) {
            // Rich text may contain a different custom closing. Only remove
            // a plain terminal paragraph with the exact recognized text.
            if (! preg_match('~<(p|div)(?:\s[^>]*)?>\s*Best regards,\s*<br\s*/?>\s*The [^<>]+ team\s*</\1>\s*\z~iu', $html, $tail, PREG_OFFSET_CAPTURE)
                || BuilderContent::plainText($tail[0][0]) !== $closing) {
                return [$body, $html, ''];
            }
            $html = rtrim(substr($html, 0, $tail[0][1]));
        }
        return [rtrim(substr($body, 0, $match[0][1])), $html, $footer['signoff'] ?? $closing];
    }

    public static function validLink(string $url): bool
    {
        if (strlen($url) > 500 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return false;
        if (\App\Models\AccountNotification::isLocalTarget($url)) return true;
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && parse_url($url, PHP_URL_USER) === null && parse_url($url, PHP_URL_PASS) === null;
    }

    public static function logoUrl(array $header): ?string
    {
        if ($header['logo'] === 'site_icon') {
            return is_file(public_path('favicon.png')) ? rtrim(config('app.url'), '/').'/favicon.png' : null;
        }
        if ($header['logo'] === 'custom') {
            $path = $header['logo_path'] ?? '';
            return preg_match('~\Aemail-branding/[a-f0-9]{48}\.(png|jpg|gif)\z~', $path)
                && Storage::disk('public')->exists($path)
                ? self::publicUrl($path) : null;
        }
        if ($header['logo'] === 'none' || ! Schema::hasTable('site_brand_assets')) {
            return null;
        }
        $asset = SiteBrandAsset::query()->find($header['logo']);
        if (! $asset || ! in_array($asset->mime_type, ['image/png', 'image/jpeg', 'image/gif'], true)
            || ! Storage::disk('public')->exists($asset->storage_path)) {
            return null;
        }
        return self::publicUrl($asset->storage_path);
    }

    private static function publicUrl(string $path): ?string
    {
        $url = Storage::disk('public')->url($path);
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = rtrim(config('app.url'), '/').$url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)
            ? $url : null;
    }
}
