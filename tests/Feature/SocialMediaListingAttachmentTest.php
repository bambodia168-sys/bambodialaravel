<?php
namespace Tests\Feature;

use App\Models\{MarketplaceListing,MediaAsset,SocialMediaPost,SocialMediaPage,User};
use App\Support\SocialMedia\{ListingContent,PublicationBatch,PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Storage};
use Tests\TestCase;

final class SocialMediaListingAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $this->withoutVite();
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'telegram_listings.enabled'=>true,'telegram_listings.publishing_enabled'=>true,'telegram_listings.composer_enabled'=>true,'telegram_listings.bot_token'=>'123456:'.str_repeat('A',35),'telegram_listings.chat_id'=>'-1001234567890','short_links.creation_enabled'=>true,'short_links.redirect_enabled'=>true]);
        Storage::fake('local');Http::preventStrayRequests();
        $actor=User::create(['name'=>'Listing Admin','username'=>'listing_photo_admin','email'=>'listing-photo@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        Storage::disk('local')->put('listing/approved.png',$png);
        $asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'approved.png','storage_path'=>'listing/approved.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1,'height'=>1,'alt_text'=>'Approved photo','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
        $base=['user_id'=>$actor->id,'type'=>'service','description'=>str_repeat('Public details. ',100),'price'=>10,'currency'=>'USD'];
        $listing=MarketplaceListing::create($base+['title'=>'Approved featured photo','status'=>'published','featured_kind'=>'image','featured_media_id'=>$asset->id]);
        $noImage=MarketplaceListing::create($base+['title'=>'Text only service','status'=>'published']);
        $this->actingAs($actor);
        return [$actor,$asset,$listing,$noImage,$png];
    }

    public function test_insert_listing_saves_private_photo_and_publishes_reviewed_caption(): void
    {
        [$actor,$asset,$listing,$noImage,$png]=$this->fixture();
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'telegram','provider_page_id'=>'-1001234567890','name'=>'Bambodia Telegram Group','verified_at'=>now()]);
        $item=app(ListingContent::class)->find('service',$listing->public_id);
        $this->getJson(route('dashboard.social-media.listings.search',['q'=>$listing->public_id]))->assertOk()->assertJsonPath('items.0.composer_media_key',$item['composer_media_key'])->assertJsonPath('items.0.image',$asset->previewUrl());
        $this->get(route('dashboard.social-media.create',['listing_type'=>'service','listing_id'=>$listing->public_id]))->assertOk()->assertSee($item['composer_media_key'])->assertSee($asset->previewUrl())->assertSee('Pending attachment');
        $this->assertDatabaseCount('social_media_attachments',0);
        $this->post(route('dashboard.social-media.store'),['body'=>$item['composer_body'],'listing_media'=>$item['composer_media_key'],'shorten_urls'=>'1','page_ids'=>[$page->id],'intent'=>'review'])->assertRedirect();
        $post=SocialMediaPost::sole();$attachment=$post->attachments()->sole();
        $this->assertSame((int)$asset->id,(int)$attachment->media_asset_id);
        $this->assertSame('pending',$asset->fresh()->review_status);
        $this->assertSame(hash('sha256',$png),$attachment->sha256);
        $this->assertSame($png,Storage::disk('local')->get($attachment->path));
        $this->assertStringContainsString('https://bambodia.com/s/',$post->publishingBody());
        $this->assertLessThanOrEqual(1024,strlen(mb_convert_encoding($post->publishingBody(),'UTF-16LE','UTF-8'))/2);
        $this->get(route('dashboard.social-media.show',$post))->assertOk()->assertSee('1 attached')->assertSee(route('dashboard.social-media.media.preview',[$post,$attachment]));
        $this->get(route('dashboard.social-media.preview',$post))->assertOk()->assertSee(route('dashboard.social-media.media.preview',[$post,$attachment]));
        $this->get(route('dashboard.social-media.media.preview',[$post,$attachment]))->assertOk()->assertHeader('Content-Type','image/png');
        Http::fake(['https://api.telegram.org/*/getChat'=>Http::response(['ok'=>true,'result'=>['id'=>-1001234567890,'type'=>'supergroup','username'=>'bambodia']]),'https://api.telegram.org/*/sendPhoto'=>Http::response(['ok'=>true,'result'=>['message_id'=>71,'chat'=>['id'=>-1001234567890]]])]);
        Http::assertNothingSent();
        $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>app(PublicationBatch::class)->fingerprint($post),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!'])->assertRedirect();
        $this->assertSame('published',app(PublicationWorker::class)->runOne());
        Http::assertSent(fn($request)=>str_ends_with($request->url(),'/sendPhoto')&&$request->hasFile('photo',$png,'post.png')&&(collect($request->data())->keyBy('name')->get('caption')['contents']??null)===$post->publishingBody());
        Http::assertSentCount(2);
        $this->assertDatabaseHas('social_media_publications',['status'=>'published','provider_post_id'=>'71']);
    }

    public function test_existing_draft_attach_once_and_reject_tampered_or_revoked_media(): void
    {
        [$actor,$asset,$listing,$noImage,$png]=$this->fixture();
        Http::fake([]);
        $catalog=app(ListingContent::class);$item=$catalog->find('service',$listing->public_id);
        $this->assertNull($catalog->find('service',$noImage->public_id)['composer_media_key']);
        $this->post(route('dashboard.social-media.store'),['body'=>'Existing draft'])->assertRedirect();
        $post=SocialMediaPost::sole();
        $data=['body'=>$item['composer_body'],'listing_media'=>$item['composer_media_key'],'version'=>$post->version];
        $wrong=preg_replace('/^[^:]+:[0-9]{9}/','service:'.$noImage->public_id,$data['listing_media']);
        $this->patchJson(route('dashboard.social-media.update',$post),array_replace($data,['listing_media'=>$wrong]))->assertUnprocessable();
        $this->assertSame('Existing draft',$post->fresh()->body);
        $this->assertDatabaseCount('social_media_attachments',0);
        $this->patch(route('dashboard.social-media.update',$post),$data)->assertRedirect();
        $this->assertDatabaseCount('social_media_attachments',1);
        $data['version']=$post->fresh()->version;
        $this->patch(route('dashboard.social-media.update',$post),$data)->assertRedirect();
        $this->assertDatabaseCount('social_media_attachments',1);
        $asset->update(['review_status'=>'rejected']);
        $data['version']=$post->fresh()->version;
        $this->patchJson(route('dashboard.social-media.update',$post),$data)->assertUnprocessable();
        $this->assertSame($data['version'],$post->fresh()->version);
        $this->assertDatabaseCount('social_media_attachments',1);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }
}
