<?php

namespace App\Http\Controllers;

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
use App\Support\PreviewContentReview;
use App\Support\SeoIndexing;
use DateTimeInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use XMLWriter;

final class SeoController extends Controller
{
    public function robots(): Response
    {
        return response("User-agent: *\nAllow: /\n\nSitemap: ".SeoIndexing::absolute('/sitemap.xml')."\n", 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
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
            ->get()->groupBy('path');

        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $count = 0;

        $add = function (string $path, string $query = '', ?DateTimeInterface $updated = null) use ($pages, $locale, $xml, &$count): void {
            // Sitemap protocol allows up to 50,000 URLs in a single file.
            if ($count >= 50000) {
                return;
            }
            $override = $pages->get($path)?->first();
            if ($path === '/' && $override && $override->locale !== $locale) {
                $override = null;
            }
            $url = SeoIndexing::absolute($path, $query);
            if (SeoIndexing::configuredRobots($override) !== 'index,follow'
                || ($override?->canonical_url && $override->canonical_url !== $url)) {
                return;
            }

            $xml->startElement('url');
            $xml->writeElement('loc', $url);
            if ($updated !== null) {
                $xml->writeElement('lastmod', $updated->format(DATE_ATOM));
            }
            $xml->endElement();
            $count++;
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

        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function legacyIndex(Request $request): RedirectResponse
    {
        return $this->legacyRedirect($request, []);
    }

    public function legacyType(Request $request, string $type): RedirectResponse
    {
        $type = match ($type) {
            'products' => 'product',
            'projects' => 'project',
            'services' => 'service',
            'freelance', 'freelancers' => 'freelance',
            default => abort(404),
        };

        return $this->legacyRedirect($request, ['type' => $type]);
    }

    public function legacyCategory(Request $request, string $slug): RedirectResponse
    {
        $matches = MarketplaceCategory::query()->where('is_active', true)
            ->whereIn('type', MarketplaceListing::TYPES)->where('slug', $slug)
            ->limit(2)->get(['type', 'public_id']);
        // Only redirect where the old slug maps unambiguously to real content.
        abort_unless($matches->count() === 1, 404);
        $category = $matches->first();

        return $this->legacyRedirect($request, ['type' => $category->type, 'category' => $category->public_id]);
    }

    private function legacyRedirect(Request $request, array $params): RedirectResponse
    {
        abort_unless(FeatureFlag::isEnabled('marketplace_search'), 404);
        $locale = SeoIndexing::pathLocale($request);
        $oldLanguage = $request->query('lang');
        if ($locale === null && is_string($oldLanguage)
            && in_array($oldLanguage, SiteLanguage::activeCodes(), true)) {
            $locale = $oldLanguage === 'en' ? null : $oldLanguage;
        }

        return redirect()->to(SeoIndexing::absolute('/search', http_build_query(
            $params, '', '&', PHP_QUERY_RFC3986
        ), $locale), 301);
    }
}
