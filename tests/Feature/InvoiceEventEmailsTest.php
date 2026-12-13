<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Support\EmailOutbox;
use App\Support\EmailActionLinks;
use App\Support\EmailTemplates;
use App\Support\InvoiceEventEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class InvoiceEventEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_templates_stay_inert_without_native_bridge_and_cannot_use_generic_queue(): void
    {
        Mail::fake();
        $user = new User(['name'=>'Invoice fixture', 'email'=>'invoice@example.test']);
        $fallback = ['subject'=>'Native', 'heading'=>'Native', 'body'=>'Native copy', 'button'=>'View invoice'];
        foreach ([...InvoiceEventEmails::EVENTS, 'commerce.invoice.payment_due'] as $event) {
            $this->assertFalse(InvoiceEventEmails::connected($event));
            $this->assertFalse(EmailTemplates::defaults($event)['enabled']);
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
            $this->assertFalse(EmailOutbox::template($event)['enabled']);
            $this->assertNull(EmailOutbox::queue($event, 1, 'fixture', [], '/account/invoices'));
            $this->assertNull(EmailActionLinks::previewPath($event));
        }
        $this->assertSame($fallback, InvoiceEventEmails::copyForDelivery($user, 'original', 'en', $fallback));
        $this->assertSame($fallback, InvoiceEventEmails::copyForDelivery($user, 'void', 'km', $fallback));
        $this->assertDatabaseCount('email_deliveries', 0);
        Mail::assertNothingSent();
    }

    public function test_only_enabled_connected_invoice_copy_is_rendered_without_private_details(): void
    {
        $user = new User(['name'=>'Invoice fixture']);
        $fallback = ['subject'=>'Native', 'heading'=>'Native', 'body'=>'Native copy', 'button'=>'View invoice'];
        foreach (InvoiceEventEmails::EVENTS as $event) {
            $template = EmailTemplates::defaults($event);
            $this->assertSame($fallback, InvoiceEventEmails::selectCopy($template, $user, $fallback));
            $enabled = [...$template,'enabled'=>true,'connection'=>'connected','body'=>'Hello {{name}}. {{message}}'];
            $this->assertSame('Hello Invoice fixture.', InvoiceEventEmails::selectCopy($enabled, $user, $fallback)['body']);
            $this->assertSame($fallback, InvoiceEventEmails::selectCopy([...$enabled,'event'=>'commerce.invoice.payment_due'], $user, $fallback));
        }
    }
}
