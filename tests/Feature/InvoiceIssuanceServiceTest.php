<?php

namespace Tests\Feature;

use App\Models\{AuditEvent,CommercePaymentMethod,MarketplaceInvoice,MarketplaceInvoiceOutbox,MarketplaceInvoiceSnapshot,User};
use App\Support\Invoices\{InvoiceDraftService,InvoiceLifecycleService,InvoiceNumberAllocator};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class InvoiceIssuanceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
    }

    private function enable(): void
    {
        Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true]);
    }

    private function service(): InvoiceLifecycleService { return app(InvoiceLifecycleService::class); }

    private function reject(callable $fn,int $status): void
    {
        try { $fn(); $this->fail('Expected rejection.'); }
        catch (HttpException $e) { $this->assertSame($status,$e->getStatusCode()); }
        catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) { $this->assertSame(404,$status); }
    }

    private function unchangedCommerce(): array
    {
        return array_diff_key(Fixture::protectedRecords(),array_flip(['marketplace_invoices','mcp_invoice_operations','audit_events']));
    }

    private function issue(MarketplaceInvoice $i,?string $request=null): array
    {
        $p=$this->service()->preview($i->issuer,$i->public_id);
        return $this->service()->issue($i->issuer,$i->public_id,$p['version'],$request??(string)Str::uuid(),true);
    }

    public function test_flags_preview_and_authorization(): void
    {
        $i=Fixture::draft();$before=Fixture::protectedRecords();
        $this->assertFalse(config('invoice_lifecycle.billing_identity_approved'));
        $this->reject(fn()=>$this->service()->preview($i->issuer,$i->public_id),404);
        Fixture::enableAllocator();
        $this->reject(fn()=>$this->service()->preview($i->issuer,$i->public_id),404);
        $this->enable();
        $this->reject(fn()=>$this->service()->preview($i->recipient,$i->public_id),404);
        $other=User::query()->create(['name'=>'Other','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'super_admin']);
        $this->reject(fn()=>$this->service()->preview($other,$i->public_id),404);
        $before=Fixture::protectedRecords();
        $p=$this->service()->preview($i->issuer,$i->public_id);
        $this->assertSame('25.00',$p['document']['total']);
        $this->assertFalse($p['document']['tax_invoice']);
        $this->assertArrayNotHasKey('invoice_number',$p['document']);
        $this->assertArrayNotHasKey('issued_at',$p['document']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$p['version']);
        $this->assertSame($before,Fixture::protectedRecords());
        $this->reject(fn()=>$this->service()->issue($other,$i->public_id,$p['version'],(string)Str::uuid(),true),404);
        $this->reject(fn()=>$this->service()->issue($i->recipient,$i->public_id,$p['version'],(string)Str::uuid(),true),404);
        foreach ([false,1,'true',null] as $confirmation) {
            try { $this->service()->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),$confirmation);$this->fail('Missing literal confirmation accepted.'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('request',$e->errors()); }
        }
        $i->issuer->update(['account_status'=>'suspended']);
        $this->reject(fn()=>$this->service()->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true),404);
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',0);
    }

    public function test_atomic_issue_replay_snapshot_and_recipient_visibility(): void
    {
        $i=Fixture::draft();$this->enable();$before=$this->unchangedCommerce();
        $p=$this->service()->preview($i->issuer,$i->public_id);$id=(string)Str::uuid();
        $r=$this->service()->issue($i->issuer,$i->public_id,$p['version'],$id,true);
        $this->assertFalse($r['replayed']);$this->assertSame('issued',$r['status']);
        $this->assertMatchesRegularExpression('/^inv-[1-9][0-9]{9}$/D',$r['invoice_number']);
        $this->assertSame(2,$r['revision']);
        $this->assertSame('issued',$i->fresh()->status);
        $this->assertDatabaseHas('marketplace_invoice_number_reservations',['marketplace_invoice_id'=>$i->id,'invoice_number'=>$r['invoice_number']]);
        $snapshot=MarketplaceInvoiceSnapshot::query()->sole();
        $payload=json_decode($snapshot->payload,true,512,JSON_THROW_ON_ERROR);
        $this->assertSame([...$p['document'],'invoice_number'=>$r['invoice_number'],'issued_at'=>$payload['issued_at']],$payload);
        $this->assertSame(hash('sha256',$snapshot->payload),$r['snapshot_sha256']);
        $this->assertDatabaseHas('audit_events',['id'=>$r['audit_id'],'actor_id'=>$i->issuer_id,'event'=>'invoice.issue']);
        $this->assertDatabaseHas('mcp_invoice_operations',['request_id'=>$id,'tool'=>'invoice.issue','audit_event_id'=>$r['audit_id']]);
        $out=MarketplaceInvoiceOutbox::query()->sole();
        $this->assertSame('pdf.original',$out->kind);$this->assertSame('pending',$out->state);
        $this->assertSame($r['snapshot_sha256'],json_decode($out->payload,true)['snapshot_sha256']);
        $this->assertDatabaseCount('marketplace_invoice_documents',0);
        $this->assertSame([...$r,'replayed'=>true],$this->service()->issue($i->issuer,$i->public_id,$p['version'],$id,true));
        $this->reject(fn()=>$this->service()->issue($i->issuer,$i->public_id,str_repeat('a',64),$id,true),409);
        $this->reject(fn()=>$this->service()->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true),409);
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);
        $this->assertDatabaseCount('marketplace_invoice_snapshots',1);
        $this->assertDatabaseCount('marketplace_invoice_outbox',1);
        $this->assertSame(1,AuditEvent::query()->where('event','invoice.issue')->count());
        $this->assertSame($before,$this->unchangedCommerce());
        $this->actingAs($i->recipient)->get(route('account.invoices.show',$i->public_id))->assertOk();
        $i->issuer->update(['name'=>'Changed seller name']);
        $this->assertSame($payload,json_decode($snapshot->fresh()->payload,true));
        $this->assertSame($r['invoice_number'],$i->fresh()->invoice_number);
    }

    public function test_changed_identity_source_and_pending_payment_reject_issuance(): void
    {
        $i=Fixture::draft();$this->enable();
        $p=$this->service()->preview($i->issuer,$i->public_id);
        $i->recipient->update(['name'=>'Changed buyer']);
        $this->reject(fn()=>$this->service()->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true),409);
        $p=$this->service()->preview($i->issuer,$i->public_id);
        $i->order->update(['total'=>'26.00']);
        $this->reject(fn()=>$this->service()->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true),409);
        $i->order->update(['total'=>'25.00']);
        $method=CommercePaymentMethod::query()->create(['name'=>'Synthetic bank','provider'=>'bank_transfer']);
        $i->order->payments()->create(['number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,
            'method_name'=>'Synthetic bank','provider'=>'bank_transfer','status'=>'manual_review','live_mode'=>false]);
        $this->reject(fn()=>$this->service()->preview($i->issuer,$i->public_id),409);
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',0);
        $this->assertDatabaseCount('marketplace_invoice_snapshots',0);
        $this->assertDatabaseCount('marketplace_invoice_outbox',0);
    }

    public function test_late_outbox_failure_rolls_back_all_issuance_records(): void
    {
        $i=Fixture::draft();$this->enable();$before=Fixture::protectedRecords();
        $p=$this->service()->preview($i->issuer,$i->public_id);$id=(string)Str::uuid();
        MarketplaceInvoiceOutbox::creating(fn()=>throw new \RuntimeException('Synthetic late failure'));
        try {
            try {$this->service()->issue($i->issuer,$i->public_id,$p['version'],$id,true);$this->fail('Expected rollback.');}
            catch (\RuntimeException $e) {$this->assertSame('Synthetic late failure',$e->getMessage());}
        } finally {MarketplaceInvoiceOutbox::flushEventListeners();}
        $this->assertSame($before,Fixture::protectedRecords());
        foreach (['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_outbox'] as $table) {
            $this->assertDatabaseCount($table,0);
        }
        $r=$this->service()->issue($i->issuer,$i->public_id,$p['version'],$id,true);
        $this->assertFalse($r['replayed']);
        $this->assertSame('issued',$i->fresh()->status);
    }

    public function test_collision_and_cross_operation_request_conflict(): void
    {
        $a=Fixture::draft();$b=Fixture::draft();$this->enable();
        $first=$this->issue($a);
        $number=$first['invoice_number'];
        $fallback=$number==='inv-1234567890'?'inv-9876543210':'inv-1234567890';
        $allocator=new class($number,$fallback) extends InvoiceNumberAllocator {
            private int $calls=0;
            public function __construct(private string $first,private string $second) {}
            protected function candidate(): string {return $this->calls++===0?$this->first:$this->second;}
        };
        $service=new InvoiceLifecycleService(app(\App\Policies\MarketplaceInvoicePolicy::class),$allocator);
        $p=$service->preview($b->issuer,$b->public_id);
        $used=DB::table('mcp_invoice_operations')->where('actor_id',$b->issuer_id)->value('request_id');
        $this->reject(fn()=>$service->issue($b->issuer,$b->public_id,$p['version'],$used,true),409);
        $r=$service->issue($b->issuer,$b->public_id,$p['version'],(string)Str::uuid(),true);
        $this->assertSame($fallback,$r['invoice_number']);
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',2);
    }

    public function test_cancelled_model_save_cannot_commit_partial_issuance(): void
    {
        $i=Fixture::draft();$this->enable();$before=Fixture::protectedRecords();
        $p=$this->service()->preview($i->issuer,$i->public_id);
        MarketplaceInvoiceOutbox::creating(fn()=>false);
        try {
            try {$this->service()->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);$this->fail('Expected cancelled save rollback.');}
            catch (\RuntimeException $e) {$this->assertSame('Invoice outbox persistence failed.',$e->getMessage());}
        } finally {MarketplaceInvoiceOutbox::flushEventListeners();}
        $this->assertSame($before,Fixture::protectedRecords());
        foreach (['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_outbox'] as $table) {
            $this->assertDatabaseCount($table,0);
        }
    }
}
