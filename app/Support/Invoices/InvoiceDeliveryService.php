<?php

namespace App\Support\Invoices;

use App\Mail\PlatformEmail;
use App\Models\{AccountNotification,AuditEvent,MarketplaceInvoice,MarketplaceInvoiceDocument,MarketplaceInvoiceOutbox,User};
use App\Policies\MarketplaceInvoicePolicy;
use App\Support\EmailOutbox;
use App\Support\InvoiceEventEmails;
use Illuminate\Support\Facades\{DB,Mail};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** Separate explicit delivery intents. Never use the generic email retry queue. */
final class InvoiceDeliveryService
{
    use InvoiceSourceState;
    public const MAX_ATTEMPTS=5;
    public const EMAIL3C_TEMPLATE_BRIDGE=1;
    private const EVENT='invoice.delivery.requested';
    private const KINDS=['delivery.original','delivery.void'];

    public function __construct(private readonly MarketplaceInvoicePolicy $policy,
        private readonly IssuedInvoiceDocumentReader $reader,private readonly InvoicePdfStorage $storage) {}

    public static function enabled(): bool
    {
        return InvoicePdfService::enabled() && config('invoice_lifecycle.delivery_enabled')===true;
    }

    private function workerEnabled(): bool
    {
        return self::enabled() && config('invoice_lifecycle.delivery_worker_enabled')===true;
    }

    private function context(User $actor,string $id): array
    {
        abort_unless(self::enabled()&&Str::isUuid($id),404);
        $hint=$this->policy->scoped($actor,true)->where('public_id',$id)->firstOrFail();
        [$seller,$buyer,$order,$payments,$invoice,$items]=$this->lockSource($actor,$hint->order()->firstOrFail());
        abort_unless($invoice&&$invoice->public_id===$id&&$buyer->account_status==='active'&&$buyer->hasVerifiedEmail()
            &&filter_var($buyer->email,FILTER_VALIDATE_EMAIL),409,'Recipient is not eligible for delivery.');
        $sealed=$this->reader->read($seller,true,$id);
        abort_unless($sealed,404);
        $kind=$invoice->status==='void'?'void':'original';
        if($kind==='void')InvoiceVoidService::history($invoice);
        $doc=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$invoice->id)->where('kind',$kind)->firstOrFail();
        try{$this->storage->verified($doc,$id,$kind);}catch(Throwable $e){abort(409,'Document requires integrity review.');}
        return [$seller,$buyer,$invoice,$sealed,$kind,$doc];
    }

    private function binding(array $c): array
    {
        [$seller,$buyer,$i,$sealed,$kind,$doc]=$c;
        return ['invoice_id'=>$i->public_id,'recipient_id'=>(int)$buyer->id,'revision'=>$i->revision,'kind'=>$kind,
            'artifact_sha256'=>$doc->content_sha256,'recipient_fingerprint'=>$this->digest('delivery-recipient-v1',[(int)$buyer->id,
                $buyer->email,$buyer->email_verified_at?->toIso8601String(),InvoiceDeliveryCopy::locale($buyer->locale)])];
    }

    private function sequence(array $c): int
    {
        $rows=MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$c[2]->id)
            ->where('kind','delivery.'.$c[4])->orderBy('id')->lockForUpdate()->get();
        // At most one initial delivery plus two explicitly confirmed resends, at
        // least 24h apart. Uncertain/failed handoff is never automatically resent.
        abort_unless($rows->count()<3,409,'Delivery limit reached.');
        if($last=$rows->last())abort_unless($last->state==='completed'&&$last->completed_at
            &&$last->completed_at->lte(now()->subDay()),409,'Delivery already requested or cooldown active.');
        return $rows->count()+1;
    }

    private function versionFor(array $c,int $sequence): string
    {
        return $this->digest('delivery-preview-v1',[(int)$c[0]->id,$this->binding($c),$sequence]);
    }

    public function preview(User $actor,string $id): array
    {
        return DB::transaction(function()use($actor,$id):array{
            $c=$this->context($actor,$id);$seq=$this->sequence($c);
            return ['document'=>$c[3],'kind'=>$c[4],'sequence'=>$seq,'version'=>$this->versionFor($c,$seq)];
        },3);
    }

    public function request(User $actor,string $id,string $version,string $requestId,mixed $confirm): array
    {
        abort_unless(self::enabled(),404);
        if($confirm!==true||!preg_match('/^[a-f0-9]{64}$/D',$version)||!Str::isUuid($requestId))
            throw ValidationException::withMessages(['request'=>'Invalid confirmed invoice delivery.']);
        $requestId=strtolower($requestId);
        return DB::transaction(function()use($actor,$id,$version,$requestId):array{
            $c=$this->context($actor,$id);[$seller,$buyer,$i,$sealed,$kind,$doc]=$c;
            $digest=$this->digest('delivery-request-v1',[$id,$version]);
            $prior=DB::table('mcp_invoice_operations')->where('actor_id',$seller->id)->where('request_id',$requestId)->lockForUpdate()->first();
            if($prior){
                abort_unless($prior->tool===self::EVENT&&$prior->resource_reference===$id&&hash_equals($prior->payload_digest,$digest),409);
                $result=json_decode($prior->result,true,512,JSON_THROW_ON_ERROR);ksort($result);
                return [...$result,'replayed'=>true];
            }
            $seq=$this->sequence($c);
            abort_unless(hash_equals($this->versionFor($c,$seq),$version),409,'Document or recipient changed. Review again.');
            $out=new MarketplaceInvoiceOutbox;
            $payload=[...$this->binding($c),'sequence'=>$seq];
            if(!$out->forceFill(['marketplace_invoice_id'=>$i->id,'kind'=>'delivery.'.$kind,
                'dedupe_key'=>$this->dedupe($id,$kind,$seq),'payload'=>json_encode($payload,JSON_THROW_ON_ERROR),
                'state'=>'pending','attempts'=>0,'available_at'=>now()])->save())throw new RuntimeException('Delivery intent persistence failed.');
            $audit=$this->audit(self::EVENT,$seller);
            $result=['invoice_id'=>$id,'kind'=>$kind,'sequence'=>$seq,'delivery_id'=>(int)$out->id,'request_id'=>$requestId,'audit_id'=>$audit];ksort($result);
            DB::table('mcp_invoice_operations')->insert(['actor_id'=>$seller->id,'request_id'=>$requestId,'tool'=>self::EVENT,
                'resource_reference'=>$id,'payload_digest'=>$digest,'audit_event_id'=>$audit,
                'result'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return [...$result,'replayed'=>false];
        },3);
    }

    private function dedupe(string $id,string $kind,int $sequence):string
    {
        return hash('sha256','invoice.delivery:'.$id.':'.$kind.':'.$sequence);
    }

    private function audit(string $event,User $seller):int
    {
        $previous=(int)AuditEvent::query()->where('actor_id',$seller->id)->where('event',$event)->max('id');
        AuditEvent::record($event,$seller);
        $id=(int)AuditEvent::query()->where('actor_id',$seller->id)->where('event',$event)->max('id');
        if($id<=$previous)throw new RuntimeException('Delivery audit persistence failed.');
        return $id;
    }

    private function save(MarketplaceInvoiceOutbox $r,array $fields):void
    {
        if(!$r->forceFill($fields)->save())throw new RuntimeException('Delivery state persistence failed.');
    }

    private function finish(MarketplaceInvoiceOutbox $r,string $state,?string $error=null):void
    {
        $this->save($r,['state'=>$state,'last_error_code'=>$error,'lease_token'=>null,'leased_until'=>null,'completed_at'=>now()]);
    }

    private function validated(array $claim,string $state):array
    {
        $hint=MarketplaceInvoice::query()->findOrFail($claim['invoice']);
        $c=$this->context(User::query()->findOrFail($hint->issuer_id),$hint->public_id);
        $r=MarketplaceInvoiceOutbox::query()->whereKey($claim['id'])->lockForUpdate()->firstOrFail();
        if($r->state!==$state||$r->lease_token!==$claim['token']||!$r->leased_until||$r->leased_until->lte(now()))
            throw new RuntimeException('Delivery lease unavailable.');
        $p=json_decode($r->payload,true,512,JSON_THROW_ON_ERROR);
        $seq=$p['sequence']??null;
        if(!is_int($seq)||$seq<1||$seq>3||$r->marketplace_invoice_id!==$c[2]->id||$r->kind!=='delivery.'.$c[4]
            ||$r->dedupe_key!==$this->dedupe($hint->public_id,$c[4],$seq)||$p!==[...$this->binding($c),'sequence'=>$seq])
            throw new RuntimeException('Delivery intent no longer applies.');
        return [$c,$r];
    }

    public function runOne():string
    {
        if(!$this->workerEnabled())return 'disabled';
        $claim=DB::transaction(function():?array{
            $now=now();
            $r=MarketplaceInvoiceOutbox::query()->whereIn('kind',self::KINDS)->where(function($q)use($now){
                $q->where(fn($p)=>$p->where('state','pending')->where('available_at','<=',$now))
                    ->orWhere(fn($p)=>$p->whereIn('state',['leased','sending'])->where('leased_until','<=',$now));
            })->orderBy('id')->lockForUpdate()->first();
            if(!$r)return null;
            // A process may have sent mail before losing its DB connection.
            // Never retry any sending state automatically.
            if($r->state==='sending'){$this->finish($r,'uncertain','handoff_unknown');return ['terminal'=>'uncertain'];}
            if($r->attempts>=self::MAX_ATTEMPTS){$this->finish($r,'failed','retry_exhausted');return ['terminal'=>'failed'];}
            $token=(string)Str::uuid();
            $this->save($r,['state'=>'leased','attempts'=>$r->attempts+1,'lease_token'=>$token,'leased_until'=>$now->copy()->addMinutes(2),'last_error_code'=>null]);
            return ['id'=>$r->id,'invoice'=>$r->marketplace_invoice_id,'token'=>$token];
        },3);
        if(!$claim)return 'idle';
        if(isset($claim['terminal']))return $claim['terminal'];
        $handoff=false;
        try{
            DB::transaction(function()use($claim):void{
                [$c,$r]=$this->validated($claim,'leased');
                if(!$this->workerEnabled()||!EmailOutbox::deliveryReady())throw new RuntimeException('Mail not ready.');
                InvoiceDeliveryCopy::url($c[2]->public_id);
                $this->save($r,['state'=>'sending','leased_until'=>now()->addMinutes(2)]);
            },3);
            $handoff=true;
            // No DB transaction retry after an external side effect. Lock current
            // participants and invoice until transport handoff/DB commit, so a
            // simultaneous void or email update cannot change the bound target.
            return DB::transaction(function()use($claim):string{
                [$c,$r]=$this->validated($claim,'sending');
                if(!$this->workerEnabled()||!EmailOutbox::deliveryReady())throw new RuntimeException('Mail not ready.');
                [$seller,$buyer,$i,$sealed,$kind]=$c;
                $copy=InvoiceDeliveryCopy::make($buyer->locale,$kind);
                $url=InvoiceDeliveryCopy::url($i->public_id);
                $mailCopy=InvoiceEventEmails::copyForDelivery($buyer,$kind,InvoiceDeliveryCopy::locale($buyer->locale),$copy);
                if(!Mail::to($buyer->email)->send(new PlatformEmail($mailCopy,$url)))throw new RuntimeException('Mail handoff uncertain.');
                $n=new AccountNotification;
                if(!$n->fill(['user_id'=>$buyer->id,'event'=>'invoice.delivery.'.$kind,'title'=>$copy['heading'],
                    'message'=>$copy['body'],'target_path'=>'/account/invoices/'.$i->public_id])->save())
                    throw new RuntimeException('Notification persistence failed.');
                $this->audit('invoice.delivery.accepted',$seller);
                $this->finish($r,'completed');
                return 'completed';
            },1);
        }catch(Throwable $e){
            return DB::transaction(function()use($claim,$handoff):string{
                $r=MarketplaceInvoiceOutbox::query()->whereKey($claim['id'])->lockForUpdate()->first();
                if(!$r||$r->lease_token!==$claim['token']||!in_array($r->state,['leased','sending'],true))return 'lost_lease';
                if($handoff||$r->state==='sending'){$this->finish($r,'uncertain','handoff_unknown');return 'uncertain';}
                if($r->attempts>=self::MAX_ATTEMPTS){$this->finish($r,'failed','preflight_failed');return 'failed';}
                $this->save($r,['state'=>'pending','last_error_code'=>'preflight_failed','lease_token'=>null,'leased_until'=>null,
                    'available_at'=>now()->addSeconds(min(900,30*2**($r->attempts-1)))]);
                return 'retry';
            },3);
        }
    }

    // Called only after existing participant detail authorization, in the same transaction.
    public function history(User $actor,string $id):array
    {
        if(!self::enabled())return [];
        $hint=$this->policy->scoped($actor,true)->where('public_id',$id)->firstOrFail();
        return MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$hint->id)
            ->whereIn('kind',self::KINDS)->orderByDesc('id')->limit(6)->get()
            ->map(fn($r)=>['kind'=>$r->kind,'state'=>$r->state,'requested_at'=>$r->created_at?->toIso8601String(),
                'completed_at'=>$r->completed_at?->toIso8601String(),'attempts'=>$r->attempts])->all();
    }
}
