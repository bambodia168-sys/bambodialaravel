# UI.01 — Final acceptance and repository reconciliation

Date: 2026-12-10 (Asia/Phnom_Penh).

Status: production deployment and manual acceptance PASS; repository integration pending separate authorization. This record supersedes the earlier draft-only workflow description in docs/ui01-hero-background.md. No application changes are made by this record.

## Exact accepted sources and evidence

- Release branch: feature/mcp-phase6a-operational-read-20261203.
- Verified release baseline: 1524a045ffd8351d49afeb58ec0b89fbc490470a.
- Accepted application candidate: d6623fcbd027b90fc6bf3ee6ae9c74736769f611.
- Feature branch: feature/ui01-hero-background-manager-20261209.
- Source comparison: eight commits ahead, zero behind; 17 UI.01 files only (11 application files, five test/workflow files and one documentation file).
- Backend targeted CI: https://github.com/bambodia168-sys/bambodialaravel/actions/runs/48459677166 — completed, success; 16 tests, 232 assertions.
- Browser CI: https://github.com/bambodia168-sys/bambodialaravel/actions/runs/48459677069 — completed, success; four desktop/mobile light/dark scenarios.
- Browser artifact: https://github.com/bambodia168-sys/bambodialaravel/actions/runs/48459677069/artifacts/16361080992 — availability verified, not expired; retained original evidence, not rerun.
- Production operator: 22a4f36a5df1ef643a49b1a9deec20bd4862be6d; blob e5476ef0f146576961f3ba7e150ba53b9f2ed174.
- Production recovery: /var/backups/bambodia-ui0115-1lz37s14.
- Production terminal evidence supplied by administrator: authenticated blobs 13/13, previous manifests 3/3, candidate files 7/7, PHP 1/1, Blade 4/4, CSS/JS origin/public PASS, original light/dark backgrounds 2/2, default effects disabled 2/2, origin and public live palettes 2/2 each, existing settings/routes preserved, UI0115_DEPLOYMENT=PASS.
- Final manual acceptance explicitly confirmed by administrator, including remaining Digital waves, animation start/stop, and disable/restore checks. Screenshots show successful Save Live, theme-aware admin layout, and Khmer-inspired ornaments on light/dark public homepages. Continuous motion is supported by browser tests and administrator confirmation, not inferred from still screenshots.

## Accepted functionality

Eight theme-aware presets, solid and custom gradient backgrounds, optimized WebP with existing Media Library, independent light/dark settings, responsive positioning, overlays, optional animation, global settings table and form layout, single Save Live action, and optional Ambient light / Digital waves / Khmer-inspired ornament with Enable/Disable. Existing animation switch controls decorative motion; reduced-motion preference respected. Effects default to disabled for legacy settings; currently published administrator choices must remain untouched. Existing draft/publication endpoints remain compatible internally. Restore defaults loads recommended settings into the editor; Save Live applies them.

## Scope (17 accepted source paths)

- .github/workflows/ui01-hero-background-acceptance.yml
- .github/workflows/ui01-hero-background-browser.yml
- app/Http/Controllers/Dashboard/HomeHeroBackgroundController.php
- app/Support/HomeHeroBackground.php
- docs/ui01-hero-background.md
- public/css/home-hero-background-admin.css
- public/css/home-hero-background.css
- public/js/home-hero-background.js
- resources/views/dashboard/hero-background.blade.php
- resources/views/dashboard/site-settings.blade.php
- resources/views/home.blade.php
- resources/views/home/hero-background.blade.php
- resources/views/home/hero-effects.blade.php
- routes/web.php
- tests/Feature/HomeHeroBackgroundTest.php
- tests/browser/ui01-hero-seed.php
- tests/browser/ui01-hero.mjs

The preparation commit adds only this record on top of the accepted candidate. No SMM, MCP, settings, production-only customization, media, environment, database, or live source mutation. The existing production homepage differs locally from repository source; accepted incremental production patches preserved those differences. Repository integration is not a production deployment or permission to replace those local files.

## Integration boundary

No fresh test execution requested. Broad pull-request workflows automatically run on PR creation, so no PR is opened in this preparation step. Retain original CI evidence. Before final integration, verify exact release baseline, reconciliation head, required branch/ruleset conditions, and accepted source identity. Obtain separate final integration authorization. No redeploy, migration, redesign, provider request, publication, or test rerun.
