# MCP Phase 7A — Social Media Manager foundation

Baseline: 6d4eb1e362cddbfddbb740c90662a27861e662cd. Existing connected registry: 57 definitions (connector inventory); target: 67, not yet active.

The repository contains the native SocialMediaController, SocialMediaPublicationController, PublicationBatch, SocialMediaPage/Post/Publication models and existing provider worker. Native confirmation requires accepted confirmation plus current password, checks capability, fingerprints, future Cambodia time (90-day ceiling), connection visibility, expiry, provider flags, and locks. Telegram is publish-now only and excluded from this module.

Phase 7A adds a ten-contract catalogue, three unregistered READ handlers and synthetic feature tests. It does not change the controller registry, OAuth scopes, configuration, migrations or existing source files. READ is restricted to active super administrators with explicit read authorization and manager capability; post reads are owner-only; personal destinations are never shared; credentials, provider identifiers, storage paths, processing state and approval hashes are not serialized. Existing shared organization destination visibility is preserved. No provider calls.

Next gates:
1. Reconcile the actual production controller/57-definition baseline with a read-only fingerprint; use staged controller integration, not assumptions about repository controller availability.
2. Extract reusable draft mutation service from the native controller with the existing validation, media snapshot/rights policy, locking, versioning and audit events. Require scoped write authorization and durable idempotency; no direct publishing.
3. Implement read-only schedule preview and server-issued, short-lived actor/operation/content/time-bound approval references, with native password-confirmed authorization through dashboard; no passwords through MCP. Revalidate on use, expiry and replay. Native password gate must not be bypassed.
4. Refactor shared PublicationBatch validation safely; schedule only future Cambodia timestamps (90 days), reject unsupported providers and expired tokens, preserve worker and feature flags. Atomic bulk scheduling (up to 30 drafts, distinct IDs, deterministic locking, all-or-nothing), explicit confirmation, durable replay protection, no publish-now path. Separate captions use separate drafts. Reschedule/cancel only unclaimed future batches, with current approval, ownership and exact state binding. No provider requests during scheduling.
5. Test authorization, draft/media policy, time and stale state, approval replay, concurrency, rollback, no-provider-effects, and preserve exact 57 definitions; activate only after separate authorization.

No production changes, migrations, credentials, posts, or scheduling activation in Phase 7A. Proposed contracts remain internal until respective handlers and authorization gates pass.
