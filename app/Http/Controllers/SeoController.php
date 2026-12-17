<?php

namespace App\Http\Controllers;

use App\Models\FeatureFlag;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\SiteLanguage;
use App\Support\SeoIndexing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use XMLWriter;

final class SeoController extends Controller
{
    public function robots(): Response
    {
        return response(\App\Support\SeoManager::robotsText(), 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(): Response
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        foreach (\App\Support\SeoCatalog::entries() as $entry) {
            $xml->startElement('url');
            $xml->writeElement('loc', $entry['url']);
            if ($entry['lastmod'] !== null) $xml->writeElement('lastmod', $entry['lastmod']);
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endDocument();
        return response($xml->outputMemory(), 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function missing(Request $request): RedirectResponse
    {
        $target = \App\Support\SeoRedirects::destination('/'.ltrim($request->path(), '/'));
        abort_unless($target !== null, 404);
        return redirect()->to(rtrim(config('app.url'), '/').$target, 301);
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
