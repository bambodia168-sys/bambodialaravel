<?php

namespace Tests\Feature;

use App\Models\CommercePaymentMethod;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\ProductFileVersion;
use App\Models\User;
use App\Support\MarketplaceIntelligence;
use App\Support\ProductLaunchReadiness;
use App\Support\AdminDashboardFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProductLaunchIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::query()->create(['name'=>'Launch Test', 'email'=>Str::uuid().'@example.test',
            'password'=>'TestOnlyRandomPassword2026!', 'role'=>$role]);
    }

    private function listing(User $owner, string $title, string $status = 'draft', string $type = 'product'): MarketplaceListing
    {
        return MarketplaceListing::query()->create(['user_id'=>$owner->id, 'type'=>$type, 'title'=>$title,
            'description'=>'A product description for a launch review.', 'status'=>$status]);
    }

    private function release(MarketplaceListing $product, User $reviewer, string $version, bool $current, bool $rights): ProductFileVersion
    {
        $hash = hash('sha256', $version);
        return ProductFileVersion::query()->create([
            'marketplace_listing_id'=>$product->id, 'uploaded_by'=>$product->user_id, 'version'=>$version,
            'release_notes'=>'Reviewed product release notes.', 'original_filename'=>'fixture.zip',
            'storage_path'=>'vault/test-only/'.Str::uuid().'.zip', 'file_type'=>'zip', 'byte_size'=>5,
            'sha256'=>$hash, 'status'=>'approved', 'rights_attested_at'=>now(),
            'rights_evidence'=>'Original work attested by the creator, never display evidence text.',
            'rights_review_status'=>$rights ? 'verified' : 'pending',
            'rights_reviewed_by'=>$rights ? $reviewer->id : null,
            'rights_reviewed_at'=>$rights ? now() : null, 'rights_review_note'=>$rights ? 'Reviewed rights documentation.' : null,
            'malware_scan_status'=>'clean', 'malware_scanned_sha256'=>$hash, 'malware_scan_engine'=>'ClamAV 1.4',
            'malware_scanned_at'=>$current ? now() : now()->subDays(366), 'malware_scanned_by'=>$reviewer->id,
            'inspected_at'=>now(), 'inspected_by'=>$reviewer->id, 'reviewed_at'=>now(), 'reviewed_by'=>$reviewer->id,
        ]);
    }

    public function test_readiness_identifies_blockers_and_does_not_combine_different_releases(): void
    {
        $creator = $this->user('freelancer');
        $admin = $this->user('super_admin');
        $draft = $this->listing($creator, 'Private draft');
        $product = $this->listing($creator, 'Recorded release');
        $this->listing($creator, 'Other listing', 'published', 'service');
        $this->listing($creator, 'Deleted listing', 'deleted');

        $this->release($product,$admin,'1.0.0',false,true);
        $this->release($product,$admin,'2.0.0',true,false);
        $report = ProductLaunchReadiness::inspect(MarketplaceListing::query()->whereKey([$draft->id,$product->id])->get());
        $this->assertContains('Regular license',$report[$draft->id]['blockers']);
        $this->assertContains('Creator-owned static cover record',$report[$draft->id]['blockers']);
        $this->assertContains('Approved vault release',$report[$draft->id]['blockers']);
        $this->assertTrue($report[$product->id]['checks']['Current clean scan on an approved release']);
        $this->assertTrue($report[$product->id]['checks']['Verified rights on an approved release']);
        $this->assertFalse($report[$product->id]['checks']['One approved release meets both policies']);

        $this->release($product,$admin,'3.0.0',true,true);
        $this->assertTrue(ProductLaunchReadiness::inspect(MarketplaceListing::query()->whereKey($product->id)->get())[$product->id]['checks']['One approved release meets both policies']);
        $this->assertSame(['total'=>2,'draft'=>2,'review'=>0,'public'=>0],ProductLaunchReadiness::summary());
        $this->assertSame('draft',$product->fresh()->status);
    }

    public function test_pending_release_preparation_is_distinct_from_approved_readiness(): void
    {
        $owner=$this->user('freelancer');
        $reviewer=$this->user('admin');
        $draft=$this->listing($owner,'Prepublication release draft');
        $none=ProductLaunchReadiness::inspect(MarketplaceListing::query()->whereKey($draft->id)->get())[$draft->id];
        $this->assertSame('No original release uploaded',$none['release_stage']);
        $this->assertSame(0,array_sum($none['release_counts']));

        $clean=$this->release($draft,$reviewer,'1.0.0',true,false);
        $clean->update(['status'=>'pending']);
        $rights=$this->release($draft,$reviewer,'2.0.0',false,true);
        $rights->update(['status'=>'pending']);
        $pending=ProductLaunchReadiness::inspect(MarketplaceListing::query()->whereKey($draft->id)->get())[$draft->id];
        $this->assertSame('Private release pending review',$pending['release_stage']);
        $this->assertSame(0,$pending['pending_prepared']);
        $this->assertSame(2,$pending['release_counts']['pending']);
        $this->assertFalse($pending['checks']['Approved vault release']);

        $prepared=$this->release($draft,$reviewer,'3.0.0',true,true);
        $prepared->update(['status'=>'pending']);
        $r=ProductLaunchReadiness::inspect(MarketplaceListing::query()->whereKey($draft->id)->get())[$draft->id];
        $this->assertSame(1,$r['pending_prepared']);
        $this->assertSame('Pending release has recorded review prerequisites',$r['release_stage']);
        $this->assertContains('Complete normal catalog review first; final vault approval requires a published product.',$r['next_actions']);
        $this->assertFalse($r['checks']['One approved release meets both policies']);
        $this->assertSame('pending',$prepared->fresh()->status);
        $this->assertSame('draft',$draft->fresh()->status);
        $this->actingAs($reviewer)->get(route('dashboard.products.index',['tab'=>'readiness']))
            ->assertOk()->assertSee('Pending release has recorded review prerequisites')
            ->assertDontSee('Original work attested by the creator');
    }

    public function test_admin_can_filter_readiness_without_exposing_evidence_or_mutating_records(): void
    {
        $owner = $this->user('freelancer');
        $admin = $this->user('super_admin');
        $draft = $this->listing($owner,'Readiness test draft');
        $this->listing($owner,'Unmatched service','published','service');
        $this->release($draft,$admin,'1.0.0',true,true);
        $url = route('dashboard.products.index',['tab'=>'readiness','status'=>'draft','q'=>$draft->public_id]);

        $this->get($url)->assertRedirect();
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('Product Launch &amp; Readiness Center', false)
            ->assertSee('Readiness test draft')
            ->assertSee('Needs attention')
            ->assertDontSee('Unmatched service')
            ->assertDontSee('Original work attested by the creator');
        $this->assertSame('draft',$draft->fresh()->status);
        $this->actingAs($admin)->get(route('dashboard.products.index'))->assertOk()->assertSee('Product inventory');
    }

    private function order(User $buyer, MarketplaceListing $listing, string $status): MarketplaceOrder
    {
        return MarketplaceOrder::query()->create([
            'number'=>(string) Str::uuid(),'buyer_id'=>$buyer->id,'seller_id'=>$listing->user_id,
            'marketplace_listing_id'=>$listing->id,'request_key'=>(string) Str::uuid(),
            'listing_title'=>$listing->title,'buyer_name'=>$buyer->name,'seller_name'=>'Seller',
            'total'=>'10.00','currency'=>'USD','status'=>$status,
        ]);
    }

    public function test_order_cohort_respects_type_window_paid_attempt_and_distinct_order_count(): void
    {
        $creator=$this->user('freelancer');
        $buyer=$this->user('customer');
        $product=$this->listing($creator,'Launch product','published');
        $service=$this->listing($creator,'Launch service','published','service');
        $paid=$this->order($buyer,$product,'completed');
        $this->order($buyer,$product,'awaiting_payment');
        $old=$this->order($buyer,$product,'completed');
        $old->forceFill(['created_at'=>now()->subYear()])->save();
        $this->order($buyer,$service,'completed');
        $method=CommercePaymentMethod::query()->create(['name'=>'Fixture manual','provider'=>'other','available'=>false]);
        foreach (['paid','paid','rejected'] as $status) {
            $paid->payments()->create(['number'=>(string) Str::uuid(),'commerce_payment_method_id'=>$method->id,
                'method_name'=>$method->name,'provider'=>'other','status'=>$status,'live_mode'=>true,
                'settlement_reference'=>$status==='paid' ? (string) Str::uuid() : null]);
        }
        $filters=AdminDashboardFilters::fromRequest(Request::create('/','GET',['period'=>'month','type'=>'product']));
        $this->assertSame(['placed'=>2,'paid'=>1,'completed'=>1,'delivery_pending'=>1,'paid_rate'=>50.0],
            MarketplaceIntelligence::orderCohort($filters->orders(MarketplaceOrder::query())));
        $this->assertNull(MarketplaceIntelligence::orderCohort(MarketplaceOrder::query()->whereRaw('1=0'))['paid_rate']);
        config(['commerce.enabled'=>true]);
        $this->actingAs($this->user('super_admin'))->get(route('dashboard',['type'=>'product','period'=>'month']))->assertOk()
            ->assertSee('Marketplace Intelligence')->assertSee('50.0%');
        $this->actingAs($this->user('staff'))->get(route('dashboard'))->assertOk()->assertDontSee('Marketplace Intelligence');
    }
}
