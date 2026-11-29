<?php

namespace Tests\Feature;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceSnapshot,MarketplaceInvoiceDocument,MarketplaceInvoiceVoid,MarketplaceInvoiceOutbox};
use App\Support\Invoices\InvoiceNumberAllocator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Schema};
use LogicException;
use RuntimeException;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class InvoiceLifecycleFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function allocator(array $candidates): InvoiceNumberAllocator
    {
        return new class($candidates) extends InvoiceNumberAllocator {
            public int $calls=0;
            public function __construct(private array $values) {}
            protected function candidate(): string
            {
                $i=min($this->calls++,count($this->values)-1);
                return $this->values[$i];
            }
        };
    }

    private function rejected(callable $action,string $type): void
    {
        try { $action(); $this->fail('Expected rejection: '.$type); }
        catch (\Throwable $e) {
            $this->assertInstanceOf($type,$e);
        }
    }

    public function test_additive_schema_and_disabled_flags_preserve_private_draft(): void
    {
        foreach (['issuance_enabled','numbering_reconciled','void_enabled','pdf_enabled','delivery_enabled','mcp_read_enabled','mcp_write_enabled'] as $flag) {
            $this->assertFalse(config('invoice_lifecycle.'.$flag));
        }
        foreach (['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents',
            'marketplace_invoice_voids','marketplace_invoice_outbox'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
            $this->assertDatabaseCount($table,0);
        }
        $draft=Fixture::draft();
        $before=Fixture::protectedRecords();
        $this->rejected(fn()=>app(InvoiceNumberAllocator::class)->reserve($draft->id),LogicException::class);
        config(['invoice_lifecycle.issuance_enabled'=>true]);
        $this->rejected(fn()=>app(InvoiceNumberAllocator::class)->reserve($draft->id),LogicException::class);
        $this->assertNull($draft->fresh()->invoice_number);
        $this->assertSame($before,Fixture::protectedRecords());
    }

    public function test_random_format_unique_reservation_and_collision_retry(): void
    {
        $first=Fixture::draft();$second=Fixture::draft();$third=Fixture::draft();
        Fixture::enableAllocator();
        $before=Fixture::protectedRecords();
        $random=DB::transaction(fn()=>app(InvoiceNumberAllocator::class)->reserve($first->id));
        $this->assertMatchesRegularExpression('/^inv-[1-9][0-9]{9}$/D',$random);
        $fallback=$random==='inv-1234567890'?'inv-9876543210':'inv-1234567890';
        $allocator=$this->allocator([$random,$fallback]);
        $number=DB::transaction(fn()=>$allocator->reserve($second->id));
        $this->assertSame(2,$allocator->calls);
        $this->assertNotSame($random,$number);
        $this->assertDatabaseHas('marketplace_invoice_number_reservations',['marketplace_invoice_id'=>$second->id,'invoice_number'=>$number]);
        $this->rejected(fn()=>DB::transaction(fn()=>$allocator->reserve($second->id)),LogicException::class);
        $exhausted=$this->allocator([$random]);
        $this->rejected(fn()=>DB::transaction(fn()=>$exhausted->reserve($third->id)),RuntimeException::class);
        $this->assertSame(InvoiceNumberAllocator::MAX_ATTEMPTS,$exhausted->calls);
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',2);
        $this->assertSame($before,Fixture::protectedRecords());
    }

    public function test_failed_enclosing_transaction_rolls_back_reservation(): void
    {
        $draft=Fixture::draft();
        Fixture::enableAllocator();
        $before=Fixture::protectedRecords();
        $this->rejected(fn()=>DB::transaction(function()use($draft): void {
            $this->allocator(['inv-1111111111'])->reserve($draft->id);
            throw new RuntimeException('Synthetic late transaction failure.');
        }),RuntimeException::class);
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',0);
        $this->assertSame($before,Fixture::protectedRecords());
        $this->assertSame('inv-1111111111',DB::transaction(fn()=>$this->allocator(['inv-1111111111'])->reserve($draft->id)));
    }

    public function test_legacy_issued_number_and_invalid_candidates_are_rejected(): void
    {
        $legacy=Fixture::draft();$draft=Fixture::draft();$third=Fixture::draft();
        // Synthetic legacy document state, no actual issuance service.
        $legacy->forceFill(['status'=>'issued','invoice_number'=>'inv-2222222222','issued_at'=>now()])->save();
        Fixture::enableAllocator();
        $allocator=$this->allocator(['inv-2222222222','inv-3333333333']);
        $this->assertSame('inv-3333333333',DB::transaction(fn()=>$allocator->reserve($draft->id)));
        $this->assertSame(2,$allocator->calls);
        $this->rejected(fn()=>DB::transaction(fn()=>$allocator->reserve($legacy->id)),LogicException::class);
        foreach (['INV-1234567890','inv-0123456789','inv-123456789','inv-12345678901'] as $invalid) {
            $this->rejected(fn()=>DB::transaction(fn()=>$this->allocator([$invalid])->reserve($third->id)),LogicException::class);
        }
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);
    }

    public function test_append_only_records_and_encrypted_payloads(): void
    {
        $draft=Fixture::draft();
        Fixture::enableAllocator();
        DB::transaction(fn()=>$this->allocator(['inv-4444444444'])->reserve($draft->id));
        $json=json_encode(['number'=>'inv-4444444444','total'=>'25.00','name'=>'synthetic billing identity'],JSON_THROW_ON_ERROR);
        $snapshot=new MarketplaceInvoiceSnapshot;
        $snapshot->forceFill(['marketplace_invoice_id'=>$draft->id,'issuer_id'=>$draft->issuer_id,'recipient_id'=>$draft->recipient_id,'schema_version'=>1,'payload'=>$json,
            'payload_sha256'=>hash('sha256',$json),'sealed_at'=>now()])->save();
        $this->assertSame($json,$snapshot->fresh()->payload);
        $this->assertArrayNotHasKey('payload',$snapshot->toArray());
        $this->assertNotSame($json,DB::table('marketplace_invoice_snapshots')->value('payload'));
        $document=new MarketplaceInvoiceDocument;
        $document->forceFill(['marketplace_invoice_id'=>$draft->id,'kind'=>'original','storage_disk'=>'private',
            'storage_key'=>'synthetic.pdf','content_sha256'=>str_repeat('a',64),'byte_size'=>42,
            'template_version'=>'fixture-v1','generated_at'=>now()])->save();
        $void=new MarketplaceInvoiceVoid;
        $void->forceFill(['marketplace_invoice_id'=>$draft->id,'actor_id'=>$draft->issuer_id,'reason'=>'synthetic reason','voided_at'=>now()])->save();
        $outbox=new MarketplaceInvoiceOutbox;
        $outbox->forceFill(['marketplace_invoice_id'=>$draft->id,'kind'=>'pdf','dedupe_key'=>str_repeat('b',64),
            'payload'=>'synthetic payload','available_at'=>now()])->save();
        foreach (['marketplace_invoice_number_reservations'=>'invoice_number','marketplace_invoice_snapshots'=>'payload_sha256',
            'marketplace_invoice_documents'=>'kind','marketplace_invoice_voids'=>'reason'] as $table=>$column) {
            $this->rejected(fn()=>DB::table($table)->update([$column=>'tampered']),QueryException::class);
            $this->rejected(fn()=>DB::table($table)->delete(),QueryException::class);
            $this->assertDatabaseCount($table,1);
        }
        $this->rejected(fn()=>DB::table('marketplace_invoice_snapshots')->insert([
            'marketplace_invoice_id'=>$draft->id,'issuer_id'=>$draft->issuer_id,'recipient_id'=>$draft->recipient_id,'schema_version'=>1,'payload'=>'duplicate',
            'payload_sha256'=>str_repeat('a',64),'sealed_at'=>now(),
        ]),QueryException::class);
        $this->assertNotSame('synthetic payload',DB::table('marketplace_invoice_outbox')->value('payload'));
        $this->assertNotSame('synthetic reason',DB::table('marketplace_invoice_voids')->value('reason'));
        $this->assertDatabaseHas('marketplace_invoice_outbox',['marketplace_invoice_id'=>$draft->id,'state'=>'pending','attempts'=>0]);
        $this->assertSame('draft',$draft->fresh()->status);
        $this->assertNull($draft->fresh()->invoice_number);
    }
}
