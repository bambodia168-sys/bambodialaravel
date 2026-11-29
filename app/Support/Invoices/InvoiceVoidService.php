<?php

namespace App\Support\Invoices;

use App\Models\{AuditEvent,CommercePayment,MarketplaceInvoice,MarketplaceInvoiceOutbox,MarketplaceInvoiceSnapshot,MarketplaceInvoiceVoid,User};
use App\Policies\MarketplaceInvoicePolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InvoiceVoidService
{
    use InvoiceSourceState;
    private const EVENT='invoice.void';

    public function __construct(private readonly MarketplaceInvoicePolicy $policy,
        private readonly IssuedInvoiceDocumentReader $reader) {}

    public static function enabled(): bool
    {
        return MarketplaceInvoicePolicy::enabled() && config('invoice_lifecycle.void_enabled')===true;
    }

    private function reason(string $reason): string
    {
        $reason=trim($reason);
        if ($reason==='' || mb_strlen($reason)>180 || !mb_check_encoding($reason,'UTF-8')
            || preg_match('/[\p{Cc}\p{Cs}\p{Co}\p{Cn}]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u',$reason)!==0
            || preg_match('/[\p{L}\p{N}]/u',$reason)!==1) {
            throw ValidationException::withMessages(['reason'=>'Enter a valid void reason of up to 180 characters.']);
        }
        return $reason;
    }

    private function context(User $actor,string $id): array
    {
        abort_unless(self::enabled() && Str::isUuid($id),404);
        $hint=$this->policy->scoped($actor,true)->where('public_id',$id)->firstOrFail();
        [$seller,$buyer,$order,$payments,$invoice,$items]=$this->lockSource($actor,$hint->order()->firstOrFail());
        abort_unless($invoice && $invoice->public_id===$id && $this->policy->view($seller,$invoice),404);
        $sealed=$this->reader->read($seller,true,$id);
        abort_unless($sealed,404);
        $snapshot=MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$invoice->id)->firstOrFail();
        return [$seller,$buyer,$order,$payments,$invoice,$items,$sealed,$snapshot];
    }

    private function versionFor(array $c,string $reason): string
    {
        [$seller,$buyer,$order,$payments,$invoice,$items,$sealed,$snapshot]=$c;
        abort_unless($invoice->status==='issued' && $invoice->voided_at===null
            && $this->eligible($buyer,$order,$payments) && $this->snapshotMatches($order,$invoice,$items)
            && $order->cancelled_at===null
            && !$payments->contains(fn($p)=>in_array($p->status,CommercePayment::ACTIVE,true)
                || !in_array($p->status,['rejected','expired'],true) || $p->settlement_reference!==null),
            409,'Source requires review before voiding.');
        abort_if(MarketplaceInvoiceVoid::query()->where('marketplace_invoice_id',$invoice->id)->lockForUpdate()->first()!==null,
            409,'Void history already exists.');
        return $this->digest('void-preview-v1',[(int)$seller->id,$this->version($order,$payments,$invoice,$items),
            $snapshot->payload_sha256,$reason]);
    }

    public function preview(User $actor,string $id,string $reason): array
    {
        abort_unless(self::enabled(),404);
        $reason=$this->reason($reason);
        return DB::transaction(function()use($actor,$id,$reason): array {
            $c=$this->context($actor,$id);
            return ['document'=>$c[6],'reason'=>$reason,'version'=>$this->versionFor($c,$reason)];
        },3);
    }

    public function void(User $actor,string $id,string $reason,string $version,string $requestId,mixed $confirm): array
    {
        abort_unless(self::enabled(),404);
        if($confirm!==true || !preg_match('/^[a-f0-9]{64}$/D',$version) || !Str::isUuid($requestId))
            throw ValidationException::withMessages(['request'=>'Invalid confirmed invoice void.']);
        $reason=$this->reason($reason);$requestId=strtolower($requestId);
        return DB::transaction(function()use($actor,$id,$reason,$version,$requestId): array {
            $c=$this->context($actor,$id);
            [$seller,$buyer,$order,$payments,$invoice,$items,$sealed,$snapshot]=$c;
            $digest=$this->digest('void-request-v1',[self::EVENT,$id,$reason,$version]);
            $prior=DB::table('mcp_invoice_operations')->where('actor_id',$seller->id)->where('request_id',$requestId)->lockForUpdate()->first();
            if($prior){
                abort_unless($prior->tool===self::EVENT && $prior->resource_reference===$id
                    && hash_equals($prior->payload_digest,$digest),409,'Request ID already used with different arguments.');
                $result=json_decode($prior->result,true,512,JSON_THROW_ON_ERROR);ksort($result);
                return [...$result,'replayed'=>true];
            }
            abort_unless(hash_equals($this->versionFor($c,$reason),$version),409,'Invoice changed. Review it again.');
            abort_unless(is_int($invoice->revision)&&$invoice->revision>=1&&$invoice->revision<PHP_INT_MAX,409,'Invoice revision exhausted.');
            $at=now()->utc()->startOfSecond();
            $void=new MarketplaceInvoiceVoid;
            if(!$void->forceFill(['marketplace_invoice_id'=>$invoice->id,'actor_id'=>$seller->id,'reason'=>$reason,'voided_at'=>$at])->save())
                throw new \RuntimeException('Void history persistence failed.');
            if(!$invoice->forceFill(['status'=>'void','voided_at'=>$at,'revision'=>$invoice->revision+1])->save())
                throw new \RuntimeException('Void state persistence failed.');
            $previous=(int)AuditEvent::query()->where('actor_id',$seller->id)->where('event',self::EVENT)->max('id');
            AuditEvent::record(self::EVENT,$seller);
            $audit=AuditEvent::query()->where('actor_id',$seller->id)->where('event',self::EVENT)->latest('id')->firstOrFail();
            if((int)$audit->id<=$previous)throw new \RuntimeException('Void audit persistence failed.');
            $result=['invoice_id'=>$id,'invoice_number'=>$invoice->invoice_number,'status'=>'void','revision'=>$invoice->revision,
                'snapshot_sha256'=>$snapshot->payload_sha256,'request_id'=>$requestId,'audit_id'=>(int)$audit->id];ksort($result);
            DB::table('mcp_invoice_operations')->insert(['actor_id'=>$seller->id,'request_id'=>$requestId,'tool'=>self::EVENT,
                'resource_reference'=>$id,'payload_digest'=>$digest,'audit_event_id'=>$audit->id,
                'result'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>$at]);
            $out=new MarketplaceInvoiceOutbox;
            if(!$out->forceFill(['marketplace_invoice_id'=>$invoice->id,'kind'=>'pdf.void',
                'dedupe_key'=>hash('sha256','invoice.pdf.void:'.$id),
                'payload'=>json_encode(['invoice_id'=>$id,'snapshot_sha256'=>$snapshot->payload_sha256,
                    'template_version'=>$sealed['template_version'],'renderer_version'=>'invoice-void-v1',
                    'void_id'=>(int)$void->id,'void_sha256'=>self::fingerprint($void)],JSON_THROW_ON_ERROR),
                'state'=>'pending','attempts'=>0,'available_at'=>$at])->save())
                throw new \RuntimeException('Void PDF intent persistence failed.');
            return [...$result,'replayed'=>false];
        },3);
    }

    public static function fingerprint(MarketplaceInvoiceVoid $v): string
    {
        return hash('sha256',json_encode([(int)$v->marketplace_invoice_id,(int)$v->actor_id,$v->reason,
            $v->voided_at->utc()->toIso8601String()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }

    // Caller must hold the participant-scoped invoice lock.
    public static function history(MarketplaceInvoice $i): MarketplaceInvoiceVoid
    {
        $v=MarketplaceInvoiceVoid::query()->where('marketplace_invoice_id',$i->id)->lockForUpdate()->first();
        abort_unless($i->status==='void' && $i->voided_at && $v && (int)$v->actor_id===(int)$i->issuer_id
            && $v->voided_at->equalTo($i->voided_at),409,'Void history requires integrity review.');
        return $v;
    }
}
