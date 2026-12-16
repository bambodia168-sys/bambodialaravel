# EMAIL.3C.1 — Invoice business-event integration source audit

## Accepted parent and invariants
EMAIL parent b13c13f6a820660017ad3187ff0ec3be14c256d0, PR #229 manual 5/5 and PR #228 manual 12/12 accepted. Retain 697 tests / 12,635 assertions, 20 live UI fingerprints, 15 disabled templates, 149 template keys (61 disconnected), existing saved email settings and audited dependencies. Preserve reconciled production CommerceOrderController blob 37df5866fb9f7184c020719072b98fe699229f0c. Do not redeploy, repeat completed tests, merge, migrate production, enable templates or send mail.

## Repository split (verified against pinned sources)
The EMAIL parent returns 404 for MarketplaceInvoice model/controller, native issuance, void, PDF and delivery services, policy and lifecycle config; its routes/web.php has no invoice references and its three invoice templates are disconnected. The separately accepted operational-read invoice candidate 4e9d09d83b125e9943fc5a0a0d9d693f9f180372 contains native invoice sources, including the same four core invoice blobs as 4bb83ae89b88700b7aa5319801e1e420ed515e2b. The latter's issuance/void services and delivery worker were reviewed. These are repository findings, not verification of current production. The two source families have different routes/web.php, routes/console.php and EmailOutbox.php. Do not copy entire files/branches or assume that one contains the other's customizations.

## Existing lifecycle and delivery constraints
- MarketplaceInvoice status set: draft, discarded, issued, void. Recipient is the buyer; participant-scoped policy checks order and sealed identity. Invoice is not a receipt or payment confirmation.
- InvoiceLifecycleService::issue locks the source, validates confirmation/version/request ID, persists sealed snapshot, status, audit and original PDF intent in a transaction. Replays return before new side effects.
- InvoiceVoidService::void checks eligibility and sealed history, persists void state/audit and void PDF intent in a transaction. Preserve permanent history and replay protection.
- InvoicePdfService handles private original/void PDF intents; it does not send mail.
- InvoiceDeliveryService is a separate explicit-confirmation queue (delivery.original / delivery.void), with bound recipient, revision, document hash, cooldown, idempotency, worker flags and uncertain handoff quarantine. Do not route it into generic retry, bypass confirmation or duplicate delivery. InvoiceDeliveryCopy supports en/km/zh/th/vi and secure authenticated detail links without sensitive content or attachments.
- Native delivery uses fixed PlatformEmail copy and a direct authorized link; it does not automatically use the generic email catalog's three disconnected keys.

## Decisions and gates
1. Run read-only live fingerprint inventory; compare native and email source families, retaining protected production reconciliations. Do not print credentials, customer data, invoice records or flags' values. No application bootstrap or worker invocation.
2. Reconcile exact live-native issuance, void, policy, routes, delivery and email outbox APIs in an isolated development candidate. Do not wholesale replace either branch or create a second invoice subsystem. If unmatched, inspect exact source differences via authorized safe operator workflow.
3. Consider commerce.invoice.issued and commerce.invoice.voided only after durable eligible transitions and only if explicit delivery authorization/duplicate suppression remain intact. Prefer reuse of native delivery service and its locale-aware fixed copy fallback for any authorized template specialization. No implicit delivery, no new automatic send from issue/void, no PDF-ready duplicate template, no retroactive replay or backfill.
4. commerce.invoice.payment_due remains disconnected until a payable, outstanding invoice/reminder scheduler and send-time eligibility are verified and separately accepted. A due_on field alone is not proof.
5. Planned isolated tests: participant scoping; default-off; rollback and replay; explicit confirmation/recipient/artifact binding; stale/void state; uncertain handoff quarantine; locale fallback; HTML/plain rendering and secure account links; no payment mutations; no actual mail. Preserve prior evidence, do not rerun completed tests for this documentation-only audit.
6. No runtime hooks, template connections, config changes, migrations or production deployments in this audit increment. Implementation gate: live fingerprint reconciliation and safe delivery design review. A new runtime candidate/PR is required after this gate.

Reference source: 4e9d09d83b125e9943fc5a0a0d9d693f9f180372; earlier audited invoice source 4bb83ae89b88700b7aa5319801e1e420ed515e2b. The script in support/operator/email3c-source-audit.sh performs a static, read-only file inventory only.
