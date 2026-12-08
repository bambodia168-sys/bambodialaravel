<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class TelegramComposerTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_facebook_and_new_telegram_share_one_approved_batch(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,'social_media.facebook'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'v27.0'],'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890','short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true]);
        $actor=User::create(['name'=>'Unified Telegram Admin','username'=>'unified_telegram_admin','email'=>'unified-telegram@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $facebook=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now()]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),
            'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>true,'result'=>['message_id'=>43,'chat'=>['id'=>-1001234567890]]]),
            'https://graph.facebook.com/v27.0/me*'=>Http::response(['id'=>'123']),
            'https://graph.facebook.com/v27.0/123/feed'=>Http::response(['id'=>'123_456']),
        ]);
        $this->actingAs($actor)->post(route('dashboard.social-media.connect-telegram'),['password'=>'TestPassword123!'])->assertRedirect(route('dashboard.social-media.pages'));
        $telegram=SocialMediaPage::where('provider','telegram')->sole();
        $this->assertNull($telegram->access_token);
        $this->get(route('dashboard.social-media.create'))->assertOk()->assertSee('Bambodia Telegram Group')->assertSee('Fixture Page');
        $this->post(route('dashboard.social-media.store'),['body'=>'One post https://bambodia.com/service','shorten_urls'=>'1','page_ids'=>[$facebook->id,$telegram->id]])->assertRedirect();
        $post=SocialMediaPost::sole();
        $this->assertStringContainsString('https://bambodia.com/s/',$post->publishingBody());
        $batch=app(PublicationBatch::class);
        $args=['fingerprint'=>$batch->fingerprint($post),'mode'=>'scheduled','scheduled_at'=>now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'),'confirm'=>'1','password'=>'TestPassword123!'];
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        $args['mode']='now';
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertRedirect();
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(409);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('published',$post->fresh()->status);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$telegram->id,'status'=>'published','provider_post_id'=>'43']);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$facebook->id,'status'=>'published','provider_post_id'=>'123_456']);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('https://t.me/bambodia/43');
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage')&&$request['text']===$post->publishingBody());
        Http::assertSentCount(5);
        config(['telegram_listings.composer_enabled'=>false]);
        $this->assertFalse(SocialMediaPage::connected()->whereKey($telegram->id)->exists());
        $this->assertTrue(SocialMediaPage::connected()->whereKey($facebook->id)->exists());
    }
}
