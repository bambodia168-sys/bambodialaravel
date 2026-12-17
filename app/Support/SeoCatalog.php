<?php

namespace App\Support;

use App\Models\ContentEntry;
use App\Models\FeatureFlag;
use App\Models\KnowledgeArticle;
use App\Models\LicenseDefinition;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceJob;
use App\Models\MarketplaceListing;
use App\Models\Policy;
use App\Models\SiteLanguage;
use App\Models\SiteSeoPage;
use App\Models\SiteSetting;
use App\Models\User;
use DateTimeInterface;

final class SeoCatalog
{
    public static function entries(): array
    {
        // All entries are known public routes, not an enumeration of web routes
        // or database rows. Use the same publication gates as the storefront.
        $locale = SiteSetting::setting('site.default_locale');
        if (! in_array($locale, SiteLanguage::activeCodes(), true)) {
            $locale = 'en';
        }
        $pages = SiteSeoPage::query()->where('is_active', true)
            ->whereIn('locale', array_unique([$locale, 'en']))
            ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
            ->get();

        $entries = [];
        $defaultRobots = SiteSetting::setting('seo.default_robots');
        $add = function (string $path, string $query = '', ?DateTimeInterface $updated = null) use ($pages, $locale, $defaultRobots, &$entries): void {
            if (count($entries) >= 50000) return;
            $key = $path.($query === '' ? '' : '?'.$query);
            $override = SeoIndexing::overrideFor($pages, $key, $locale);
            $url = SeoIndexing::absolute($path, $query);
            if (($override ? ($override->is_indexable ? 'index,follow' : 'noindex,nofollow') : $defaultRobots) !== 'index,follow'
                || ($override?->canonical_url && $override->canonical_url !== $url)) return;
            $entries[$url] = ['url'=>$url, 'key'=>$key, 'lastmod'=>$updated?->format(DATE_ATOM)];
        };

        foreach (['/', '/blog', '/jobs', '/creators', '/support-center', '/policy-center'] as $path) {
            $add($path);
        }

        if (FeatureFlag::isEnabled('marketplace_search')) {
            $add('/search');
            foreach (MarketplaceListing::TYPES as $type) {
                $add('/search', 'type='.$type);
            }
            foreach (MarketplaceCategory::query()->where('is_active', true)
                ->whereIn('type', MarketplaceListing::TYPES)
                ->whereHas('listings', fn ($q) => $q->publiclyAvailable())
                ->select(['id', 'type', 'public_id'])->lazyById(500) as $category) {
                $add('/search', http_build_query([
                    'type' => $category->type, 'category' => $category->public_id,
                ], '', '&', PHP_QUERY_RFC3986));
            }
        }

        foreach (MarketplaceListing::query()->publiclyAvailable()
            ->select(['id', 'type', 'public_id', 'slug', 'title', 'updated_at'])->lazyById(500) as $listing) {
            if (! PreviewContentReview::isPreviewTitle($listing->title)) {
                $add('/'.$listing->type, '='.$listing->public_id.'-'.$listing->slug, $listing->updated_at);
            }
        }
        foreach (MarketplaceJob::query()->where('status', 'published')
            ->select(['id', 'public_id', 'slug', 'title', 'updated_at'])->lazyById(500) as $job) {
            if (! PreviewContentReview::isPreviewTitle($job->title)) {
                $add('/jobs/'.$job->public_id.'-'.$job->slug, '', $job->updated_at);
            }
        }
        foreach (ContentEntry::query()->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->select(['id', 'public_id', 'slug', 'updated_at'])->lazyById(500) as $entry) {
            $add('/'.$entry->public_id.'_'.$entry->slug, '', $entry->updated_at);
        }
        foreach (KnowledgeArticle::query()->where('status', 'published')
            ->select(['id', 'public_code', 'slug', 'updated_at'])->lazyById(500) as $article) {
            $add('/support-center/articles/'.$article->public_code.'-'.$article->slug, '', $article->updated_at);
        }
        foreach (Policy::query()->where('status', 'published')
            ->select(['id', 'public_code', 'slug', 'updated_at'])->lazyById(500) as $policy) {
            $add('/policies/'.$policy->public_code.'-'.$policy->slug, '', $policy->updated_at);
        }
        foreach (LicenseDefinition::query()->where('status', 'active')
            ->select(['id', 'public_id', 'slug', 'updated_at'])->lazyById(500) as $license) {
            $add('/licenses', '='.$license->public_id.'-'.$license->slug, $license->updated_at);
        }
        foreach (User::query()->discoverableCreator(includeAdministratorProfiles: true)
            ->select(['id', 'public_id'])->lazyById(500) as $creator) {
            $add('/creators/'.$creator->public_id);
        }

        return array_values($entries);
    }
}
