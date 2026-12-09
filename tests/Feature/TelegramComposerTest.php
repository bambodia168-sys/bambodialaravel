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

    public function test_existing_facebook_linkedin_and_new_telegram_share_one_approved_batch(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,'social_media.linkedin_member_publishing_enabled'=>true,'social_media.facebook'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'v27.0'],'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890','short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true]);
        $actor=User::create(['name'=>'Unified Telegram Admin','username'=>'unified_telegram_admin','email'=>'unified-telegram@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $facebook=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now()]);
        $linkedin=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'linkedin_member','provider_page_id'=>'Member_A7','name'=>'Fixture LinkedIn','access_token'=>'fixture-member-token','verified_at'=>now(),'expires_at'=>now()->addHour()]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),
            'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>true,'result'=>['message_id'=>43,'chat'=>['id'=>-1001234567890]]]),
            'https://graph.facebook.com/v27.0/me*'=>Http::response(['id'=>'123']),
            'https://graph.facebook.com/v27.0/123/feed'=>Http::response(['id'=>'123_456']),
            'https://api.linkedin.com/v2/userinfo'=>Http::response(['sub'=>'Member_A7']),
            'https://api.linkedin.com/v2/ugcPosts'=>Http::response([],201,['X-Restli-Id'=>'urn:li:share:987']),
        ]);
        $this->actingAs($actor)->post(route('dashboard.social-media.connect-telegram'),['password'=>'TestPassword123!'])->assertRedirect(route('dashboard.social-media.pages'));
        $telegram=SocialMediaPage::where('provider','telegram')->sole();
        $this->assertNull($telegram->access_token);
        $this->get(route('dashboard.social-media.create'))->assertOk()->assertSee('Bambodia Telegram Group')->assertSee('Fixture Page')->assertSee('Fixture LinkedIn');
        $this->post(route('dashboard.social-media.store'),['body'=>"One post\n\nWhat's included\n• First step\n• Second step\n\nhttps://bambodia.com/service",'shorten_urls'=>'1','page_ids'=>[$facebook->id,$telegram->id,$linkedin->id]])->assertRedirect();
        $post=SocialMediaPost::sole();
        $this->assertStringContainsString('https://bambodia.com/s/',$post->publishingBody());
        $batch=app(PublicationBatch::class);
        $args=['fingerprint'=>$batch->fingerprint($post),'mode'=>'scheduled','scheduled_at'=>now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'),'confirm'=>'1','password'=>'TestPassword123!'];
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        // Re-verification must not mutate an already connected destination or the approval.
        $this->travel(2)->minutes();
        $this->post(route('dashboard.social-media.connect-telegram'),['password'=>'TestPassword123!'])->assertRedirect();
        $this->assertSame($args['fingerprint'],$batch->fingerprint($post->fresh()));
        $args['mode']='now';
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertRedirect();
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(409);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('published',$post->fresh()->status);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$telegram->id,'status'=>'published','provider_post_id'=>'43']);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$facebook->id,'status'=>'published','provider_post_id'=>'123_456']);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$linkedin->id,'status'=>'published','provider_post_id'=>'urn:li:share:987']);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('https://t.me/bambodia/43');
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage')&&$request['text']===$post->publishingBody());
        $saved=$post->publishingBody();
        $this->assertStringContainsString("What's included\n• First step\n• Second step\n\n",$saved);
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee(e($saved),false);
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/123/feed')&&$request['message']===$saved);
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/ugcPosts')&&($request->data()['specificContent']['com.linkedin.ugc.ShareContent']['shareCommentary']['text']??null)===$saved);
        Http::assertSentCount(8);
        config(['telegram_listings.composer_enabled'=>false]);
        $this->assertFalse(SocialMediaPage::connected()->whereKey($telegram->id)->exists());
        $this->assertTrue(SocialMediaPage::connected()->whereKey($facebook->id)->exists());
        $this->assertTrue(SocialMediaPage::connected()->whereKey($linkedin->id)->exists());
        $this->travelBack();
    }

    public function test_telegram_composer_photo_uses_saved_caption_and_rejects_multiple_attachments(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $actor=User::create(['name'=>'Photo Admin','username'=>'telegram_photo_admin','email'=>'telegram-photo@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'telegram','provider_page_id'=>'-1001234567890','name'=>'Bambodia Telegram Group','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Approved photo caption','page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>44,'chat'=>['id'=>-1001234567890]]])]);
        $this->actingAs($actor);
        for($i=0;$i<2;$i++)$this->post(route('dashboard.social-media.media.store',$post),['version'=>$post->fresh()->version,'upload'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png',$png)])->assertRedirect();
        $confirm=fn()=> $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>app(PublicationBatch::class)->fingerprint($post->fresh()),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!']);
        $confirm()->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
        $this->delete(route('dashboard.social-media.media.destroy',[$post,$post->attachments()->latest('id')->firstOrFail()]),['version'=>$post->fresh()->version])->assertRedirect();
        $confirm()->assertRedirect();
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        Http::assertSent(function($request)use($png,$post){
            if(!str_ends_with($request->url(),'/sendPhoto')||!$request->hasFile('photo',$png,'post.png'))return false;
            return (collect($request->data())->keyBy('name')->get('caption')['contents']??null)===$post->publishingBody();
        });
        Http::assertSentCount(2);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$page->id,'status'=>'published','provider_post_id'=>'44']);
    }
    public function test_separate_photo_and_long_text_are_linked_and_never_resent(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $actor=User::create(['name'=>'Photo Admin','username'=>'telegram_photo_admin','email'=>'telegram-photo@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'telegram','provider_page_id'=>'-1001234567890','name'=>'Bambodia Telegram Group','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>str_repeat('Approved formatted text. ',60),'page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>44,'chat'=>['id'=>-1001234567890]]]),'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>true,'result'=>['message_id'=>45,'chat'=>['id'=>-1001234567890]]])]);
        $this->actingAs($actor);
        for($i=0;$i<2;$i++)$this->post(route('dashboard.social-media.media.store',$post),['version'=>$post->fresh()->version,'upload'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png',$png)])->assertRedirect();
        $confirm=fn()=> $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>app(PublicationBatch::class)->fingerprint($post->fresh()),'mode'=>'now','telegram_format'=>'separate','confirm'=>'1','password'=>'TestPassword123!']);
        $confirm()->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
        $this->delete(route('dashboard.social-media.media.destroy',[$post,$post->attachments()->latest('id')->firstOrFail()]),['version'=>$post->fresh()->version])->assertRedirect();
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Photo + separate text');
        $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>app(PublicationBatch::class)->fingerprint($post->fresh()),'mode'=>'now','telegram_format'=>'caption','confirm'=>'1','password'=>'TestPassword123!'])->assertStatus(422);
        $confirm()->assertRedirect();
        $confirm()->assertStatus(409);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        Http::assertSent(function($request)use($png,$post){
            if(!str_ends_with($request->url(),'/sendPhoto')||!$request->hasFile('photo',$png,'post.png'))return false;
            return !collect($request->data())->keyBy('name')->has('caption');
        });
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage')&&$request['text']===$post->publishingBody()&&$request['reply_parameters']['message_id']===44);
        Http::assertSentCount(3);
        $this->assertSame('44',$post->publications()->sole()->processing_state['photo_id']);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$page->id,'status'=>'published','provider_post_id'=>'45']);
    }
    public function test_separate_photo_acknowledged_but_text_failure_is_never_retried(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $actor=User::create(['name'=>'Photo Admin','username'=>'telegram_photo_admin','email'=>'telegram-photo@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'telegram','provider_page_id'=>'-1001234567890','name'=>'Bambodia Telegram Group','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>str_repeat('Approved formatted text. ',60),'page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>44,'chat'=>['id'=>-1001234567890]]]),'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>false],500)]);
        $this->actingAs($actor);
        for($i=0;$i<2;$i++)$this->post(route('dashboard.social-media.media.store',$post),['version'=>$post->fresh()->version,'upload'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png',$png)])->assertRedirect();
        $confirm=fn()=> $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>app(PublicationBatch::class)->fingerprint($post->fresh()),'mode'=>'now','telegram_format'=>'separate','confirm'=>'1','password'=>'TestPassword123!']);
        $confirm()->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
        $this->delete(route('dashboard.social-media.media.destroy',[$post,$post->attachments()->latest('id')->firstOrFail()]),['version'=>$post->fresh()->version])->assertRedirect();
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Photo + separate text');
        $confirm()->assertRedirect();
        $confirm()->assertStatus(409);
        $worker=app(PublicationWorker::class);
        $this->assertSame('unconfirmed',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        Http::assertSent(function($request)use($png,$post){
            if(!str_ends_with($request->url(),'/sendPhoto')||!$request->hasFile('photo',$png,'post.png'))return false;
            return !collect($request->data())->keyBy('name')->has('caption');
        });
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendMessage')&&$request['text']===$post->publishingBody()&&$request['reply_parameters']['message_id']===44);
        Http::assertSentCount(3);
        $this->assertSame('44',$post->publications()->sole()->processing_state['photo_id']);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$page->id,'status'=>'unconfirmed','result_code'=>'telegram_text_unconfirmed']);
    }
    public function test_separate_photo_failure_never_sends_text_or_retries(): void
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $actor=User::create(['name'=>'Photo Admin','username'=>'telegram_photo_admin','email'=>'telegram-photo@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'telegram','provider_page_id'=>'-1001234567890','name'=>'Bambodia Telegram Group','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>str_repeat('Approved formatted text. ',60),'page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>false],500),'https://api.telegram.org/*/sendMessage'=>Http::response(['ok'=>false],500)]);
        $this->actingAs($actor);
        for($i=0;$i<2;$i++)$this->post(route('dashboard.social-media.media.store',$post),['version'=>$post->fresh()->version,'upload'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png',$png)])->assertRedirect();
        $confirm=fn()=> $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>app(PublicationBatch::class)->fingerprint($post->fresh()),'mode'=>'now','telegram_format'=>'separate','confirm'=>'1','password'=>'TestPassword123!']);
        $confirm()->assertStatus(422);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
        $this->delete(route('dashboard.social-media.media.destroy',[$post,$post->attachments()->latest('id')->firstOrFail()]),['version'=>$post->fresh()->version])->assertRedirect();
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee('Photo + separate text');
        $confirm()->assertRedirect();
        $confirm()->assertStatus(409);
        $worker=app(PublicationWorker::class);
        $this->assertSame('unconfirmed',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        Http::assertSent(function($request)use($png,$post){
            if(!str_ends_with($request->url(),'/sendPhoto')||!$request->hasFile('photo',$png,'post.png'))return false;
            return !collect($request->data())->keyBy('name')->has('caption');
        });
        Http::assertNotSent(fn($request)=>str_ends_with($request->url(),'/sendMessage'));
        Http::assertSentCount(2);
        $this->assertArrayNotHasKey('photo_id',$post->publications()->sole()->processing_state);
        $this->assertDatabaseHas('social_media_publications',['page_id'=>$page->id,'status'=>'unconfirmed','result_code'=>'telegram_photo_unconfirmed']);
    }
}
