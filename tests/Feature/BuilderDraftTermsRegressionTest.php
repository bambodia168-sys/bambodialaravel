<?php

namespace Tests\Feature;

use App\Models\MarketplaceListing;
use App\Models\User;
use App\Support\BuilderSubmissionTerms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BuilderDraftTermsRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_draft_does_not_fabricate_acceptance_and_submission_still_requires_it(): void
    {
        $owner = $this->member();
        $request = $this->submission($owner);
        $this->assertNull(BuilderSubmissionTerms::requireAcceptance($request, draft: true));
        $this->assertDatabaseCount('builder_terms_acceptances', 0);
        $this->expectException(ValidationException::class);
        BuilderSubmissionTerms::requireAcceptance($request);
    }

    public function test_existing_acceptance_is_scoped_to_owner_record_and_policy_digest(): void
    {
        $owner = $this->member();
        $other = $this->member();
        $product = MarketplaceListing::query()->create([
            'type' => 'product', 'user_id' => $owner->id, 'title' => 'Test product draft',
            'description' => 'A complete test description for a private draft product listing.',
            'status' => 'draft', 'currency' => 'USD',
        ]);
        $hash = BuilderSubmissionTerms::digest();
        $accepted = $this->submission($owner, ['accept_terms' => '1', 'terms_sha256' => $hash]);
        $this->assertSame($hash, BuilderSubmissionTerms::requireAcceptance($accepted));
        BuilderSubmissionTerms::record($hash, $owner->id, 'product', $product->id);

        $this->assertTrue(BuilderSubmissionTerms::hasAccepted($owner->id, 'product', $product->id, $hash));
        $this->assertFalse(BuilderSubmissionTerms::hasAccepted($other->id, 'product', $product->id, $hash));
        $this->assertFalse(BuilderSubmissionTerms::hasAccepted($owner->id, 'service', $product->id, $hash));
        $this->assertFalse(BuilderSubmissionTerms::hasAccepted($owner->id, 'product', $product->id, str_repeat('0', 64)));
        $this->assertNull(BuilderSubmissionTerms::requireAcceptance($this->submission($owner), 'product', $product->id));
        $this->assertDatabaseCount('builder_terms_acceptances', 1);
        $this->expectException(ValidationException::class);
        BuilderSubmissionTerms::requireAcceptance($this->submission($other), 'product', $product->id);
    }

    private function member(): User
    {
        return User::query()->create([
            'name' => 'Builder test', 'email' => Str::uuid().'@example.test',
            'password' => 'TestOnlyMarketplacePassword!', 'role' => 'freelancer',
        ]);
    }

    private function submission(User $user, array $fields = []): Request
    {
        $request = Request::create('/builder', 'POST', ['builder_mode' => '1', ...$fields]);
        $request->setUserResolver(fn () => $user);
        return $request;
    }
}
