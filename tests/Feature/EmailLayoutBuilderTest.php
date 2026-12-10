<?php

namespace Tests\Feature;

use App\Models\EmailDelivery;
use App\Models\SiteBrandAsset;
use App\Models\User;
use App\Notifications\CheckoutVerification;
use App\Support\EmailLayout;
use App\Support\EmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmailLayoutBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_separate_global_builders_preview_and_save_without_sending_or_editing_templates(): void
    {
        Mail::fake();
        $route = fn ($action, $section) => route('dashboard.email-templates.layout.'.$action, $section);
        $this->actingAs($this->user('admin'))->get($route('edit', 'header'))->assertForbidden();
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->get(route('dashboard.email-templates.index'))->assertOk()
            ->assertSee('Header Builder')->assertSee('Footer Builder');
        $this->get($route('edit', 'header'))->assertOk()->assertSee('Email Header Builder');
        $this->get($route('edit', 'footer'))->assertOk()->assertSee('Email Footer Builder');
        $header = ['name' => 'Bambodia Email', 'tagline' => 'Digital marketplace', 'background' => '#111f36',
            'color' => '#ffffff', 'align' => 'center', 'logo' => 'none', 'logo_width' => 160];
        $footer = ['text' => 'Contact our team <script>alert(1)</script>', 'background' => '#ffffff',
            'color' => '#475b76', 'link_color' => '#334f77', 'align' => 'center', 'links' => ['support', 'policies']];
        $preview = $this->post($route('preview', 'header'), $header)->assertOk()->assertSee('Bambodia Email');
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertDatabaseMissing('site_settings', ['key' => EmailLayout::key('header')]);
        $this->post($route('save', 'header'), [...$header, 'background' => 'red;display:none'])->assertSessionHasErrors('background');
        $this->post($route('save', 'header'), $header)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($route('save', 'footer'), $footer)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Bambodia Email', EmailLayout::read()['header']['name']);
        $this->assertSame(['home', 'support', 'policies'], EmailLayout::read()['footer']['links']);
        $this->assertCount(149, EmailTemplates::catalog());
        $this->assertDatabaseCount('email_templates', 0);
        $this->assertDatabaseCount('email_deliveries', 0);

        $mail = (new CheckoutVerification)->toMail($admin);
        $this->assertStringContainsString('signature=', $mail->actionUrl);
        $data = ['copy' => $mail->copy, 'actionUrl' => $mail->actionUrl, 'unsubscribeUrl' => 'https://example.test/unsubscribe'];
        $html = view('mail.platform-email', $data)->render();
        $text = view('mail.platform-email-text', $data)->render();
        $this->assertStringContainsString('Bambodia Email', $html);
        $this->assertStringContainsString('Bambodia Email', $text);
        $this->assertStringContainsString('Contact our team &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('Contact our team', $text);
        $this->assertStringContainsString('/support-center', $html);
        $this->assertStringContainsString('/support-center', $text);
        $this->assertStringContainsString('https://example.test/unsubscribe', $html);
        $this->assertStringContainsString('https://example.test/unsubscribe', $text);
        $this->delete($route('reset', 'header'))->assertRedirect();
        $this->assertDatabaseMissing('site_settings', ['key' => EmailLayout::key('header')]);
        $this->assertSame($footer['text'], EmailLayout::read()['footer']['text']);
        Mail::assertNothingSent();
    }

    public function test_logo_uses_only_configured_public_raster_assets_and_falls_back_to_name(): void
    {
        Storage::fake('public');
        $header = EmailLayout::normalize('header', ['logo' => 'logo_dark', 'logo_width' => 180]);
        $this->assertNull(EmailLayout::logoUrl($header));
        Storage::disk('public')->put('brand/logo.png', 'fixture');
        $asset = SiteBrandAsset::query()->updateOrCreate(['slot' => 'logo_dark'], [
            'storage_path' => 'brand/logo.png', 'mime_type' => 'image/png', 'bytes' => 7,
        ]);
        $this->assertStringContainsString('brand/logo.png', EmailLayout::logoUrl($header));
        $asset->update(['mime_type' => 'image/svg+xml']);
        $this->assertNull(EmailLayout::logoUrl($header));
        $this->assertSame('none', EmailLayout::normalize('header', ['logo' => 'https://example.test/logo.png'])['logo']);
    }

    private function user(string $role): User
    {
        $user = User::query()->create([
            'name' => 'Layout fixture', 'email' => Str::uuid().'@example.test',
            'password' => 'EmailFixtureOnly123!', 'role' => $role,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
