<?php
namespace Tests\Integration;

use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaSchedulePreview,SocialMediaScheduleApproval};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class McpSocialMediaMySqlConcurrencyTest extends TestCase
{
    private function fixture(): array
    {
        $n=User::count()+1;
        $a=User::create(['name'=>'Concurrency '.$n,'username'=>'mysql_race_'.$n,'email'=>'mysql_race_'.$n.'@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>(string)$a->id,'name'=>'Fixture page','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $post=SocialMediaPost::create(['created_by'=>$a->id,'body'=>'Synthetic race draft','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        $item=['post_id'=>$post->id,'version'=>1,'scheduled_at'=>now('Asia/Phnom_Penh')->addDay()->format('Y-m-d\TH:i')];
        $preview=app(SocialMediaSchedulePreview::class)->preview(['items'=>[$item]],$a,true);
        $this->actingAs($a,'web');
        $r=Request::create('/fixture-approval','POST',['items'=>[$item],'preview_digest'=>$preview['preview_digest'],'confirm'=>true,'password'=>'TestPassword123!']);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        $ref=app(SocialMediaScheduleApproval::class)->issue($r)['approval_ref'];
        return [$a,$item+['approval_ref'=>$ref,'idempotency_key'=>'mysql-schedule-key-001']];
    }

    private function race(User $actor,array $first,array $second): array
    {
        $workers=[];
        DB::beginTransaction();
        try{
            User::query()->lockForUpdate()->findOrFail($actor->id);
            foreach([$first,$second] as $args){
                $p=new Process([PHP_BINARY,base_path('tests/Support/mcp-social-schedule-worker.php')],base_path());
                $p->setInput(json_encode(['actor'=>$actor->id,'args'=>$args],JSON_THROW_ON_ERROR));
                $p->setTimeout(25);
                $p->start();$workers[]=$p;
            }
            $deadline=microtime(true)+10;
            do{
                $ready=count(array_filter($workers,fn($p)=>str_contains($p->getOutput(),"READY\n")));
                if($ready===2)break;
                foreach($workers as $p)$this->assertTrue($p->isRunning(),'Worker exited before barrier');
                usleep(20000);
            }while(microtime(true)<$deadline);
            $this->assertSame(2,$ready,'Both independent workers reached the barrier');
            usleep(300000);
            foreach($workers as $p)$this->assertTrue($p->isRunning(),'Worker must wait while actor row is locked');
            DB::commit();
            $results=[];
            foreach($workers as $p){
                $p->wait();
                $this->assertTrue($p->isSuccessful(),$p->getErrorOutput());
                $lines=explode("\n",trim($p->getOutput()));
                $results[]=json_decode(end($lines),true,512,JSON_THROW_ON_ERROR);
            }
            return $results;
        }finally{
            if(DB::transactionLevel()>0)DB::rollBack();
            foreach($workers as $p)if($p->isRunning())$p->stop(1);
        }
    }

    public function test_two_independent_mysql_workers_serialize_replay_and_approval_consumption(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('1',getenv('MCP_SOCIAL_MYSQL_CI'));
        $this->assertSame('mysql',DB::connection()->getDriverName());
        $this->assertSame('bambodia_phase7_ci',DB::connection()->getDatabaseName());
        config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake();
        [$a,$args]=$this->fixture();
        $r=$this->race($a,$args,$args);
        $this->assertSame(['success','success'],array_column($r,'result'));
        $replays=array_column($r,'replayed');sort($replays);
        $this->assertSame([false,true],$replays);
        $this->assertDatabaseCount('social_media_publications',1);
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);
        [$b,$other]=$this->fixture();
        $r=$this->race($b,$other,array_replace($other,['idempotency_key'=>'mysql-schedule-key-002']));
        $outcomes=array_column($r,'result');sort($outcomes);
        $this->assertSame(['denied','success'],$outcomes);
        foreach($r as $row)if($row['result']==='denied')$this->assertContains('approval_ref',$row['fields']);
        $this->assertDatabaseCount('social_media_publications',2);
        $this->assertDatabaseCount('mcp_social_schedule_operations',2);
        $this->assertSame(2,DB::table('mcp_social_schedule_approvals')->whereNotNull('consumed_at')->count());
        $this->assertSame(2,AuditEvent::where('event','social_media.publication.confirmed')->count());
        Http::assertNothingSent();
    }
}
