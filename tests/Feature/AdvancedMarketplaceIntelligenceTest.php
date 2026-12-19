<?php

namespace Tests\Feature;

use App\Models\MarketplaceListing;
use App\Models\SavedListing;
use App\Models\ServiceInquiry;
use App\Models\User;
use App\Support\AdminDashboardFilters;
use App\Support\MarketplaceDemandInsights;
use App\Support\MarketplaceSearchMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdvancedMarketplaceIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::query()->create(['name'=>'Insight fixture','email'=>Str::uuid().'@example.test',
            'password'=>'TestOnlyRandomPassword2026!', 'role'=>$role]);
    }

    private function listing(User $owner, string $type, string $status, string $title): MarketplaceListing
    {
        return MarketplaceListing::query()->create(['user_id'=>$owner->id,'type'=>$type,'status'=>$status,
            'title'=>$title,'description'=>'A sample marketplace listing used for reporting tests.']);
    }

    private function filters(string $type='all', string $period='month'): AdminDashboardFilters
    {
        return AdminDashboardFilters::fromRequest(Request::create('/dashboard','GET',compact('type','period')));
    }

    public function test_public_search_counts_valid_first_pages_without_recording_terms(): void
    {
        config(['cache.default'=>'array']);
        Cache::store('array')->flush();
        $owner=$this->user('freelancer');
        $this->listing($owner,'service','published','Professional Audit Fixture');
        $this->get('/search?type=service&q=Professional')->assertOk();
        $this->get('/search?type=service&q=UnmatchedPrivateSearchTerm')->assertOk();
        $this->get('/search?type=service')->assertOk();
        $this->get('/search?type=service&page=2')->assertOk();
        $this->get('/search?type=unknown')->assertNotFound();
        $r=MarketplaceSearchMetrics::report($this->filters('service'));
        $this->assertTrue($r['available']);
        $this->assertSame(['keyword_found'=>1,'keyword_empty'=>1,'browse_found'=>1,'browse_empty'=>0],$r['totals']);
        $this->assertSame(0,array_sum(MarketplaceSearchMetrics::report($this->filters('product'))['totals']));
        $this->assertStringNotContainsString('UnmatchedPrivateSearchTerm',json_encode($r));
        MarketplaceSearchMetrics::record('all',false,false);
        $this->assertSame(4,array_sum(MarketplaceSearchMetrics::report($this->filters())['totals']));
    }

    public function test_catalog_interest_excludes_private_listings_and_is_type_and_period_scoped(): void
    {
        $creator=$this->user('freelancer');
        $buyer=$this->user('customer');
        $service=$this->listing($creator,'service','published','Public service');
        $project=$this->listing($creator,'project','published','Public project');
        $draft=$this->listing($creator,'service','draft','Private draft');
        SavedListing::query()->create(['user_id'=>$buyer->id,'marketplace_listing_id'=>$service->id]);
        SavedListing::query()->create(['user_id'=>$buyer->id,'marketplace_listing_id'=>$draft->id]);
        $old=SavedListing::query()->create(['user_id'=>$buyer->id,'marketplace_listing_id'=>$project->id]);
        $old->forceFill(['created_at'=>now()->subYear()])->save();
        ServiceInquiry::query()->create(['marketplace_listing_id'=>$service->id,'client_id'=>$buyer->id,
            'creator_id'=>$creator->id,'subject'=>'Never display private inquiry subject','status'=>'open']);
        $all=MarketplaceDemandInsights::report($this->filters(),false);
        $this->assertSame(2,$all['public']);
        $this->assertSame(1,$all['creators']);
        $this->assertSame(1,$all['saves']);
        $this->assertSame(1,$all['inquiries']);
        $this->assertNull($all['orders']);
        $this->assertStringNotContainsString('Never display private inquiry subject',json_encode($all));
        $projectOnly=MarketplaceDemandInsights::report($this->filters('project'),false);
        $this->assertSame(['project'],array_keys($projectOnly['rows']));
        $this->assertSame(0,$projectOnly['saves']);
    }

    public function test_center_is_admin_only_and_order_metrics_require_commerce_permission(): void
    {
        config(['commerce.enabled'=>true,'cache.default'=>'array']);
        $url=route('dashboard',['tab'=>'marketplace-intelligence','type'=>'service','period'=>'year']);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->user('customer'))->get($url)->assertForbidden();
        $this->actingAs($this->user('staff'))->get($url)->assertForbidden();
        $this->actingAs($this->user('admin'))->get($url)->assertOk()
            ->assertSee('Marketplace Intelligence Center')->assertSee('Search outcomes')
            ->assertDontSee('Orders with verified paid attempt');
        $this->actingAs($this->user('super_admin'))->get($url)->assertOk()
            ->assertSee('Orders with verified paid attempt')->assertSee('Category coverage');
    }

    public function test_database_store_counters_work_with_file_default_and_preserve_expiry(): void
    {
        config(['cache.default'=>'file']);
        $slot=intdiv(\Carbon\CarbonImmutable::parse(now()->toDateString(),'UTC')->timestamp,86400)%MarketplaceSearchMetrics::RETENTION_DAYS;
        $key='marketplace:search-metrics:v2:'.$slot.':service:keyword_empty';
        MarketplaceSearchMetrics::record('service',true,false);
        $first=\Illuminate\Support\Facades\DB::table('cache')->where('key',config('cache.prefix').$key)->first();
        $this->assertNotNull($first);
        MarketplaceSearchMetrics::record('service',true,false);
        $second=\Illuminate\Support\Facades\DB::table('cache')->where('key',config('cache.prefix').$key)->first();
        $this->assertEquals($first->expiration,$second->expiration);
        $this->assertSame(2,MarketplaceSearchMetrics::report($this->filters('service'))['totals']['keyword_empty']);
        $this->assertSame('file',config('cache.default'));
        $this->travel(90)->days();
        MarketplaceSearchMetrics::record('service',true,false);
        $this->assertSame(1,MarketplaceSearchMetrics::report($this->filters('service'))['totals']['keyword_empty']);
        $this->travelBack();
    }

    public function test_unsupported_cache_store_disables_metrics_without_blocking_public_search(): void
    {
        config(['cache.default'=>'file','cache.stores.database'=>null]);
        MarketplaceSearchMetrics::record('all', true, true);
        $r=MarketplaceSearchMetrics::report($this->filters('all','year'));
        $this->assertFalse($r['available']);
        $this->assertSame(0,array_sum($r['totals']));
        $this->get('/search')->assertOk();
    }
}
