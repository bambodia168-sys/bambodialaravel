<?php

namespace App\Support\Invoices;

use App\Models\MarketplaceInvoice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * Internal foundation only. No HTTP/MCP caller in Phase 4F.2A.
 * The future issuance service must already hold the Phase 4E participant,
 * order/payment and invoice locks, and commit status + immutable snapshot +
 * audit/ledger + reservation together. Never call from preview.
 */
class InvoiceNumberAllocator
{
    public const MAX_ATTEMPTS = 32;
    public const MIN_NUMBER = 1000000000;
    public const MAX_NUMBER = 9999999999;

    protected function candidate(): string
    {
        return 'inv-'.random_int(self::MIN_NUMBER,self::MAX_NUMBER);
    }

    public function reserve(int $invoiceId): string
    {
        if (config('commerce.enabled')!==true || config('invoices.enabled')!==true
            || config('invoice_lifecycle.issuance_enabled')!==true
            || config('invoice_lifecycle.numbering_reconciled')!==true) {
            throw new LogicException('Invoice number allocation is disabled or recovery reconciliation is incomplete.');
        }
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Invoice number allocation requires an enclosing issuance transaction.');
        }
        if (PHP_INT_SIZE < 8) {
            throw new LogicException('64-bit PHP is required for ten-digit invoice numbers.');
        }

        $invoice=MarketplaceInvoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
        if ($invoice->status!=='draft' || $invoice->invoice_number!==null || $invoice->issued_at!==null
            || $invoice->voided_at!==null || $invoice->discarded_at!==null
            || DB::table('marketplace_invoice_number_reservations')
                ->where('marketplace_invoice_id',$invoiceId)->lockForUpdate()->first()!==null) {
            throw new LogicException('Only an unnumbered, unreserved private draft may reserve a number.');
        }

        for ($attempt=0; $attempt<self::MAX_ATTEMPTS; $attempt++) {
            $number=$this->candidate();
            if (!preg_match('/^inv-[1-9][0-9]{9}$/D',$number)) {
                throw new LogicException('Invalid internal invoice number candidate.');
            }
            // Existing legacy numbers are protected as well. No legacy issuance
            // writer may be enabled alongside this allocator.
            if (DB::table('marketplace_invoices')->where('invoice_number',$number)->exists()) continue;
            try {
                DB::table('marketplace_invoice_number_reservations')->insert([
                    'marketplace_invoice_id'=>$invoiceId,
                    'invoice_number'=>$number,
                    'reserved_at'=>now(),
                ]);
                return $number;
            } catch (UniqueConstraintViolationException $collision) {
                // Only uniqueness conflicts are retried. Other database errors
                // (including deadlocks) propagate to the outer transaction.
            }
        }
        throw new RuntimeException('Invoice number allocation exhausted its bounded retry limit.');
    }
}
