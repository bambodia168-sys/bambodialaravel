<?php

// Lifecycle flags are independent and disabled by default.
return [
    'native_issuance_enabled' => env('INVOICES_NATIVE_ISSUANCE_ENABLED', false),
    'issuance_enabled' => env('INVOICES_ISSUANCE_ENABLED', false),
    'billing_identity_approved' => env('INVOICES_BILLING_IDENTITY_APPROVED', false),
    'numbering_reconciled' => env('INVOICES_NUMBERING_RECONCILED', false),
    'void_enabled' => env('INVOICES_VOID_ENABLED', false),
    'pdf_multilingual_enabled' => env('INVOICES_PDF_MULTILINGUAL_ENABLED', false),
    'pdf_recovery_enabled' => env('INVOICES_PDF_RECOVERY_ENABLED', false),
    'pdf_worker_enabled' => env('INVOICES_PDF_WORKER_ENABLED', false),
    'pdf_enabled' => env('INVOICES_PDF_ENABLED', false),
    'delivery_worker_enabled' => env('INVOICES_DELIVERY_WORKER_ENABLED', false),
    'delivery_enabled' => env('INVOICES_DELIVERY_ENABLED', false),
    'mcp_read_enabled' => env('MCP_INVOICE_LIFECYCLE_READ_ENABLED', false),
    'mcp_write_enabled' => env('MCP_INVOICE_LIFECYCLE_WRITE_ENABLED', false),
];
