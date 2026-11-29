<?php

namespace App\Support\Invoices;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceDocument,MarketplaceInvoiceOutbox,MarketplaceInvoiceSnapshot,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class InvoicePdfRecovery
{
    public function __construct(private readonly IssuedInvoiceDocumentReader $reader) {}

    public function recover(string $id): void
    {
        if(!InvoicePdfService::enabled() || config('invoice_lifecycle.pdf_multilingual_enabled')!==true
            || config('invoice_lifecycle.pdf_recovery_enabled')!==true || !Str::isUuid($id))throw new RuntimeException('Recovery disabled or invalid.');
        DB::transaction(function()use($id):void {
            $hint=MarketplaceInvoice::query()->where('public_id',$id)->firstOrFail();
            $sealed=$this->reader->read(User::query()->findOrFail($hint->issuer_id),true,$id);
            $invoice=MarketplaceInvoice::query()->whereKey($hint->id)->lockForUpdate()->firstOrFail();
            if(!$sealed||$invoice->status!=='issued' || MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$invoice->id)->exists())
                throw new RuntimeException('Existing or invalid artifact.');
            $snapshot=MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$invoice->id)->firstOrFail();
            $row=MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$invoice->id)->where('kind','pdf.original')->lockForUpdate()->sole();
            $p=json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);
            $text=$sealed['issuer']['display_name'].$sealed['recipient']['display_name'].$sealed['items'][0]['description'];
            if($row->state!=='failed'||$row->attempts!==InvoicePdfService::MAX_ATTEMPTS||$row->lease_token!==null||$row->leased_until!==null
                ||!in_array($row->last_error_code,['pdf_generation_failed','retry_exhausted'],true)
                ||($p['renderer_version']??'invoice-v1')!=='invoice-v1'||isset($p['unicode_recovered_at'])
                ||$row->dedupe_key!==hash('sha256','invoice.pdf.original:'.$id)
                ||($p['invoice_id']??null)!==$id||($p['snapshot_sha256']??null)!==$snapshot->payload_sha256
                ||($p['template_version']??null)!==$sealed['template_version']||!preg_match('/[^\x20-\x7e]/',$text))
                throw new RuntimeException('Ineligible recovery.');
            $p['renderer_version']='invoice-v2';$p['unicode_recovered_at']=now()->utc()->toIso8601String();
            if(!$row->forceFill(['payload'=>json_encode($p,JSON_THROW_ON_ERROR),'state'=>'pending','attempts'=>0,
                'available_at'=>now(),'completed_at'=>null,'last_error_code'=>null])->save())throw new RuntimeException('Recovery persistence failed.');
        },3);
    }
}
