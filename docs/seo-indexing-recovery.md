# Search Console indexing recovery

## Indexing guidance

Cart, OAuth, password recovery and authenticated workspaces are not public search content. Their noindex directives should remain in place. Old discovery paths should redirect only when an equivalent current page exists.

## Application-side repair

- Serve root `/robots.txt` and `/sitemap.xml` from the application; both use the configured APP_URL origin.
- Generate sitemap entries for public routes and eligible published records, honoring active SEO overrides and the default indexing policy. Exclude preview-marker listings/jobs, drafts, private account routes, authentication, carts and signed links. Sitemap is a single document limited to 50,000 URLs; split into a sitemap index before the marketplace reaches that limit.
- Preserve the identity query (`?=123456789-slug`) for listing and active-license canonicals. Preserve meaningful discovery filters and page numbers, strip UI-only parameters, and canonicalize old policy detail URLs to their current reference path.
- Permanently redirect known legacy marketplace type routes and unambiguous active category slugs to the corresponding current discovery route. Unmatched/ambiguous old categories remain 404 rather than redirecting to unrelated content. Old sorting/view options are not carried into the canonical redirect.
- Preserve language prefixes and protect private routes in every locale. Keyword/price-range searches are noindex and remain crawlable. Existing explicit global/per-page noindex controls are respected. Language-specific alternate sitemap/hreflang should be introduced only once language content and URLs are reviewed for true equivalent translations.

## Release checklist

1. Confirm production APP_URL is `https://bambodia.com`; review backup and hosting configuration before deployment. Review Dashboard → SEO settings for intentional noindex overrides; never globally overwrite them.
2. Run `php artisan test --filter=SearchEngineIndexingTest` and the standard quality suite on a staging environment with PHP, XMLWriter, database and frontend build prerequisites.
3. Back up and deploy this change through the existing release procedure; clear/rebuild route/config/view caches as appropriate for the installation.
4. Verify `https://bambodia.com/robots.txt` and `https://bambodia.com/sitemap.xml` return HTTP 200 with the expected text/XML; verify canonical URL, meta robots and status on public detail links and legacy routes. Check the actual HTTP response headers too; a host/CDN-injected X-Robots-Tag can override otherwise indexable HTML.
5. In Google Search Console submit the verified sitemap URL, inspect representative current public listing and category URLs, and request recrawl as appropriate. Validate duplicate/404 issues only after the relevant redirects are live. Leave intentional private-route exclusions alone.
6. Check the 5xx report independently. The domain-level property covers www and legacy studio/support/developer/marketplace subdomains; configure DNS, TLS and permanent redirects only for confirmed retired hostnames and equivalent destinations. This source change does not modify DNS, edge configuration, or production server settings.

An indexed URL count is not itself proof of quality; valid alternates, redirects and intentionally excluded pages need not be indexed. Google determines actual recrawl and indexing timing.
