# Phase 7G.1 — registry reconciliation (read-only source audit)

## Accepted Phase 7F baseline
Commit c3434ab6e4b561bd0c4f7477d71c62e87a162597. Final workflows 48939526087, 48939526136, 48939526163 all successful. 476 SQLite MCP assertions, 280 native regression assertions, 159 new MySQL assertions, plus 193 retained MySQL assertion executions. Combined retained execution evidence: 1,108 (not unique assertions). Real browser CSRF, throttling, no-store, hash-only approval and local log secret scan passed. Earlier Phase 7A–7F source and evidence remain intact.

## Existing registry
Repository controller app/Http/Controllers/Api/BambodiaMcpController.php blob 15271472a445485626c7803dc4984afe357e74e7. Exactly 57 dispatch names match exactly the 57 connected Bambodia Manager tool names. No missing or additional names in either inventory. This verifies name parity only, not live definition payload, annotations, scope metadata, order, or production source bytes.

```
bambodia_accounts_summary
bambodia_analytics
bambodia_categories
bambodia_content_metadata
bambodia_content_summary
bambodia_contract_get
bambodia_contract_milestone_create
bambodia_contract_milestone_delete
bambodia_contract_milestone_update
bambodia_contracts_list
bambodia_create_draft
bambodia_delete_draft
bambodia_draft_duplicate
bambodia_draft_media
bambodia_draft_preview
bambodia_draft_validate
bambodia_email_delivery_summary
bambodia_get
bambodia_invoice_document_get
bambodia_invoice_draft_create
bambodia_invoice_draft_discard
bambodia_invoice_draft_update
bambodia_invoice_get
bambodia_invoice_issue
bambodia_invoice_issue_preview
bambodia_invoice_pdf_status
bambodia_invoice_source_preview
bambodia_invoice_void
bambodia_invoices_list
bambodia_invoices_summary
bambodia_license_get
bambodia_licenses_list
bambodia_list
bambodia_manage_site
bambodia_media_metadata
bambodia_media_search
bambodia_milestones_list
bambodia_notifications_summary
bambodia_order_get
bambodia_orders_list
bambodia_orders_summary
bambodia_overview
bambodia_receipt_get
bambodia_review_queue
bambodia_review_queue_get
bambodia_review_queue_list
bambodia_support_summary
bambodia_support_ticket_get
bambodia_support_tickets_list
bambodia_tracking_comment_create
bambodia_tracking_get
bambodia_tracking_list
bambodia_tracking_task_create
bambodia_tracking_task_update
bambodia_transactions_summary
bambodia_update_draft
bambodia_update_own_profile
```

The repository controller references ApiToken and McpAccessGrant and declares per-tool securitySchemes. The following queried paths were not present at the accepted repository commit: config/mcp.php, app/Http/Middleware/AuthenticateMcpToken.php, app/Support/Mcp/McpAccessGrant.php, routes/mcp.php. The exact deployed OAuth routing/configuration/source must be reconciled before altering dispatch. Do not infer production source equivalence from repository names. Do not extract secrets or raw OAuth tokens.

## Integration gate
1. Obtain a read-only local production inventory of the actual controller, middleware, grant class, route registration and configuration locations and fingerprints; use existing authorized local registry evidence where possible. Do not print config values or credentials.
2. Compare actual legacy 57 complete definitions against the accepted baseline with the same authorization and flag context; preserve byte-equivalent normalized schemas, descriptions, annotations and security metadata. Keep ordering stable.
3. Add only the ten accepted social media tool definitions/dispatch paths with a new independent master default-off gate, native feature gates and explicit authenticated read/write authorization. Test hidden tools cannot be called directly, revoked scopes fail closed, and legacy registry/dispatch is identical when disabled. No tool may issue a password or bypass native confirmation. Never add publish-now.
4. Verify the exact 67-tool registry in disposable integration tests with full OAuth authorization and legacy regression checks, then obtain separate authorization for any deployment or activation. Live connector remains at 57.

Phase 7G.1 starts with documentation only. No controller, route, config, registry, production files, database, feature flags, provider credentials, or publishing state changed. No merge.