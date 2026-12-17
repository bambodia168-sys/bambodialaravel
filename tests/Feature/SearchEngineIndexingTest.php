<?php

namespace Tests\Feature;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\SiteSeoPage;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SearchEngineIndexingTest extends TestCase
{
    use RefreshDatabase;

    private function listing(string $title, string $status = 'published', ?MarketplaceCategory $category = null): MarketplaceListing
    {
        $creator = User::query()->create([
            'name' => 'SEO Test Creator', 'role' => 'freelancer',
            'email' => uniqid('seo', true).'@example.test',
            'password' => 'SecurePasswordOne!',
        ]);

        return MarketplaceListing::query()->create([
            'user_id' => $creator->id, 'type' => 'service', 'title' => $title,
            'description' => 'A professional website audit for independent marketplace customers.',
            'status' => $status, 'category_id' => $category?->id,
        ]);
    }

    private function category(): MarketplaceCategory
    {
        $admin = User::query()->create([
            'name' => 'SEO Category Admin', 'role' => 'admin',
            'email' => uniqid('seo-admin', true).'@example.test',
            'password' => 'SecurePasswordOne!',
        ]);

        return MarketplaceCategory::query()->create([
            'created_by' => $admin->id,
            'type' => 'service', 'name' => 'Technical Review', 'is_active' => true,
            'description' => 'Professional technical review services.',
        ]);
    }

    private function absolute(string $path): string
    {
        return rtrim(config('app.url'), '/').$path;
    }

    private function canonical(string $url): string
    {
        return '<link rel="canonical" href="'.e($url).'">';
    }

    public function test_listing_canonicals_keep_the_identity_query_and_locale(): void
    {
        $listing = $this->listing('Website Performance Review');
        $path = '/service?='.$listing->public_id.'-'.$listing->slug;

        $this->get($path)->assertOk()
            ->assertSee($this->canonical($this->absolute($path)), false)
            ->assertSee('<meta name="robots" content="index,follow">', false)
            ->assertSee('A professional website audit for independent marketplace customers.');

        $this->get('/en'.$path)->assertOk()
            ->assertSee($this->canonical($this->absolute('/en'.$path)), false);

        $sample = $this->listing('[LAYOUT TEST] Sample Audit');
        $this->get('/service?='.$sample->public_id.'-'.$sample->slug)->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }

    public function test_search_canonicals_keep_category_and_page_but_ignore_sort_and_tracking(): void
    {
        $category = $this->category();
        $this->listing('Website Performance Review', category: $category);
        $query = 'type=service&category='.$category->public_id;

        $this->get('/search?'.$query.'&sort=price_low&utm_source=example')
            ->assertOk()->assertSee($this->canonical($this->absolute('/search?'.$query)), false);

        $this->get('/search?'.$query.'&page=2')->assertOk()
            ->assertSee($this->canonical($this->absolute('/search?'.$query.'&page=2')), false);

        $this->get('/search?q=website')->assertOk()
            ->assertSee('<meta name="robots" content="noindex,follow">', false);
    }

    public function test_legacy_marketplace_urls_redirect_to_the_matching_current_route(): void
    {
        $category = $this->category();
        $this->get('/marketplace/services?sort=price-high&view=grid&cols=4')
            ->assertStatus(301)->assertRedirect($this->absolute('/search?type=service'));
        $this->get('/marketplace/category/'.$category->slug.'?sort=newest')
            ->assertStatus(301)->assertRedirect($this->absolute('/search?type=service&category='.$category->public_id));
        $this->get('/en/marketplace/services')->assertStatus(301)
            ->assertRedirect($this->absolute('/en/search?type=service'));
        $this->get('/marketplace/category/no-such-category')->assertNotFound();
    }

    public function test_public_sitemap_matches_canonical_urls_without_private_or_unpublished_records(): void
    {
        $category = $this->category();
        $listing = $this->listing('Public Website Review', category: $category);
        $draft = $this->listing('Private Draft Review', 'draft');
        $sample = $this->listing('[DEMO] Preview Review');

        $this->get('/robots.txt')->assertOk()
            ->assertSee('Sitemap: '.$this->absolute('/sitemap.xml'), false);

        $response = $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $doc = simplexml_load_string($response->getContent());
        $this->assertNotFalse($doc);
        $urls = array_map(static fn ($loc) => (string) $loc, $doc->xpath('//*[local-name()="loc"]'));

        $this->assertContains($this->absolute('/'), $urls);
        $this->assertContains($this->absolute('/service?='.$listing->public_id.'-'.$listing->slug), $urls);
        $this->assertContains($this->absolute('/search?type=service&category='.$category->public_id), $urls);
        $this->assertNotContains($this->absolute('/service?='.$draft->public_id.'-'.$draft->slug), $urls);
        $this->assertNotContains($this->absolute('/service?='.$sample->public_id.'-'.$sample->slug), $urls);
        foreach (['/cart', '/creator', '/login', '/forgot-password', '/dashboard', '/service'] as $private) {
            $this->assertNotContains($this->absolute($private), $urls);
        }

        // An administrator's intentional public noindex setting is respected.
        SiteSeoPage::query()->create([
            'path' => '/service', 'locale' => 'en', 'title' => 'Services',
            'description' => 'Services in the marketplace.', 'is_indexable' => false, 'is_active' => true,
        ]);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('='.$listing->public_id.'-'.$listing->slug, false);
        $this->get('/service?='.$listing->public_id.'-'.$listing->slug)->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
    }

    public function test_private_and_localized_auth_pages_remain_noindex(): void
    {
        config(['commerce.enabled' => true]);
        foreach (['/cart', '/en/cart', '/forgot-password', '/en/forgot-password'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('<meta name="robots" content="noindex,nofollow">', false);
        }
        $this->get('/creator')->assertRedirect();

        SiteSetting::query()->updateOrCreate(['key' => 'seo.default_robots'], ['value' => 'noindex,nofollow']);
        $this->get('/')->assertOk()->assertSee('<meta name="robots" content="noindex,nofollow">', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('<loc>', false);
    }
}
