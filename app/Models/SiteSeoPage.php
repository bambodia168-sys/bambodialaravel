<?php

namespace App\Models;

use App\Http\Middleware\SetLocale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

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
        $path = self::publicPath($request);
        $key = \App\Support\SeoIndexing::key($request);
        $pages = self::query()->whereIn('path', array_unique([$key, $path]))
            ->where('is_active', true)->whereIn('locale', array_unique([app()->getLocale(), 'en']))->get();
        return \App\Support\SeoIndexing::overrideFor($pages, $key, app()->getLocale());
    }
}
