<?php

namespace App\Support\Invoices;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceDocument,MarketplaceInvoiceOutbox,MarketplaceInvoiceSnapshot,User};
use App\Policies\MarketplaceInvoicePolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class InvoicePdfService
{
    public const MAX_ATTEMPTS=5;
    public const LEASE_SECONDS=120;
    public function __construct(private readonly IssuedInvoiceDocumentReader $reader,
        private readonly InvoicePdfRenderer $renderer,private readonly InvoicePdfStorage $storage,
        private readonly MultilingualInvoicePdfRenderer $multilingual) {}

    public static function enabled(): bool
    {
        return MarketplaceInvoicePolicy::enabled() && config('invoice_lifecycle.pdf_enabled')===true;
    }

    private function workerEnabled(): bool
    {
        return self::enabled() && config('invoice_lifecycle.pdf_worker_enabled')===true;
    }

    public function available(string $id,string $kind='original'): bool
    {
        return self::enabled() && MarketplaceInvoiceDocument::query()
            ->whereHas('invoice',fn($q)=>$q->where('public_id',$id))->where('kind',$kind)->exists();
    }

    // Read existing artifact, never generate on GET. The same verified bytes
    // are returned to the controller (no unverified second filesystem read).
    public function download(User $actor,bool $studio,string $id): array
    {
        abort_unless(self::enabled(),404);
        return DB::transaction(function()use($actor,$studio,$id): array {
            $sealed=$this->reader->read($actor,$studio,$id);
            abort_unless($sealed,404);
            $invoice=MarketplaceInvoice::query()->where('public_id',$id)->lockForUpdate()->firstOrFail();
            // Only the marked representation is served after voiding.
            $kind=$invoice->status==='void'?'void':'original';
            if($kind==='void') InvoiceVoidService::history($invoice);
            $doc=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$invoice->id)
                ->where('kind',$kind)->firstOrFail();
            try {$bytes=$this->storage->verified($doc,$id,$kind);}
            catch(Throwable $e){abort(409,'Invoice artifact requires integrity review.');}
            return ['bytes'=>$bytes,'number'=>$sealed['invoice_number'].($kind==='void'?'-void':'')];
        },3);
    }

    // Claim original and marked void PDF intents. No notification or payment operation.
    public function runOne(): string
    {
        if(!$this->workerEnabled()) return 'disabled';
        $claim=DB::transaction(function(): ?array {
            $now=now();
            $row=MarketplaceInvoiceOutbox::query()->whereIn('kind',['pdf.original','pdf.void'])
                ->where(function($q)use($now){
                    $q->where(fn($p)=>$p->where('state','pending')->where('available_at','<=',$now))
                        ->orWhere(fn($p)=>$p->where('state','leased')->where('leased_until','<=',$now));
                })->orderBy('id')->lockForUpdate()->first();
            if(!$row)return null;
            // A v2 job remains pending while its independent gate is off.
            try {$intent=json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);}catch(Throwable $e){$intent=[];}
            if(in_array($intent['renderer_version']??'invoice-v1',['invoice-v2','invoice-void-v1'],true) && config('invoice_lifecycle.pdf_multilingual_enabled')!==true)return ['disabled'=>true];
            if($row->attempts>=self::MAX_ATTEMPTS){
                if(!$row->forceFill(['state'=>'failed','lease_token'=>null,'leased_until'=>null,'last_error_code'=>'retry_exhausted'])->save())throw new RuntimeException('Outbox exhaustion persistence failed.');
                return ['exhausted'=>true];
            }
            $token=(string)Str::uuid();
            if(!$row->forceFill(['state'=>'leased','attempts'=>$row->attempts+1,'lease_token'=>$token,
                'leased_until'=>$now->copy()->addSeconds(self::LEASE_SECONDS),'last_error_code'=>null])->save())throw new RuntimeException('Outbox lease persistence failed.');
            return ['id'=>$row->id,'invoice_id'=>$row->marketplace_invoice_id,'token'=>$token];
        },3);
        if(!$claim)return 'idle';
        if(isset($claim['disabled']))return 'disabled';
        if(isset($claim['exhausted']))return 'failed';
        try{
            return DB::transaction(function()use($claim): string {
                if(!$this->workerEnabled())throw new RuntimeException('PDF generation disabled.');
                $hint=MarketplaceInvoice::query()->findOrFail($claim['invoice_id']);
                $actor=User::query()->findOrFail($hint->issuer_id);
                // Same participant/order/invoice locking sequence as native reader.
                $sealed=$this->reader->read($actor,true,$hint->public_id);
                $invoice=MarketplaceInvoice::query()->whereKey($hint->id)->lockForUpdate()->firstOrFail();
                if(!$sealed||!in_array($invoice->status,['issued','void'],true))throw new RuntimeException('Invalid document state.');
                $snapshot=MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$invoice->id)->firstOrFail();
                $row=MarketplaceInvoiceOutbox::query()->whereKey($claim['id'])->lockForUpdate()->firstOrFail();
                if($row->state!=='leased'||$row->lease_token!==$claim['token']||!$row->leased_until||$row->leased_until->lte(now()))return 'lost_lease';
                $payload=json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);
                $kind=$row->kind==='pdf.void'?'void':'original';
                if(!in_array($row->kind,['pdf.original','pdf.void'],true)||$row->marketplace_invoice_id!==$invoice->id
                    ||$row->dedupe_key!==hash('sha256','invoice.pdf.'.$kind.':'.$invoice->public_id)
                    ||($payload['invoice_id']??null)!==$invoice->public_id
                    ||($payload['snapshot_sha256']??null)!==$snapshot->payload_sha256
                    ||($payload['template_version']??null)!==$sealed['template_version'])throw new RuntimeException('Invalid generation intent.');
                if($kind==='void'){
                    $v=InvoiceVoidService::history($invoice);
                    if(($payload['renderer_version']??null)!=='invoice-void-v1'
                        ||($payload['void_id']??null)!==(int)$v->id
                        ||($payload['void_sha256']??null)!==InvoiceVoidService::fingerprint($v))
                        throw new RuntimeException('Invalid void intent.');
                    $sealed['void']=['reason'=>$v->reason,'voided_at'=>$v->voided_at->utc()->toIso8601String()];
                }
                $doc=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$invoice->id)->where('kind',$kind)->lockForUpdate()->first();
                if($doc){
                    // Never re-render or replace an existing canonical artifact.
                    $this->storage->verified($doc,$invoice->public_id,$kind);
                }else{
                    $version=$payload['renderer_version']??'invoice-v1';
                    if(!in_array($version,$kind==='void'?['invoice-void-v1']:['invoice-v1','invoice-v2'],true))throw new RuntimeException('Unknown rendering version.');
                    if($version!=='invoice-v1' && config('invoice_lifecycle.pdf_multilingual_enabled')!==true)throw new RuntimeException('Multilingual rendering disabled.');
                    $bytes=$version!=='invoice-v1'?$this->multilingual->render($sealed):$this->renderer->render($sealed);
                    $metadata=$this->storage->publish($invoice->public_id,$bytes);
                    $doc=new MarketplaceInvoiceDocument;
                    if(!$doc->forceFill([...$metadata,'marketplace_invoice_id'=>$invoice->id,'kind'=>$kind,
                        'template_version'=>$version,'generated_at'=>now()])->save())throw new RuntimeException('Artifact metadata persistence failed.');
                }
                if(!$row->forceFill(['state'=>'completed','completed_at'=>now(),'lease_token'=>null,
                    'leased_until'=>null,'last_error_code'=>null])->save())throw new RuntimeException('Outbox completion failed.');
                return 'completed';
            },3);
        }catch(Throwable $e){
            // No exception details, document text or storage paths in logs/state.
            return DB::transaction(function()use($claim): string {
                $row=MarketplaceInvoiceOutbox::query()->whereKey($claim['id'])->lockForUpdate()->first();
                if(!$row||$row->state!=='leased'||$row->lease_token!==$claim['token'])return 'lost_lease';
                $terminal=$row->attempts>=self::MAX_ATTEMPTS;
                if(!$row->forceFill(['state'=>$terminal?'failed':'pending','lease_token'=>null,'leased_until'=>null,
                    'available_at'=>now()->addSeconds(min(900,30*(2**max(0,$row->attempts-1)))),
                    'last_error_code'=>'pdf_generation_failed'])->save())throw new RuntimeException('Outbox failure state persistence failed.');
                return $terminal?'failed':'retry';
            },3);
        }
    }
}
