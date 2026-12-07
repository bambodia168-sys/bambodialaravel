# SMM.5.5.1 — Native short-link foundation

Additive foundation on PR #217's pinned candidate `3db6e3c23460bffc9dd13a36bcf84c59a596f8c7`.

- Both `SHORT_LINK_CREATION_ENABLED` and `SHORT_LINK_REDIRECT_ENABLED` default to false. Creation also requires the existing Social Media Manager capability and feature flag. Redirects are independent of creation and manager availability.
- The public route is `GET /s/{code}` (also HEAD), returns a temporary redirect, and accepts only stored active records. It never retrieves remote content or proxies requests.
- Exact URLs are reused per creator and tracking choice; codes are random lowercase alphanumeric, database-unique. No URL normalization changes the destination query or fragment.
- External destinations are opt-in by exact host via comma-separated `SHORT_LINK_EXTERNAL_HOSTS`; no wildcard, IP literal, credentials or explicit port. Removing an external host blocks redirects to it as well. The redirect service does not guarantee third-party content safety or control subsequent third-party redirects. Only share public, non-sensitive URLs.
- Tracking is opt-in and counts GET requests only; it is not unique human traffic and may include provider crawlers. No IP or user agent is persisted by this feature.
- No existing post, publication, approval fingerprint, provider, scheduler, MCP definition or credentials are changed by the foundation.
- SMM.5.3.3 manual acceptance (10/10) is user-reported, not rerun here.

Targeted acceptance: `php artisan test --filter=ShortLinkFoundationTest` against an isolated test database, never the production database. The next phase must preserve existing approval fingerprints for legacy posts and bind the final shortened publishing text to new approvals before scheduling. Provider preview behavior requires separate authorized verification.

Do not deploy, migrate production, merge PR #217, or publish test posts under this phase.
