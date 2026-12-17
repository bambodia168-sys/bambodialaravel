<?php

namespace App\Support;

use App\Models\SiteLanguage;
use App\Models\SiteSeoPage;
use App\Models\SiteSetting;
use Illuminate\Support\Str;

final class SeoManager
{
    public const TABS = [
        'general' => 'General SEO', 'pages' => 'Page SEO & previews',
        'social' => 'Social SEO', 'schema' => 'Structured data',
        'sitemap' => 'XML sitemap', 'robots' => 'Robots.txt',
        'redirects' => 'Redirect manager', 'languages' => 'Multilingual SEO',
        'console' => 'Search Console', 'audit' => 'SEO audit',
    ];

    public const PRIORITY_PAGES = [
        '/' => 'Homepage', '/search' => 'Explore marketplace',
        '/search?type=product' => 'Digital products', '/search?type=project' => 'Projects',
        '/search?type=service' => 'Services', '/search?type=freelance' => 'Freelancers',
        '/jobs' => 'Jobs', '/creators' => 'Creators', '/blog' => 'Blog',
        '/support-center' => 'Support Center', '/policy-center' => 'Policy Center',
    ];

    public static function robotsText(): string
    {
        $robots = "User-agent: *\nAllow: /\n\n";
        if (SiteSetting::enabled('seo.block_ai_crawlers')) {
            foreach (['GPTBot', 'ClaudeBot', 'Google-Extended'] as $bot) {
                $robots .= "User-agent: {$bot}\nDisallow: /\n\n";
            }
        }
        return $robots.'Sitemap: '.SeoIndexing::absolute('/sitemap.xml')."\n";
    }

    public static function audit(array $entries): array
    {
        $issues = [];
        $add = function (string $severity, string $page, string $message) use (&$issues): void {
            $issues[] = compact('severity', 'page', 'message');
        };
        $pages = SiteSeoPage::query()->where('is_active', true)->get();
        $keys = array_column($entries, 'key');
        $active = SiteLanguage::activeCodes();
        $locale = SiteSetting::setting('site.default_locale');
        if (SiteSetting::setting('seo.default_robots') !== 'index,follow') {
            $add('High', 'Global', 'Public default indexing is disabled. Only explicitly indexable overrides can appear in the sitemap.');
        }
        if ($entries === []) $add('High', 'Sitemap', 'No indexable canonical URLs are in the sitemap.');
        foreach ($pages as $page) {
            $label = $page->path.' ('.$page->locale.')';
            if (! SeoIndexing::validOverrideKey($page->path)) $add('High', $label, 'Override does not resolve to an approved canonical public route.');
            if (! in_array($page->locale, $active, true)) $add('Review', $label, 'Language is disabled.');
            if (! $page->is_indexable) $add('Info', $label, 'Intentional noindex override. Review only if this page should appear in search.');
            if ($page->is_indexable && $page->locale === $locale && ! in_array($page->path, $keys, true)) {
                $add('Review', $label, 'Not in the generated sitemap; check publication gates, canonical override or discovery filters.');
            }
            if (trim($page->title) === '' || trim($page->description) === '') $add('High', $label, 'Missing SEO title or description.');
            if (Str::length($page->title) > 65) $add('Review', $label, 'SEO title is longer than 65 characters; search engines may truncate or rewrite it.');
            if (Str::length($page->description) > 170 || Str::length($page->description) < 50) $add('Review', $label, 'Review description length and relevance.');
            if ($page->canonical_url && $page->canonical_url !== SeoIndexing::absolute($page->path)) {
                $add('Review', $label, 'Custom canonical differs from the default public URL. Verify this is intentional.');
            }
        }
        foreach (['title','description'] as $field) {
            foreach ($pages->groupBy(fn ($page) => $page->locale.'|'.Str::lower(Str::squish($page->{$field}))) as $group) {
                if ($group->count() > 1) $add('Review', $group->pluck('path')->implode(', '), 'Duplicate configured SEO '.$field.' in the same language.');
            }
        }
        foreach (self::PRIORITY_PAGES as $key => $label) {
            if (in_array($key, $keys, true) && ! $pages->contains(fn ($page) => $page->path === $key && $page->locale === $locale)) {
                $add('Info', $key, $label.' uses generated or default metadata; consider a tailored override.');
            }
        }
        if (SiteSetting::setting('seo.default_og_image') === '') {
            $add('Info', 'Social', 'A shared brand image is used as fallback. Configure a custom social preview if desired.');
        }
        return $issues;
    }
}
