<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Support\EmailOutbox;
use App\Support\EmailActionLinks;
use App\Support\EmailTemplateLibrary;
use App\Support\EmailTemplates;
use App\Support\OrderPaymentEmails;
use App\Support\LicenseLifecycleEmails;
use App\Support\CreatorApplicationEmails;
use App\Support\CollaborationEmails;
use App\Support\IdentityReviewEmails;
use App\Support\SupportConversationEmails;
use App\Support\SupportTransitionEmails;
use App\Support\AccountSecurityEmails;
use App\Support\AdministrativeAccountEmails;
use App\Support\InvoiceEventEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmailTemplateLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_preserves_legacy_keys_and_planned_templates_are_inert(): void
    {
        $audit = json_decode(file_get_contents(base_path('docs/email/email-template-coverage.json')), true, 512, JSON_THROW_ON_ERROR);
        $catalog = EmailTemplates::catalog();
        $this->assertCount(149, $catalog);
        $this->assertCount(76, EmailTemplateLibrary::planned());
        $this->assertCount(28, array_filter(EmailTemplateLibrary::planned(), fn ($row) => $row['connection'] === 'not_connected'));
        foreach ($audit['existing'] as $row) {
            $this->assertArrayHasKey($row['key'], $catalog);
            $this->assertSame($row['default_enabled'], $catalog[$row['key']]['enabled']);
        }

        $user = User::query()->create([
            'name' => 'Library fixture', 'email' => Str::uuid().'@example.test',
            'password' => 'EmailFixtureOnly123!', 'role' => 'super_admin',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        foreach ($catalog as $event => $template) {
            $context = array_fill_keys(EmailTemplates::VARIABLES, 'Sample value');
            $mail = EmailOutbox::message($template, $user, $context + ['target_path' => EmailActionLinks::previewPath($event), 'is_sample' => true]);
            $data = ['copy' => $mail->copy, 'actionUrl' => $mail->actionUrl, 'unsubscribeUrl' => null];
            $html = view('mail.platform-email', $data)->render();
            $text = view('mail.platform-email-text', $data)->render();
            $this->assertStringContainsString(e($mail->copy['heading']), $html);
            $this->assertStringContainsString($mail->copy['heading'], $text);
            $this->assertStringNotContainsString('{{', $mail->copy['body']);
            if ($mail->actionUrl !== null) {
                $this->assertStringContainsString(e($mail->actionUrl), $html, $event);
                $this->assertStringContainsString($mail->actionUrl, $text, $event);
                $this->assertStringContainsString(rtrim(config('app.url'), '/').'/', $mail->actionUrl);
            } else {
                $this->assertNull(EmailActionLinks::previewPath($event), $event);
                $this->assertStringNotContainsString('background:#b63908', $html, $event);
            }
        }

        foreach ($audit['proposed'] as $row) {
            $key = $row['key'];
            $connected = in_array($key, [...OrderPaymentEmails::EVENTS, ...LicenseLifecycleEmails::EVENTS, ...CreatorApplicationEmails::EVENTS, ...CollaborationEmails::EVENTS, ...IdentityReviewEmails::EVENTS, ...SupportConversationEmails::EVENTS, ...SupportTransitionEmails::EVENTS, ...AccountSecurityEmails::EVENTS, ...AdministrativeAccountEmails::STATUS_EVENTS], true) || InvoiceEventEmails::connected($key);
            $this->assertSame($connected ? 'connected' : 'not_connected', $catalog[$key]['connection']);
            $this->assertFalse($catalog[$key]['enabled']);
            foreach (EmailTemplates::EDITABLE as $field) {
                $this->assertNotSame('', trim($catalog[$key][$field]));
            }
            preg_match_all('/\{\{([a-z_]+)\}\}/', implode(' ', array_intersect_key($catalog[$key], array_flip(EmailTemplates::EDITABLE))), $tokens);
            foreach ($tokens[1] as $token) {
                $this->assertContains($token, EmailTemplates::variables($key));
                $this->assertContains($token, EmailTemplates::VARIABLES);
            }
            if (InvoiceEventEmails::connected($key)) {
                $this->assertFalse(EmailOutbox::template($key)['enabled']);
                EmailTemplate::query()->create(['event' => $key, 'enabled' => true]);
                $this->assertTrue(EmailOutbox::template($key)['enabled']);
                $this->assertNull(EmailOutbox::queue($key, $user->id, 'fixture', [], '/account/invoices'));
                continue;
            }
            if ($connected) {
                $this->assertFalse(EmailOutbox::template($key)['enabled']);
                $this->assertNull(EmailOutbox::queue($key, $user->id, 'fixture', [], '/account'));
                continue;
            }
            EmailTemplate::query()->create(['event' => $key, 'enabled' => true]);
            $this->assertFalse(EmailOutbox::template($key)['enabled']);
            $this->assertNull(EmailOutbox::queue($key, $user->id, 'fixture', [], '/account'));
        }
        $this->assertDatabaseCount('email_deliveries', 0);

        $key = 'commerce.payment.failed';
        $this->actingAs($user)->get(route('dashboard.email-templates.index', ['connection' => 'not_connected', 'per_page' => 100]))
            ->assertOk()->assertSee('Payment failed')->assertSee('Not connected');
        $this->get(route('dashboard.email-templates.edit', $key))->assertOk()->assertSee('Not connected');
        $this->get(route('dashboard.email-templates.preview', $key))->assertOk()->assertSee('SAMPLE-ORDER');
        $this->patch(route('dashboard.email-templates.status', $key), ['enabled' => 1])->assertConflict();
        $this->post(route('dashboard.email-templates.test', $key))->assertConflict();
        $this->put(route('dashboard.email-templates.update', $key), [
            'subject' => 'Custom pending notice', 'heading' => 'Payment review', 'body' => 'Please check your order.', 'button' => 'View order',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Custom pending notice', EmailOutbox::template($key)['subject']);
        $this->assertFalse(EmailOutbox::template($key)['enabled']);
    }
}
