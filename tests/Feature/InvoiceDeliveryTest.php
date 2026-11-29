<?php
namespace Tests\Feature;

use App\Models\{AccountNotification,MarketplaceInvoice,MarketplaceInvoiceOutbox,User};
use App\Support\Invoices\{InvoiceLifecycleService,InvoicePdfService,InvoicePdfStorage,InvoiceVoidService,InvoiceDeliveryService,InvoiceDeliveryCopy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Storage,Mail};
use Illuminate\Support\Str;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class InvoiceDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp():void
    {
        parent::setUp();Http::preventStrayRequests();Storage::fake(InvoicePdfStorage::DISK);$this->withoutVite();
        config(['mail.default'=>'array','app.url'=>'http://localhost']);
    }
    private function issued():MarketplaceInvoice
    {
        $i=Fixture::draft();$i->recipient->markEmailAsVerified();Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_worker_enabled'=>true]);
        $s=app(InvoiceLifecycleService::class);$p=$s->preview($i->issuer,$i->public_id);
        $s->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());return $i->fresh();
    }
    private function enable():void
    {
        config(['invoice_lifecycle.delivery_enabled'=>true,'invoice_lifecycle.delivery_worker_enabled'=>true]);
    }
    private function args(MarketplaceInvoice $i):array
    {
        $p=app(InvoiceDeliveryService::class)->preview($i->issuer,$i->public_id);
        return ['expected_version'=>$p['version'],'request_id'=>(string)Str::uuid(),'confirm'=>'1'];
    }
    private function queue(MarketplaceInvoice $i):array
    {
        $a=$this->args($i);
        return app(InvoiceDeliveryService::class)->request($i->issuer,$i->public_id,$a['expected_version'],$a['request_id'],true);
    }
    private function row():MarketplaceInvoiceOutbox
    {
        return MarketplaceInvoiceOutbox::query()->where('kind','like','delivery.%')->sole();
    }
    private function protectedRecords():array
    {
        return array_diff_key(Fixture::protectedRecords(),array_flip(['mcp_invoice_operations','audit_events','account_notifications']));
    }
    public function test_disabled_and_confirmed_recipient_only_delivery():void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $i=$this->issued();$s=app(InvoiceDeliveryService::class);
        $review=route('studio.invoices.delivery-review',$i->public_id);$post=route('studio.invoices.deliver',$i->public_id);
        $this->assertFalse(config('invoice_lifecycle.delivery_enabled'));$this->assertFalse(config('invoice_lifecycle.delivery_worker_enabled'));
        $this->actingAs($i->issuer)->get($review)->assertNotFound();$this->assertSame('disabled',$s->runOne());
        $this->enable();$before=$this->protectedRecords();
        $this->get($review)->assertOk()->assertSee('name="confirm" value="1" required',false)->assertHeader('Cache-Control','no-store, private');
        $a=$this->args($i);
        $this->postJson($post,[...$a,'recipient'=>'other@example.test'])->assertUnprocessable();
        $this->postJson($post,[...$a,'confirm'=>true])->assertUnprocessable();
        $this->actingAs($i->recipient)->get($review)->assertForbidden();
        $other=User::query()->create(['name'=>'Unrelated','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'super_admin']);
        $this->actingAs($other)->get($review)->assertNotFound();
        $this->actingAs($i->issuer)->post($post,$a)->assertRedirect();
        $this->post($post,$a)->assertRedirect();
        $this->postJson($post,[...$a,'request_id'=>(string)Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('account_notifications',0);
        $this->assertSame('pending',$this->row()->state);
        $this->assertSame('completed',$s->runOne());$this->assertSame('idle',$s->runOne());
        $this->assertSame('completed',$this->row()->state);$this->assertSame(1,$this->row()->attempts);
        $n=AccountNotification::query()->sole();$this->assertSame($i->recipient_id,$n->user_id);
        $this->assertSame('/account/invoices/'.$i->public_id,$n->target_path);
        $this->assertSame('invoice.delivery.original',$n->event);
        $this->assertSame(1,DB::table('audit_events')->where('event','invoice.delivery.accepted')->count());
        $this->assertSame(array_diff_key($before,['users'=>true]),array_diff_key($this->protectedRecords(),['users'=>true]));
        $this->get(route('studio.invoices.show',$i->public_id))->assertOk()->assertSee('Accepted by mail transport');
        $this->actingAs($i->recipient)->get(route('account.invoices.show',$i->public_id))->assertOk()->assertDontSee('Review delivery');
        $this->assertCount(1,Mail::mailer()->getSymfonyTransport()->messages());
    }
    public function test_stale_address_and_preflight_retries_never_send():void
    {
        $i=$this->issued();$this->enable();$s=app(InvoiceDeliveryService::class);
        $a=$this->args($i);$i->recipient->update(['email'=>'changed@example.test']);
        $i->recipient->markEmailAsVerified();
        $this->actingAs($i->issuer)->postJson(route('studio.invoices.deliver',$i->public_id),$a)->assertConflict();
        $this->queue($i);
        $i->recipient->update(['email'=>'later@example.test']);
        for($n=1;$n<=5;$n++){
            $this->assertSame($n===5?'failed':'retry',$s->runOne());
            $this->assertSame($n,$this->row()->attempts);$this->assertSame('idle',$s->runOne());
            $this->travel(16)->minutes();
        }
        $this->assertDatabaseCount('account_notifications',0);
        $this->assertCount(0,Mail::mailer()->getSymfonyTransport()->messages());
        $this->travelBack();
    }
    public function test_expired_lease_and_uncertain_handoff_are_not_resent():void
    {
        $i=$this->issued();$this->enable();$this->queue($i);$s=app(InvoiceDeliveryService::class);
        $this->row()->forceFill(['state'=>'leased','lease_token'=>(string)Str::uuid(),'leased_until'=>now()->subMinute()])->save();
        AccountNotification::creating(fn()=>false);
        try{$this->assertSame('uncertain',$s->runOne());}
        finally{AccountNotification::flushEventListeners();}
        $this->assertSame('uncertain',$this->row()->state);
        $this->assertCount(1,Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertSame('idle',$s->runOne());$this->assertDatabaseCount('account_notifications',0);
        $this->actingAs($i->issuer)->get(route('studio.invoices.delivery-review',$i->public_id))->assertConflict();
        $this->row()->forceFill(['state'=>'sending','lease_token'=>(string)Str::uuid(),'leased_until'=>now()->subMinute()])->save();
        $this->assertSame('uncertain',$s->runOne());
        $this->assertCount(1,Mail::mailer()->getSymfonyTransport()->messages());
    }
    public function test_void_invalidates_queued_original_and_marked_delivery_succeeds():void
    {
        $i=$this->issued();$this->enable();$this->queue($i);
        config(['invoice_lifecycle.void_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>true]);
        $v=app(InvoiceVoidService::class);$p=$v->preview($i->issuer,$i->public_id,'Synthetic correction');
        $v->void($i->issuer,$i->public_id,'Synthetic correction',$p['version'],(string)Str::uuid(),true);
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $s=app(InvoiceDeliveryService::class);$this->assertSame('retry',$s->runOne());
        $this->queue($i->fresh());$this->assertSame('completed',$s->runOne());
        $this->assertSame('invoice.delivery.void',AccountNotification::query()->sole()->event);
        $this->assertCount(1,Mail::mailer()->getSymfonyTransport()->messages());
    }
    public function test_delivery_throttle_is_independent_and_enforced():void
    {
        $i=$this->issued();$this->enable();$this->actingAs($i->issuer);
        // The existing invoice PDF route consumes the shared numeric bucket.
        for($n=0;$n<6;$n++)$this->get(route('studio.invoices.pdf',$i->public_id))->assertOk();
        $review=route('studio.invoices.delivery-review',$i->public_id);
        $post=route('studio.invoices.deliver',$i->public_id);
        $this->get($review)->assertOk();
        $a=$this->args($i);
        for($n=0;$n<5;$n++)$this->post($post,$a)->assertRedirect(route('studio.invoices.show',$i->public_id));
        $this->postJson($post,$a)->assertStatus(429);
        $this->assertSame('pending',$this->row()->state);
        $this->assertDatabaseCount('account_notifications',0);
        $this->assertCount(0,Mail::mailer()->getSymfonyTransport()->messages());
    }
    public function test_copy_and_url_safety():void
    {
        $id=(string)Str::uuid();
        foreach(['en','km','zh','th','vi'] as $locale){
            $a=InvoiceDeliveryCopy::make($locale,'original');$v=InvoiceDeliveryCopy::make($locale,'void');
            $this->assertNotSame($a['subject'],$v['subject']);$this->assertNotEmpty($a['button']);
        }
        $this->assertSame('http://localhost/account/invoices/'.$id,InvoiceDeliveryCopy::url($id));
        config(['app.url'=>'https://example.test?x=1']);
        $this->expectException(\RuntimeException::class);InvoiceDeliveryCopy::url($id);
    }
}
