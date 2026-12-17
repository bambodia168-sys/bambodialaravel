<?php

namespace App\Support;

use App\Http\Middleware\SetLocale;
use App\Models\SiteSetting;
use Illuminate\Http\Request;

final class SeoRedirects
{
    private const PREFIX = 'seo.redirect.';

    public static function key(string $source): string
    {
        return self::PREFIX.hash('sha256', $source);
    }

    public static function sourceAllowed(string $source): bool
    {
        if (strlen($source) > 180 || ! preg_match('~^/[a-z0-9_-]+(?:/[a-z0-9_-]+)*$~D', $source)) return false;
        $first = explode('/', ltrim($source, '/'))[0];
        if (in_array($first, [...SetLocale::SUPPORTED, 'dashboard','account','admin','api','auth','login','register','logout','forgot-password','reset-password','creator','studio','developer','storage','build','installer','checkout','cart','orders','payment','payments','receipt','receipts','download','downloads','license','media','support','tickets','oauth','mcp','up'], true)) return false;
        try {
            $route = app('router')->getRoutes()->match(Request::create($source,'GET'));
            return $route->isFallback;
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
            return true;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
    }

    public static function rules(): array
    {
        return SiteSetting::query()->where('key', 'like', self::PREFIX.'%')->orderBy('key')->get()
            ->map(fn ($row) => json_decode((string) $row->value, true))
            ->filter(fn ($rule) => is_array($rule) && isset($rule['source'], $rule['target']))
            ->sortBy('source')->values()->all();
    }

    public static function destination(string $source): ?string
    {
        if (! self::sourceAllowed($source)) return null;
        $raw = SiteSetting::query()->whereKey(self::key($source))->value('value');
        if (! $raw) return null;
        $rule = json_decode($raw, true);
        if (! is_array($rule) || ($rule['source'] ?? null) !== $source || ! is_string($rule['target'] ?? null)) return null;
        // The destination must still be a published, indexable canonical URL.
        return in_array($rule['target'], array_column(SeoCatalog::entries(), 'key'), true) ? $rule['target'] : null;
    }
}
