<?php
namespace Tests\Integration;

use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaSchedulePreview,SocialMediaScheduleApproval,SocialMediaScheduleTools,SocialMediaScheduleChangeTools};
use App\Support\SocialMedia\PublicationBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class McpSocialMediaMySqlChangeConcurrencyTest extends TestCase
{
    private function actor(): User {
        $n=User::count()+1;
        return User::create(['name'=>'Change race '.$n,'username'=>'change_race_'.$n,'email'=>'change_race_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }
    private function approve(User $actor,array $args): string {
        $p=app(SocialMediaSchedulePreview::class)->preview($args,$actor,true);
        $this->actingAs($actor,'web');
        $r=Request::create('/fixture-approval','POST',$args+['preview_digest'=>$p['preview_digest'],'confirm'=>true,'password'=>'TestPassword123!']);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        return app(SocialMediaScheduleApproval::class)->issue($r)['approval_ref'];
    }
    private function fixture(User $a): SocialMediaPost {
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>(string)$a->id,
            'name'=>'Fixture page','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $post=SocialMediaPost::create(['created_by'=>$a->id,'body'=>'Synthetic change race','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        $item=['post_id'=>$post->id,'version'=>1,'scheduled_at'=>now('Asia/Phnom_Penh')->addDays(10)->format('Y-m-d\TH:i')];
        app(SocialMediaScheduleTools::class)->call('bambodia_social_schedule',$item+['approval_ref'=>$this->approve($a,['items'=>[$item]]),'idempotency_key'=>'initial-change-race-001'],$a,true);
        return $post->fresh();
    }
    private function contend(SocialMediaPost $post,array $input,callable $winner): array {
        $p=new Process([PHP_BINARY,base_path('tests/Support/mcp-social-change-worker.php')],base_path());
        $p->setInput(json_encode($input,JSON_THROW_ON_ERROR));$p->setTimeout(30);
        DB::beginTransaction();
        try{
            SocialMediaPost::query()->lockForUpdate()->findOrFail($post->id);
            $p->start();$deadline=microtime(true)+10;
            do{
                $ready=str_contains($p->getOutput(),"CONTENTION_READY\n");
                if($ready)break;
                if(!$p->isRunning())$this->fail('Independent worker exited before contention barrier: '.$p->getErrorOutput());
                usleep(20000);
            }while(microtime(true)<$deadline);
            $this->assertTrue($ready,'Independent worker reached database barrier');
            usleep(300000);
            $this->assertTrue($p->isRunning(),'Independent worker waits while parent holds post lock');
            $winner();
            DB::commit();
            $p->wait();$this->assertTrue($p->isSuccessful(),$p->getErrorOutput());
            $lines=explode("\n",trim($p->getOutput()));
            return json_decode(end($lines),true,512,JSON_THROW_ON_ERROR);
        }finally{
            if(DB::transactionLevel()>0)DB::rollBack();
            if($p->isRunning())$p->stop(1);
        }
    }

    public function test_native_cancellation_wins_against_stale_mcp_reschedule_and_mcp_cancellation_blocks_due_worker(): void {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('1',getenv('MCP_SOCIAL_MYSQL_CI'));
        $this->assertSame('mysql',DB::connection()->getDriverName());
        $this->assertSame('bambodia_phase7_ci',DB::connection()->getDatabaseName());
        config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,'mcp_social.change_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake();
        $a=$this->actor();$nativeActor=$this->actor();$post=$this->fixture($a);
        $date=now('Asia/Phnom_Penh')->addDays(15)->format('Y-m-d\TH:i');
        $change=['operation'=>'reschedule','post_id'=>$post->id,'scheduled_at'=>$date];
        $ref=$this->approve($a,['change'=>$change]);
        $args=['post_id'=>$post->id,'scheduled_at'=>$date,'approval_ref'=>$ref,'idempotency_key'=>'native-wins-change-001'];
        $r=$this->contend($post,['mode'=>'mcp','actor'=>$a->id,'tool'=>'bambodia_social_reschedule','args'=>$args],function()use($post,$nativeActor){
            // Existing native dashboard service allows authorized org-page cancellation by another administrator.
            // Different actor avoids acquiring a foreign-key lock on the MCP actor's locked user row.
            $request=Request::create('/fixture-native-cancel','POST');$request->setUserResolver(fn()=>$nativeActor);
            app(PublicationBatch::class)->change($request,$post,true);
        });
        $this->assertSame('denied',$r['result']);$this->assertContains('post_id',$r['fields']);
        $this->assertSame('cancelled',$post->fresh()->status);
        $this->assertSame('cancelled',$post->publications()->firstOrFail()->status);
        $this->assertNull(DB::table('mcp_social_schedule_approvals')->where('reference_hash',hash('sha256',$ref))->value('consumed_at'));
        $this->assertSame(1,DB::table('mcp_social_schedule_operations')->where('actor_id',$a->id)->count());
        $this->assertSame(1,AuditEvent::where('actor_id',$nativeActor->id)->where('event','social_media.publication.cancelled')->count());

        $b=$this->actor();$second=$this->fixture($b);
        $change=['operation'=>'cancel_schedule','post_id'=>$second->id];
        $ref=$this->approve($b,['change'=>$change]);
        $args=['post_id'=>$second->id,'approval_ref'=>$ref,'idempotency_key'=>'mcp-wins-worker-001'];
        // Only the separate native worker sees time advanced past this fixture's due time.
        // The MCP actor still sees a genuinely future post and a fresh approval.
        $clock=$second->publications()->firstOrFail()->scheduled_at->copy()->addMinute()->toIso8601String();
        $r=$this->contend($second,['mode'=>'worker','clock'=>$clock],function()use($b,$args){
            $receipt=app(SocialMediaScheduleChangeTools::class)->call('bambodia_social_cancel_schedule',$args,$b,true);
            $this->assertSame('cancelled',$receipt['status']);
        });
        $this->assertSame('idle',$r['result']);
        $this->assertSame('cancelled',$second->fresh()->status);
        $row=$second->publications()->firstOrFail();
        $this->assertSame('cancelled',$row->status);$this->assertNull($row->claimed_at);$this->assertNull($row->provider_post_id);
        $this->assertNotNull(DB::table('mcp_social_schedule_approvals')->where('reference_hash',hash('sha256',$ref))->value('consumed_at'));
        $this->assertSame(2,DB::table('mcp_social_schedule_operations')->where('actor_id',$b->id)->count());
        $this->assertSame(1,AuditEvent::where('actor_id',$b->id)->where('event','social_media.publication.cancelled')->count());
        Http::assertNothingSent();
    }
}
