<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GuestHomepageEntrypointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_home_uses_lean_assets_but_other_pages_and_signed_in_home_keep_full_assets(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true, 512, JSON_THROW_ON_ERROR);
        $leanCss = $manifest['resources/css/guest-home.css']['file'];
        $leanJs = $manifest['resources/js/guest-home.js']['file'];
        $fullCss = $manifest['resources/css/app.css']['file'];
        $fullJs = $manifest['resources/js/app.js']['file'];

        foreach (['/', '/en'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee($leanCss)->assertSee($leanJs)
                ->assertDontSee($fullCss)->assertDontSee($fullJs)
                ->assertDontSee('data-builder-studio')
                ->assertDontSee('id="workspace-shell"', false)
                ->assertDontSee('data-post-builder');
        }

        $this->get('/creators')->assertOk()
            ->assertSee($fullCss)->assertSee($fullJs)->assertDontSee($leanCss)->assertDontSee($leanJs);

        $user = User::query()->create([
            'name' => 'Guest homepage asset test',
            'email' => 'guest-home-assets@example.test',
            'password' => 'IsolatedGuestHomePassword123!',
            'role' => 'customer',
            'email_verified_at' => now(),
        ]);
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee($fullCss)->assertSee($fullJs)->assertDontSee($leanCss)->assertDontSee($leanJs);
    }
}
