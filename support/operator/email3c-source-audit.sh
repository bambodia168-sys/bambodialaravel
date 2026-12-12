#!/usr/bin/env bash
set -Eeuo pipefail
set +x
export LC_ALL=C GIT_OPTIONAL_LOCKS=0
SITE=/www/wwwroot/bambodia-staging-qa
cd "$SITE"
[[ -f artisan && -d app && -d routes ]] || { echo 'BLOCKED: application root not found' >&2; exit 1; }
echo '=== EMAIL.3C.1 READ-ONLY SOURCE AUDIT ==='
echo "SITE=$SITE"
while IFS='|' read -r label path expected; do
  [[ -n "$label" && "$path" =~ ^(app|config|routes|resources)/[A-Za-z0-9_./-]+$ && "$path" != *..* && "$expected" =~ ^[0-9a-f]{40}$ ]] || { echo 'BLOCKED: invalid audit manifest' >&2; exit 1; }
  if [[ -L "$path" ]]; then
    printf '%s|%s|SYMLINK_NOT_INSPECTED\n' "$label" "$path"
  elif [[ -f "$path" ]]; then
    actual=$(git hash-object --no-filters -- "$path")
    state=DIFFERS
    [[ "$actual" != "$expected" ]] || state=MATCH
    printf '%s|%s|%s|%s\n' "$label" "$path" "$actual" "$state"
  else
    printf '%s|%s|MISSING\n' "$label" "$path"
  fi
done <<'MANIFEST'
INVOICE|app/Models/MarketplaceInvoice.php|a791525667e3ab195c62bce7e42a29817680a678
INVOICE|app/Http/Controllers/MarketplaceInvoiceController.php|2e3f66f784d61748aa56557d78746d9bfef81982
INVOICE|app/Support/Invoices/InvoiceLifecycleService.php|cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96
INVOICE|app/Support/Invoices/InvoiceVoidService.php|c6832a16e630a4c6b4fcd4e41567955b3115cf7c
INVOICE|app/Support/Invoices/InvoicePdfService.php|34ced056f8389e41eb4b997dd635ed9b74320903
INVOICE|app/Support/Invoices/InvoiceDeliveryService.php|0acdea1c637faaceaabaa387bf07347a6cab5f54
INVOICE|app/Support/Invoices/InvoiceDeliveryCopy.php|b87ed4a830c3039de2e0a750a56a67b77cc30bce
INVOICE|app/Policies/MarketplaceInvoicePolicy.php|c1b79b339e4556e8721e748ebfc90335f66ebb1f
INVOICE|config/invoice_lifecycle.php|4ec7e3abf85bf458378d2dbb63e3abd592a7a72d
INVOICE_ROUTE_REFERENCE|routes/web.php|2aa1b7ef52ba6681cbeff6254736648cd471e306
INVOICE_ROUTE_REFERENCE|routes/console.php|5a4c84073290e9460fb0e36534b35ba5c7513469
EMAIL|app/Support/EmailOutbox.php|74ab2b366b35f81048442de7bddb715a3223ae34
EMAIL|app/Support/EmailTemplateLibrary.php|0fd064c87d081b0d47538e5c1d93c6222ef990f3
EMAIL|app/Support/EmailActionLinks.php|f7d45b39e478c9dc6de7c495d2a14ac6502084dc
EMAIL_ROUTE_REFERENCE|routes/web.php|1aca9c30bc19f453d4d0d17d299f496b8b9e8ef8
EMAIL_ROUTE_REFERENCE|routes/console.php|967c45ae9b3f3d46ca5c0a68e52a8bfc6ca22ffb
PROTECTED|app/Http/Controllers/CommerceOrderController.php|37df5866fb9f7184c020719072b98fe699229f0c
PROTECTED|resources/views/dashboard/email-templates.blade.php|3ba058733aeba5d599141fc3ba4544fcd0a2c4c7
MANIFEST
echo READ_ONLY_SOURCE_AUDIT=COMPLETE
echo NO_RUNTIME_WRITES_NO_DB_NO_WORKERS_NO_MAIL=YES
