<?php
namespace Tests\Feature;

use App\Models\{MarketplaceListing,MarketplaceJob,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialMediaListingTest extends TestCase
{
    use RefreshDatabase;
    public function test_search_selection_only_exposes_public_non_preview_listings(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>false]);
        Http::fake();Http::preventStrayRequests();
        $actor=User::create(['name'=>'Catalog Admin','username'=>'smm_catalog_admin','email'=>'smm-catalog@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $base=['user_id'=>$actor->id,'type'=>'service','description'=>'Public details','price'=>10,'currency'=>'USD'];
        $visible=MarketplaceListing::create($base+['title'=>'Visible service','status'=>'published']);
        $hidden=MarketplaceListing::create($base+['title'=>'Private service','status'=>'draft']);
        $preview=MarketplaceListing::create($base+['title'=>'[DEMO] service','status'=>'published']);
        $job=MarketplaceJob::create(['client_id'=>$actor->id,'title'=>'Visible job','description'=>'Job details','category'=>'other','budget'=>100,'currency'=>'USD','status'=>'published']);
        $this->actingAs($actor)->getJson(route('dashboard.social-media.listings.search'))->assertOk()->assertJsonFragment(['title'=>'Visible service'])->assertJsonFragment(['title'=>'Visible job'])->assertJsonMissing(['title'=>'Private service'])->assertJsonMissing(['title'=>'[DEMO] service']);
        $this->getJson(route('dashboard.social-media.listings.search',['type'=>'service','q'=>$visible->public_id]))->assertOk()->assertJsonCount(1,'items');
        $this->get(route('dashboard.social-media.listings'))->assertOk()->assertSee('Visible service')->assertSee('Create post')->assertDontSee('Private service');
        $this->get(route('dashboard.social-media.create',['listing_type'=>'service','listing_id'=>$visible->public_id]))->assertOk()->assertSee('Visible service')->assertSee('Post text editor toolbar')->assertSee($visible->publicUrl());
        foreach([$hidden,$preview] as $item)$this->get(route('dashboard.social-media.create',['listing_type'=>'service','listing_id'=>$item->public_id]))->assertNotFound();
        $service=app(\App\Support\SocialMedia\ListingContent::class)->find('service',$visible->public_id);
        $this->assertStringContainsString('Service | Bambodia Marketplace',$service['body']);
        $this->assertStringContainsString('Public details',$service['body']);
        $this->assertStringContainsString('Explore the service details on Bambodia:',$service['body']);
        $this->assertStringContainsString($visible->publicUrl(),$service['body']);
        $this->assertStringEndsWith('#Bambodia',$service['body']);
        $jobPost=app(\App\Support\SocialMedia\ListingContent::class)->find('job',$job->public_id);
        $this->assertStringContainsString('Job Opportunity | Bambodia Marketplace',$jobPost['body']);
        $this->assertStringContainsString('Job details',$jobPost['body']);
        $this->assertStringContainsString($job->publicUrl(),$jobPost['body']);
        $this->assertLessThanOrEqual(3000,mb_strlen($jobPost['body']));
        $this->assertDatabaseCount('social_media_posts',0);$this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }
}
