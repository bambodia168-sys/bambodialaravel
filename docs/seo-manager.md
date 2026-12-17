# SEO Manager

Open **Administration → SEO Settings**. The existing URL and admin authorization remain unchanged.

- General: global fallback title, description, social settings and public indexing defaults.
- Page SEO: canonical path (including query-specific marketplace identities), locale-specific metadata, active/indexable controls, live search and link-card previews. Leave custom canonical blank for automatic self-canonical.
- Social: current fallback image and metadata, existing language-specific image uploads through Site Identity.
- Structured data: public, indexable organization/website, product, service, blog article and breadcrumb JSON-LD; no fabricated reviews or availability.
- XML sitemap: the dashboard and public endpoint use the same publication/canonical gates. No Google indexing claim is inferred from local inventory.
- Robots: safe selected-crawler controls; Google Search discovery and the sitemap remain allowed. noindex protections remain independent.
- Redirects: exact unmatched public paths, HTTP 301 to a currently indexable canonical URL; no external redirect, no override of existing routes, no private endpoints or chains. Managed records use the existing site_settings table and audit events.
- Languages: enabled-language hreflang on discovery pages and explicit localized detail metadata; no conflicting canonicals or noindex alternates.
- Audit: configuration checks, not an external crawler; duplicate configured title/description, invalid keys, missing overrides, canonical and noindex review.
- Google Search Console: optional read-only service account, real analytics (last 28 completed days with a 3-day lag), top pages, submitted sitemap status, URL inspection for sitemap URLs. No aggregate Page Indexing report API is assumed.

## Connect Search Console

Enable Search Console API in a Google Cloud project and create a dedicated service account. Grant its email access to the verified site property in Search Console: Settings > Users and permissions. Use the minimum permission Google supports for the required read-only reports. Install the JSON service account key in a private server-only directory (not public, not in source control), readable by the Laravel runtime. Configure:

```
SEARCH_CONSOLE_CREDENTIALS=/absolute/private/service-account.json
SEARCH_CONSOLE_PROPERTY=sc-domain:bambodia.com
```

Refresh the Laravel configuration cache if used. The application requests only the webmasters.readonly scope; credentials are not accepted in dashboard forms. The optional integration does not affect public SEO if unconfigured or unavailable. Do not reuse social-login credentials. Rotate any exposed key immediately.

No database schema migration or frontend package build is necessary. Clear compiled Blade views and route caches upon release.
