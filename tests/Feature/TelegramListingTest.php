<?php
namespace Tests\Feature;

use App\Models\{MarketplaceListing,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TelegramListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_listing_requires_confirmation_and_sends_once_to_verified_group(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),
            'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>true,'result'=>['message_id'=>12,'chat'=>['id'=>-1001234567890]]]),
        ]);
        $actor=User::create(['name'=>'Telegram Admin','username'=>'telegram_admin','email'=>'telegram-admin@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $base=['user_id'=>$actor->id,'type'=>'service','description'=>'Public details','price'=>10,'currency'=>'USD'];
        $item=MarketplaceListing::create($base+['title'=>'Public Telegram listing','status'=>'published']);
        $draft=MarketplaceListing::create($base+['title'=>'Private Telegram listing','status'=>'draft']);
        $marker=MarketplaceListing::create($base+['title'=>'[DEMO] Telegram listing','status'=>'published']);
        $args=['type'=>'service','publicId'=>$item->public_id];
        $preview=route('dashboard.social-media.listings.telegram.preview',$args);
        $publish=route('dashboard.social-media.listings.telegram.publish',$args);
        $this->actingAs($actor)->get(route('dashboard.social-media.listings'))->assertOk()->assertSee('Telegram');
        $page=$this->get($preview)->assertOk()->assertSee('Public Telegram listing');
        preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$page->getContent(),$match);
        $this->assertNotEmpty($match[1]??null);
        foreach([$draft,$marker] as $bad) $this->get(route('dashboard.social-media.listings.telegram.preview',['type'=>'service','publicId'=>$bad->public_id]))->assertNotFound();
        $this->post($publish,['fingerprint'=>str_repeat('0',64),'confirm'=>1])->assertStatus(409);
        config(['telegram_listings.publishing_enabled'=>false]);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1])->assertForbidden();
        config(['telegram_listings.publishing_enabled'=>true]);
        Http::assertNothingSent();
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1])->assertRedirect($preview);
        $this->assertDatabaseHas('telegram_listing_publications',['listing_public_id'=>$item->public_id,'status'=>'published','message_id'=>'12']);
        $this->post($publish,['fingerprint'=>$match[1],'confirm'=>1])->assertRedirect($preview);
        Http::assertSentCount(2);
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage') && $request['chat_id']==='-1001234567890' && str_contains($request['text'],'https://bambodia.com/service') && !isset($request['parse_mode']));
        $this->assertDatabaseCount('telegram_listing_publications',1);
        $this->assertDatabaseCount('social_media_posts',0);
        $this->assertDatabaseCount('social_media_publications',0);
    }

    public function test_destination_mismatch_and_ambiguous_response_fail_closed(): void
    {
        config(['social_media.enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890']);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'channel','username'=>'bambodia']]),
            'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>true,'result'=>['message_id'=>12,'chat'=>['id'=>-1009999999999]]]),
        ]);
        $publisher=app(\App\Support\SocialMedia\TelegramListingPublisher::class);
        $this->assertFalse($publisher->verifyDestination());
        $this->assertNull($publisher->send(['body'=>'Fixture only','url'=>'https://bambodia.com/service']));
        Http::assertSentCount(2);
        config(['telegram_listings.publishing_enabled'=>false]);
        $this->assertNull($publisher->send(['body'=>'Fixture only','url'=>'https://bambodia.com/service']));
        Http::assertSentCount(2);
    }
}
