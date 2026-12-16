# EMAIL.3 — Business event integration preparation

Status: preparation only; no runtime changes or activation authorized by this record.
Accepted parent: 848cfb04517e8b1fa6b41db0a4e8c7f33c0195e9, PR #225, [operator acceptance](https://github.com/bambodia168-sys/bambodialaravel/pull/225#issuecomment-7609088610).
Accepted evidence: CI 5/5, 690 tests, 12,327 assertions, 20 live fingerprints, 149/149 multipart renderings, 76/76 disconnected guards, manual 8/8. Laravel 13.46.0 and MCP 1.4.0 live; audited production-specific dependency lock, routes, saved branding and settings preserved. Recovery /var/backups/bambodia/email2c.um57iv7C. Do not rerun accepted EMAIL.2C tests solely for preparation; no merge, deployment, production mutation, or real email.

## EMAIL.3A — Orders and payment transitions
Use existing EmailOutbox and existing transactions; no parallel notification system.

| Template | Verified source | Integration boundary |
|---|---|---|
| commerce.order.created | CommerceOrderController::place | Queue buyer notice only on actual new awaiting_payment order; exclude free completed checkout and idempotent request replay. Stable order identity. |
| commerce.order.cancelled | CommerceOrderController::cancel | Inside actual transition, never when already cancelled or open payment blocks cancellation. |
| commerce.payment.pending | CommercePaymentController::submit | Capture actual persisted manual_review payment attempt, buyer only, attempt identity. Never claim paid. |
| commerce.payment.review_requested | CommercePaymentController::submit | Same persisted attempt; select only active authorized finance reviewers under real review permission and buyer/seller exclusion. Confirm reviewer selection before connection. No payment proof attachments or bank data. |
| commerce.payment.expired | CommercePaymentController::reconcile | Actual locked checkout_open to expired transition only, stable attempt identity, no cancellation or failure claim. |

Existing receipt, seller purchase, approved/rejected payment, refund confirmation and reminder flows remain intact. No additional paid notification by default. Reuse existing order routes (account.orders.show / dashboard.orders.show), preserve authorization and test route resolver against actual recipient-specific path. Where recipient access or record is missing, do not queue misleading messages. Preserve current outbox dedupe; use transactional enqueue at committed business-transition boundary (rollback must remove outbox row); no SMTP inside transaction.

## EMAIL.3B — License and support lifecycle
Verified ProductLicenseLifecycle::activate/changeDomain/status/upgrade/rotate and ProductLicenseSupport::request/review. Use durable ProductLicenseEvent ID or support request ID/decision as dedupe identity; avoid deduping separate legitimate activations or rotations. Keep existing in-app notifications and legacy template preference/copy.

| Template | Condition |
|---|---|
| license.activated | Never include raw license key. |
| license.suspended | Route one status event to one dedicated template; preserve legacy customization fallback. |
| license.resumed | Actual suspended-to-active transition. |
| license.revoked | Permanent revocation. |
| license.upgraded | Tier upgrade, not support renewal. |
| license.key.rotated | No key in email. |
| license.domain.changed | Actual permitted change; no invented approval request. |
| license.support.submitted | Existing license.support.requested remains reviewer notification. |
| license.support.approved | Approval extends support, not license expiry. |
| license.support.rejected | Never claim refund. |

Map domain.activated only to actual new or reactivated domain, not an existing active idempotent return. Domain change is pending replacement, not proof of activation; adapt copy accordingly. License status action activate means resume from suspension, distinct from domain activation. For legacy status.changed and support.reviewed, choose exactly one email per recipient/event; if existing custom copy or enable/disable preference would be bypassed, retain legacy behavior until explicit opt-in to the specific replacement. Do not send raw keys, key prefixes, private paths, activation credentials, or review reasons. Use account.licenses.index. No license permissions or support term semantics changed.

## Deferred until verified
- commerce.payment.failed: Do not infer failure from exception, timeout, checkout_open or expiry; require verified terminal gateway failure.
- commerce.refund.requested: Confirm durable refund request workflow before activation.
- commerce.refund.decision: Retain commerce.refund.confirmed for settled refund; distinguish approval from actual money returned.
- commerce.invoice.issued: Verify actual issuance and invoice ID; receipt is not invoice.
- commerce.invoice.voided: Verified void only, not deletion.
- commerce.invoice.payment_due: Only where invoice is payable, still outstanding, and reminder scheduler exists.
- license.support.expiring: Exclude lifetime/revoked licenses; revalidate at send.
- license.support.expired: License may still be active.
Invoice files are absent from this exact EMAIL.2C tree; separately reconcile invoice release and dedicated invoice outbox/authorization before wiring anything. Do not duplicate invoice PDFs or dedicated delivery messages; receipt is not invoice. No new refund request/terminal failure workflow invented. Support expiration requires separate scheduler/revalidation design. Existing commerce.delivery.delayed producer remains unverified.

## Acceptance and scope
- Keep all 149 keys and existing settings; newly wired templates default off, and unverified ones remain disconnected. Connection changes must be explicit per event and covered by tests; no bulk enabling.
- Test successful transitions, replay/concurrency, rollback, disabled templates, wrong recipient/unauthorized reviewer, invalid paths and no sensitive payload. Existing buyer/seller settlement, license status and receipt behavior preserved. Test actual event routes and samples; never fabricate identifiers. Adapt existing EMAIL.2C action resolver only as required.
- New targeted tests use fake mail / isolated DB. Full CI once for completed implementation candidate, not for this documentation-only preparation. Deployment and live activation only after separate authorization/acceptance.
- No changes to production dependencies, migrations, branding, SMTP, MCP, or unrelated business logic.

Next implementation: EMAIL.3A, then EMAIL.3B. Invoice reconciliation and deferred events only when evidence supports them.
