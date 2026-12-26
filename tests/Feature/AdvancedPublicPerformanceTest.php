<?php

namespace Tests\Feature;

use App\Models\ContentEntry;
use App\Models\MarketplaceJob;
use App\Models\MarketplaceListing;
use App\Support\CheckoutCart;
use App\Models\MediaAsset;
use App\Models\User;
use App\Support\Media\PreviewVariants;
use App\Support\Performance\PublicTiming;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class AdvancedPublicPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(User $owner, string $name='test.png', string $status='approved', string $disk='local'): MediaAsset
    {
        if (!function_exists('imagepng') || !function_exists('imagewebp')) $this->markTestSkipped('GD WebP encoder unavailable.');
        $image=imagecreatetruecolor(800,600);
        imagefilledrectangle($image,0,0,799,599,imagecolorallocate($image,29,125,187));
        ob_start(); imagepng($image,null,0); $bytes=ob_get_clean(); imagedestroy($image);
        $path='media-performance/'.$name;
        Storage::disk($disk)->put($path,$bytes);
        return MediaAsset::query()->create([
            'user_id'=>$owner->id,'original_name'=>$name,'storage_path'=>$path,
            'storage_disk'=>$disk,'mime_type'=>'image/png','bytes'=>strlen($bytes),'width'=>800,'height'=>600,
            'alt_text'=>'Isolated preview fixture','rights_basis'=>'owned','rights_holder'=>'Test creator','review_status'=>$status,
        ]);
    }

    public function test_private_variants_are_smaller_negotiated_and_do_not_grant_access(): void
    {
        Storage::fake('local');
        $owner=User::query()->create(['name'=>'Performance fixture','email'=>'performance-owner@example.test','password'=>'IsolatedPerformanceTestPassword123!','role'=>'freelancer']);
        $asset=$this->fixture($owner);
        $this->assertSame('generated',PreviewVariants::prepare($asset));
        $this->assertSame('current',PreviewVariants::prepare($asset));
        $srcset=PreviewVariants::srcset($asset);
        $this->assertStringContainsString($asset->previewUrl().'?width=320 320w',$srcset);
        $this->assertStringContainsString('640w',$srcset);
        $this->assertStringNotContainsString('960w',$srcset);
        $url=$asset->previewUrl().'?width=320';
        $request=Request::create($url,'GET',[],[],[],['HTTP_ACCEPT'=>'image/webp']);
        $variant=PreviewVariants::responseFile($request,$asset);
        $this->assertNotNull($variant);
        $this->assertSame('image/webp',$variant[1]);
        $this->assertLessThan($asset->bytes,filesize($variant[0]));
        $this->assertSame(320,getimagesize($variant[0])[0]);
        $this->assertNull(PreviewVariants::responseFile(Request::create($url,'GET',[],[],[],['HTTP_ACCEPT'=>'image/webp;q=0']),$asset));
        $this->assertNull(PreviewVariants::responseFile(Request::create($asset->previewUrl().'?width=999999','GET',[],[],[],['HTTP_ACCEPT'=>'image/webp']),$asset));
        $this->assertNull(PreviewVariants::responseFile(Request::create($asset->previewUrl().'?width[]=320','GET',[],[],[],['HTTP_ACCEPT'=>'image/webp']),$asset));

        // Unlinked, approved images do not become public just because derivatives exist.
        $this->get($url,['Accept'=>'image/webp'])->assertNotFound();
        $response=$this->actingAs($owner)->get($url,['Accept'=>'image/webp'])->assertOk()
            ->assertHeader('Content-Type','image/webp');
        $this->assertStringContainsString('Accept',$response->headers->get('Vary'));
        foreach (['no-store','private','max-age=0'] as $directive) {
            $this->assertStringContainsString($directive,$response->headers->get('Cache-Control'));
        }
        $this->get($url,['Accept'=>'image/png'])->assertOk()->assertHeader('Content-Type','image/png');
        $asset->update(['review_status'=>'rejected']);
        $this->assertNull(PreviewVariants::responseFile($request,$asset->fresh()));
        $this->get($url,['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/png');
        Storage::disk('local')->delete('media-performance/test.png');
        $this->get($url,['Accept'=>'image/webp'])->assertNotFound();
    }

    public function test_pending_public_listing_derivatives_preserve_review_source_and_authorization(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        $owner=User::query()->create(['name'=>'Pending preview fixture','email'=>'pending-preview@example.test','password'=>'IsolatedPerformanceTestPassword123!','role'=>'freelancer']);
        $asset=$this->fixture($owner,'public-pending.png','pending','r2');
        $original=Storage::disk('r2')->get($asset->storage_path);
        $url=$asset->previewUrl().'?width=320';
        $request=Request::create($url,'GET',[],[],[],['HTTP_ACCEPT'=>'image/webp']);

        // Pending assets cannot be prepared just because their owner can see them.
        $this->assertSame('skipped',PreviewVariants::prepare($asset));
        $this->get($url,['Accept'=>'image/webp'])->assertNotFound();
        $listing=MarketplaceListing::query()->create([
            'user_id'=>$owner->id,'type'=>'service','title'=>'Public pending preview fixture',
            'description'=>'Isolated listing fixture','featured_kind'=>'image',
            'featured_media_id'=>$asset->id,'status'=>'published',
        ]);
        // The original was already public before this optimization.
        $this->get($url,['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/png');

        $this->artisan('performance:prepare-previews --limit=12')->assertSuccessful();
        $this->assertSame('pending',$asset->fresh()->review_status);
        $this->assertSame($original,Storage::disk('r2')->get($asset->storage_path));
        $this->assertSame('current',PreviewVariants::prepare($asset->fresh()));
        $this->assertStringContainsString('320w',(string)PreviewVariants::srcset($asset->fresh()));
        // Card relationships can intentionally select only a few columns.
        $partial=MediaAsset::query()->select('id','public_id','alt_text')->findOrFail($asset->id);
        $this->assertStringContainsString('320w',(string)PreviewVariants::srcset($partial));
        $variant=PreviewVariants::responseFile($request,$asset->fresh());
        $this->assertNotNull($variant);
        $this->assertLessThan(strlen($original),filesize($variant[0]));
        $this->assertSame(320,getimagesize($variant[0])[0]);

        $response=$this->get($url,['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/webp');
        foreach (['no-store','private','max-age=0'] as $directive) {
            $this->assertStringContainsString($directive,$response->headers->get('Cache-Control'));
        }
        $this->assertStringContainsString('Accept',$response->headers->get('Vary'));
        $this->get($url,['Accept'=>'image/png'])->assertOk()->assertHeader('Content-Type','image/png');
        $this->get($asset->previewUrl(),['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/png');
        $this->get($asset->previewUrl().'?width=999999',['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/png');

        // Publication revocation cannot leave a derivative publicly accessible.
        $listing->update(['status'=>'draft']);
        $this->assertSame('skipped',PreviewVariants::prepare($asset->fresh()));
        $this->assertNull(PreviewVariants::srcset($asset->fresh()));
        $this->assertNull(PreviewVariants::responseFile($request,$asset->fresh()));
        $this->get($url,['Accept'=>'image/webp'])->assertNotFound();
        $this->actingAs($owner)->get($url,['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/png');

        // A rejected asset is not eligible even if existing access allows its original.
        $listing->update(['status'=>'published']);
        $asset->update(['review_status'=>'rejected']);
        $this->assertSame('skipped',PreviewVariants::prepare($asset->fresh()));
        $this->assertNull(PreviewVariants::responseFile($request,$asset->fresh()));
        $this->get($url,['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/png');
        // The controller still checks that the original exists.
        $asset->update(['review_status'=>'pending']);
        Storage::disk('r2')->delete($asset->storage_path);
        $this->get($url,['Accept'=>'image/webp'])->assertNotFound();
    }

    public function test_pending_eligibility_matches_published_featured_and_product_cover_links_only(): void
    {
        Storage::fake('local');
        $owner=User::query()->create(['name'=>'Preview linkage fixture','email'=>'preview-links@example.test','password'=>'IsolatedPerformanceTestPassword123!','role'=>'freelancer']);
        $cover=$this->fixture($owner,'product-cover.png','pending');
        $draft=$this->fixture($owner,'draft-featured.png','pending');
        $otherCover=$this->fixture($owner,'nonproduct-cover.png','pending');
        $unlinked=$this->fixture($owner,'unlinked.png','pending');
        $rejected=$this->fixture($owner,'rejected.png','rejected');
        $base=['user_id'=>$owner->id,'description'=>'Isolated listing fixture','featured_kind'=>'color'];
        MarketplaceListing::query()->create($base+['title'=>'Published product fixture','type'=>'product','status'=>'published','cover_media_id'=>$cover->id]);
        MarketplaceListing::query()->create($base+['title'=>'Draft featured fixture','type'=>'service','status'=>'draft','featured_media_id'=>$draft->id]);
        MarketplaceListing::query()->create($base+['title'=>'Non-product cover fixture','type'=>'service','status'=>'published','cover_media_id'=>$otherCover->id]);
        MarketplaceListing::query()->create($base+['title'=>'Rejected feature fixture','type'=>'service','status'=>'published','featured_media_id'=>$rejected->id]);

        $ids=[$cover->id,$draft->id,$otherCover->id,$unlinked->id,$rejected->id];
        $this->assertSame([$cover->id],PreviewVariants::eligibleAssets(MediaAsset::query())->whereIn('id',$ids)->pluck('id')->all());
        $this->artisan('performance:prepare-previews --limit=12')->assertSuccessful();
        $this->assertStringContainsString('320w',(string)PreviewVariants::srcset($cover->fresh()));
        foreach ([$draft,$otherCover,$unlinked,$rejected] as $asset) {
            $this->assertSame('skipped',PreviewVariants::prepare($asset->fresh()));
            $this->assertNull(PreviewVariants::srcset($asset->fresh()));
        }
        $this->assertSame('pending',$cover->fresh()->review_status);
        $this->get($cover->previewUrl().'?width=320',['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/webp');
        $this->get($otherCover->previewUrl().'?width=320',['Accept'=>'image/webp'])->assertNotFound();
    }

    public function test_home_specific_styles_are_not_loaded_for_marketplace_search(): void
    {
        $this->get('/')->assertOk()->assertSee('css/home-hero-aurora.css',false);
        $this->get('/search?type=service')->assertOk()->assertDontSee('css/home-hero-aurora.css',false);
    }

    public function test_home_feed_reads_card_fields_without_unpublished_items_or_rich_bodies(): void
    {
        $creator = User::query()->create([
            'name'=>'Feed fixture', 'email'=>'feed-fixture@example.test',
            'password'=>'IsolatedFeedTestPassword123!', 'role'=>'freelancer',
        ]);
        $post = ContentEntry::query()->create([
            'type'=>'post', 'status'=>'published', 'title'=>'Published home card',
            'body'=>str_repeat('Unneeded full article body. ', 1000), 'excerpt'=>'A concise public excerpt',
            'author_id'=>$creator->id, 'published_at'=>now()->subDay(),
        ]);
        $future = ContentEntry::query()->create([
            'type'=>'post', 'status'=>'published', 'title'=>'Future home card',
            'body'=>'Future body', 'author_id'=>$creator->id, 'published_at'=>now()->addDay(),
        ]);
        $draft = ContentEntry::query()->create([
            'type'=>'post', 'status'=>'draft', 'title'=>'Draft home card',
            'body'=>'Private body', 'author_id'=>$creator->id,
        ]);
        $job = MarketplaceJob::query()->create([
            'client_id'=>$creator->id, 'title'=>'Published home job', 'description'=>'Unneeded job description',
            'category'=>'design', 'status'=>'published', 'budget'=>'100.00', 'currency'=>'USD',
        ]);
        $hiddenJob = MarketplaceJob::query()->create([
            'client_id'=>$creator->id, 'title'=>'Unpublished home job', 'description'=>'Private job description',
            'category'=>'design', 'status'=>'draft', 'budget'=>'100.00', 'currency'=>'USD',
        ]);
        $response = $this->get('/')->assertOk()->assertSee('Published home card')
            ->assertSee('A concise public excerpt')->assertSee('Published home job')
            ->assertDontSee('Future home card')->assertDontSee('Draft home card')->assertDontSee('Unpublished home job');
        $posts = $response->viewData('recentPosts');
        $jobs = $response->viewData('recentJobs');
        $this->assertNotNull($posts->find($post->id));
        $this->assertArrayNotHasKey('body', $posts->find($post->id)->getAttributes());
        $this->assertFalse($posts->find($post->id)->relationLoaded('author'));
        $this->assertNull($posts->find($future->id));
        $this->assertNull($posts->find($draft->id));
        $this->assertNotNull($jobs->find($job->id));
        $this->assertArrayNotHasKey('description', $jobs->find($job->id)->getAttributes());
        $this->assertArrayNotHasKey('gallery_media_ids', $jobs->find($job->id)->getAttributes());
        $this->assertNull($jobs->find($hiddenJob->id));
        $this->assertSame($post->publicUrl(), $posts->find($post->id)->publicUrl());
        $this->assertSame($job->publicUrl(), $jobs->find($job->id)->publicUrl());
    }

    public function test_only_a_fresh_guest_home_may_skip_initial_cart_refresh(): void
    {
        config(['commerce.enabled'=>true]);
        $response = $this->get('/')->assertOk()->assertSee('data-cart-initial-empty', false)
            ->assertSee('storefront-mini-cart.js?v=4', false);
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

        $this->get('/search?type=service')->assertOk()->assertDontSee('data-cart-initial-empty', false);
        $this->withCookie(config('session.cookie'), 'existing-guest-session')
            ->get('/')->assertOk()->assertDontSee('data-cart-initial-empty', false);
    }

    public function test_guest_cart_items_prevent_skipping_refresh_even_without_a_cookie(): void
    {
        config(['commerce.enabled'=>true]);
        $this->withSession([CheckoutCart::SESSION=>[
            '123456789'=>['tier'=>'standard', 'title'=>'Existing cart item'],
        ]])->get('/')->assertOk()->assertDontSee('data-cart-initial-empty', false);
    }

    public function test_authenticated_home_always_refreshes_cart(): void
    {
        config(['commerce.enabled'=>true]);
        $user = User::query()->create([
            'name'=>'Cart fixture', 'email'=>'cart-refresh-fixture@example.test',
            'password'=>'IsolatedCartTestPassword123!', 'role'=>'customer',
        ]);
        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('data-cart-initial-empty', false);
    }

    public function test_monitor_retains_only_aggregate_fixed_route_metrics(): void
    {
        Storage::fake('local');
        config(['app.url'=>'https://bambodia.example']);
        Http::fake(['https://bambodia.example/*'=>Http::response('do-not-retain-test-content',200,['Set-Cookie'=>'test-secret'])]);
        $results=PublicTiming::sample();
        $this->assertSame(array_keys(PublicTiming::ROUTES),array_keys($results));
        foreach ($results as $r) $this->assertSame(200,$r['http']);
        Http::assertSentCount(4);
        $raw=Storage::disk('local')->get('performance/public-timings.jsonl');
        $this->assertStringNotContainsString('do-not-retain-test-content',$raw);
        $this->assertStringNotContainsString('test-secret',$raw);
        $report=PublicTiming::report(24);
        foreach ($report as $r) {
            $this->assertSame(1,$r['samples']);
            $this->assertSame(1,$r['success']);
        }
    }
}
