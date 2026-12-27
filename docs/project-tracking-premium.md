# Bambodia Premium Project Workspace

## Scope

This is an incremental update to the existing verified-order project tracker, not a separate marketplace or a replica of a proprietary interface. It inherits the existing account and creator workspace routes and theme/typography settings.

- /account/tracking — customer portfolio; /studio/tracking — creator portfolio.
- Overview, list, delivery-stage board, task list, milestone timeline, month calendar and progress report; filtering and pagination remain server-rendered.
- Current matching-order totals and delivery-stage totals are computed from the existing verified-order scope. Deadline checks, the task list, calendar, timeline, report charts and recommendations are intentionally scoped to the current page (up to 12 orders, with scope indicated).
- Order detail keeps delivery, checklist, private chat, attachments, one-time notes, payment, schedule approval, and historical events. Task board uses the existing PATCH action and creator-only rules. Keyboard/touch users use the select-and-save action. Project delivery stages cannot be changed by dragging.
- Project health flags active work with overdue incomplete tasks or an overdue agreed target. Dates are recorded target dates, not fabricated durations, start dates or contract milestones. Delivery acceptance and payment remain separate.
- Development & resources: per-order manually recorded repository, PR, CI, deployment, bug, documentation and site performance links. Reports can record LCP, TBT, TTFB in ms and a 0–100 performance score with a measurement date. Links must use HTTPS; no outbound requests, private provider credentials, automatic deploys, or test runs. Use participant-authorized links only. Creator-only add/status/delete, locked during delivery review and after acceptance, maximum 40 per order. Requests reuse VerifiedTrackingOrder, existing order locks, notifications and audit logging.
- Forest-green scoped styles, deliberate type hierarchy, responsive cards, scroll-contained tables/boards, native progress elements and reduced-motion preferences. New tracker UI strings are in lang/en/tracking.php and lang/km/tracking.php; legacy shared delivery/editor components, user content and catalog titles are unchanged.

## Suggested next actions

Recommendations are local rules based on overdue work, review states and requirements. The workspace does not present these as generative AI. Live GitHub, CI, aaPanel deployment or GTmetrix/SpeedVitals integrations and external AI require a dedicated authorization and privacy design per creator/project. Explicit consent, least-privilege credentials, revocation, provider rate limits, and no automatic production writes should be required. No platform-wide team membership or expanded project access is introduced; existing client/creator authorization is preserved. True Gantt dependencies and project start dates require a separate scheduling model.

## Review and release

1. Review this branch against the latest Phase 7 performance release, not stale main. Do not merge or deploy unrelated open PRs.
2. Run all GitHub Actions checks, including the existing ProjectTrackingWorkspaceTest and browser acceptance. Test authenticated customer, creator and outsider; test new resource forms and access boundaries.
3. On a staging or reconciled production copy, back up the application files and database, apply only the reviewed tracking changes, and run the new additive migration before opening the new detail page. Existing tracking records are untouched. Do not overwrite locally reconciled layout/routes/controller files wholesale; apply reviewed targeted changes to the actual installed version.
4. Verify actual desktop/tablet/mobile in both existing site themes and English/Khmer. Confirm payment, contracts, delivery review, chat, one-time notes, and all other marketplace sections work as before. Roll back the code and migration only if no new reference records would be lost (otherwise retain/export the additive table).
5. Preserve Cloudflare, aaPanel, PHP, web server, authentication and payment configuration. No production deployment by this change.
