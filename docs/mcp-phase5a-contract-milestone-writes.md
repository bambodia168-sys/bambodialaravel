# Phase 5A.1 — private draft milestone WRITE candidate

Issue #214. Independent feature branch from main; does not alter the pending Phase 4F lifecycle acceptance branch or live controller. Two new adapters: `bambodia_contract_milestone_update` and `bambodia_contract_milestone_delete`. Native draft removal now shares the draft mutation service; update requires all four editable fields and exact decimal allocation within the existing contract budget. No offer, funding, notification or payment action. Requires both read and write scopes, active super_admin, global WRITE and the separate default-off milestone flag, client ownership, an unsent draft, planned milestone with no submissions, strict scalar types, explicit confirmation, existing contract state version and actor-scoped idempotency ledger. Native and MCP audit records and ledger commit atomically. Do not replace the live audit allowlist: reconcile the three new events additively.

## Integration boundary
These adapters are not yet registered with the out-of-tree OAuth controller. Do not advertise them as live. After the accepted 49-tool controller and exact source are available, add a reversible overlay for both dispatch and authorization lists, preserve all 49 definitions and verify disabled/read-only/full modes, then test real OAuth and concurrent MySQL behavior. Do not merge or deploy this candidate before native and adapter tests pass.

## Native review
- Native draft creation requires a shortlisted proposal on a client-owned published/closed job; add participant-scoped proposal discovery/preview before implementing create.
- Native cancellation changes draft status to cancelled, and native/MCP contract visibility predicates exclude only draft; never-offered cancellation can expose an unsent agreement. Do not reuse cancellation as private discard until visibility is corrected and tested across all native and MCP surfaces.
- Native controller has no tracking-task delete route or draft contract edit route. Design shared services and precise state transitions before exposing these writes. Do not add unreviewed direct MCP-only mutations.
- Milestone update/delete tests cover role/scope/gate, cross-contract resource, strict scalar, stale version, exact budget, replay, audit, frozen status and no notification. CI and native route regression remain pending.
