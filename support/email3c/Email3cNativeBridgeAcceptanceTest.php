<?php

namespace Tests\Feature;

use App\Models\{AccountNotification,EmailDelivery,EmailTemplate,MarketplaceInvoice,MarketplaceInvoiceOutbox};
use App\Support\{EmailActionLinks,EmailOutbox,EmailTemplates,InvoiceEventEmails};
use App\Support\Invoices\{InvoiceLifecycleService,InvoicePdfService,InvoicePdfStorage,InvoiceVoidService,InvoiceDeliveryService,InvoiceDeliveryCopy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Mail,Storage};
use Illuminate\Support\Str;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class Email3cNativeBridgeAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Http::preventStrayRequests();
        Storage::fake(InvoicePdfStorage::DISK);
        $this->withoutVite();
        config(['mail.default'=>'array','app.url'=>'http://localhost']);
        $this->assertInstanceOf(\Illuminate\Mail\Transport\ArrayTransport::class, Mail::mailer()->getSymfonyTransport());
        $this->assertSame(1, InvoiceDeliveryService::EMAIL3C_TEMPLATE_BRIDGE);
    }

    private function issued(string $locale='en'): MarketplaceInvoice
    {
        $i=Fixture::draft();
        $i->recipient->forceFill(['locale'=>$locale])->save();
        $i->recipient->markEmailAsVerified();
        Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_worker_enabled'=>true]);
        $s=app(InvoiceLifecycleService::class);
        $p=$s->preview($i->issuer,$i->public_id);
        $s->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $this->assertCount(0,$this->messages());
        $this->assertDatabaseCount('email_deliveries',0);
        $this->assertSame(0,MarketplaceInvoiceOutbox::query()->where('kind','like','delivery.%')->count());
        config(['invoice_lifecycle.delivery_enabled'=>true,'invoice_lifecycle.delivery_worker_enabled'=>true]);
        return $i->fresh();
    }

    private function messages(): \Illuminate\Support\Collection
    {
        return collect(Mail::mailer()->getSymfonyTransport()->messages());
    }

    private function queue(MarketplaceInvoice $i): void
    {
        $s=app(InvoiceDeliveryService::class);
        $p=$s->preview($i->issuer,$i->public_id);
        $id=(string)Str::uuid();
        $r=$s->request($i->issuer,$i->public_id,$p['version'],$id,true);
        $this->assertFalse($r['replayed']);
        $this->assertTrue($s->request($i->issuer,$i->public_id,$p['version'],$id,true)['replayed']);
    }

    private function verifyMessage(MarketplaceInvoice $i,string $subject): void
    {
        $this->assertCount(1,$this->messages());
        $mail=$this->messages()->last()->getOriginalMessage();
        $this->assertSame($subject,$mail->getSubject());
        $this->assertSame($i->recipient->email,$mail->getTo()[0]->getAddress());
        $url=InvoiceDeliveryCopy::url($i->public_id);
        $this->assertStringContainsString($url,$mail->getHtmlBody());
        $this->assertStringContainsString($url,$mail->getTextBody());
        $this->assertDatabaseCount('email_deliveries',0);
        $this->assertSame($i->recipient_id,AccountNotification::query()->sole()->user_id);
        $this->assertSame('idle',app(InvoiceDeliveryService::class)->runOne());
        $this->assertCount(1,$this->messages());
    }

    public function test_enabled_issued_copy_uses_only_confirmed_native_delivery(): void
    {
        $i=$this->issued();
        $key=InvoiceEventEmails::EVENTS[0];
        $this->assertTrue(InvoiceEventEmails::connected($key));
        $this->assertFalse(EmailOutbox::template($key)['enabled']);
        EmailTemplate::query()->create(['event'=>$key,'enabled'=>true,'subject'=>'Isolated issued invoice','body'=>'Hello {{name}}. Review your invoice.']);
        $this->assertTrue(EmailOutbox::template($key)['enabled']);
        $this->assertNull(EmailOutbox::queue($key,$i->recipient_id,'not-native',[],'/account/invoices'));
        $this->assertNull(EmailActionLinks::resolve($key,'/account/orders'));
        $this->assertSame(route('account.invoices.index',absolute:false),EmailActionLinks::previewPath($key));
        $this->queue($i);
        $this->assertSame('completed',app(InvoiceDeliveryService::class)->runOne());
        $this->verifyMessage($i,'Isolated issued invoice');
        $this->assertSame('invoice.delivery.original',AccountNotification::query()->sole()->event);
    }

    public function test_disabled_copy_keeps_native_english_delivery(): void
    {
        $i=$this->issued();
        EmailTemplate::query()->create(['event'=>InvoiceEventEmails::EVENTS[0],'enabled'=>false,'subject'=>'Must not be used']);
        $this->queue($i);
        $this->assertSame('completed',app(InvoiceDeliveryService::class)->runOne());
        $this->verifyMessage($i,InvoiceDeliveryCopy::make('en','original')['subject']);
    }

    public function test_enabled_english_copy_preserves_non_english_native_delivery(): void
    {
        $i=$this->issued('km');
        EmailTemplate::query()->create(['event'=>InvoiceEventEmails::EVENTS[0],'enabled'=>true,'subject'=>'Must not replace Khmer']);
        $this->queue($i);
        $this->assertSame('completed',app(InvoiceDeliveryService::class)->runOne());
        $this->verifyMessage($i,InvoiceDeliveryCopy::make('km','original')['subject']);
    }

    public function test_void_copy_requires_native_void_delivery_and_payment_reminder_stays_inert(): void
    {
        $i=$this->issued();
        config(['invoice_lifecycle.void_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>true]);
        $v=app(InvoiceVoidService::class);
        $p=$v->preview($i->issuer,$i->public_id,'Synthetic correction');
        $v->void($i->issuer,$i->public_id,'Synthetic correction',$p['version'],(string)Str::uuid(),true);
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $this->assertCount(0,$this->messages());
        $i=$i->fresh();
        EmailTemplate::query()->create(['event'=>InvoiceEventEmails::EVENTS[1],'enabled'=>true,'subject'=>'Isolated void invoice']);
        EmailTemplate::query()->create(['event'=>'commerce.invoice.payment_due','enabled'=>true]);
        $this->assertFalse(EmailOutbox::template('commerce.invoice.payment_due')['enabled']);
        $this->assertNull(EmailOutbox::queue('commerce.invoice.payment_due',$i->recipient_id,'reminder',[],'/account/invoices'));
        $this->queue($i);
        $this->assertSame('completed',app(InvoiceDeliveryService::class)->runOne());
        $this->verifyMessage($i,'Isolated void invoice');
        $this->assertSame('invoice.delivery.void',AccountNotification::query()->sole()->event);
    }

    public function test_uncertain_native_handoff_is_not_replayed_with_custom_copy(): void
    {
        $i=$this->issued();
        EmailTemplate::query()->create(['event'=>InvoiceEventEmails::EVENTS[0],'enabled'=>true,'subject'=>'Uncertain fixture']);
        $this->queue($i);
        AccountNotification::creating(fn()=>false);
        try { $this->assertSame('uncertain',app(InvoiceDeliveryService::class)->runOne()); }
        finally { AccountNotification::flushEventListeners(); }
        $this->assertSame('uncertain',MarketplaceInvoiceOutbox::query()->where('kind','delivery.original')->sole()->state);
        $this->assertCount(1,$this->messages());
        $this->assertSame('idle',app(InvoiceDeliveryService::class)->runOne());
        $this->assertCount(1,$this->messages());
        $this->assertDatabaseCount('email_deliveries',0);
    }
}
