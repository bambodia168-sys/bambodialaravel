<?php

namespace Tests\Feature;

use App\Models\CommercePaymentMethod;
use App\Models\EmailDelivery;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\User;
use App\Support\AdminDashboardFilters;
use App\Support\CustomerGrowthInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CustomerGrowthInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, bool $verified = false, bool $optedIn = false, bool $old = false): User
    {
        $user=User::query()->create(['name'=>'Private fixture account','email'=>Str::uuid().'@example.test',
            'password'=>'TestOnlyRandomPassword2026!', 'role'=>$role]);
        $user->forceFill(['email_verified_at'=>$verified ? now() : null, 'marketing_subscribed_at'=>$optedIn ? now() : null,
            'created_at'=>$old ? now()->subYear() : now()])->save();
        return $user;
    }

    private function filters(): AdminDashboardFilters
    {
        return AdminDashboardFilters::fromRequest(Request::create('/dashboard','GET',['period'=>'month']));
    }

    private function order(User $buyer, MarketplaceListing $listing, CommercePaymentMethod $method, string $status, bool $paid, bool $old=false): void
    {
        $order=MarketplaceOrder::query()->create([
            'number'=>(string) Str::uuid(),'request_key'=>(string) Str::uuid(),
            'buyer_id'=>$buyer->id,'seller_id'=>$listing->user_id,'marketplace_listing_id'=>$listing->id,
            'listing_title'=>$listing->title,'buyer_name'=>'Private buyer fixture','seller_name'=>'Private seller fixture',
            'currency'=>'USD','total'=>'12.50','status'=>$status,'payment_method'=>$method->name,
            'completed_at'=>$old ? now()->subYear() : now(),'receipt_number'=>(string) Str::uuid(),
        ]);
        if ($paid) {
            $order->payments()->create(['number'=>(string) Str::uuid(),'commerce_payment_method_id'=>$method->id,
                'method_name'=>$method->name,'provider'=>'bank_transfer','status'=>'paid','live_mode'=>true,
                'settlement_reference'=>(string) Str::uuid()]);
        }
    }

    public function test_account_cohort_and_opted_in_audience_use_current_roles_and_verification(): void
    {
        Mail::fake();
        $customer=$this->account('customer',true,true);
        $this->account('subscriber',false,true);
        $this->account('customer',true,false,true);
        $this->account('freelancer',true,true);
        EmailDelivery::query()->create(['event'=>'account.anniversary','user_id'=>$customer->id,
            'deduplication_key'=>hash('sha256','growth-fixture'),'status'=>'failed','context'=>['message'=>'Private fixture content']]);
        $report=CustomerGrowthInsights::report($this->filters(),false,true);
        $this->assertSame(3,$report['accounts']);
        $this->assertSame(2,$report['verified']);
        $this->assertSame(2,$report['registered']);
        $this->assertSame(1,$report['activated']);
        $this->assertEquals(50,$report['activation_rate']);
        $this->assertSame(1,$report['marketing']['reachable']);
        $this->assertSame(1,array_sum(array_column($report['marketing']['rows'],'failed')));
        $this->assertNull($report['buyers']);
        $this->assertStringNotContainsString('Private fixture',json_encode($report));
        $this->assertDatabaseCount('email_deliveries',1);
        Mail::assertNothingSent();
    }

    public function test_retention_counts_distinct_verified_purchasers_and_excludes_refunds_and_unpaid_orders(): void
    {
        config(['commerce.enabled'=>true]);
        $returning=$this->account('customer',true);
        $first=$this->account('subscriber',true);
        $unpaid=$this->account('customer');
        $seller=$this->account('freelancer');
        $listing=MarketplaceListing::query()->create(['user_id'=>$seller->id,'type'=>'product','status'=>'published',
            'title'=>'Retention fixture','description'=>'A product fixture for read-only cohort reporting.']);
        $method=CommercePaymentMethod::query()->create(['name'=>'Test bank transfer']);
        $this->order($returning,$listing,$method,'completed',true,true);
        $this->order($returning,$listing,$method,'completed',true);
        $this->order($returning,$listing,$method,'completed',true);
        $this->order($first,$listing,$method,'completed',true);
        $this->order($first,$listing,$method,'refunded',true);
        $this->order($unpaid,$listing,$method,'completed',false);
        $this->order($seller,$listing,$method,'completed',true);
        $report=CustomerGrowthInsights::report($this->filters(),true,false);
        $this->assertSame(2,$report['buyers']['buyers']);
        $this->assertSame(3,$report['buyers']['orders']);
        $this->assertSame(1,$report['buyers']['first_time']);
        $this->assertSame(1,$report['buyers']['returning']);
        $this->assertSame(1,$report['buyers']['repeat_in_period']);
        $this->assertEquals(50,$report['buyers']['returning_share']);
        $this->assertNull($report['marketing']);
        config(['commerce.enabled'=>false]);
        $this->assertNull(CustomerGrowthInsights::report($this->filters(),true,false)['buyers']);
    }

    public function test_dashboard_permissions_and_zero_denominator(): void
    {
        config(['commerce.enabled'=>true]);
        $url=route('dashboard',['tab'=>'customer-growth','period'=>'year']);
        $empty=CustomerGrowthInsights::report($this->filters(),true,false);
        $this->assertNull($empty['activation_rate']);
        $this->assertNull($empty['buyers']['returning_share']);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->account('customer'))->get($url)->assertForbidden();
        $this->actingAs($this->account('staff'))->get($url)->assertForbidden();
        $this->actingAs($this->account('admin'))->get($url)->assertOk()
            ->assertSee('Customer Growth & Retention Center')->assertDontSee('Buyer retention')->assertDontSee('Consent-qualified audience');
        $this->actingAs($this->account('super_admin'))->get($url)->assertOk()
            ->assertSee('Buyer retention')->assertSee('Consent-qualified audience');
    }
}
