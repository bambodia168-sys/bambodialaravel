<?php
namespace Tests\Feature;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceDocument,MarketplaceInvoiceOutbox,MarketplaceInvoiceVoid,User};
use App\Support\Invoices\{InvoiceLifecycleService,InvoicePdfService,InvoicePdfStorage,InvoiceVoidService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Storage};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class InvoiceVoidTest extends TestCase
{
    use RefreshDatabase;
    private const REASON='សេវាកម្ម 服务 บริการ Dịch vụ — Synthetic correction';

    protected function setUp(): void
    {
        parent::setUp();Http::preventStrayRequests();Storage::fake(InvoicePdfStorage::DISK);$this->withoutVite();
    }
    private function issued(): MarketplaceInvoice
    {
        $i=Fixture::draft();Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true]);
        $s=app(InvoiceLifecycleService::class);
        $p=$s->preview($i->issuer,$i->public_id);
        $s->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);
        return $i->fresh();
    }
    private function enable(): void
    {
        config(['invoice_lifecycle.void_enabled'=>true,'invoice_lifecycle.pdf_enabled'=>true,
            'invoice_lifecycle.pdf_worker_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>true]);
    }
    private function args(MarketplaceInvoice $i): array
    {
        $p=app(InvoiceVoidService::class)->preview($i->issuer,$i->public_id,self::REASON);
        return ['reason'=>self::REASON,'expected_version'=>$p['version'],'request_id'=>(string)Str::uuid(),'confirm'=>'1'];
    }
    private function commerce(): array
    {
        return array_diff_key(Fixture::protectedRecords(),array_flip(['marketplace_invoices','mcp_invoice_operations','audit_events']));
    }
    public function test_default_gates_and_participant_isolation(): void
    {
        $i=$this->issued();$review=route('studio.invoices.void-review',$i->public_id);
        $post=route('studio.invoices.void',$i->public_id);
        $this->assertFalse(config('invoice_lifecycle.void_enabled'));
        $this->actingAs($i->issuer)->get(route('studio.invoices.show',$i->public_id))->assertOk()->assertDontSee('Review void');
        $this->postJson($review,['reason'=>self::REASON])->assertNotFound();
        $this->postJson($post,[])->assertNotFound();
        $this->enable();
        $this->actingAs($i->recipient)->get(route('account.invoices.show',$i->public_id))->assertOk()->assertDontSee('Review void');
        $this->postJson($review,['reason'=>self::REASON])->assertForbidden();
        $other=User::query()->create(['name'=>'Unrelated admin','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'super_admin']);
        $this->actingAs($other)->postJson($review,['reason'=>self::REASON])->assertNotFound();
        $this->postJson($post,$this->args($i))->assertNotFound();
        $this->assertDatabaseCount('marketplace_invoice_voids',0);
    }

    public function test_terminal_void_replay_original_bytes_and_participant_download(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $i=$this->issued();$this->enable();
        $s=app(InvoicePdfService::class);
        $this->assertSame('completed',$s->runOne());
        $original=MarketplaceInvoiceDocument::query()->sole();
        $bytes=app(InvoicePdfStorage::class)->verified($original,$i->public_id);
        $snapshot=DB::table('marketplace_invoice_snapshots')->sole();
        $number=$i->invoice_number;$before=$this->commerce();
        $review=route('studio.invoices.void-review',$i->public_id);$post=route('studio.invoices.void',$i->public_id);
        $show=route('studio.invoices.show',$i->public_id);$account=route('account.invoices.show',$i->public_id);
        $this->actingAs($i->issuer)->get($show)->assertOk()->assertSee('Review void');
        $this->post($review,['reason'=>self::REASON])->assertOk()->assertSee(self::REASON)
            ->assertSee('name="confirm" value="1" required',false)->assertHeader('Cache-Control','no-store, private');
        $this->assertDatabaseCount('marketplace_invoice_voids',0);
        $args=$this->args($i);
        $this->postJson($post,[...$args,'confirm'=>true])->assertUnprocessable();
        $this->postJson($post,[...$args,'total'=>'1.00'])->assertUnprocessable();
        $this->postJson($post,[...$args,'reason'=>'Changed reason'])->assertConflict();
        $this->post($post,$args)->assertRedirect($show);
        $this->post($post,$args)->assertRedirect($show);
        $this->postJson($post,[...$args,'request_id'=>(string)Str::uuid()])->assertConflict();
        $i->refresh();$this->assertSame('void',$i->status);$this->assertSame(3,$i->revision);$this->assertSame($number,$i->invoice_number);
        $v=MarketplaceInvoiceVoid::query()->sole();$this->assertSame(self::REASON,$v->reason);
        $this->assertNotSame(self::REASON,DB::table('marketplace_invoice_voids')->sole()->reason);
        $this->assertSame((array)$snapshot,(array)DB::table('marketplace_invoice_snapshots')->sole());
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);
        $this->assertDatabaseCount('marketplace_invoice_voids',1);
        $this->assertSame(1,DB::table('audit_events')->where('event','invoice.void')->count());
        $this->get(route('studio.invoices.pdf',$i->public_id))->assertNotFound();
        $this->get($show)->assertOk()->assertSee(self::REASON)->assertSee('VOID — NOT PAYABLE')->assertDontSee('Review void');
        $this->assertSame('completed',$s->runOne());
        $this->assertSame('idle',$s->runOne());
        $doc=MarketplaceInvoiceDocument::query()->where('kind','void')->sole();
        $this->assertSame('invoice-void-v1',$doc->template_version);
        $marked=app(InvoicePdfStorage::class)->verified($doc,$i->public_id,'void');
        $this->assertNotSame($bytes,$marked);
        $this->assertSame($bytes,app(InvoicePdfStorage::class)->verified($original,$i->public_id));
        $r=$this->get(route('studio.invoices.pdf',$i->public_id))->assertOk()->assertHeader('Content-Disposition','attachment; filename="'.$number.'-void.pdf"');
        $this->assertSame($marked,$r->getContent());
        config(['invoice_lifecycle.void_enabled'=>false,'invoice_lifecycle.pdf_multilingual_enabled'=>false]);
        $this->actingAs($i->recipient)->get($account)->assertOk()->assertSee(self::REASON)->assertSee('Download void PDF')->assertDontSee('Review void');
        $this->assertSame($marked,$this->get(route('account.invoices.pdf',$i->public_id))->assertOk()->getContent());
        $this->assertSame($before,$this->commerce());
    }

    public function test_changed_payment_evidence_and_cancelled_persistence_fail_closed(): void
    {
        $i=$this->issued();$this->enable();$args=$this->args($i);$post=route('studio.invoices.void',$i->public_id);
        $before=Fixture::protectedRecords();
        MarketplaceInvoiceOutbox::creating(fn()=>false);
        try{
            try{app(InvoiceVoidService::class)->void($i->issuer,$i->public_id,self::REASON,$args['expected_version'],$args['request_id'],true);$this->fail('Expected rollback.');}
            catch(\RuntimeException $e){$this->assertSame('Void PDF intent persistence failed.',$e->getMessage());}
        }finally{MarketplaceInvoiceOutbox::flushEventListeners();}
        $this->assertSame($before,Fixture::protectedRecords());
        $this->assertDatabaseCount('marketplace_invoice_voids',0);
        $this->assertDatabaseCount('marketplace_invoice_outbox',1);
        $i->order->update(['status'=>'completed','receipt_number'=>(string)Str::uuid(),'completed_at'=>now()]);
        $this->actingAs($i->issuer)->postJson($post,$args)->assertConflict();
        $this->assertSame('issued',$i->fresh()->status);
        $this->assertDatabaseCount('marketplace_invoice_voids',0);
    }

    public function test_pending_original_is_retained_when_voided_before_rendering(): void
    {
        $i=$this->issued();$this->enable();$args=$this->args($i);
        app(InvoiceVoidService::class)->void($i->issuer,$i->public_id,self::REASON,$args['expected_version'],$args['request_id'],true);
        $s=app(InvoicePdfService::class);
        $this->assertSame('completed',$s->runOne());
        $this->actingAs($i->recipient)->get(route('account.invoices.pdf',$i->public_id))->assertNotFound();
        $this->assertSame('completed',$s->runOne());
        $this->assertSame('idle',$s->runOne());
        $this->assertDatabaseCount('marketplace_invoice_documents',2);
        $this->get(route('account.invoices.pdf',$i->public_id))->assertOk()->assertHeader('Content-Disposition','attachment; filename="'.$i->invoice_number.'-void.pdf"');
    }
}
