<?php

namespace App\Support;

use App\Models\SiteBrandAsset;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

final class EmailLayout
{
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
                'align' => 'left', 'links' => ['home'], 'title' => '', 'padding' => 18];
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
            $links[] = ['label' => $label, 'url' => rtrim(config('app.url'), '/').$path];
        }

        return $links;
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
