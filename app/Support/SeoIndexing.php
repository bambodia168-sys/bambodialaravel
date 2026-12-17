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

    /** Database override keys use the canonical public identity, without locale. */
    public static function key(Request $request): string
    {
        $canonical = self::canonical($request);
        $query = parse_url($canonical, PHP_URL_QUERY);
        return SiteSeoPage::publicPath($request).($query !== null ? '?'.$query : '');
    }

    public static function overrideFor($pages, string $key, string $locale): ?SiteSeoPage
    {
        $path = explode('?', $key, 2)[0];
        foreach (array_unique([$key, $path]) as $candidate) {
            $matches = $pages->filter(fn ($page) => $page->path === $candidate && $page->is_active);
            $page = $matches->firstWhere('locale', $locale);
            if ($page) return $page;
            if ($path !== '/' && ($page = $matches->firstWhere('locale', 'en'))) return $page;
        }

        return null;
    }

    /** Recognize only approved public routes and canonical query syntax. */
    public static function validOverrideKey(string $key): bool
    {
        if (strlen($key) > 180 || ! preg_match('~^/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]*(?:\?[a-zA-Z0-9_=&%-]+)?$~D', $key)) return false;
        $path = explode('?', $key, 2)[0];
        if (in_array(explode('/', ltrim($path, '/'))[0], SetLocale::SUPPORTED, true)) return false;
        try {
            $request = Request::create($key, 'GET');
            $route = app('router')->getRoutes()->match($request);
            $request->setRouteResolver(fn () => $route);
            if (! self::isPublicRoute($request)) return false;
            return self::key($request) === $key;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return false;
        }
    }

    public static function alternates(Request $request, string $canonical, string $robots): array
    {
        if ($robots !== 'index,follow' || ! SiteSetting::enabled('seo.hreflang') || ! self::isPublicRoute($request)) return [];
        $key = self::key($request);
        [$path, $query] = array_pad(explode('?', $key, 2), 2, '');
        // Never annotate arbitrary filtered/paginated searches or conflicting canonicals.
        if ($query !== '' && ! preg_match('/^type=(product|project|service|freelance)(?:&category=[0-9]+)?$/D', $query)
            && ! preg_match('/^=[0-9]{9}-[a-z0-9-]+$/D', $query)) return [];
        if ($canonical !== self::absolute($path, $query, self::pathLocale($request))) return [];
        $active = \App\Models\SiteLanguage::activeCodes();
        $pages = SiteSeoPage::query()->whereIn('path', array_unique([$key, $path]))->where('is_active', true)->get();
        $result = [];
        $isDiscovery = in_array(self::routeName($request), ['home','marketplace.search','jobs','blog','creators.index','support','policy-center'], true);
        // Content/detail pages are annotated only with explicit translated metadata.
        foreach ($active as $lang) {
            if (! $isDiscovery && ! $pages->contains(fn ($page) => $page->path === $key && $page->locale === $lang)) continue;
            $url = self::absolute($path, $query, $lang);
            $override = self::overrideFor($pages, $key, $lang);
            if (self::configuredRobots($override) === 'index,follow' && (! $override?->canonical_url || $override->canonical_url === $url)) {
                $result[$lang] = $url;
            }
        }
        $default = SiteSetting::setting('site.default_locale');
        $default = in_array($default, $active, true) ? $default : 'en';
        $defaultOverride = self::overrideFor($pages, $key, $default);
        $defaultUrl = self::absolute($path, $query);
        if (self::configuredRobots($defaultOverride) === 'index,follow'
            && (! $defaultOverride?->canonical_url || $defaultOverride->canonical_url === $defaultUrl)) $result['x-default'] = $defaultUrl;
        return count($result) > 1 && in_array($canonical, $result, true) ? $result : [];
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
