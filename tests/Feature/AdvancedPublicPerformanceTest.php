<?php

namespace Tests\Feature;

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

    private function fixture(User $owner): MediaAsset
    {
        if (!function_exists('imagepng') || !function_exists('imagewebp')) $this->markTestSkipped('GD WebP encoder unavailable.');
        $image=imagecreatetruecolor(800,600);
        imagefilledrectangle($image,0,0,799,599,imagecolorallocate($image,29,125,187));
        ob_start(); imagepng($image,null,0); $bytes=ob_get_clean(); imagedestroy($image);
        Storage::disk('local')->put('media-performance/test.png',$bytes);
        return MediaAsset::query()->create([
            'user_id'=>$owner->id,'original_name'=>'performance.png','storage_path'=>'media-performance/test.png',
            'storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($bytes),'width'=>800,'height'=>600,
            'alt_text'=>'Isolated preview fixture','rights_basis'=>'owned','rights_holder'=>'Test creator','review_status'=>'approved',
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

    public function test_home_specific_styles_are_not_loaded_for_marketplace_search(): void
    {
        $this->get('/')->assertOk()->assertSee('css/home-hero-aurora.css',false);
        $this->get('/search?type=service')->assertOk()->assertDontSee('css/home-hero-aurora.css',false);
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
