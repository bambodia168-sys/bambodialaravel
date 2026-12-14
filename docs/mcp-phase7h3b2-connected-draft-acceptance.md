# Phase 7H.3B.2 connected draft discovery acceptance — 2026-12-13

User screenshot confirms Tools refreshed for existing https://bambodia.com/mcp app. Actual connected inventory 62 unique names, exact original 60 names in previous order plus two expected draft names. Zero missing, duplicate or unexpected names. Five inactive preview/scheduling/change tools absent; previous live local dispatch denial 5/5 retained. No fresh mutation dispatch. Both connected draft tool contracts inspected: body 1–3000, idempotency key 16–128 with expected pattern, optional positive destination IDs max 30, nine-digit media public IDs max 4; update requires positive post_id/version and preserves omitted media/destinations. No real draft calls, scheduling or publication. Positive draft behavior remains supported by accepted isolated security and database tests, not new live authenticated mutation evidence.

Existing named Bambodia Manager connection retains mcp:use and mcp.write. Permission inspection now reports two connections (Primary and existing named Bambodia Manager), each with the same recorded scopes; app-specific setting now Allow all actions rather than previous Use my default. Global default remains Allow low-risk actions. These changes were observed, not performed or requested by the assistant; cause not established. No credentials accessed, scopes modified, permission settings changed, connections added or removed by this acceptance. Recommend user review elevated permission setting; do not alter without authorization.

Production activation receipt a21e05ae30167adeb944470b1e8f435a642872f715c1605ebbe96e5d7ab6c163; recovery /var/backups/bambodia-phase7h3b-activation-t05y5q57. Preserve all 1,868 accepted assertion executions, Stage A connected acceptance and logging remediation receipt b8b58430b9f9df80aff40bf4b91a727dbf20b7ffac57f87170392709f084b777. Connected discovery and contract acceptance PASS within no-mutation evidence limits. No production modifications, redeployment, migration, scheduling, publication, merge or additional flags. Stage C requires separate authorization.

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
