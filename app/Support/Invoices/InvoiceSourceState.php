<?php

namespace App\Support\Invoices;

use App\Models\{MarketplaceInvoice,MarketplaceOrder,User};
use App\Policies\MarketplaceInvoicePolicy;
use Illuminate\Support\Collection;

/** Shared Phase 4E source locking, financial checks and signed state. */
trait InvoiceSourceState
{
    private function digest(string $purpose,array $data): string
    {
        $key=(string)config('app.key');
        if ($key==='') throw new \RuntimeException('Invoice state signing key unavailable.');
        return hash_hmac('sha256','invoice-'.$purpose.':'.json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$key);
    }

    private function sourceSnapshot(MarketplaceOrder $o): array
    {
        return [(int)$o->id,(string)$o->public_reference,(int)$o->seller_id,(int)$o->buyer_id,
            (string)$o->listing_title,(string)$o->currency,InvoiceMoney::format(InvoiceMoney::cents($o->total))];
    }

    // All native payment/refund writers acquire the source order before changing
    // evidence. Lock the operation row as well, avoiding a stale consistent read.
    private function refundEvidence(MarketplaceOrder $o): ?array
    {
        $record=$o->operations()->lockForUpdate()->first();
        if (!$record || ($record->refund_status===null && $record->refund_reference===null
            && $record->refund_resolved_at===null)) return null;
        return [(int)$record->commerce_payment_id,$record->refund_status,$record->refund_reference,
            $record->refund_resolved_at?->toIso8601String()];
    }

    private function sourceVersion(MarketplaceOrder $o,Collection $payments,?MarketplaceInvoice $invoice): string
    {
        return $this->digest('source-v1',[$this->sourceSnapshot($o),$o->status,$o->completed_at?->toIso8601String(),
            $o->receipt_number,$this->refundEvidence($o),
            $payments->map(fn($p)=>[(int)$p->id,$p->status,(bool)$p->live_mode,$p->settlement_reference])->all(),
            $invoice?->public_id,$invoice?->revision,$invoice?->status]);
    }

    private function version(MarketplaceOrder $o,Collection $payments,MarketplaceInvoice $invoice,Collection $items): string
    {
        return $this->digest('draft-v1',[$this->sourceVersion($o,$payments,$invoice),
            $invoice->snapshot_digest,$invoice->currency,$invoice->subtotal,$invoice->total,$invoice->due_on?->format('Y-m-d'),
            $invoice->invoice_number,$invoice->issued_at?->toIso8601String(),$invoice->voided_at?->toIso8601String(),
            $invoice->discarded_at?->toIso8601String(),$items->map(fn($i)=>[$i->position,$i->description,$i->quantity,$i->unit_amount,$i->line_total])->all()]);
    }

    // Resolve identifiers with the participant filter before taking locks. Lock
    // both account rows in stable order before the commerce order, then payments
    // and invoice. Native payment review/reconciliation also locks order first.
    private function lockSource(User $actor,MarketplaceOrder $hint): array
    {
        abort_unless(MarketplaceInvoicePolicy::enabled() && $actor->isCreator() && $actor->account_status==='active',404);
        $users=User::query()->whereIn('id',[$actor->id,$hint->buyer_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $seller=$users->get($actor->id);
        $buyer=$users->get($hint->buyer_id);
        abort_unless($seller && $buyer && $this->policy->studio($seller) && (int)$seller->id!==(int)$buyer->id,404);
        $o=MarketplaceOrder::query()->whereKey($hint->id)->where('seller_id',$seller->id)->lockForUpdate()->firstOrFail();
        abort_unless((int)$o->buyer_id===(int)$buyer->id && $o->public_reference===$hint->public_reference,404);
        $payments=$o->payments()->orderBy('id')->lockForUpdate()->get(['id','status','live_mode','settlement_reference']);
        $invoice=MarketplaceInvoice::query()->where('marketplace_order_id',$o->id)->lockForUpdate()->first();
        $items=$invoice ? $invoice->items()->lockForUpdate()->get() : collect();
        if ($invoice) abort_unless((int)$invoice->issuer_id===(int)$seller->id && (int)$invoice->recipient_id===(int)$buyer->id,404);
        return [$seller,$buyer,$o,$payments,$invoice,$items];
    }

    private function eligible(User $buyer,MarketplaceOrder $o,Collection $payments): bool
    {
        return $buyer->account_status==='active' && $o->status==='awaiting_payment'
            && $o->currency==='USD' && InvoiceMoney::cents($o->total)>0
            && $o->receipt_number===null && $o->completed_at===null
            && ! $payments->contains(fn($p)=>$p->status==='paid') && $this->refundEvidence($o)===null;
    }

    private function snapshotMatches(MarketplaceOrder $o,MarketplaceInvoice $i,Collection $items): bool
    {
        $line=$items->first();
        return $items->count()===1 && $line && $line->position===1 && $line->quantity===1
            && $i->currency==='USD' && $o->currency===$i->currency
            && $i->subtotal===$i->total && $i->total===$o->total
            && $line->description===$o->listing_title && $line->unit_amount===$i->total && $line->line_total===$i->total
            && (int)$o->seller_id===(int)$i->issuer_id && (int)$o->buyer_id===(int)$i->recipient_id
            && hash_equals($i->snapshot_digest,$this->digest('snapshot-v1',$this->sourceSnapshot($o)));
    }

    private function privateDraft(MarketplaceInvoice $i): bool
    {
        return $i->status==='draft' && $i->invoice_number===null && $i->issued_at===null
            && $i->voided_at===null && $i->discarded_at===null;
    }

}
