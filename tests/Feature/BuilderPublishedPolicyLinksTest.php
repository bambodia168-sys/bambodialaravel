<?php

namespace Tests\Feature;

use App\Models\FeatureFlag;
use App\Models\Policy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BuilderPublishedPolicyLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_builder_uses_the_eight_digit_public_reference_for_published_policies(): void
    {
        FeatureFlag::query()->updateOrCreate(['key' => 'creator_submissions'], ['enabled' => true]);
        $published = Policy::query()->create([
            'title' => 'Terms of Service', 'body' => 'Isolated QA policy content.',
            'category' => 'general', 'status' => 'published',
            'body_format' => 'markdown', 'version' => '1.0.0',
        ]);
        $draft = Policy::query()->create([
            'title' => 'Regular License', 'body' => 'Not published.',
            'category' => 'general', 'status' => 'draft',
            'body_format' => 'markdown', 'version' => '1.0.0',
        ]);
        $this->assertMatchesRegularExpression('~/policies/[0-9]{8}-terms-of-service$~', $published->publicUrl());

        foreach ([
            'super_admin' => ['product', 'project', 'service', 'freelance', 'job'],
            'freelancer' => ['product', 'project', 'service', 'freelance'],
            'customer' => ['job'],
            'subscriber' => ['job'],
        ] as $role => $types) {
            $actor = User::query()->create([
                'name' => 'Builder QA '.ucfirst($role),
                'email' => Str::uuid().'@example.test',
                'password' => 'StrongExamplePassword123!',
                'role' => $role,
            ]);
            foreach ($types as $type) {
                $this->actingAs($actor)->get(route('builder', ['type' => $type]))
                    ->assertOk()
                    ->assertSee('href="'.$published->publicUrl().'"', false)
                    ->assertDontSee('href="'.$draft->publicUrl().'"', false)
                    ->assertDontSee('/policies/-terms-of-service', false);
            }
        }
        $this->get($published->publicUrl())->assertOk()->assertSee('Terms of Service');
        $this->get($draft->publicUrl())->assertNotFound();
    }
}
