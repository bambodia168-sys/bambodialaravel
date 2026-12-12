<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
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
            ->assertSee('Header Builder')->assertSee('Footer Builder')
            ->assertSee(route('dashboard.smtp.index'))
            ->assertSee(route('dashboard.email-campaigns.index'))
            ->assertSee($route('edit', 'header'))->assertSee($route('edit', 'footer'))
            ->assertSee('email-catalog-actions')
            ->assertDontSee('Mail transport configured')->assertDontSee('Mail transport needs setup')
            ->assertDontSee('Global email header and footer')
            ->assertDontSee('class="email-transport panel"', false);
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

    public function test_upload_and_media_copy_are_public_only_after_explicit_save(): void
    {
        Mail::fake();
        Storage::fake('public');
        Storage::fake('local');
        $admin = $this->user('super_admin');
        $this->actingAs($admin);
        $save = route('dashboard.email-templates.layout.save', 'header');
        $preview = route('dashboard.email-templates.layout.preview', 'header');
        $header = ['name' => 'Bambodia Freelance', 'tagline' => 'Marketplace', 'background' => '#111f36',
            'color' => '#ffffff', 'align' => 'center', 'logo' => 'custom', 'logo_width' => 80,
            'arrangement' => 'inline', 'padding' => 28, 'accent' => '#ff9b51', 'accent_enabled' => '1'];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jP1sAAAAASUVORK5CYII=');
        $file = fn () => UploadedFile::fake()->createWithContent('logo.png', $png);
        $this->get(route('dashboard.email-templates.layout.edit', 'header'))->assertOk()
            ->assertSee('Upload email logo')->assertSee('Choose from Media Library')->assertSee('Email preview');
        $this->post($save, [...$header, 'logo_upload' => $file()])->assertSessionHasErrors('publish_logo');
        $this->post($preview, [...$header, 'logo_upload' => $file(), 'publish_logo' => '1'])->assertOk()
            ->assertSee('data:image/png;base64,', false);
        $this->assertSame([], Storage::disk('public')->allFiles('email-branding'));
        $this->assertDatabaseMissing('site_settings', ['key' => EmailLayout::key('header')]);
        $this->post($save, [...$header, 'logo_upload' => $file(), 'publish_logo' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $first = EmailLayout::read()['header'];
        Storage::disk('public')->assertExists($first['logo_path']);
        $this->assertStringContainsString('/email-branding/', EmailLayout::logoUrl($first));
        $this->assertSame('inline', $first['arrangement']);
        $this->assertTrue($first['accent_enabled']);
        $this->get($preview)->assertOk()->assertSee(EmailLayout::logoUrl($first), false)->assertDontSee('data:image/png;base64,', false);

        Storage::disk('local')->put('marketplace/previews/fixture.png', $png);
        $asset = MediaAsset::query()->create([
            'user_id' => $admin->id, 'original_name' => 'Library logo.png',
            'storage_path' => 'marketplace/previews/fixture.png', 'storage_disk' => 'local',
            'mime_type' => 'image/png', 'bytes' => strlen($png), 'width' => 1, 'height' => 1,
            'alt_text' => 'Library logo', 'rights_basis' => 'owned', 'rights_holder' => 'Fixture',
            'review_status' => 'pending',
        ]);
        $this->post($save, [...$header, 'media_id' => $asset->public_id, 'publish_logo' => '1'])->assertSessionHasErrors('media_id');
        $asset->update(['review_status' => 'approved']);
        $this->post($save, [...$header, 'media_id' => $asset->public_id, 'publish_logo' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $second = EmailLayout::read()['header'];
        $this->assertNotSame($first['logo_path'], $second['logo_path']);
        Storage::disk('public')->assertExists([$first['logo_path'], $second['logo_path']]);
        Storage::disk('local')->assertExists($asset->storage_path);
        $this->assertSame($png, Storage::disk('public')->get($second['logo_path']));
        $this->assertSame($png, Storage::disk('local')->get($asset->storage_path));
        $this->actingAs($this->user('super_admin'))->post($save, [...$header, 'media_id' => $asset->public_id, 'publish_logo' => '1'])->assertSessionHasErrors('media_id');
        $this->actingAs($this->user('admin'))->post($save, $header)->assertForbidden();
        Mail::assertNothingSent();
    }

    public function test_custom_footer_links_are_validated_and_rendered_with_safe_icons(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin);
        $save = route('dashboard.email-templates.layout.save', 'footer');
        $footer = ['title' => 'Bambodia Team', 'text' => 'Copyright 2026', 'background' => '#ffffff',
            'color' => '#475b76', 'link_color' => '#334f77', 'align' => 'center',
            'links' => ['marketplace', 'support', 'policies']];
        $this->post($save, [...$footer, 'custom_links' => [
            ['label' => 'Unsafe', 'url' => 'javascript:alert(1)', 'icon' => 'link'],
        ]])->assertSessionHasErrors('custom_links.0.url');
        $this->post($save, [...$footer, 'custom_links' => [
            ['label' => 'My account', 'url' => '/account', 'icon' => 'home'],
            ['label' => 'Help', 'url' => 'https://example.test/help', 'icon' => 'support'],
            ['label' => '', 'url' => '', 'icon' => 'link'],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $settings = EmailLayout::read()['footer'];
        $this->assertCount(2, $settings['custom_links']);
        $this->assertCount(6, EmailLayout::links($settings));
        $this->get(route('dashboard.email-templates.layout.preview', 'footer'))->assertOk()
            ->assertSee('My account')->assertSee('/images/email-icons/home.png', false)
            ->assertSee('https://example.test/help', false)->assertSee('text-decoration:none', false);
        foreach (EmailLayout::ICONS as $icon) {
            $this->assertFileExists(public_path('images/email-icons/'.$icon.'.svg'));
            $this->assertFileExists(public_path('images/email-icons/'.$icon.'.png'));
            $this->assertSame('image/png', getimagesize(public_path('images/email-icons/'.$icon.'.png'))['mime']);
        }
        $this->get(route('dashboard.email-templates.layout.edit', 'footer'))->assertOk()
            ->assertSee('Custom footer menu items')->assertDontSee('class="panel layout-notice"', false);
    }

    public function test_footer_extensions_are_safe_and_standard_signoff_follows_action_in_both_formats(): void
    {
        Mail::fake();
        $this->actingAs($this->user('super_admin'));
        $save = route('dashboard.email-templates.layout.save', 'footer');
        $footer = ['background'=>'#ffffff', 'color'=>'#475b76', 'link_color'=>'#334f77', 'align'=>'left',
            'links'=>['support'], 'navigation_labels'=>['home'=>'Start', 'support'=>'Help desk'],
            'social_links'=>['facebook'=>'https://example.test/social'], 'social_names'=>'0',
            'disclaimer'=>'Private <script>notice</script>', 'signoff'=>"Best regards,\nThe Bambodia Team"];
        $this->post($save, [...$footer, 'social_links'=>['facebook'=>'javascript:alert(1)']])->assertSessionHasErrors('social_links.facebook');
        $this->post($save, $footer)->assertRedirect()->assertSessionHasNoErrors();
        $saved = EmailLayout::read()['footer'];
        $this->assertFalse($saved['social_names']);
        $this->assertSame('Start', EmailLayout::links($saved)[0]['label']);
        $copy = ['subject'=>'Notice', 'heading'=>'Update', 'body'=>"Main message\n\nBest regards,\nThe ".config('app.name')." team", 'button'=>'Open details'];
        $data = ['copy'=>$copy, 'actionUrl'=>'https://example.test/details', 'unsubscribeUrl'=>'https://example.test/unsubscribe'];
        foreach (['mail.platform-email', 'mail.platform-email-text'] as $view) {
            $rendered = view($view, $data)->render();
            $this->assertLessThan(strpos($rendered, 'Best regards,'), strpos($rendered, 'Open details'));
            $this->assertSame(1, substr_count($rendered, 'Best regards,'));
            $this->assertStringContainsString('The Bambodia Team', $rendered);
            $this->assertStringContainsString('https://example.test/social', $rendered);
            $this->assertStringContainsString('https://example.test/unsubscribe', $rendered);
        }
        $rendered = view('mail.platform-email', $data)->render();
        $this->assertStringNotContainsString('<script>notice</script>', $rendered);
        $this->assertStringContainsString('social-facebook.png', $rendered);
        $this->assertSame(["Custom closing\nRegards, Alice", null, ''], EmailLayout::messageParts(['body'=>"Custom closing\nRegards, Alice"], $saved));
        $rich = ['body'=>"Main message\nBest regards,\nThe ".config('app.name')." team",
            'body_html'=>'<p><strong>Main message</strong></p><p>Best regards,<br>The '.e(config('app.name')).' team</p>'];
        [$body, $html, $closing] = EmailLayout::messageParts($rich, $saved);
        $this->assertSame('Main message', $body);
        $this->assertSame('<p><strong>Main message</strong></p>', $html);
        $this->assertSame("Best regards,\nThe Bambodia Team", $closing);
        $this->assertDatabaseCount('email_templates', 0);
        $this->assertDatabaseCount('email_deliveries', 0);
        Mail::assertNothingSent();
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
