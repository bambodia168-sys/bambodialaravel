# Homepage payload optimization — December 2026

## Baseline (supplied reports)

- GTmetrix Seattle: performance 73%, structure 89%, LCP 2.1 s, TBT 72 ms,
  TTFB 676 ms, CLS 0, 2.98 MB and 65 requests, fully loaded 5.6 s.
- SpeedVitals US mobile: performance 75%, LCP/FCP 3.2 s, TBT 348 ms,
  TTFB 1.3 s, CLS 0, 4.3 MB and 53 requests, fully loaded 27.9 s.
- Largest source of transfer weight: 4 MB of images, including a 1.34 MB
  avatar and multiple oversized marketplace previews. LCP is a text heading,
  not an image; no speculative image preload is added.

## Scope

- Continue the existing authorized preview-variant pipeline with a bounded,
  rotating cursor. Skipped and failed assets no longer permanently starve
  later media. Existing originals and access controls are untouched.
- Prepare private 256-pixel maximum WebP avatar thumbnails in a bounded
  background task. The thumbnail route checks the current creator's public
  visibility and source existence, and uses private/no-store responses.
  Unsupported image formats and unprepared thumbnails retain the original URL.
- Group consecutive marketplace and homepage stylesheet imports via Vite,
  preserving their order and retaining original source CSS files.
- Delay optional Plyr imports for inline offscreen videos until near the
  viewport or user interaction. Native controls and dialog behavior remain.
- No Cloudflare security changes, shared HTML caching, payment/cart changes,
  migrations, deletion of user assets or modifications to downloadable files.

## Approval and verification gates

Before production deployment, build and run the full existing CI suite, including:

```bash
npm run build
node --test tests/Unit/deferred-player.test.mjs
php artisan test --filter='HomepagePayloadOptimizationTest|AdvancedPublicPerformanceTest|PublicPerformanceTest|ProfileAvatarTest|AutomationRunMonitorTest|VideoPlayerSettingsTest'
php artisan test
```

Review the changed Blade layouts on mobile, tablet and desktop, in both themes.
Verify guest and signed-in navigation, marketplace cards, creator visibility,
cart and checkout entry, video playback/recovery and existing preview access.
No real payment or customer data should be used by acceptance tests.

Only after explicit deployment approval, back up the previous release and
deploy the built artifact through the existing aaPanel release procedure.
Verify PHP GD has WebP encoding support and the scheduler runs with the same
filesystem access as the web application. Run the new/pre-existing bounded
backfills as the app's service user (never root) to warm derivatives, checking
each command's generated/current/skipped/failed counts:

```bash
php artisan performance:prepare-previews --limit=50 --seconds=90
php artisan performance:prepare-avatars --limit=50 --seconds=60
php artisan performance:report
```

Repeat bounded backfill runs as needed while the scheduler continues work;
verify representative card requests select a smaller variant and private
preview requests remain denied. If no variants appear, investigate scheduler,
codec, source and storage permissions; do not relax access controls.

Compare a fresh GTmetrix Seattle and SpeedVitals US mobile report with the
same browser/throttling settings. Aim for LCP <= 2.5 s, TBT <= 200 ms,
TTFB <= 800 ms, performance >= 90% and a materially smaller page payload
while retaining zero unnecessary layout shifts. These are targets, not
guaranteed performance scores. Keep Cloudflare bot protection enabled.


## Follow-up: published listing previews still pending media review

The post-deployment HARs identified 12 original 1920×1080 images already
publicly accessible through published listing feature/product-cover links.
The approved-only scheduler correctly skipped all of them. The follow-up
makes the private derivative pipeline eligible for pending assets only while
those existing publication links qualify. It retains both the controller's
authorization and original-object existence check; no route access rules,
review status, storage visibility or original objects change. Rejected,
unlinked and draft-only pending assets remain ineligible. A pending derivative
is revalidated on each responsive-width request, so removing a listing's
published status cannot leave a derivative publicly available.

The existing bounded command and private storage layout are reused; the
cursor namespace is advanced so newly eligible assets are scanned immediately.
Run the same bounded command as the application's service user, confirm
the media status remains pending, and compare original vs selected responsive
width transfers. Re-run the two external benchmarks after verification.

## Phase 3 — origin reads and initial render

The December 26 mobile SpeedVitals run transferred 418.5 KiB but still reported 1.5 s TTFB and 3.4 s text LCP. Cloudflare reported 19 ms edge / 1481 ms origin; the main stylesheet finished at about 3.17 s. The next pass shares only fixed presentation/SEO settings and branding reads within the existing GET/HEAD request memo, does not persist results, and reuses the controller's homepage search flag for navigation. Homepage card candidates select only card fields instead of large descriptions and galleries. Hidden header logos use native lazy loading, and badge animation setup runs after the initial frame with a bounded fallback, maintaining readiness even for offscreen cards. Security, HTML caching, sessions, publication checks, review status and private media serving stay unchanged. Compare matched mobile runs and origin timings after deployment; geographic network latency and Cloudflare security overhead remain outside these changes.
