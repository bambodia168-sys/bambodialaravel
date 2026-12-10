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
                'color' => '#ff9b51', 'align' => 'left', 'logo' => 'none', 'logo_width' => 160]
            : ['text' => '', 'background' => '#ffffff', 'color' => '#475b76', 'link_color' => '#334f77',
                'align' => 'left', 'links' => ['home']];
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
        foreach (['background', 'color', 'link_color'] as $field) {
            if (isset($defaults[$field]) && is_string($value[$field] ?? null)
                && preg_match('/\A#[0-9a-fA-F]{6}\z/', $value[$field])) {
                $result[$field] = $value[$field];
            }
        }
        if (in_array($value['align'] ?? null, ['left', 'center', 'right'], true)) {
            $result['align'] = $value['align'];
        }
        if ($section === 'header') {
            foreach (['name' => 80, 'tagline' => 160] as $field => $max) {
                if (is_string($value[$field] ?? null)) {
                    $result[$field] = mb_substr(trim($value[$field]), 0, $max);
                }
            }
            if ($result['name'] === '') {
                $result['name'] = $defaults['name'];
            }
            if (in_array($value['logo'] ?? null, ['none', 'logo_light', 'logo_dark'], true)) {
                $result['logo'] = $value['logo'];
            }
            if (is_numeric($value['logo_width'] ?? null)) {
                $result['logo_width'] = max(60, min(240, (int) $value['logo_width']));
            }
        } else {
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
        if ($header['logo'] === 'none' || ! Schema::hasTable('site_brand_assets')) {
            return null;
        }
        $asset = SiteBrandAsset::query()->find($header['logo']);
        if (! $asset || ! in_array($asset->mime_type, ['image/png', 'image/jpeg', 'image/gif'], true)
            || ! Storage::disk('public')->exists($asset->storage_path)) {
            return null;
        }
        $url = Storage::disk('public')->url($asset->storage_path);
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = rtrim(config('app.url'), '/').$url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)
            ? $url : null;
    }
}
