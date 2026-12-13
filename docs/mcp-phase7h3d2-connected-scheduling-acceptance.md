# Phase 7H.3D.2 connected scheduling and OAuth acceptance — 2026-12-13

Following user-reported connector refresh, actual connected inventory contains 65 unique names, original 63 preserved in exact order plus bambodia_social_schedule and bambodia_social_bulk_schedule. Zero missing, unexpected or duplicate names. Reschedule and cancel_schedule absent. Prior live local probe establishes full definition preservation and 2/2 dispatch denials; this connected check establishes name inventory and exclusion, not fresh raw OAuth tools/list equality or mutation dispatch. Existing named Bambodia Manager READ smoke test social_posts_list(status=draft,limit=1,page=1) succeeded, one draft returned, no content or identifiers recorded.

## Contracts inspected
Individual schedule requires positive post_id/version, future Asia/Phnom_Penh local scheduled_at (YYYY-MM-DDTHH:mm), opaque approval_ref and idempotency_key 16–128 alphanumeric/underscore/hyphen. Bulk schedule requires 2–30 items with same per-item fields and shared approval reference/idempotency key. Connected contract agrees with accepted source blob d20392737830d0f6729db2d08f0f01a84df9044a. Advertised reference length 32–256 differs from stricter runtime exactly 64 lowercase hexadecimal in accepted schedule service blob 6721153966bdf9fdaadbcf49d022b422f4b20c8c. Existing distinction, not widened runtime validation; document for future contract alignment, no change authorized here. Both require write authorization per accepted local probe. No schedule tool calls or approval references issued. Positive individual/bulk scheduling, expiry, actor ownership, version locking, durable replay, media integrity, atomic rollback and MySQL concurrency retain accepted isolated evidence, not fresh connected positive mutation proof.

## Permissions
Two reported connections (Primary and existing named Bambodia Manager), both mcp:use and mcp.write; app Allow all actions and global Allow low-risk actions, unchanged from Stage D production checkpoint. Recommend reviewing elevated app permission. No account, scope or permission modifications by assistant.

## Evidence preserved
Stage D activation receipt 763cb6950c6f0d85366c63be6a32ffd0bf8a33fac48d898a07dfd9b8e6945a42; recovery /var/backups/bambodia-phase7h3d-activation-1s1cpboc. Stage C connected acceptance 729819ed7bf08fa0bfdde94dc3212d02bf3b2954; accepted logging receipt b8b58430b9f9df80aff40bf4b91a727dbf20b7ffac57f87170392709f084b777 and documented bounded evidence limitations. All 1868 accepted assertion executions retained. Stage D.2 connected discovery and contract acceptance PASS within no-mutation evidence limits. No approval issuance, schedule creation, publication, draft modification, production configuration change, redeployment, migration, merge, rollback or additional flags. Stage E requires separate authorization.

## Exact connected name inventory
1. `bambodia_overview`
2. `bambodia_list`
3. `bambodia_get`
4. `bambodia_accounts_summary`
5. `bambodia_orders_summary`
6. `bambodia_review_queue`
7. `bambodia_support_summary`
8. `bambodia_notifications_summary`
9. `bambodia_email_delivery_summary`
10. `bambodia_categories`
11. `bambodia_content_summary`
12. `bambodia_media_search`
13. `bambodia_draft_validate`
14. `bambodia_draft_preview`
15. `bambodia_draft_duplicate`
16. `bambodia_content_metadata`
17. `bambodia_media_metadata`
18. `bambodia_orders_list`
19. `bambodia_order_get`
20. `bambodia_transactions_summary`
21. `bambodia_receipt_get`
22. `bambodia_licenses_list`
23. `bambodia_license_get`
24. `bambodia_tracking_list`
25. `bambodia_tracking_get`
26. `bambodia_contracts_list`
27. `bambodia_milestones_list`
28. `bambodia_tracking_task_create`
29. `bambodia_tracking_task_update`
30. `bambodia_contract_milestone_create`
31. `bambodia_tracking_comment_create`
32. `bambodia_invoices_list`
33. `bambodia_invoice_get`
34. `bambodia_invoices_summary`
35. `bambodia_invoice_source_preview`
36. `bambodia_invoice_issue_preview`
37. `bambodia_invoice_document_get`
38. `bambodia_invoice_issue`
39. `bambodia_invoice_void`
40. `bambodia_contract_milestone_update`
41. `bambodia_contract_milestone_delete`
42. `bambodia_invoice_draft_create`
43. `bambodia_invoice_draft_update`
44. `bambodia_invoice_draft_discard`
45. `bambodia_analytics`
46. `bambodia_draft_media`
47. `bambodia_update_own_profile`
48. `bambodia_manage_site`
49. `bambodia_create_draft`
50. `bambodia_update_draft`
51. `bambodia_delete_draft`
52. `bambodia_review_queue_list`
53. `bambodia_review_queue_get`
54. `bambodia_support_tickets_list`
55. `bambodia_support_ticket_get`
56. `bambodia_invoice_pdf_status`
57. `bambodia_contract_get`
58. `bambodia_social_destinations_list`
59. `bambodia_social_posts_list`
60. `bambodia_social_post_get`
61. `bambodia_social_draft_create`
62. `bambodia_social_draft_update`
63. `bambodia_social_schedule_preview`
64. `bambodia_social_schedule`
65. `bambodia_social_bulk_schedule`
