<?php

namespace App\Support\Invoices;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceSnapshot,User};
use App\Policies\MarketplaceInvoicePolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Participant-scoped sealed document reader. Never synthesizes a new snapshot. */
final class IssuedInvoiceDocumentReader
{
    public function __construct(private readonly MarketplaceInvoicePolicy $policy) {}

    public function read(User $actor,bool $studio,string $id): ?array
    {
        abort_unless(Str::isUuid($id),404);
        return DB::transaction(function()use($actor,$studio,$id): ?array {
            $actor=User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $hint=$this->policy->scoped($actor,$studio)->where('public_id',$id)->firstOrFail();
            $order=$hint->order()->lockForUpdate()->firstOrFail();
            $invoice=MarketplaceInvoice::query()->whereKey($hint->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->policy->view($actor,$invoice)
                && (int)$invoice->issuer_id===(int)$order->seller_id
                && (int)$invoice->recipient_id===(int)$order->buyer_id
                && ($studio?(int)$invoice->issuer_id===(int)$actor->id:(int)$invoice->recipient_id===(int)$actor->id)
                && in_array($invoice->status,['issued','void'],true),404);
            $reservation=DB::table('marketplace_invoice_number_reservations')->where('marketplace_invoice_id',$invoice->id)->lockForUpdate()->first();
            $snapshot=MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$invoice->id)->lockForUpdate()->first();
            // Historical Phase 4E documents without a new-format number retain
            // the old view; a lifecycle invoice must never fall back to live data.
            if (!$reservation && !$snapshot && !str_starts_with(strtolower((string)$invoice->invoice_number),'inv-')) return null;
            abort_unless($reservation && $snapshot && $snapshot->schema_version===1
                && (int)$snapshot->issuer_id===(int)$invoice->issuer_id && (int)$snapshot->recipient_id===(int)$invoice->recipient_id
                && preg_match('/^inv-[1-9][0-9]{9}$/D',(string)$invoice->invoice_number)
                && $reservation->invoice_number===$invoice->invoice_number,409,'Issued document requires integrity review.');
            try {
                $raw=$snapshot->payload;
                $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
                $valid=is_array($d) && hash_equals($snapshot->payload_sha256,hash('sha256',$raw))
                    && ($d['schema_version']??null)===1 && ($d['template_version']??null)==='invoice-v1'
                    && ($d['document_type']??null)==='marketplace_invoice' && ($d['tax_invoice']??null)===false
                    && ($d['invoice_id']??null)===$invoice->public_id && ($d['invoice_number']??null)===$invoice->invoice_number
                    && ($d['issuer_id']??null)===(int)$invoice->issuer_id && ($d['recipient_id']??null)===(int)$invoice->recipient_id
                    && ($d['order_reference']??null)===$order->public_reference && ($d['currency']??null)==='USD'
                    && ($d['subtotal']??null)===($d['total']??null) && InvoiceMoney::cents($d['total'])>0
                    && is_string($d['issuer']['display_name']??null) && is_string($d['recipient']['display_name']??null)
                    && is_string($d['issued_at']??null) && $invoice->issued_at!==null
                    && \Carbon\CarbonImmutable::parse($d['issued_at'])->equalTo($invoice->issued_at)
                    && array_key_exists('due_on',$d) && ($d['due_on']===null || (is_string($d['due_on']) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d['due_on'])))
                    && is_array($d['items']??null) && count($d['items'])===1
                    && ($d['items'][0]['position']??null)===1 && ($d['items'][0]['quantity']??null)===1
                    && is_string($d['items'][0]['description']??null)
                    && ($d['items'][0]['unit_amount']??null)===$d['total'] && ($d['items'][0]['line_total']??null)===$d['total'];
            } catch (\Throwable $e) {
                // No raw payload, key or billing identity is sent to the browser.
                $valid=false;
            }
            abort_unless($valid,409,'Issued document requires integrity review.');
            return $d;
        },3);
    }
}
