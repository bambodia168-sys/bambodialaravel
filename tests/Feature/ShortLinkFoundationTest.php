<?php

namespace Tests\Feature;

use App\Models\{ShortLink, User};
use App\Support\SocialMedia\ShortLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShortLinkFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'super_admin'): User
    {
        return User::create([
            'name' => 'Short Link '.$role, 'username' => 'shortlink_'.$role,
            'email' => $role.'@shortlinks.example.test', 'password' => 'TestPassword123!',
            'role' => $role, 'locale' => 'en',
        ]);
    }

    private function enable(): void
    {
        config(['social_media.enabled' => true, 'short_links.creation_enabled' => true,
            'short_links.redirect_enabled' => true, 'short_links.external_hosts' => ['example.org']]);
    }

    public function test_feature_is_off_by_default(): void
    {
        $this->assertFalse(config('short_links.creation_enabled'));
        $this->assertFalse(config('short_links.redirect_enabled'));
        $this->get('/s/abcd1234')->assertNotFound();
    }

    public function test_reuses_owner_destination_and_tracking_choice_and_redirects_without_tracking(): void
    {
        $this->enable();
        $service = app(ShortLinkService::class);
        $user = $this->actor();
        $url = 'https://bambodia.com/product?ref=123#details';
        $first = $service->create($user, $url);
        $second = $service->create($user, $url);
        $this->assertSame($first->id, $second->id);
        $this->assertMatchesRegularExpression('/\A[a-z0-9]{8}\z/', $first->code);
        $this->assertSame('https://bambodia.com/s/'.$first->code, $first->publicUrl());
        $this->assertDatabaseCount('short_links', 1);
        $this->get('/s/'.$first->code)->assertRedirect($url);
        $this->assertSame(0, $first->fresh()->click_count);
        config(['short_links.creation_enabled' => false, 'social_media.enabled' => false]);
        $this->get('/s/'.$first->code)->assertRedirect($url);
    }

    public function test_tracking_counts_gets_but_not_heads_and_inactive_links_are_not_redirected(): void
    {
        $this->enable();
        $service = app(ShortLinkService::class);
        $actor = $this->actor();
        $url = 'https://example.org/article?a=1';
        $untracked = $service->create($actor, $url);
        $tracked = $service->create($actor, $url, true);
        $this->assertNotSame($untracked->code, $tracked->code);
        $this->head('/s/'.$tracked->code)->assertRedirect($url);
        $this->assertSame(0, $tracked->fresh()->click_count);
        $this->get('/s/'.$tracked->code.'?url=https://evil.example')->assertRedirect($url);
        $this->assertSame(1, $tracked->fresh()->click_count);
        $tracked->update(['is_active' => false]);
        $this->get('/s/'.$tracked->code)->assertNotFound();
        $this->assertSame(1, $tracked->fresh()->click_count);
    }

    public function test_unsafe_unapproved_and_recursive_destinations_are_rejected(): void
    {
        $this->enable();
        $service = app(ShortLinkService::class);
        foreach ([
            'javascript:alert(1)', 'file:///etc/passwd', '//example.org/a',
            'http://127.0.0.1/', 'http://169.254.169.254/', 'https://[::1]/',
            'https://evil.example/', 'https://example.org.evil.example/',
            'https://user:pass@example.org/', 'https://example.org:8080/',
            'https://bambodia.com/s/abcd1234', 'https://bambodia.com/%73/abcd1234',
            'https://bambodia.com/a/../s/abcd1234', 'https://bambodia.com/%2573/abcd1234',
            'https://example.org/%0d%0aLocation:test', 'https://example.org\@evil.example/',
        ] as $url) {
            $this->assertFalse($service->validDestination($url), $url);
        }
        $this->expectException(ValidationException::class);
        $service->create($this->actor(), 'https://evil.example/');
    }

    public function test_restricted_admin_cannot_create_links(): void
    {
        $this->enable();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        try {
            app(ShortLinkService::class)->create($this->actor('admin'), 'https://bambodia.com/');
        } finally {
            $this->assertDatabaseCount('short_links', 0);
        }
    }

    public function test_redirect_rechecks_external_allowlist_and_feature_gate(): void
    {
        $this->enable();
        $link = app(ShortLinkService::class)->create($this->actor(), 'https://example.org/article');
        config(['short_links.external_hosts' => []]);
        $this->get('/s/'.$link->code)->assertNotFound();
        config(['short_links.external_hosts' => ['example.org'], 'short_links.redirect_enabled' => false]);
        $this->get('/s/'.$link->code)->assertNotFound();
    }
}
