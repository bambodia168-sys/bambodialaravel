<?php
namespace Tests\Integration;
use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaDraftTools,SocialMediaSchedulePreview,SocialMediaScheduleApproval};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class McpSocialMediaMySqlDraftConcurrencyTest extends TestCase
{
    private function race(User $actor,array $calls): array {
        $workers=[];DB::beginTransaction();
        try{
            User::query()->lockForUpdate()->findOrFail($actor->id);
            foreach($calls as [$tool,$args]){
                $p=new Process([PHP_BINARY,base_path('tests/Support/mcp-social-draft-race-worker.php')],base_path());
                $p->setInput(json_encode(['actor'=>$actor->id,'tool'=>$tool,'args'=>$args],JSON_THROW_ON_ERROR));
                $p->setTimeout(30);$p->start();$workers[]=$p;
            }
            $deadline=microtime(true)+10;
            do{
                $ready=count(array_filter($workers,fn($p)=>str_contains($p->getOutput(),"READY\n")));
                if($ready===2)break;
                foreach($workers as $p)$this->assertTrue($p->isRunning(),'Worker exited before barrier');
                usleep(20000);
            }while(microtime(true)<$deadline);
            $this->assertSame(2,$ready);usleep(300000);
            foreach($workers as $p)$this->assertTrue($p->isRunning(),'Worker must wait for actor lock');
            DB::commit();$results=[];
            foreach($workers as $p){
                $p->wait();$this->assertTrue($p->isSuccessful(),$p->getErrorOutput());
                $lines=explode("\n",trim($p->getOutput()));$results[]=json_decode(end($lines),true,512,JSON_THROW_ON_ERROR);
            }
            return $results;
        }finally{if(DB::transactionLevel()>0)DB::rollBack();foreach($workers as $p)if($p->isRunning())$p->stop(1);}
    }
    private function approve(User $actor,array $item): string {
        $p=app(SocialMediaSchedulePreview::class)->preview(['items'=>[$item]],$actor,true);
        $this->actingAs($actor,'web');
        $r=Request::create('/fixture-approval','POST',['items'=>[$item],'preview_digest'=>$p['preview_digest'],'confirm'=>true,'password'=>'TestPassword123!']);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        return app(SocialMediaScheduleApproval::class)->issue($r)['approval_ref'];
    }
    public function test_duplicate_create_conflicting_update_and_schedule_vs_edit_serialize(): void {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('1',getenv('MCP_SOCIAL_MYSQL_CI'));
        $this->assertSame('mysql',DB::connection()->getDriverName());
        $this->assertSame('bambodia_phase7_ci',DB::connection()->getDatabaseName());
        config(['mcp_social.draft_enabled'=>true,'mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,
         'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake([]);Http::preventStrayRequests();
        $a=User::create(['name'=>'Draft Race','username'=>'draft_race','email'=>'draft-race@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>'draft-race-page','name'=>'Fixture page','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $create=['body'=>'Initial draft','destination_ids'=>[$page->id],'idempotency_key'=>'race-create-0001'];
        $r=$this->race($a,[['bambodia_social_draft_create',$create],['bambodia_social_draft_create',$create]]);
        $this->assertSame(['success','success'],array_column($r,'result'));$replays=array_column($r,'replayed');sort($replays);$this->assertSame([false,true],$replays);
        $post=SocialMediaPost::where('created_by',$a->id)->sole();
        $this->assertSame(1,$post->version);
        $edit=['post_id'=>$post->id,'version'=>1,'body'=>'First edit','idempotency_key'=>'race-update-0001'];
        $other=array_replace($edit,['body'=>'Second edit','idempotency_key'=>'race-update-0002']);
        $r=$this->race($a,[['bambodia_social_draft_update',$edit],['bambodia_social_draft_update',$other]]);
        $out=array_column($r,'result');sort($out);$this->assertSame(['denied','success'],$out);
        foreach($r as $x)if($x['result']==='denied')$this->assertContains('version',$x['fields']);
        $post->refresh();$this->assertSame(2,$post->version);$this->assertContains($post->body,['First edit','Second edit']);
        $item=['post_id'=>$post->id,'version'=>2,'scheduled_at'=>now('Asia/Phnom_Penh')->addDays(2)->format('Y-m-d\TH:i')];
        $ref=$this->approve($a,$item);
        $schedule=$item+['approval_ref'=>$ref,'idempotency_key'=>'race-schedule-0001'];
        $edit=['post_id'=>$post->id,'version'=>2,'body'=>'Competing edit','idempotency_key'=>'race-update-0003'];
        $r=$this->race($a,[['bambodia_social_schedule',$schedule],['bambodia_social_draft_update',$edit]]);
        $out=array_column($r,'result');sort($out);$this->assertSame(['denied','success'],$out);
        $post->refresh();
        $approval=DB::table('mcp_social_schedule_approvals')->where('reference_hash',hash('sha256',$ref))->first();
        if($r[0]['result']==='success'){
            $this->assertSame('scheduled',$post->status);$this->assertSame(2,$post->version);$this->assertNotNull($approval->consumed_at);
            $this->assertSame(1,$post->publications()->count());
            $this->assertSame(1,DB::table('mcp_social_schedule_operations')->where('actor_id',$a->id)->count());
            $this->assertContains('version',$r[1]['fields']);
        }else{
            $this->assertSame('draft',$post->status);$this->assertSame(3,$post->version);$this->assertSame('Competing edit',$post->body);
            $this->assertNull($approval->consumed_at);$this->assertSame(0,$post->publications()->count());
            $this->assertSame(0,DB::table('mcp_social_schedule_operations')->where('actor_id',$a->id)->count());
            $this->assertContains('items',$r[0]['fields']);
        }
        $this->assertSame(1,AuditEvent::where('actor_id',$a->id)->where('event','social_media.draft.created')->count());
        $this->assertSame($post->version-1,AuditEvent::where('actor_id',$a->id)->where('event','social_media.draft.updated')->count());
        $this->assertSame($post->version,DB::table('mcp_social_draft_operations')->where('actor_id',$a->id)->count());
        Http::assertNothingSent();
    }
}
