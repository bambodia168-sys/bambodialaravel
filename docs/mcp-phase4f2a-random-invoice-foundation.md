# Phase 4F.2A — Random invoice number and lifecycle schema foundation

Compatibility baseline: fe0293d18f10472b1b94aead5c155024de420fbc (Phase 4E). No change to the 45 MCP definitions, native draft service, commerce/payment/receipt routes, existing invoice schema or audit events. No new routes, jobs, or lifecycle endpoints. Do not deploy this branch.

## Numbering decision

Use lowercase inv- followed by exactly ten decimal digits, first digit 1–9. Example (synthetic): inv-8361925047. The 9-billion-value namespace is global and non-sequential; random_int provides uniform CSPRNG selection. A permanent unique reservation for number and invoice ID prevents collisions, including across independent issuances. Check historical assigned invoice numbers too. Retry only unique conflicts (maximum 32 candidates); entropy failure, invalid candidates, DB errors, or exhaustion fail closed. No counter, year, wrap, or fallback. Numbers are identifiers, never authorization secrets.

Reservation is a low-level internal primitive, not an issuance endpoint. In 4F.2B, authorize and lock participants, source order/payments, invoice and items in the accepted Phase 4E order; then reserve, seal snapshot, set number and issued state, append native/MCP audit + operation ledger and outbox, all inside ONE transaction. No standalone reservation commit, no number allocation in preview, and no legacy or bypass issuance writer. A failed enclosing transaction removes its unissued reservation. A committed reservation must never be recycled, including after void. The current primitive cannot enforce the future caller's entire transaction contract; 4F.2B integration is a mandatory gate.

## Additive schema

- marketplace_invoice_number_reservations: one number per invoice, unique global number, append-only.
- marketplace_invoice_snapshots: one sealed encrypted canonical JSON payload and plaintext SHA-256 per reservation, versioned. No renderer or snapshot business serializer implemented yet.
- marketplace_invoice_documents: immutable original/void artifact metadata, one per kind per snapshot. Private storage and content checksum; actual storage and download deferred.
- marketplace_invoice_voids: immutable one-per-snapshot void reason (encrypted), actor and timestamp. No void transition implemented yet.
- marketplace_invoice_outbox: durable dedupe key, encrypted payload, scheduling, lease, attempt and terminal status metadata. No worker or notification dispatcher registered.

Four historical tables have MySQL/SQLite UPDATE/DELETE rejection triggers and restrictive foreign keys. SQLite is a disposable test engine: INSERT OR REPLACE must not be used on historical tables (SQLite replacement deletion can bypass DELETE triggers unless recursive triggers are enabled). MySQL is the target production engine. Existing invoice model and lifecycle CHECKs are untouched. Privileged schema changes can still bypass triggers; not a tamper-proof ledger. Down migration refuses destructive rollback. New feature flags default false in config/invoice_lifecycle.php; the independent numbering_reconciled flag is also false. Neither a true flag nor this schema enables an HTTP/MCP operation in 4F.2A.

## MySQL trigger installation gate

MySQL binary logging can prohibit CREATE TRIGGER by a schema migration user (error 1419). The additive migration performs a conservative preflight before creating tables and never modifies MySQL settings or privileges. A role-only administrative grant may require a separately reviewed migration plan. Trigger creation must be verified with the approved migration identity before production DDL; MySQL DDL is not atomic across the entire migration. Do not grant SUPER to the application runtime account or change global production variables as a workaround. A later production release must include a read-only privilege/settings preflight, a controlled DBA migration procedure, partial-DDL recovery plan and verification of all eight triggers. CI sets log_bin_trust_function_creators only inside the uniquely identified disposable GitHub Actions MySQL service; it is not a production recommendation.

## Recovery gate

Before first activation and after any restore, explicitly keep issuance and numbering_reconciled false, inspect all issued/void numbers and reservations, compare to a trusted external latest issuance/reservation inventory (including any documents produced after backup), reconcile lost historical numbers and missing/mismatched rows using a separately reviewed additive recovery mechanism, verify uniqueness and snapshots, and only then authorize flag changes. A restored old configuration must never be treated as evidence of reconciliation. The database alone cannot detect numbers lost with the restore; automatic restore detection and the historical reservation reconciliation workflow remain future implementation/activation gates. Retain the original invoice_number unique index and never delete or truncate the reservation table. Legal issuer and numbering requirements remain pending before issuance activation.

## Acceptance

Dedicated feature-branch CI with synthetic SQLite and disposable MySQL 8 fixtures, no production secrets, no external payment or mail. Tests cover feature defaults, transaction guard, candidate format, collision retry, bounded exhaustion, rollback, immutable snapshot/reservation triggers, duplicate constraints, protected commerce rows and independently running MySQL allocator processes. Existing Phase 4E invoice/draft/MCP tests run in both jobs. No production migrations. No issuance, void, PDF or notification integration is part of this phase.
