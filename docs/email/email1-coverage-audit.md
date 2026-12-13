# EMAIL.1 — Email template and event coverage audit

Baseline: `c1db97f9798cdd0e9291fb943d5a1a697c2b9f48` (main). Review only; no runtime changes.

## Findings

- 73 distinct existing keys (24 explicit, 49 generated). Default switches describe source defaults, not production database overrides. Two notification events deliberately excluded (verification sent and policy updated).
- producer_verified: 62; required_direct: 1; scheduled: 5; workflow_required: 2; campaign: 2; producer_unverified: 1. Producer verified means an inspected call site exists, not a live delivery guarantee. One unresolved key: commerce.delivery.delayed. Retain it; confirm its producer in exact deployed source before changing it. Full dynamic/indirect path exhaustiveness and live delivery are not established.
- 76 proposed unique keys: existing_transition_missing_email: 19; needs_workflow_verification: 8; needs_scheduler: 2; workflow_required: 18; existing_transition_specialization: 29. These are planning keys, not added to runtime catalog. 32 are conditional specializations of a legacy key, not additional mail for the same event.

## Source boundaries

- Actual order states: awaiting_payment, completed, refunded, cancelled (MarketplaceOrder). Payment transitions: starting, checkout_open, manual_review, rejected, expired, paid (CommercePaymentStart/Controller). Receipt + seller sale already represent confirmed payment; commerce.payment.approved represents purchase ready. Do not create a second paid mail. Distinguish payment attempt expiry, proof rejection, terminal failure, refund and fulfillment. Gateway failure needs verified terminal source.
- Invoice files were not identified in the pinned main tree; check any deployed-only invoice implementation and exact source baseline before integration. Never infer invoice issuance from receipts.
- ProductLicenseLifecycle handles activation, domain change, suspension/resumption, revocation, upgrade, rotation; ProductLicenseSupport handles actual support renewal. Lifetime support does not renew. Existing review request/reviewed keys preserved. Support expiry is not license expiry.
- CreatorApplicationController and CreatorReviewController implement submission and approved/rejected decisions. FreelancerResume supports editing and visibility only; separate freelancer/resume approvals not established. JobBoard decisions are shortlisted/declined, not contract acceptance. Contract and inquiry notifications already exist; specialize only if routing remains one-per-recipient/event.
- ManualAccountReview supports verified/revoked; document review explicitly not stored here. Full KYC document workflow and staff/admin approval queues must be verified or built separately. UserManager creates active accounts and updates roles/status; do not represent this as approval.
- SupportTicket states open, pending, in_progress, resolved, closed. SupportController creates and handles replies; dashboard assigns, replies and changes status. Do not invent escalation or satisfaction workflow. Do not include raw private ticket contents or attachments/credentials.
- Password reset uses Laravel Password broker outside registry; preserve token and expiry and required transport. CheckoutVerification uses required template directly. Outbox skips inactive recipients; account suspension security notices require a deliberate policy rather than weakening global guard. Existing admin security alerts are not customer login alerts.

## Preservation and implementation gates

1. Keep all 73 keys and database override rows; no rename/delete/reset. Keep EmailOutbox, EmailDelivery deduplication, campaign consent, scheduler, mail transport, MCP and notifications intact. No production changes or sends.
2. Use event transition + persisted record/event ID + recipient as stable deduplication key. Queue transactionally with accepted transition, not polling/page views. Check recipient authorization, revalidate stale reminders. One event/recipient mail; legacy key customizations and enabled state must be honored by specialized routes; never silently enable a disabled template. Required verification/reset cannot be disabled. Use explicit compatibility routing and tests before activating.
3. Existing generic notification templates need professional copy and safe allowlisted variables. Keep HTML/text parity, approved brand and private authenticated action URLs. Never include raw credentials, keys, KYC files, private chat bodies or tokens except required signed authentication action link. Preserve queue history and existing SMTP.
4. Distinguish enabled state, connected status, required and workflow required in the UI; do not confuse default enable flag with delivery. No new workflow dependencies in EMAIL.1.
5. EMAIL.2: resolve the remaining delivery-delayed producer and verify the invoice baseline, draft content and coverage tests; then integrate verified transitions in small batches. Do not activate unimplemented workflows. Verify source/producer/recipient/transition and legacy mapping for each new key before implementation. No CI rerun of already deployed changes for this docs-only audit; future runtime changes require targeted acceptance.

See `email-template-coverage.json` for all keys, source pointers, default states and proposed event routing. Paths using controller names are under app/Http/Controllers; Support, Notifications and Models are under app/.

## Additional confirmed call sites

The JSON records verified marketplace publication template overrides (one notification maps to the published template rather than sending both), service delivery decisions, tracking tasks and scheduling, Stripe full refunds, entitlement grant/revoke, private detail comments, privacy response, creator badge and profile-link updates. No proof of a delivery-delayed producer was obtained; preserve the existing key. Source-level coverage: 72/73 classified with source or explicit workflow-required state; 1 unresolved. No claim about actual SMTP delivery or live overrides.
