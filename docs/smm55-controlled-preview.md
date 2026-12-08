# SMM.5.5.5 — Controlled preview preparation (not deployment authorization)

## Pinned inputs and retained evidence

- Accepted short-link source and QA: 7ff8579312f3f6b32e863c868364be98f02e1bcd; workflow 47843033834, job 146711414318, 31/31 tests, 347 assertions, PHP 21/21, JS 3/3, compiled Blade, two-session MySQL lock and Chromium 4/4 PASS.
- Original browser artifact 16070527533, SHA-256 c22660f329a166abf6d4223b75b8ee9fb33e70f4aeb2e888430d8bc3af93e1d9; GitHub retention expires December 14, 2026. Retain original ZIP separately; do not replace evidence.
- Newer PR #217 pin: 4e2bd858d7d72eff74273f0a95f1de28ad325333. Original PR and short-link branches remain untouched.
- Reconciled source: 4953dcdf1f84b3a03a6745199b08bc51aedd1fe1. Three overlapping files combine the original short-link snapshot/approval gates with the newer shared 45 MiB member video ceiling (or lower configured cap), media rejection messages and connection checks. The other four upstream changes are carried over, including both regression suites and documentation. A new fake-provider video test exercises coexistence.
- Runtime manifest: support/smm55-preview-runtime.manifest, 24 paths (22 non-migration files and two additive migrations). Git blob hashes compare against the newer PR source, not an asserted live-host baseline. No Vite rebuild or dependency change is in this delta.

## Before any authorized preview

1. Require successful reconciliation CI for the pinned runtime blobs. Preserve existing workflow evidence and all prior assertions. Check that PR #217 has not advanced beyond the pinned baseline; if it has, review the actual delta, not blindly overwrite.
2. Use a separate localhost-only preview application and disposable database with fixture accounts, distinct storage, cache, sessions and no real credentials. No real provider requests, worker or scheduled tasks; disable live publication and OAuth in that isolated instance. Do not clone production data or .env. This is the preferred first preview.
3. If a later, explicitly authorized live-host preview is requested, compare every current file against the manifest baseline (or a separately verified runtime baseline); reject unexpected existing NEW paths, modified files, symlinks and drift. Verify the destination tree and schema, existing migration records, PHP compatibility and adequate backup space. Do not assume the repository pin matches installed runtime. Backup original files, permissions, ownership, attributes and relevant schema/data, and securely retain original environment settings without exposing secrets. Check for active/imminent publications and arrange a safe maintenance boundary only if separately authorized. No scheduler, credential, MCP, Nginx or PHP configuration changes are included.
4. Verify source blobs at the immutable application pin. Stage only listed paths. Do not copy the test scripts, CI, documentation, vendor, .env or unrelated application files. Existing Vite assets are retained. No live installation or activation is authorized by this document.

## Additive schema plan

In order, apply only the following migrations in the isolated preview first, after confirming the database identity and empty/new schema state for the short-link additions:
- database/migrations/2026_12_07_180000_create_short_links_table.php — creates short_links, unique code and owner/destination/tracking identity.
- database/migrations/2026_12_07_190000_add_shortened_content_to_social_media_posts.php — adds nullable publishing_body and default-false shorten_urls; existing posts remain original.

Both feature flags default false. In isolated fixture preview only, set SHORT_LINK_CREATION_ENABLED=true and SHORT_LINK_REDIRECT_ENABLED=true; approved external hosts remain empty unless an explicit fixture host is required. Do not change live flags, existing social-media flags or production settings in this phase.

## Minimal manual preview checklist

- Short Links submenu and page; light/dark and mobile layout, including floating navigation versus copy status.
- Create a fixture link, reuse it, copy and search, follow the local redirect without external provider traffic.
- Manual and automatic shortening, original text retained, exact saved shortened preview, restore original URLs.
- Verify unshared link disable/restore and protected saved-post links; never disable externally shared links.
- Review a fixture LinkedIn video with metadata above the former 20 MiB ceiling and below the configured limit; confirm correct rejection over the new limit. Do not upload or publish a real video or post.

## Rollback policy (instructions only)

- Isolated preview: stop its local server and discard only the dedicated disposable database/worktree after retaining evidence. Never remove a live directory or database.
- For any future authorized live preview rollback, first disable new link creation if needed, preserving redirect availability for already issued links. Before reverting code, ensure no shortened content, issued short links, or dependent scheduled/processing/published records exist, and that no publication is in flight. If any such records exist or links may already have been shared, STOP: do not revert to a legacy publisher that could invalidate approval hashes or send original content, and do not disable public redirects. Retain compatible code/schema and use a forward correction or a separately approved data-preserving rollback.
- If rollback is safe and separately approved, restore only the exact backed-up runtime files and remove only newly added files verified against the candidate; retain the newer video baseline. Verify restored hashes, syntax and read-only functionality. Prefer retaining unused additive tables/columns; do not run a general migrate:rollback, destructive down migrations, or restore an old database over current records. Any destructive schema removal needs a separate review/authorization and proof of no dependent data.
- Do not reset credentials, provider records, scheduler, MCP definitions, or replay any publication. Never run this plan as a deployment script.

## Remaining limits

Isolated CI verifies payloads with fake providers; actual Facebook/LinkedIn link-card rendering and real large-video upload are outside this phase. Production runtime baseline and readiness are not established by repository inspection. No production action, merge, migration or publication is authorized.
