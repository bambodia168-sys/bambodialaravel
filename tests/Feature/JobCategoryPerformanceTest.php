<?php

namespace Tests\Feature;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceJob;
use App\Models\User;
use App\Support\BambodiaTaxonomy;
use App\Support\RequestReadMemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobCategoryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private ?User $categoryOwner = null;

    private function category(string $name, bool $active = true, ?int $parent = null, string $type = 'job'): MarketplaceCategory
    {
        $this->categoryOwner ??= User::query()->create([
            'name' => 'Phase Six Taxonomy Administrator',
            'email' => 'phase6-taxonomy-admin@example.test',
            'password' => 'IsolatedTaxonomyTestPassword123!',
            'role' => 'super_admin',
        ]);

        return MarketplaceCategory::query()->create([
            'created_by' => $this->categoryOwner->id,
            'type' => $type,
            'name' => $name,
            'is_active' => $active,
            'parent_id' => $parent,
            'sort_order' => 100,
        ]);
    }

    private function categoryCatalogReads(): int
    {
        return collect(DB::getQueryLog())->filter(fn (array $query): bool =>
            str_contains(strtolower($query['query']), 'marketplace_categories') &&
            str_contains(strtolower($query['query']), 'slug') &&
            in_array('job', $query['bindings'], true)
        )->count();
    }

    public function test_catalog_preserves_active_historical_nested_and_legacy_choices(): void
    {
        $active = $this->category('Phase Six Active');
        $inactive = $this->category('Phase Six Historical', false);
        $child = $this->category('Phase Six Nested', true, $active->id);
        $unrelated = $this->category('Phase Six Service', true, null, 'service');

        $expected = BambodiaTaxonomy::jobChoices()
            + MarketplaceCategory::query()->where('type', 'job')
                ->orderBy('sort_order')->orderBy('name')->pluck('name', 'slug')->all()
            + [
                'development' => 'Web Development',
                'design' => 'Visual Design',
                'writing' => 'Editorial Writing',
                'marketing' => 'Digital Marketing',
                'business' => 'Business Services',
                'other' => 'General Work',
            ];

        $this->assertSame($expected, BambodiaTaxonomy::jobFilterChoices());
        $this->assertSame($inactive->name, BambodiaTaxonomy::jobLabel($inactive->slug));
        $this->assertSame($child->name, BambodiaTaxonomy::jobLabel($child->slug));
        $this->assertArrayNotHasKey($unrelated->slug, BambodiaTaxonomy::jobFilterChoices());
        $this->assertSame('Uncategorized', BambodiaTaxonomy::jobLabel(null));
        $this->assertSame('Unlisted Custom Code', BambodiaTaxonomy::jobLabel('unlisted-custom-code'));
        $this->assertArrayNotHasKey($inactive->slug, BambodiaTaxonomy::jobChoices());
        $this->assertArrayNotHasKey($child->slug, BambodiaTaxonomy::jobChoices());

        // With no active top-level catalog, legacy choices still take
        // precedence over historical labels, exactly as before.
        MarketplaceCategory::query()->where('type', 'job')->update(['is_active' => false]);
        $fallback = BambodiaTaxonomy::jobChoices();
        $this->assertSame('Visual Design', $fallback['design']);
        $this->assertSame($fallback
            + MarketplaceCategory::query()->where('type', 'job')
                ->orderBy('sort_order')->orderBy('name')->pluck('name', 'slug')->all(),
            BambodiaTaxonomy::jobFilterChoices());
    }

    public function test_read_snapshot_never_leaks_between_requests_or_caches_write_requests(): void
    {
        $category = $this->category('Phase Six Before');
        $request = Request::create('/', 'GET');
        $this->app->instance('request', $request);
        RequestReadMemo::begin($request);
        try {
            DB::enableQueryLog();
            DB::flushQueryLog();
            for ($i = 0; $i < 5; $i++) {
                $this->assertSame($category->name, BambodiaTaxonomy::jobLabel($category->slug));
            }
            $this->assertSame(1, $this->categoryCatalogReads());
            // Update only the test fixture, keeping the same historical slug.
            MarketplaceCategory::query()->whereKey($category->id)->update(['name' => 'Phase Six After']);
            $this->assertSame('Phase Six Before', BambodiaTaxonomy::jobLabel($category->slug));
            $this->assertSame('Phase Six After', BambodiaTaxonomy::jobChoices()[$category->slug]);
        } finally {
            DB::disableQueryLog();
            RequestReadMemo::end($request);
        }

        $next = Request::create('/', 'GET');
        $this->app->instance('request', $next);
        RequestReadMemo::begin($next);
        try {
            $this->assertSame('Phase Six After', BambodiaTaxonomy::jobLabel($category->slug));
        } finally {
            RequestReadMemo::end($next);
        }

        $write = Request::create('/dashboard', 'POST');
        $this->app->instance('request', $write);
        RequestReadMemo::begin($write);
        try {
            $this->assertSame('Phase Six After', BambodiaTaxonomy::jobLabel($category->slug));
            MarketplaceCategory::query()->whereKey($category->id)->update(['name' => 'Phase Six Latest']);
            $this->assertSame('Phase Six Latest', BambodiaTaxonomy::jobLabel($category->slug));
        } finally {
            RequestReadMemo::end($write);
        }
    }

    public function test_homepage_five_job_cards_share_one_catalog_query_and_remain_private(): void
    {
        $category = $this->category('Phase Six Home Category', false);
        $creator = User::query()->create([
            'name' => 'Phase Six Customer',
            'email' => 'phase6-customer@example.test',
            'password' => 'IsolatedPhaseSixTestPassword123!',
            'role' => 'customer',
        ]);
        for ($i = 1; $i <= 5; $i++) {
            MarketplaceJob::query()->create([
                'client_id' => $creator->id,
                'title' => 'Phase Six Job '.$i,
                'description' => 'Public job fixture',
                'category' => $category->slug,
                'status' => 'published',
                'budget' => '100.00',
                'currency' => 'USD',
            ]);
        }
        MarketplaceJob::query()->create([
            'client_id' => $creator->id,
            'title' => 'Phase Six Private Draft',
            'description' => 'Unpublished fixture',
            'category' => $category->slug,
            'status' => 'draft',
            'budget' => '100.00',
            'currency' => 'USD',
        ]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $response = $this->get('/')->assertOk()
                ->assertSee('Phase Six Home Category')
                ->assertDontSee('Phase Six Private Draft');
            for ($i = 1; $i <= 5; $i++) {
                $response->assertSee('Phase Six Job '.$i);
            }
            $this->assertSame(1, $this->categoryCatalogReads());
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        } finally {
            DB::disableQueryLog();
        }
    }
}
