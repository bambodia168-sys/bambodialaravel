<?php

namespace Tests\Feature;

use App\Models\LicenseDefinition;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Support\ProductLicensingReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProductLicensingReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::query()->create([
            'name' => 'Licensing fixture '.Str::random(8), 'email' => Str::uuid().'@example.test',
            'password' => 'FixtureOnlyPassword2026!', 'role' => $role,
        ]);
    }

    private function definition(User $admin, ?string $tier, string $name, string $status = 'active'): LicenseDefinition
    {
        return LicenseDefinition::query()->create([
            'code' => 'READY_'.strtoupper(Str::random(12)), 'name' => $name,
            'tier' => $tier, 'version' => '1.0.0', 'status' => $status,
            'permissions' => 'Fixture permissions for test purposes only.',
            'restrictions' => 'Fixture restrictions for test purposes only.',
            'published_at' => $status === 'active' ? now() : null, 'created_by' => $admin->id,
        ]);
    }

    private function product(User $owner, string $title, array $attributes = []): MarketplaceListing
    {
        return MarketplaceListing::query()->create([
            'user_id' => $owner->id, 'type' => 'product', 'title' => $title,
            'description' => 'An original test fixture for product launch licensing.',
            'currency' => 'USD', 'price' => '19.00', 'status' => 'draft',
            ...$attributes,
        ]);
    }

    public function test_readiness_is_owner_scoped_and_separates_typed_legacy_missing_and_invalid_terms(): void
    {
        $admin = $this->account('super_admin');
        $owner = $this->account('freelancer');
        $other = $this->account('freelancer');
        $regular = $this->definition($admin, 'regular', 'Fixture Regular');
        $extended = $this->definition($admin, 'extended', 'Fixture Extended');
        $legacy = $this->definition($admin, null, 'Fixture Legacy');
        $draft = $this->definition($admin, 'regular', 'Unpublished Fixture', 'draft');

        $ready = $this->product($owner, 'Ready fixture', ['license_definition_id'=>$regular->id,
            'extended_price'=>'49.00','extended_license_definition_id'=>$extended->id]);
        $legacyProduct = $this->product($owner, 'Legacy fixture', ['license_definition_id'=>$legacy->id,
            'extended_price'=>'29.00','extended_license_definition_id'=>$legacy->id]);
        $missing = $this->product($owner, 'Missing fixture', ['extended_price'=>'39.00']);
        $wrong = $this->product($owner, 'Mismatched fixture', ['license_definition_id'=>$extended->id,
            'extended_price'=>'59.00','extended_license_definition_id'=>$regular->id]);
        $inactive = $this->product($owner, 'Inactive fixture', ['license_definition_id'=>$draft->id]);
        $private = $this->product($other, 'Another creator private fixture');
        $this->product($owner, 'Published excluded', ['status'=>'published']);
        $this->product($owner, 'Deleted excluded', ['status'=>'deleted']);

        $report = ProductLicensingReadiness::summary($owner->id);
        $this->assertSame(['total'=>5,'typed'=>1,'unclassified'=>1,'missing'=>1,'invalid'=>2], $report['regular']);
        $this->assertSame(['total'=>4,'typed'=>1,'unclassified'=>1,'missing'=>1,'invalid'=>1], $report['extended']);
        $this->assertSame(6, ProductLicensingReadiness::summary()['regular']['total']);
        $this->assertSame('typed', ProductLicensingReadiness::state($ready, 'regular'));
        $this->assertSame('typed', ProductLicensingReadiness::state($ready, 'extended'));
        $this->assertSame('unclassified', ProductLicensingReadiness::state($legacyProduct, 'regular'));
        $this->assertSame('missing', ProductLicensingReadiness::state($missing, 'extended'));
        $this->assertSame('invalid', ProductLicensingReadiness::state($wrong, 'extended'));
        $this->assertSame('invalid', ProductLicensingReadiness::state($inactive, 'regular'));
        $this->assertSame('not_offered', ProductLicensingReadiness::state($inactive, 'extended'));

        $creatorUrl = route('studio.licenses.index');
        $adminUrl = route('dashboard.licenses.index');
        $this->get($creatorUrl)->assertRedirect();
        $this->actingAs($owner)->get($creatorUrl)->assertOk()
            ->assertSee('Product license readiness')->assertSee('Ready fixture')
            ->assertSee('Unclassified — review')->assertSee('Not selected')->assertSee('Inactive or mismatched')
            ->assertSee('Open Builder')->assertSee($ready->builderUrl())
            ->assertDontSee($private->title)->assertDontSee('Published excluded')->assertDontSee('Deleted excluded');
        $this->get($adminUrl)->assertForbidden();
        $this->actingAs($admin)->get($adminUrl)->assertOk()
            ->assertSee('Product license readiness')->assertSee($private->title)->assertSee('Review product');
        $this->assertSame('draft', $ready->fresh()->status);
        $this->assertNull($missing->fresh()->license_definition_id);
        $this->assertSame($legacy->id, $legacyProduct->fresh()->license_definition_id);
    }

    public function test_definition_filters_and_explicit_legacy_classification_without_mutating_referenced_terms(): void
    {
        $admin = $this->account('super_admin');
        $owner = $this->account('freelancer');
        $legacy = $this->definition($admin, null, 'Unclassified fixture');
        $regular = $this->definition($admin, 'regular', 'Typed regular fixture');
        $draft = $this->definition($admin, null, 'Draft unclassified fixture', 'draft');
        $url = route('dashboard.licenses.index', ['definition_tier'=>'unclassified','definition_status'=>'active']);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('Unclassified fixture')->assertSee('Choose a reviewed license type')
            ->assertDontSee($regular->name)->assertDontSee($draft->name);
        $data = $legacy->only(['code','name','version','permissions','restrictions','status']);
        $this->patch(route('dashboard.licenses.update', $legacy), $data)
            ->assertSessionHasErrors('tier');
        $this->assertNull($legacy->fresh()->tier);

        $this->product($owner, 'Existing legacy reference', ['license_definition_id'=>$legacy->id]);
        $this->patch(route('dashboard.licenses.update', $legacy), [...$data,'tier'=>'regular','confirm_review'=>'1'])
            ->assertConflict();
        $this->assertNull($legacy->fresh()->tier);
    }
}
