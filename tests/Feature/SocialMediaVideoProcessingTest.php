<?php
namespace Tests\Feature;
use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PublicationWorker};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class SocialMediaVideoProcessingTest extends TestCase
{
    use RefreshDatabase;
    public function test_linkedin_processing_polls_then_posts_once(): void
    {
        config(['social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true,'social_media.video_enabled'=>true,'social_media.linkedin'=>['client_id'=>'fixture','client_secret'=>'fixture','version'=>'202609']]);
        $actor=User::create(['name'=>'Video Admin','username'=>'smm_video','email'=>'smm-video@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'linkedin','provider_page_id'=>'123','name'=>'Organization','access_token'=>'fixture','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Video post','page_ids'=>[$page->id],'version'=>1,'status'=>'processing']);
        $row=$post->publications()->create(['page_id'=>$page->id,'approved_by'=>$actor->id,'approval_hash'=>app(PublicationBatch::class)->fingerprint($post),'status'=>'processing','mode'=>'now','scheduled_at'=>now()->subMinutes(5),'claimed_at'=>now()->subMinutes(5),'provider_video_id'=>'urn:li:video:abc','processing_state'=>['stage'=>'linkedin_wait','started'=>time()]]);
        $row->timestamps=false;$row->updated_at=now()->subMinutes(2);$row->save();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.linkedin.com/rest/videos/*'=>Http::response(['id'=>'urn:li:video:abc','owner'=>'urn:li:organization:123','status'=>'AVAILABLE']),
            'https://api.linkedin.com/rest/organizationAcls*'=>Http::response(['elements'=>[['organization'=>'urn:li:organization:123','role'=>'ADMINISTRATOR','state'=>'APPROVED']]]),
            'https://api.linkedin.com/rest/organizations/123'=>Http::response(['id'=>123,'localizedName'=>'Organization']),
            'https://api.linkedin.com/rest/posts'=>Http::response([],201,['x-restli-id'=>'urn:li:share:456']),
        ]);
        $worker=app(PublicationWorker::class);
        $this->assertSame('published',$worker->runOne());
        $this->assertSame('idle',$worker->runOne());
        $this->assertSame('urn:li:share:456',$row->fresh()->provider_post_id);
        $this->assertSame('urn:li:video:abc',$row->fresh()->provider_video_id);
        Http::assertSentCount(4);
    }
}
