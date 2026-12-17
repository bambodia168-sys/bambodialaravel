<?php

namespace App\Support;

use App\Http\Middleware\SetLocale;
use App\Models\SiteSeoPage;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class SeoIndexing
{
    // Explicitly distinguish public editorial/discovery routes from account,
    // payment, receipt, signed-link, media and administrative routes. Checking a
    // path prefix alone misses localized and new authenticated routes.
    private const PUBLIC_ROUTES = [
        'home', 'creators.index', 'creators.show', 'blog', 'content.show',
        'jobs', 'jobs.show', 'license.show', 'support', 'support.article.show',
        'policy-center', 'policy.show', 'policy.reference.show',
        'marketplace.search', 'marketplace.product', 'marketplace.project',
        'marketplace.service', 'marketplace.freelance',
    ];

    private const QUERY_DETAIL_ROUTES = [
        'license.show', 'marketplace.product', 'marketplace.project',
        'marketplace.service', 'marketplace.freelance',
    ];

    // Keep content-changing discovery filters and pagination; discard UI-only
    // sort, view, columns and campaign parameters from canonical URLs.
    private const DISCOVERY_PARAMS = [
        'marketplace.search' => ['type', 'category', 'q', 'min_price', 'max_price', 'page'],
        'jobs' => ['category', 'client', 'q', 'page'],
        'creators.index' => ['q', 'page'],
        'creators.show' => ['page'],
        'blog' => ['category', 'page'],
        'support' => ['category', 'q', 'page'],
        'policy-center' => ['q', 'page'],
    ];

    public static function routeName(Request $request): string
    {
        return preg_replace('/^localized\.[^.]+\./', '', $request->route()?->getName() ?? '');
    }

    public static function isPublicRoute(Request $request): bool
    {
        return in_array(self::routeName($request), self::PUBLIC_ROUTES, true);
    }

    public static function pathLocale(Request $request): ?string
    {
        $segment = $request->segment(1);

        return in_array($segment, SetLocale::SUPPORTED, true) ? $segment : null;
    }

    public static function absolute(string $path, string $query = '', ?string $locale = null): string
    {
        // APP_URL is the configured site origin, not a caller-supplied Host.
        $path = '/'.ltrim($path, '/');
        if ($locale !== null) {
            $path = '/'.$locale.($path === '/' ? '' : $path);
        }

        return rtrim(config('app.url'), '/').$path.($query === '' ? '' : '?'.$query);
    }

    public static function canonical(Request $request, ?string $canonicalPath = null): string
    {
        $name = self::routeName($request);
        $path = $canonicalPath ?: SiteSeoPage::publicPath($request);
        $locale = self::pathLocale($request);
        $raw = (string) $request->server('QUERY_STRING', '');

        // These controllers require the entire raw query to identify a single
        // listing/license. url()->current() drops it and points to a 404.
        if (in_array($name, self::QUERY_DETAIL_ROUTES, true)
            && preg_match('/^=\d{9}-[a-z0-9-]+$/D', $raw) === 1) {
            return self::absolute($path, $raw, $locale);
        }

        $params = [];
        foreach (self::DISCOVERY_PARAMS[$name] ?? [] as $key) {
            $value = $request->query($key);
            if (! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            if ($key === 'page' && (! ctype_digit((string) $value) || (int) $value <= 1)) {
                continue;
            }
            $params[$key] = $value;
        }

        return self::absolute($path, http_build_query($params, '', '&', PHP_QUERY_RFC3986), $locale);
    }

    public static function robots(Request $request, ?SiteSeoPage $page, bool $preview = false): string
    {
        if (! self::isPublicRoute($request) || $preview) {
            return 'noindex,nofollow';
        }

        $configured = self::configuredRobots($page);
        if ($configured !== 'index,follow') {
            return $configured;
        }

        // Keyword and price-range result sets are useful to visitors but create
        // unbounded, low-value search result pages for crawlers.
        foreach (['q', 'min_price', 'max_price'] as $param) {
            if (in_array($param, self::DISCOVERY_PARAMS[self::routeName($request)] ?? [], true)
                && $request->filled($param)) {
                return 'noindex,follow';
            }
        }

        return $configured;
    }

    public static function configuredRobots(?SiteSeoPage $page): string
    {
        return $page
            ? ($page->is_indexable ? 'index,follow' : 'noindex,nofollow')
            : SiteSetting::setting('seo.default_robots');
    }

    public static function description(?string $value): string
    {
        return Str::limit(Str::squish(strip_tags((string) $value)), 155);
    }
}
