<?php

namespace Tests\Feature;

use App\Models\LicenseDefinition;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\MediaAsset;
use App\Models\ProductFileVersion;
use App\Models\User;
use App\Support\ProductLaunchPreparation;
use App\Support\ProductLaunchReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProductLaunchPreparationTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        return User::query()->create([
            'name' => 'Launch fixture '.Str::random(8), 'email' => Str::uuid().'@example.test',
            'password' => 'FixtureOnlyPassword2026!', 'role' => $role,
        ]);
    }

    private function product(User $owner, User $reviewer, string $title): MarketplaceListing
    {
        $license = LicenseDefinition::query()->create([
            'code' => 'PREP_'.Str::random(12), 'name' => 'Fixture Regular License',
            'tier' => 'regular', 'version' => '1.0.0', 'status' => 'active',
            'permissions' => 'Fixture permissions for test purposes only.',
            'restrictions' => 'Fixture restrictions for test purposes only.',
            'published_at' => now(), 'created_by' => $reviewer->id,
        ]);
        $category = MarketplaceCategory::query()->create([
            'type' => 'product', 'name' => 'Launch fixture '.Str::random(8),
            'is_active' => true, 'created_by' => $reviewer->id,
        ]);
        $coverPath = 'marketplace/previews/'.$owner->id.'/'.Str::uuid().'.png';
        Storage::disk('local')->put($coverPath, 'Fixture preview bytes.');
        $cover = MediaAsset::query()->create([
            'user_id' => $owner->id, 'original_name' => 'fixture.png', 'storage_path' => $coverPath,
            'mime_type' => 'image/png', 'bytes' => 22, 'width' => 1, 'height' => 1,
            'alt_text' => 'Fixture product cover', 'rights_basis' => 'owned',
            'rights_holder' => $owner->name, 'review_status' => 'approved',
            'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
        ]);
        return MarketplaceListing::query()->create([
            'user_id' => $owner->id, 'type' => 'product', 'title' => $title,
            'description' => 'An original test fixture for product launch preparation.',
            'category_id' => $category->id, 'cover_media_id' => $cover->id,
            'license_definition_id' => $license->id, 'currency' => 'USD',
            'price' => '19.00', 'status' => 'draft',
        ]);
    }

    private function original(MarketplaceListing $product, string $version = '1.0.0'): ProductFileVersion
    {
        $bytes = "%PDF-1.4\nFixture file, not a production artifact.";
        $path = 'marketplace/originals/'.$product->user_id.'/'.$product->id.'/'.bin2hex(random_bytes(32)).'.pdf';
        Storage::disk('local')->put($path, $bytes);
        return ProductFileVersion::query()->create([
            'marketplace_listing_id' => $product->id, 'uploaded_by' => $product->user_id,
            'version' => $version, 'release_notes' => 'Fixture release preparation notes.',
            'original_filename' => 'fixture.pdf', 'storage_path' => $path, 'file_type' => 'pdf',
            'byte_size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'status' => 'pending',
            'rights_attested_at' => now(), 'rights_evidence' => 'Private fixture rights evidence; never show in readiness.',
            'rights_review_status' => 'pending', 'malware_scan_status' => 'pending',
        ]);
    }

    public function test_catalog_checks_are_separate_and_use_existing_metadata_without_approving_launch(): void
    {
        Storage::fake('local');
        $owner = $this->account('freelancer');
        $admin = $this->account('super_admin');
        $product = $this->product($owner, $admin, 'Catalog preparation fixture');

        // A legacy price is accepted as a metadata value, not checkout confirmation.
        $report = ProductLaunchReadiness::inspect(MarketplaceListing::query()->whereKey($product->id)->get())[$product->id];
        $this->assertCount(6, $report['catalog_preparation']);
        $this->assertSame(6, count(array_filter($report['catalog_preparation'])));
        $this->assertSame('No original release uploaded', $report['release_stage']);
        $this->assertFalse($report['checks']['Approved vault release']);

        $product->category()->update(['is_active' => false]);
        $product->update(['price' => null, 'regular_price' => null, 'license_definition_id' => null, 'description' => 'Too short']);
        $checks = ProductLaunchPreparation::catalog($product->fresh());
        $this->assertFalse($checks['Title and description']);
        $this->assertFalse($checks['Active product category']);
        $this->assertFalse($checks['Regular price and currency format']);
        $this->assertFalse($checks['Applicable active Regular License']);
        $this->assertTrue($checks['Creator-owned static cover record']);
        $this->assertSame('draft', $product->fresh()->status);
    }

    public function test_owner_and_admin_can_verify_a_single_product_without_mutating_the_product_or_release(): void
    {
        Storage::fake('local');
        $owner = $this->account('freelancer');
        $admin = $this->account('super_admin');
        $stranger = $this->account('freelancer');
        $product = $this->product($owner, $admin, 'Private product preflight fixture');
        $file = $this->original($product);
        $older = $this->original($product, '0.9.0');
        $older->update(['status' => 'rejected']);
        Storage::disk('local')->delete($older->storage_path);
        $ownerRoute = route('studio.vault.index', $product);
        $checkRoute = route('studio.vault.index', ['product' => $product, 'preflight' => '1']);
        $adminRoute = route('dashboard.products.index', ['tab' => 'readiness', 'q' => $product->public_id, 'preflight' => $product->public_id]);

        $this->get($checkRoute)->assertRedirect();
        $this->actingAs($stranger)->get($checkRoute)->assertNotFound();
        $this->actingAs($owner)->get($adminRoute)->assertForbidden();
        $this->get($ownerRoute)->assertOk()->assertSee('Launch preparation')
            ->assertSee('6/6')->assertSee('Check files')
            ->assertDontSee('Latest eligible original verified');
        $this->get($checkRoute)->assertOk()->assertSee('Cover file found')
            ->assertSee('Latest eligible original verified')->assertSee('Version 1.0.0')
            ->assertDontSee($file->storage_path);
        $this->actingAs($admin)->get($adminRoute)->assertOk()
            ->assertSee('6/6 catalog checks')->assertSee('Latest eligible original verified')
            ->assertSee('Review this vault')->assertDontSee($file->storage_path)
            ->assertDontSee('Private fixture rights evidence');

        // Restore with a fresh check, never reuse a cached success or mark a release approved.
        Storage::disk('local')->put($file->storage_path, str_repeat('x', $file->byte_size));
        Storage::disk('local')->delete($product->coverAsset->storage_path);
        $this->actingAs($owner)->get($checkRoute)->assertOk()
            ->assertSee('Cover file missing')->assertSee('Latest eligible original missing or failed integrity');
        $this->assertSame('draft', $product->fresh()->status);
        $this->assertSame('pending', $file->fresh()->status);
        $this->assertSame('pending', $file->fresh()->malware_scan_status);
        $this->assertSame('pending', $file->fresh()->rights_review_status);
        $this->assertDatabaseCount('product_entitlements', 0);
    }

    public function test_file_check_is_bounded_per_actor_and_catalog_reads_do_not_trigger_it(): void
    {
        Storage::fake('local');
        $owner = $this->account('freelancer');
        $admin = $this->account('super_admin');
        $product = $this->product($owner, $admin, 'Bounded preflight fixture');
        RateLimiter::clear('product-launch-file-check:'.$owner->id);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse(ProductLaunchPreparation::checkFiles($product, $owner->id)['limited']);
        }
        $this->assertTrue(ProductLaunchPreparation::checkFiles($product, $owner->id)['limited']);
        $this->assertFalse(ProductLaunchPreparation::checkFiles($product, $admin->id)['limited']);
        $this->actingAs($owner)->get(route('studio.vault.index',$product))
            ->assertOk()->assertDontSee('Verification limit reached');
        $this->get(route('studio.vault.index',['product'=>$product,'preflight'=>'1']))
            ->assertOk()->assertSee('Verification limit reached');
    }

    public function test_vault_product_filter_is_exact_authorized_and_combined_with_release_status(): void
    {
        Storage::fake('local');
        $owner = $this->account('freelancer');
        $admin = $this->account('super_admin');
        $one = $this->product($owner, $admin, 'First focused review product');
        $other = $this->product($owner, $admin, 'Second unrelated review product');
        $this->original($one, '1.0.0');
        $this->original($one, '2.0.0')->update(['status' => 'rejected']);
        $this->original($other, '3.0.0');
        $url = route('dashboard.vault.index', ['status'=>'pending','product'=>$one->public_id]);

        $this->get($url)->assertRedirect();
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('First focused review product')->assertSee('Release 1.0.0')
            ->assertSee('Final approval waits for a published product')
            ->assertDontSee('Second unrelated review product')->assertDontSee('Release 2.0.0')
            ->assertDontSee('Release 3.0.0');
        $this->get(route('dashboard.vault.index', ['status'=>'all','product'=>$one->public_id]))
            ->assertOk()->assertSee('2.0.0')->assertDontSee('Second unrelated review product');
        $this->getJson(route('dashboard.vault.index', ['status'=>'all','product'=>'bad']))
            ->assertUnprocessable()->assertJsonValidationErrors('product');
    }
}
