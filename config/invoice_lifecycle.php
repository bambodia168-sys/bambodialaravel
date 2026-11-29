<?php

// Phase 4F.2A: no routes, tools, workers or issuance are registered here.
return [
    'issuance_enabled' => env('INVOICES_ISSUANCE_ENABLED', false),
    'numbering_reconciled' => env('INVOICES_NUMBERING_RECONCILED', false),
    'void_enabled' => env('INVOICES_VOID_ENABLED', false),
    'pdf_enabled' => env('INVOICES_PDF_ENABLED', false),
    'delivery_enabled' => env('INVOICES_DELIVERY_ENABLED', false),
    'mcp_read_enabled' => env('MCP_INVOICE_LIFECYCLE_READ_ENABLED', false),
    'mcp_write_enabled' => env('MCP_INVOICE_LIFECYCLE_WRITE_ENABLED', false),
];
