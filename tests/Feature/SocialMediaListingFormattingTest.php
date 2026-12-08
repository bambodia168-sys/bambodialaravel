<?php
namespace Tests\Feature;

use App\Models\{MarketplaceListing,MediaAsset,User};
use App\Support\SocialMedia\{ListingContent,ListingPostText,TelegramListingMedia};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Storage};
use Tests\TestCase;

final class SocialMediaListingFormattingTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_rich_description_and_legacy_text_preserve_structure(): void
    {
        $html='<p>Deploy your application &amp; verify it.</p><h3>What’s included</h3><ul><li>Review container</li><li>Configure service</li></ul><h3>Before we start</h3><ol><li>Confirm region</li><li>Check access</li></ol><script>BAD()</script>';
        $text=ListingPostText::description($html,'Stale flattened description');
        $this->assertSame("Deploy your application & verify it.\n\nWhat’s included\n\n• Review container\n• Configure service\n\nBefore we start\n\n1. Confirm region\n2. Check access",$text);
        $this->assertSame("Intro\n\nHeading\n• First\n• Second",ListingPostText::description(null,"Intro\r\n\r\nHeading • First • Second"));
        $this->assertStringNotContainsString('BAD',$text);
        $this->assertLessThanOrEqual(20,strlen(mb_convert_encoding(ListingPostText::excerpt(str_repeat('😀 ',40),20,true),'UTF-16LE','UTF-8'))/2);
    }

    public function test_pending_r2_webp_is_explained_and_approved_image_uses_formatted_caption(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true]);
        Storage::fake('r2');Http::preventStrayRequests();
        $actor=User::create(['name'=>'Formatting Admin','username'=>'formatting_admin','email'=>'formatting@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $image=imagecreatetruecolor(640,360);
        ob_start();imagewebp($image);$webp=ob_get_clean();imagedestroy($image);
        Storage::disk('r2')->put('listing/feature.webp',$webp);
        $asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'feature.webp','storage_path'=>'listing/feature.webp','storage_disk'=>'r2','mime_type'=>'image/webp','bytes'=>strlen($webp),'width'=>640,'height'=>360,'alt_text'=>'Featured listing','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
        $listing=MarketplaceListing::create(['user_id'=>$actor->id,'type'=>'freelance','title'=>'Cloud deployment fixture','description'=>'Flattened legacy text','description_html'=>'<p>Deploy the application.</p><h3>Included</h3><ul><li>Review image</li><li>Configure service</li></ul>','price'=>275,'currency'=>'USD','status'=>'published','featured_kind'=>'image','featured_media_id'=>$asset->id]);
        $catalog=app(ListingContent::class);
        $item=$catalog->find('freelance',$listing->public_id);
        $this->assertSame('pending',$item['media_status']);
        $this->assertNull($item['composer_media_key']);
        $this->assertNull($item['image']);
        $this->assertStringContainsString("Included\n\n• Review image\n• Configure service",$item['body']);
        $this->actingAs($actor)->get(route('dashboard.social-media.create',['listing_type'=>'freelance','listing_id'=>$listing->public_id]))->assertOk()->assertSee('Featured photo is awaiting Media Library approval.');
        $this->assertSame('pending',$asset->fresh()->review_status);
        $this->assertDatabaseCount('social_media_attachments',0);
        // Simulated explicit media review in the isolated fixture only.
        $asset->update(['review_status'=>'approved']);
        $item=$catalog->find('freelance',$listing->public_id);
        $this->assertSame('approved',$item['media_status']);
        $this->assertNotEmpty($item['composer_media_key']);
        $this->assertStringContainsString("Included\n\n• Review image\n• Configure service",$item['composer_body']);
        $this->assertStringContainsString($listing->publicUrl(),$item['composer_body']);
        $this->assertLessThanOrEqual(1024,strlen(mb_convert_encoding($item['composer_body'],'UTF-16LE','UTF-8'))/2);
        $photo=app(TelegramListingMedia::class)->photo($asset->id);
        $this->assertSame('image/jpeg',$photo['mime']);
        $this->assertSame('image/jpeg',getimagesizefromstring($photo['bytes'])['mime']);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }
}
