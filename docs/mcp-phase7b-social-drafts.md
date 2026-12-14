# MCP Phase 7B — Draft mutations

Phase 7A exact source d3d58aabddd15aeb9e3313d864f1d969a1cef692 passed 3 tests, 36 assertions in workflow 48814416605. Phase 7B is isolated and unregistered. Existing 57 registry definitions, native controller, worker and scheduler are untouched.

Draft create/update require independent default-off MCP_SOCIAL_DRAFT_ENABLED, native manager flag, active super admin and write scope, rechecked under actor lock. Owner-only unpublished version-matched updates serialize with native post locks. Omitted destinations/media retain; explicit empty arrays clear. Native PostLinkShortener draft attributes and existing audit events reused. No publication dispatch.

Approved rights-cleared site-managed Media Library assets only, public IDs, local/R2 read, private immutable local snapshots, four photos or one MP4. Native format, size and dimension constraints plus exact recorded size; deliberately stricter ownership and rights requirements than dashboard. Explicit replacement keeps old files for duplicate safety. Failed transaction cleans unreferenced new snapshots; uncertain outcomes retain files. No arbitrary URLs or paths.

Additive ledger migration not applied to production. Actor lock and unique actor/key hash serialize replay. Operation and normalized inputs bind keys. Same request returns original receipt (not current post state); changed payload rejects. No publication or provider requests. Ledger retention review, MySQL contention and controller fingerprint/scope acceptance required before activation. No schedule/preview/reschedule/cancel handlers yet. No deployment, merge or live setting changes.

Initial branch-creation workflow 48814450952 failed because Phase 7B files did not exist yet; full candidate supersedes this preparatory run.
