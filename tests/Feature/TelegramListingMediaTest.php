<?php
namespace Tests\Feature;

use App\Models\{MarketplaceListing,MediaAsset,ShortLink,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Storage};
use Tests\TestCase;

final class TelegramListingMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_gallery_image_and_short_link_are_sent_once_and_saved(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890','short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true]);
        Storage::fake('local');
        $actor=User::create(['name'=>'Media Admin','username'=>'telegram_media_admin','email'=>'telegram-media@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Storage::disk('local')->put('telegram/fixture.png',$png);
        $asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'fixture.png','storage_path'=>'telegram/fixture.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1,'height'=>1,'alt_text'=>'Approved sample image','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
        $item=MarketplaceListing::create(['user_id'=>$actor->id,'type'=>'service','title'=>'Telegram photo fixture','description'=>str_repeat('Public details. ',75),'price'=>10,'currency'=>'USD','status'=>'published','gallery_media_ids'=>[$asset->id]]);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>31,'chat'=>['id'=>-1001234567890]]])]);
        $args=['type'=>'service','publicId'=>$item->public_id];
        $preview=route('dashboard.social-media.listings.telegram.preview',$args);
        $publish=route('dashboard.social-media.listings.telegram.publish',$args);
        $this->actingAs($actor)->get(route('dashboard.social-media.listings'))->assertOk()->assertSee($asset->previewUrl());
        $page=$this->get($preview)->assertOk()->assertSee($asset->previewUrl())->assertSee('branded Bambodia short URL');
        preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$page->getContent(),$match);
        $this->assertNotEmpty($match[1]??null);
        $this->assertDatabaseCount('short_links',0);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1])->assertRedirect($preview);
        $link=ShortLink::sole();
        $this->assertStringStartsWith('https://bambodia.com/service',$link->original_url);
        $this->assertDatabaseHas('telegram_listing_publications',['status'=>'published','message_id'=>'31']);
        $this->get($preview)->assertOk()->assertSee($link->publicUrl());
        Http::assertSent(function($request) use($png,$link){
            if(!str_ends_with($request->url(),'/sendPhoto')||!$request->hasFile('photo',$png,'listing.png'))return false;
            $parts=collect($request->data())->keyBy('name');
            $caption=$parts->get('caption')['contents']??'';
            $markup=$parts->get('reply_markup')['contents']??'';
            return is_string($caption)&&str_contains($caption,$link->publicUrl())&&strlen(mb_convert_encoding($caption,'UTF-16LE','UTF-8'))/2<=1024&&is_string($markup)&&str_contains(str_replace('\\/','/',$markup),$link->publicUrl());
        });
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1])->assertRedirect($preview);
        Http::assertSentCount(2);
        $this->assertDatabaseCount('telegram_listing_publications',1);
        $this->assertDatabaseCount('short_links',1);
        $this->assertSame('pending',$asset->fresh()->review_status);
    }
    public function test_direct_separate_photo_and_text_preserve_short_link(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890','short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true]);
        Storage::fake('local');
        $actor=User::create(['name'=>'Media Admin','username'=>'telegram_media_admin','email'=>'telegram-media@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Storage::disk('local')->put('telegram/fixture.png',$png);
        $asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'fixture.png','storage_path'=>'telegram/fixture.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1,'height'=>1,'alt_text'=>'Approved sample image','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
        $item=MarketplaceListing::create(['user_id'=>$actor->id,'type'=>'service','title'=>'Telegram photo fixture','description'=>str_repeat('Public details. ',120),'price'=>10,'currency'=>'USD','status'=>'published','gallery_media_ids'=>[$asset->id]]);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>31,'chat'=>['id'=>-1001234567890]]]),'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>true,'result'=>['message_id'=>32,'chat'=>['id'=>-1001234567890]]])]);
        $args=['type'=>'service','publicId'=>$item->public_id];
        $preview=route('dashboard.social-media.listings.telegram.preview',$args);
        $publish=route('dashboard.social-media.listings.telegram.publish',$args);
        $this->actingAs($actor)->get(route('dashboard.social-media.listings'))->assertOk()->assertSee($asset->previewUrl());
        $page=$this->get($preview.'?telegram_format=separate')->assertOk()->assertSee($asset->previewUrl())->assertSee('branded Bambodia short URL');
        preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$page->getContent(),$match);
        $this->assertNotEmpty($match[1]??null);
        $this->assertDatabaseCount('short_links',0);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1,'telegram_format'=>'separate'])->assertRedirect($preview);
        $link=ShortLink::sole();
        $this->assertStringStartsWith('https://bambodia.com/service',$link->original_url);
        $this->assertDatabaseHas('telegram_listing_publications',['status'=>'published','message_id'=>'32']);
        $this->get($preview)->assertOk()->assertSee($link->publicUrl());
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendPhoto')&&$request->hasFile('photo',$png,'listing.png'));
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage')&&str_contains($request['text'],$link->publicUrl())&&strlen($request['text'])>1024&&$request['reply_parameters']['message_id']===31);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1,'telegram_format'=>'separate'])->assertRedirect($preview);
        Http::assertSentCount(3);
        $this->assertDatabaseCount('telegram_listing_publications',1);
        $this->assertDatabaseCount('short_links',1);
        $this->assertSame('pending',$asset->fresh()->review_status);
    }
    public function test_direct_separate_text_failure_retains_photo_and_blocks_duplicate(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890','short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true]);
        Storage::fake('local');
        $actor=User::create(['name'=>'Media Admin','username'=>'telegram_media_admin','email'=>'telegram-media@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Storage::disk('local')->put('telegram/fixture.png',$png);
        $asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'fixture.png','storage_path'=>'telegram/fixture.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1,'height'=>1,'alt_text'=>'Approved sample image','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
        $item=MarketplaceListing::create(['user_id'=>$actor->id,'type'=>'service','title'=>'Telegram photo fixture','description'=>str_repeat('Public details. ',120),'price'=>10,'currency'=>'USD','status'=>'published','gallery_media_ids'=>[$asset->id]]);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>31,'chat'=>['id'=>-1001234567890]]]),'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>false],500)]);
        $args=['type'=>'service','publicId'=>$item->public_id];
        $preview=route('dashboard.social-media.listings.telegram.preview',$args);
        $publish=route('dashboard.social-media.listings.telegram.publish',$args);
        $this->actingAs($actor)->get(route('dashboard.social-media.listings'))->assertOk()->assertSee($asset->previewUrl());
        $page=$this->get($preview.'?telegram_format=separate')->assertOk()->assertSee($asset->previewUrl())->assertSee('branded Bambodia short URL');
        preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$page->getContent(),$match);
        $this->assertNotEmpty($match[1]??null);
        $this->assertDatabaseCount('short_links',0);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1,'telegram_format'=>'caption'])->assertStatus(409);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1,'telegram_format'=>'separate'])->assertRedirect($preview);
        $link=ShortLink::sole();
        $this->assertStringStartsWith('https://bambodia.com/service',$link->original_url);
        $this->assertDatabaseHas('telegram_listing_publications',['status'=>'unconfirmed','message_id'=>'31']);
        $this->get($preview)->assertOk()->assertSee($link->publicUrl());
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendPhoto')&&$request->hasFile('photo',$png,'listing.png'));
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage')&&str_contains($request['text'],$link->publicUrl())&&strlen($request['text'])>1024&&$request['reply_parameters']['message_id']===31);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1,'telegram_format'=>'separate'])->assertRedirect($preview);
        Http::assertSentCount(3);
        $this->assertDatabaseCount('telegram_listing_publications',1);
        $this->assertDatabaseCount('short_links',1);
        $this->assertSame('pending',$asset->fresh()->review_status);
    }
}
