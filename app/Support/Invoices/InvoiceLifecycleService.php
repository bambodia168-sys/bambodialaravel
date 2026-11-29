<?php

namespace App\Support\Invoices;

use App\Models\{AuditEvent,CommercePayment,MarketplaceInvoice,MarketplaceInvoiceOutbox,MarketplaceInvoiceSnapshot,MarketplaceOrder,User};
use App\Policies\MarketplaceInvoicePolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Native issuance domain service. MCP adapters, legal billing identities,
 * PDF rendering, voiding and delivery are deliberately outside this phase.
 */
final class InvoiceLifecycleService
{
    use InvoiceSourceState;

    public const SCHEMA_VERSION=1;
    public const TEMPLATE_VERSION='invoice-v1';
    private const EVENT='invoice.issue';

    public function __construct(
        private readonly MarketplaceInvoicePolicy $policy,
        private readonly InvoiceNumberAllocator $numbers
    ) {}

    private function enabled(): void
    {
        abort_unless(MarketplaceInvoicePolicy::enabled()
            && config('invoice_lifecycle.issuance_enabled')===true
            && config('invoice_lifecycle.numbering_reconciled')===true
            && config('invoice_lifecycle.billing_identity_approved')===true,404);
    }

    private function context(User $actor,string $id): array
    {
        $this->enabled();
        abort_unless(Str::isUuid($id),404);
        $hint=$this->policy->scoped($actor,true)->where('public_id',$id)->firstOrFail();
        [$seller,$buyer,$order,$payments,$invoice,$items]=$this->lockSource($actor,$hint->order()->firstOrFail());
        abort_unless($invoice && $invoice->public_id===$id
            && $this->policy->studio($seller) && $this->policy->view($seller,$invoice)
            && $buyer->account_status==='active',404);
        return [$seller,$buyer,$order,$payments,$invoice,$items];
    }

    private function identity(User $user): array
    {
        $name=trim((string)$user->name);
        abort_unless($name!=='' && mb_strlen($name)<=255 && preg_match('//u',$name)===1
            && !preg_match('/[\x00-\x1F\x7F]/u',$name),409,'Participant display identity is unavailable.');
        // Never infer a legal name, billing address, tax ID or contact details.
        return ['display_name'=>$name];
    }

    private function json(array $data): string
    {
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    private function document(User $seller,User $buyer,MarketplaceOrder $order,Collection $payments,MarketplaceInvoice $invoice,Collection $items): array
    {
        abort_unless($this->privateDraft($invoice),409,'Invoice is not a private draft.');
        abort_unless($this->eligible($buyer,$order,$payments) && $this->snapshotMatches($order,$invoice,$items)
            && $order->cancelled_at===null
            && !$payments->contains(fn($p)=>in_array($p->status,CommercePayment::ACTIVE,true)
                || !in_array($p->status,['rejected','expired'],true)
                || $p->settlement_reference!==null),409,'Source requires review before issuance.');
        abort_if(DB::table('marketplace_invoice_number_reservations')->where('marketplace_invoice_id',$invoice->id)->lockForUpdate()->first()!==null,
            409,'Existing number reservation requires review.');
        $total=InvoiceMoney::format(InvoiceMoney::cents($invoice->total));
        $line=$items->sole();
        return [
            'schema_version'=>self::SCHEMA_VERSION,
            'template_version'=>self::TEMPLATE_VERSION,
            'document_type'=>'marketplace_invoice',
            'tax_invoice'=>false,
            'invoice_id'=>$invoice->public_id,
            'order_reference'=>$order->public_reference,
            // Internal immutable participant binding; never displayed in HTML.
            'issuer_id'=>(int)$seller->id,
            'recipient_id'=>(int)$buyer->id,
            'issuer'=>$this->identity($seller),
            'recipient'=>$this->identity($buyer),
            'currency'=>'USD',
            'subtotal'=>$total,
            'total'=>$total,
            'due_on'=>$invoice->due_on?->format('Y-m-d'),
            'items'=>[['position'=>1,'description'=>$line->description,'quantity'=>1,'unit_amount'=>$total,'line_total'=>$total]],
        ];
    }

    private function previewVersion(User $seller,MarketplaceOrder $order,Collection $payments,MarketplaceInvoice $invoice,Collection $items,array $document): string
    {
        return $this->digest('issue-preview-v1',[(int)$seller->id,$this->version($order,$payments,$invoice,$items),$document]);
    }

    public function preview(User $actor,string $id): array
    {
        return DB::transaction(function() use($actor,$id): array {
            [$seller,$buyer,$order,$payments,$invoice,$items]=$this->context($actor,$id);
            $document=$this->document($seller,$buyer,$order,$payments,$invoice,$items);
            return ['document'=>$document,'version'=>$this->previewVersion($seller,$order,$payments,$invoice,$items,$document)];
        },3);
    }

    public function issue(User $actor,string $id,string $version,string $requestId,mixed $confirm): array
    {
        $this->enabled();
        if ($confirm!==true || !preg_match('/^[a-f0-9]{64}$/D',$version) || !Str::isUuid($requestId)) {
            throw ValidationException::withMessages(['request'=>'Invalid confirmed invoice issuance.']);
        }
        $requestId=strtolower($requestId);
        return DB::transaction(function()use($actor,$id,$version,$requestId): array {
            [$seller,$buyer,$order,$payments,$invoice,$items]=$this->context($actor,$id);
            $digest=$this->digest('issue-request-v1',[self::EVENT,$id,$version]);
            $prior=DB::table('mcp_invoice_operations')->where('actor_id',$seller->id)->where('request_id',$requestId)->lockForUpdate()->first();
            if ($prior) {
                abort_unless($prior->tool===self::EVENT && $prior->resource_reference===$invoice->public_id
                    && hash_equals($prior->payload_digest,$digest),409,'Request ID already used with different arguments.');
                $result=json_decode($prior->result,true,512,JSON_THROW_ON_ERROR);
                ksort($result);
                return [...$result,'replayed'=>true];
            }

            $document=$this->document($seller,$buyer,$order,$payments,$invoice,$items);
            abort_unless(hash_equals($this->previewVersion($seller,$order,$payments,$invoice,$items,$document),$version),
                409,'Invoice changed. Review it again.');
            abort_unless(is_int($invoice->revision) && $invoice->revision>=1 && $invoice->revision<PHP_INT_MAX,409,'Invoice revision exhausted.');
            $number=$this->numbers->reserve((int)$invoice->id);
            $issued=now()->utc()->startOfSecond();
            $payload=$this->json([...$document,'invoice_number'=>$number,'issued_at'=>$issued->toIso8601String()]);
            $snapshot=new MarketplaceInvoiceSnapshot;
            if (!$snapshot->forceFill(['marketplace_invoice_id'=>$invoice->id,'issuer_id'=>$seller->id,'recipient_id'=>$buyer->id,
                'schema_version'=>self::SCHEMA_VERSION,
                'payload'=>$payload,'payload_sha256'=>hash('sha256',$payload),'sealed_at'=>$issued])->save()) throw new \RuntimeException('Invoice snapshot persistence failed.');

            if (!$invoice->forceFill(['status'=>'issued','invoice_number'=>$number,'issued_at'=>$issued,
                'revision'=>$invoice->revision+1])->save()) throw new \RuntimeException('Invoice state persistence failed.');

            $previousAuditId=(int)AuditEvent::query()->where('actor_id',$seller->id)->where('event',self::EVENT)->max('id');
            AuditEvent::record(self::EVENT,$seller);
            $audit=AuditEvent::query()->where('actor_id',$seller->id)->where('event',self::EVENT)->latest('id')->firstOrFail();
            if ((int)$audit->id<=$previousAuditId) throw new \RuntimeException('Invoice audit persistence failed.');
            $result=['invoice_id'=>$invoice->public_id,'invoice_number'=>$number,'status'=>'issued','revision'=>$invoice->revision,
                'snapshot_sha256'=>$snapshot->payload_sha256,'request_id'=>$requestId,'audit_id'=>(int)$audit->id];
            ksort($result);
            DB::table('mcp_invoice_operations')->insert(['actor_id'=>$seller->id,'request_id'=>$requestId,'tool'=>self::EVENT,
                'resource_reference'=>$invoice->public_id,'payload_digest'=>$digest,'audit_event_id'=>$audit->id,
                'result'=>$this->json($result),'created_at'=>$issued]);

            // Persist generation intent atomically; no worker, mail, render or dispatch here.
            $outbox=new MarketplaceInvoiceOutbox;
            if (!$outbox->forceFill(['marketplace_invoice_id'=>$invoice->id,'kind'=>'pdf.original',
                'dedupe_key'=>hash('sha256','invoice.pdf.original:'.$invoice->public_id),
                'payload'=>$this->json(['invoice_id'=>$invoice->public_id,'snapshot_sha256'=>$snapshot->payload_sha256,
                    'template_version'=>self::TEMPLATE_VERSION,
                    'renderer_version'=>config('invoice_lifecycle.pdf_multilingual_enabled')===true?'invoice-v2':'invoice-v1']),
                'state'=>'pending','attempts'=>0,'available_at'=>$issued])->save()) throw new \RuntimeException('Invoice outbox persistence failed.');
            return [...$result,'replayed'=>false];
        },3);
    }
}
