<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\MarketplaceListing;
use App\Models\SiteLanguage;
use App\Models\SiteSeoPage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\SearchConsole;
use App\Support\SeoManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SeoManagerUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role='admin'): User
    {
        return User::query()->create(['name'=>'SEO Manager Test','email'=>uniqid('seo',true).'@example.test','password'=>'SecureAccountPassword123!','role'=>$role]);
    }

    private function page(string $path, string $title, string $locale='en'): array
    {
        return ['path'=>$path,'locale'=>$locale,'title'=>$title,
            'description'=>'A handcrafted description for customers exploring the Bambodia public marketplace.',
            'is_indexable'=>'1','is_active'=>'1'];
    }

    private function url(string $path): string { return rtrim(config('app.url'),'/').$path; }

    public function test_all_dashboard_sections_render_and_require_admin(): void
    {
        $this->actingAs($this->account('customer'))->get('/dashboard/seo-settings?tab=audit')->assertForbidden();
        $this->post('/dashboard/seo-settings/redirects',['source'=>'/unused','target'=>'/'])->assertForbidden();
        $this->actingAs($this->account());
        foreach (SeoManager::TABS as $key=>$label) {
            $this->get('/dashboard/seo-settings?tab='.$key)->assertOk()->assertSee('SEO Manager')->assertSee($label);
        }
        $this->get('/dashboard/seo-settings?tab=invalid')->assertNotFound();
        $this->get('/dashboard/seo-settings?tab=console')->assertSee('Connection not configured');
        $this->get('/dashboard/seo-settings?tab=pages')->assertSee('Search result preview')->assertSee('Social link preview')->assertSee('/search?type=service');
    }

    public function test_query_specific_overrides_real_metadata_without_affecting_other_types(): void
    {
        $this->actingAs($this->account());
        $this->post('/dashboard/seo-settings/pages',$this->page('/search?type=service','Professional Service Marketplace'))->assertRedirect();
        $this->post('/dashboard/seo-settings/pages',$this->page('/search?type=product','Independent Digital Products'))->assertRedirect();
        $this->get('/search?type=service&sort=price_low')->assertOk()->assertSee('<title>Professional Service Marketplace</title>',false)->assertDontSee('<title>Independent Digital Products</title>',false);
        $this->get('/search?type=product')->assertOk()->assertSee('<title>Independent Digital Products</title>',false);
        $this->get('/dashboard/seo-settings?tab=pages&q=Professional')->assertOk()->assertSee('Professional Service Marketplace')->assertDontSee('Independent Digital Products');
        $this->post('/dashboard/seo-settings/pages',$this->page('/cart','Private Checkout'))->assertStatus(422);
        $this->post('/dashboard/seo-settings/pages',$this->page('/search?type=service&sort=price-low','Noncanonical Filter'))->assertStatus(422);
        $this->get('/sitemap.xml')->assertOk()->assertSee($this->url('/search?type=service'),false);
        $page = SiteSeoPage::query()->where('path','/search?type=service')->firstOrFail();
        $page->update(['is_indexable'=>false]);
        $this->get('/search?type=service')->assertOk()->assertSee('content="noindex,nofollow"',false);
        $this->get('/sitemap.xml')->assertDontSee('<loc>'.$this->url('/search?type=service').'</loc>',false)
            ->assertSee('<loc>'.$this->url('/search?type=product').'</loc>',false);
    }

    public function test_individual_listing_uses_exact_public_query_key(): void
    {
        $admin=$this->account();
        $listing=MarketplaceListing::query()->create(['user_id'=>$admin->id,'type'=>'service','title'=>'First Individual Service','description'=>'A real creative service for customers.','status'=>'published']);
        $other=MarketplaceListing::query()->create(['user_id'=>$admin->id,'type'=>'service','title'=>'Second Individual Service','description'=>'Another real creative service.','status'=>'published']);
        $path='/service?='.$listing->public_id.'-'.$listing->slug;
        $this->actingAs($admin)->post('/dashboard/seo-settings/pages',$this->page($path,'Unique Service SEO Title'))->assertRedirect();
        $this->get($path)->assertOk()->assertSee('<title>Unique Service SEO Title</title>',false);
        $this->get('/service?='.$other->public_id.'-'.$other->slug)->assertOk()->assertDontSee('<title>Unique Service SEO Title</title>',false);
    }

    public function test_structured_data_matches_public_content_and_can_be_disabled(): void
    {
        $admin=$this->account();
        $service=MarketplaceListing::query()->create(['user_id'=>$admin->id,'type'=>'service','title'=>'Custom Brand Service','description'=>'A real creative service for customers.','status'=>'published']);
        $this->get('/')->assertOk()->assertSee('"@type":"Organization"',false)->assertSee('"@type":"WebSite"',false);
        $this->get('/service?='.$service->public_id.'-'.$service->slug)->assertOk()->assertSee('"@type":"Service"',false)->assertSee('"@type":"BreadcrumbList"',false);
        $entry=ContentEntry::query()->create(['type'=>'post','title'=>'Independent Design Article','body'=>'Published article content','status'=>'published','author_id'=>$admin->id,'published_at'=>now()]);
        $this->get('/'.$entry->public_id.'_'.$entry->slug)->assertOk()->assertSee('"@type":"Article"',false);
        $this->get('/forgot-password')->assertOk()->assertDontSee('application/ld+json',false);
        SiteSetting::query()->updateOrCreate(['key'=>'seo.structured_data'],['value'=>'0']);
        $this->get('/')->assertOk()->assertDontSee('application/ld+json',false);
    }

    public function test_hreflang_respects_enabled_languages_and_intentional_noindex(): void
    {
        SiteLanguage::query()->updateOrCreate(['code'=>'km'],['name'=>'Khmer','is_enabled'=>true]);
        $this->get('/')->assertOk()->assertSee('hreflang="km" href="'.$this->url('/km').'"',false)
            ->assertSee('hreflang="x-default" href="'.$this->url('/').'"',false);
        $this->get('/km')->assertOk()->assertSee('hreflang="en" href="'.$this->url('/en').'"',false);
        SiteSeoPage::query()->create($this->page('/','Khmer specific title','km')+[]);
        SiteSeoPage::query()->where('locale','km')->update(['is_indexable'=>false]);
        $this->get('/')->assertOk()->assertDontSee('hreflang="km"',false);
        $this->get('/km')->assertOk()->assertDontSee('hreflang=',false);
        $this->get('/forgot-password')->assertOk()->assertDontSee('hreflang=',false);
    }

    public function test_crawler_controls_do_not_disable_google_search_or_sitemap(): void
    {
        $this->actingAs($this->account())->patch('/dashboard/seo-settings',['key'=>'seo.block_ai_crawlers','value'=>'1'])->assertRedirect();
        $this->get('/robots.txt')->assertOk()->assertSee("User-agent: GPTBot\nDisallow: /",false)
            ->assertSee("User-agent: *\nAllow: /",false)->assertSee('Sitemap: '.$this->url('/sitemap.xml'),false)
            ->assertDontSee('User-agent: Googlebot',false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.$this->url('/').'</loc>',false);
    }

    public function test_redirect_crud_does_not_override_real_or_protected_routes(): void
    {
        $this->actingAs($this->account());
        $source='/retired-creative-service';
        $this->post('/dashboard/seo-settings/redirects',['source'=>$source,'target'=>'/search?type=service'])->assertRedirect();
        $this->get($source.'?utm_source=old')->assertStatus(301)->assertRedirect($this->url('/search?type=service'));
        $this->post('/dashboard/seo-settings/redirects',['source'=>$source,'target'=>'/blog'])->assertRedirect();
        $this->get($source)->assertStatus(301)->assertRedirect($this->url('/blog'));
        foreach (['/cart','/dashboard/old-secret','/search','/marketplace/services'] as $protected) {
            $this->post('/dashboard/seo-settings/redirects',['source'=>$protected,'target'=>'/'])->assertStatus(422);
        }
        foreach (['https://evil.example/','/forgot-password',$source] as $target) {
            $this->post('/dashboard/seo-settings/redirects',['source'=>'/unused-obsolete','target'=>$target])->assertStatus(422);
        }
        $this->delete('/dashboard/seo-settings/redirects',['source'=>$source])->assertRedirect();
        $this->get($source)->assertNotFound();
        $this->assertDatabaseHas('audit_events',['event'=>'site.seo.redirect.saved']);
        $this->assertDatabaseHas('audit_events',['event'=>'site.seo.redirect.deleted']);
    }

    public function test_audit_reports_duplicate_metadata_and_noindex(): void
    {
        SiteSeoPage::query()->create($this->page('/blog','Repeated SEO Title'));
        SiteSeoPage::query()->create($this->page('/jobs','Repeated SEO Title'));
        SiteSeoPage::query()->where('path','/jobs')->update(['is_indexable'=>false]);
        $this->actingAs($this->account())->get('/dashboard/seo-settings?tab=audit')->assertOk()
            ->assertSee('Duplicate configured SEO title')->assertSee('Intentional noindex override');
    }

    public function test_search_console_uses_readonly_service_account_and_real_response_metrics(): void
    {
        $key = openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        $fixture = tempnam(sys_get_temp_dir(),'seo-test');
        try {
            file_put_contents($fixture,json_encode(['type'=>'service_account','client_email'=>'test@example.test','private_key'=>$privateKey]));
            config(['seo.search_console.credentials'=>$fixture,'seo.search_console.property'=>'sc-domain:example.test']);
            Http::preventStrayRequests();
            Http::fake([
                'https://oauth2.googleapis.com/token'=>Http::response(['access_token'=>'test-token']),
                'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query'=>Http::sequence()
                    ->push(['rows'=>[['clicks'=>45,'impressions'=>200,'ctr'=>0.225,'position'=>5.2]]])
                    ->push(['rows'=>[['keys'=>[$this->url('/')],'clicks'=>45,'impressions'=>200]]]),
                'https://www.googleapis.com/webmasters/v3/sites/*/sitemaps'=>Http::response(['sitemap'=>[['path'=>$this->url('/sitemap.xml'),'errors'=>'0','warnings'=>'0']]]),
                'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect'=>Http::response(['inspectionResult'=>['indexStatusResult'=>['verdict'=>'PASS','coverageState'=>'Indexed']]]),
            ]);
            $this->actingAs($this->account())->get('/dashboard/seo-settings?tab=console')->assertOk()->assertSee('22.50%')->assertSee('Top pages');
            $this->post('/dashboard/seo-settings/console/inspect',['url'=>$this->url('/')])->assertRedirect()->assertSessionHas('seo_inspection.verdict','PASS');
            $this->get('/dashboard/seo-settings?tab=console')->assertOk()->assertSee('Indexed');
            $this->post('/dashboard/seo-settings/console/inspect',['url'=>'https://other.example/'])->assertStatus(422);
            Http::assertSent(fn ($request) => $request->url()==='https://oauth2.googleapis.com/token' && $request['grant_type']==='urn:ietf:params:oauth:grant-type:jwt-bearer');
            Http::assertSent(fn ($request) => str_contains($request->url(),'searchAnalytics/query') && $request->hasHeader('Authorization','Bearer test-token'));
        } finally { @unlink($fixture); }
    }
}
