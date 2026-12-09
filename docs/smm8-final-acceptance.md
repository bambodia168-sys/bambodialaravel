# SMM.8 — Final repository reconciliation preparation

Accepted 2026-12-09 by the project administrator. Repository-only preparation; not a deployment or merge authorization.

- Accepted application: `319ec5bbfc6baf02c496e3cf1e0a6a3c8b718d37`
- Target operational release: `feature/mcp-phase6a-operational-read-20261203`
- Target baseline: `f72fb24a5df5f218b2bdb92a2351f87e3b2d7142` (merged PR #218, Short Links table).
- Common ancestor: `a9370e056da9452962e6506a1ada002767d1e1fc`.
- Backend CI: [48232996378](https://github.com/bambodia168-sys/bambodialaravel/actions/runs/48232996378), 46/46 tests, 610 accepted assertions.
- Browser CI: [48232996394](https://github.com/bambodia168-sys/bambodialaravel/actions/runs/48232996394), four Chromium desktop/mobile light/dark scenarios. [Retained artifact](https://github.com/bambodia168-sys/bambodialaravel/actions/runs/48232996394/artifacts/16250184156).
- SMM.7.19 production: 3/3 PASS; HTTP before/after 200; recovery `/var/backups/bambodia-smm719-d62ekvtx`. Environment changes, migrations and provider requests: none, per operator output.
- SMM.7.20: administrator explicitly accepted 6/6 manual checks (sidebar fit, SVG controls, transparent controls, live media preview, saved text/URLs/destinations, light/dark).
- Scope: 44 candidate paths and 14 release-only paths with no overlap. Preserve the release tree and integrate exact accepted candidate blobs, without new runtime edits.
- Preserve Telegram listing-level media eligibility, both publishing formats, Facebook, LinkedIn, short links, scheduler, publications, credentials, pending approvals and MCP. Production customizations remain outside this repository-only operation.
- Operator history remains on its existing branch; production recovery packages remain in place.
- Reuse accepted evidence. Do not rerun completed tests, deploy, migrate, send provider requests or merge the target without separate authorization. Required GitHub merge conditions must still be checked.

## Accepted candidate blob manifest

`9a611afedd8ebaa957f7344f2314ed05d3531159`  `.github/workflows/smm710-listing-attachment-browser.yml`

`2f49548db9753e8a5300f493fad0ab4f9dc6d3f4`  `.github/workflows/telegram-listing-acceptance.yml`

`3c3dc20286422c83ce81b99e931fcd2bacf28e3e`  `app/Http/Controllers/Dashboard/SocialMediaController.php`

`62b4dcd802cbbee55c829191bba1e2f6db1044e5`  `app/Http/Controllers/Dashboard/SocialMediaPublicationController.php`

`5e50b3db627320d93ebeb5ed24f1a2afdf239a15`  `app/Http/Controllers/Dashboard/TelegramComposerController.php`

`22ce07ecb00187bda62b53ab5190645112d9526d`  `app/Http/Controllers/Dashboard/TelegramListingController.php`

`7b8b5f44416558dc2ebe851c23e2372a42956869`  `app/Models/SocialMediaPage.php`

`1066fb3a0e5b392a846e600c70d6073bd9262d1f`  `app/Support/SocialMedia/ListingContent.php`

`2d3a3073886272a458b5d5ff6cacf6feae8a05c2`  `app/Support/SocialMedia/ListingDraftAttachment.php`

`768479711b0c13fcf8d3dee6a2af81a5b74bdff9`  `app/Support/SocialMedia/ListingPostText.php`

`9aa18f0c55829a03ab2f4e118e30511c29ee7ac6`  `app/Support/SocialMedia/ProviderPublisher.php`

`37a422258d50abb595ed71b417a25f863b62a7fd`  `app/Support/SocialMedia/PublicationBatch.php`

`f40ef301180d6ea7f60eb77260c4a56390b7c0f4`  `app/Support/SocialMedia/PublicationWorker.php`

`fa5385825b019c17ba73a3e53de121e451d1a491`  `app/Support/SocialMedia/TelegramListingMedia.php`

`7f9d4b08c17615c794496a93b83022e2dad0ba64`  `app/Support/SocialMedia/TelegramListingPublisher.php`

`68cee867a0907934101a25d9812321f6dc89d597`  `config/telegram_listings.php`

`d256175b52da6245e53feedca72f7db9701344e2`  `database/migrations/2026_12_08_120000_create_telegram_listing_publications.php`

`6751ae59c31108713720539a03c6dcef4314de26`  `docs/smm710-listing-attachments.md`

`e267c4016d432b72448e6b37f793b893a5fc8b8b`  `docs/smm712-listing-formatting.md`

`ae20570f7e12ba7092a7e167ae387224654b6cca`  `docs/smm714-listing-media-policy.md`

`ded437d06b66897e986060ec06275182297be5c6`  `docs/smm716-telegram-display.md`

`122a5086694c23adb1af0b9bc16e926074041b6f`  `docs/smm76-telegram-media.md`

`269d86fbe95d71e66329086f61b5248d542a01d1`  `docs/smm77-telegram-composer.md`

`8936ac936994ee56e45e50c0da5987e398f21c21`  `docs/telegram-listings.md`

`98a267c843a235e976e2908beed54c9dcf26b526`  `public/js/social-media-composer.js`

`5ece44fa0a301ad0c43afab87171dddf23a1b491`  `resources/views/components/social-provider-icon.blade.php`

`6766d30dac4ef86a4c441f400e929fa25fe553f9`  `resources/views/dashboard/social-media/attachment-sidebar.blade.php`

`486f2b74c1905db3f6eed8432958c053e1fc9a04`  `resources/views/dashboard/social-media/compose.blade.php`

`0b410d67d5845309013eaa96a2c8d0fef6794726`  `resources/views/dashboard/social-media/form.blade.php`

`0789042ee426af4612a27d056e89dbe9b39f9263`  `resources/views/dashboard/social-media/listing-media.blade.php`

`8b17136fb85d24fb35b331717e28d57af323b9de`  `resources/views/dashboard/social-media/listings.blade.php`

`3e203b75fa2e0be7fde5746309d12ac2ed3e2165`  `resources/views/dashboard/social-media/pages.blade.php`

`1c5a1528b3d2d28dd61127cc27c02c9aa2a4b422`  `resources/views/dashboard/social-media/preview.blade.php`

`5495a765d0e99625e99bc2d8668f4ddcd7408caa`  `resources/views/dashboard/social-media/styles.blade.php`

`202b769b109051282b5c2f9e074b0bde9cda531a`  `resources/views/dashboard/social-media/telegram-listing.blade.php`

`1e0a01e9c57ce0bb972c5e1a03f5c838d211e75e`  `routes/social-media.php`

`0a2f2d24b54b976ae8c9d75889b15638f0df7d3c`  `tests/Feature/SocialMediaListingAttachmentTest.php`

`e6a857730203c73e90130b064fb9a50bc44930d7`  `tests/Feature/SocialMediaListingFormattingTest.php`

`96d4e62672dfcc7697a25c4addc492e24f87f360`  `tests/Feature/SocialMediaPreviewInterfaceTest.php`

`9e8a11536d7c2362d07841b9266fb3839e64e10d`  `tests/Feature/TelegramComposerTest.php`

`e90f2464834a82496adddf14a80a54607136a089`  `tests/Feature/TelegramListingMediaTest.php`

`c532c7516c9efe1363caf6481d0b89efb778345d`  `tests/Feature/TelegramListingTest.php`

`53d5b9272e7727ae29b91acc13356bb9bc81cadb`  `tests/browser/smm710-listing-photo-seed.php`

`11287ee3c9de290ba9e430935e4fc1dcc6373643`  `tests/browser/smm710-listing-photo.mjs`
