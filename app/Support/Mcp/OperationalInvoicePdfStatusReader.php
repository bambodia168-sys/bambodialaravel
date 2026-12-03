<?php

namespace App\Support\Mcp;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceDocument,MarketplaceInvoiceOutbox,User};
use App\Policies\MarketplaceInvoicePolicy;
use App\Support\Invoices\{InvoicePdfService,InvoiceVoidService,IssuedInvoiceDocumentReader,InvoicePdfRenderer,MultilingualInvoicePdfRenderer};
use App\Support\UserManagementAccess;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Metadata-only status: no outbox payload decryption, storage or worker calls. */
final class OperationalInvoicePdfStatusReader
{
    public const KINDS=['current','original','void'];
    public const UUID='^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$';

    public function __construct(private readonly MarketplaceInvoicePolicy $policy,
        private readonly IssuedInvoiceDocumentReader $reader) {}

    public static function actor(User $owner,bool $mayRead,bool $lock=false): ?User
    {
        if(!$mayRead||config('mcp_operational_read.enabled')!==true||
            config('invoice_lifecycle.mcp_read_enabled')!==true||!InvoicePdfService::enabled())return null;
        $q=User::query()->whereKey($owner->getKey());
        $actor=($lock?$q->lockForUpdate():$q)->first();
        return $actor && $actor->role==='super_admin' && $actor->account_status==='active'
            && UserManagementAccess::allows($actor,'commerce_orders') ? $actor : null;
    }

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function missing(): never
    {
        $this->reject('resource','Authorized lifecycle invoice not found.');
    }

    public function read(array $args,User $owner,bool $mayRead): array
    {
        if(array_diff(array_keys($args),['invoice_id','kind']))$this->reject('arguments','Unsupported arguments.');
        $id=$args['invoice_id']??null;
        $kind=array_key_exists('kind',$args)?$args['kind']:'current';
        if(!is_string($id)||!preg_match('/'.self::UUID.'/D',$id))$this->reject('invoice_id','Invalid invoice identifier.');
        if(!is_string($kind)||!in_array($kind,self::KINDS,true))$this->reject('kind','Invalid document kind.');
        try{
            return DB::transaction(function()use($id,$kind,$owner,$mayRead):array{
                $actor=self::actor($owner,$mayRead,true);
                if(!$actor)$this->reject('access','Active authorized invoice PDF READ access required.');
                $hint=MarketplaceInvoice::query()->where('public_id',$id)->where(function($q)use($actor){
                    $q->whereIn('id',$this->policy->scoped($actor,true)->select('id'))
                        ->orWhereIn('id',$this->policy->scoped($actor,false)->select('id'));
                })->whereIn('status',['issued','void'])->firstOrFail();
                $issuer=(int)$hint->issuer_id===(int)$actor->id;
                // Native integrity verification decrypts the sealed snapshot
                // internally; its contents never enter the returned projection.
                if(!$this->reader->read($actor,$issuer,$id))$this->missing();
                $invoice=MarketplaceInvoice::query()->whereKey($hint->id)->lockForUpdate()->firstOrFail();
                if($invoice->status==='void')InvoiceVoidService::history($invoice);
                $current=$invoice->status==='void'?'void':'original';
                $selected=$kind==='current'?$current:$kind;
                if(($selected==='void'&&$current!=='void')||(!$issuer&&$selected!==$current))$this->missing();

                // Match the worker's invoice -> outbox -> document lock order.
                // Select at most two to detect duplicate kind records. Never
                // select payload, lease token, dedupe key or lease expiration.
                $rows=MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$invoice->id)
                    ->where('kind','pdf.'.$selected)->orderBy('id')->limit(2)->lockForUpdate()
                    ->get(['id','state','attempts','available_at','completed_at','last_error_code']);
                $docs=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$invoice->id)
                    ->where('kind',$selected)->limit(2)->lockForUpdate()
                    ->get(['id','template_version','byte_size','content_sha256','generated_at']);
                $row=$rows->first();$doc=$docs->first();
                $review=$rows->count()>1||$docs->count()>1;
                $state=$row?->state??'not_queued';
                if(!in_array($state,['not_queued','pending','leased','completed','failed'],true)){
                    $state='unknown';$review=true;
                }
                if($row&&$state==='not_queued'){$state='unknown';$review=true;}
                $attempts=$row?->attempts;
                if($row&&($attempts<0||$attempts>InvoicePdfService::MAX_ATTEMPTS)){$attempts=null;$review=true;}
                $error=$row?->last_error_code;
                if($error!==null&&!in_array($error,['retry_exhausted','pdf_generation_failed'],true)){
                    $error='unknown';$review=true;
                }
                $version=null;$generated=null;
                if($doc){
                    $validVersion=in_array($doc->template_version,$selected==='void'?['invoice-void-v1']:['invoice-v1','invoice-v2'],true);
                    $max=$doc->template_version==='invoice-v1'?InvoicePdfRenderer::MAX_BYTES:MultilingualInvoicePdfRenderer::MAX_BYTES;
                    if(!$validVersion||$doc->byte_size<1||$doc->byte_size>$max||
                        !preg_match('/^[a-f0-9]{64}$/D',(string)$doc->content_sha256)||!$doc->generated_at)$review=true;
                    else{$version=$doc->template_version;$generated=$doc->generated_at->utc()->toIso8601String();}
                }
                if(($state==='completed'&&(!$doc||!$row->completed_at))||
                    ($state!=='completed'&&($doc||$row?->completed_at))||
                    ($state==='leased'&&$attempts===0)||
                    ($state==='completed'&&$error!==null))$review=true;
                if(!self::actor($owner,$mayRead,true))$this->reject('access','Active authorized invoice PDF READ access required.');
                return ['invoice_id'=>$id,'relationship'=>$issuer?'issuer':'recipient','invoice_status'=>$invoice->status,
                    'kind'=>$selected,'generation_state'=>$review?'review_required':$state,
                    'attempts'=>$rows->count()===1?$attempts:null,'maximum_attempts'=>InvoicePdfService::MAX_ATTEMPTS,
                    'error_code'=>$rows->count()===1?$error:null,
                    'available_at'=>!$review&&$state==='pending'?$row->available_at?->utc()->toIso8601String():null,
                    'completed_at'=>!$review&&$state==='completed'?$row->completed_at?->utc()->toIso8601String():null,
                    'document_metadata_present'=>$docs->count()>0,'renderer_version'=>$review?null:$version,
                    'generated_at'=>$review?null:$generated,'sealed_snapshot_verified'=>true,
                    'artifact_bytes_verified'=>false,'intent_payload_verified'=>false,
                    'as_of_utc'=>now()->utc()->toIso8601String()];
            },3);
        }catch(ModelNotFoundException $e){$this->missing();}
        catch(HttpExceptionInterface $e){
            if($e->getStatusCode()===404)$this->missing();
            $this->reject('integrity','Invoice state or integrity requires review.');
        }catch(ValidationException $e){throw $e;}
        catch(\Throwable $e){$this->reject('availability','Invoice PDF status unavailable; integrity review may be required.');}
    }
}
