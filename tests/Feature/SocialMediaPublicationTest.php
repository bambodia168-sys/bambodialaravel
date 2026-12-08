<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PublicationWorker,ProviderPublisher};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialMediaPublicationTest extends TestCase
{
    use RefreshDatabase;
    public function test_batch_claim_does_not_repeat_ambiguous_request(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,'social_media.facebook'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'v27.0']]);
        $actor=User::create(['name'=>'Publish Admin','username'=>'smm_publish','email'=>'smm-publish@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Page','access_token'=>'fixture','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Text','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        $batch=app(PublicationBatch::class);
        $args=['fingerprint'=>$batch->fingerprint($post),'mode'=>'now','confirm'=>'1','password'=>'TestPassword123!'];
        Http::preventStrayRequests();
        Http::fake(['https://graph.facebook.com/v27.0/me*'=>Http::response(['id'=>'123']),'https://graph.facebook.com/v27.0/123/feed'=>Http::response([],503)]);
        $this->actingAs($actor)->post(route('dashboard.social-media.confirm',$post),$args)->assertRedirect();
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(409);
        $worker=app(PublicationWorker::class);
        $this->assertSame('unconfirmed',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('unconfirmed',$post->fresh()->status);
        $this->assertDatabaseCount('social_media_publications',1);
        Http::assertSentCount(2);
    }
    public function test_schedule_converts_cambodia_time_and_rejects_stale_content(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        $actor=User::create(['name'=>'Schedule Admin','username'=>'smm_schedule','email'=>'smm-schedule@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Page','access_token'=>'fixture','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Text','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        $batch=app(PublicationBatch::class);$hash=$batch->fingerprint($post);
        $post->update(['body'=>'Changed','version'=>2]);
        $local=now()->addDay()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $args=['fingerprint'=>$hash,'mode'=>'scheduled','scheduled_at'=>$local,'confirm'=>'1','password'=>'TestPassword123!'];
        $this->actingAs($actor)->post(route('dashboard.social-media.confirm',$post),$args)->assertStatus(409);
        $args['fingerprint']=$batch->fingerprint($post->fresh());
        $this->post(route('dashboard.social-media.confirm',$post),$args)->assertRedirect();
        $this->assertSame($local,$post->publications()->sole()->scheduled_at->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
        $this->post(route('dashboard.social-media.cancel',$post),['password'=>'TestPassword123!'])->assertRedirect();
        $this->assertSame('cancelled',$post->fresh()->status);
    }
}
