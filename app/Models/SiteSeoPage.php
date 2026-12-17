<?php

namespace App\Models;

use App\Http\Middleware\SetLocale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Collection;
use App\Support\RequestReadMemo;

final class SiteSeoPage extends Model
{
    protected $fillable = [
        'path', 'locale', 'title', 'description', 'keywords', 'canonical_url',
        'og_image_url', 'is_indexable', 'is_active', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['is_indexable' => 'boolean', 'is_active' => 'boolean'];
    }

    public static function publicPath(Request $request): string
    {
        $path = '/'.ltrim($request->path(), '/');
        $segments = explode('/', trim($path, '/'));
        if (in_array($segments[0] ?? '', SetLocale::SUPPORTED, true)) {
            array_shift($segments);
            $path = '/'.implode('/', $segments);
        }
        return $path === '//' ? '/' : (rtrim($path, '/') ?: '/');
    }

    public static function forRequest(Request $request): ?self
    {
        $key = \App\Support\SeoIndexing::key($request);
        return \App\Support\SeoIndexing::overrideFor(self::activeForKey($key), $key, app()->getLocale());
    }

    /** At most one bounded read for the page's metadata and its language alternates. */
    public static function activeForKey(string $key): Collection
    {
        return RequestReadMemo::remember(self::class.':'.$key, fn () => self::query()
            ->whereIn('path', array_unique([$key, explode('?', $key, 2)[0]]))
            ->where('is_active', true)->get());
    }
}
