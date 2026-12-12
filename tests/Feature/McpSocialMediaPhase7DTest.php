<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaSchedulePreview,SocialMediaScheduleApproval,SocialMediaScheduleTools};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpSocialMediaPhase7DTest extends TestCase
{
    use RefreshDatabase;
    private function enable(): void {
        config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake();Storage::fake('local');
    }
    private function actor(string $role='super_admin'): User {
        $n=User::count()+1;
        return User::create(['name'=>'Scheduling '.$n,'username'=>'schedule_test_'.$n,'email'=>'schedule_test_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>$role,'locale'=>'en']);
    }
    private function items(User $a,int $count=1): array {
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>(string)$a->id,
            'name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $items=[];
        for($i=1;$i<=$count;$i++){
            $post=SocialMediaPost::create(['created_by'=>$a->id,'body'=>'Draft '.$i,'page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
            $items[]=['post_id'=>$post->id,'version'=>1,'scheduled_at'=>now('Asia/Phnom_Penh')->addDays($i)->format('Y-m-d\TH:i')];
        }
        return $items;
    }
    private function approve(User $a,array $items): string {
        $p=app(SocialMediaSchedulePreview::class)->preview(['items'=>$items],$a,true);
        $this->actingAs($a,'web');
        $r=Request::create('/fixture-approval','POST',['items'=>$items,'preview_digest'=>$p['preview_digest'],'confirm'=>true,'password'=>'TestPassword123!']);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        return app(SocialMediaScheduleApproval::class)->issue($r)['approval_ref'];
    }
    private function denied(callable $fn): void {
        try{$fn();$this->fail('Expected validation rejection');}
        catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
    }
    public function test_single_schedule_is_future_only_and_replay_is_idempotent(): void {
        $this->assertFalse(config('mcp_social.schedule_enabled'));
        $this->enable();$a=$this->actor();$items=$this->items($a);
        $ref=$this->approve($a,$items);
        $args=$items[0]+['approval_ref'=>$ref,'idempotency_key'=>'single-schedule-001'];
        $s=new SocialMediaScheduleTools();
        $this->denied(fn()=>$s->call('bambodia_social_schedule',$args,$a,false));
        config(['mcp_social.schedule_enabled'=>false]);
        $this->denied(fn()=>$s->call('bambodia_social_schedule',$args,$a,true));
        config(['mcp_social.schedule_enabled'=>true]);
        $r=$s->call('bambodia_social_schedule',$args,$a,true);
        $this->assertTrue($r['scheduled']);$this->assertFalse($r['replayed']);
        $this->assertDatabaseHas('social_media_posts',['id'=>$items[0]['post_id'],'status'=>'scheduled']);
        $this->assertDatabaseHas('social_media_publications',['post_id'=>$items[0]['post_id'],'mode'=>'scheduled','status'=>'scheduled','approved_by'=>$a->id]);
        $this->assertNotNull(DB::table('mcp_social_schedule_approvals')->value('consumed_at'));
        $this->assertTrue($s->call('bambodia_social_schedule',$args,$a,true)['replayed']);
        $this->denied(fn()=>$s->call('bambodia_social_schedule',array_replace($args,['idempotency_key'=>'single-schedule-002']),$a,true));
        $this->denied(fn()=>$s->call('bambodia_social_schedule',array_replace($args,['version'=>2]),$a,true));
        $this->assertDatabaseCount('social_media_publications',1);
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);
        $this->assertSame(1,AuditEvent::where('event','social_media.publication.confirmed')->count());
        Http::assertNothingSent();
    }
    public function test_bulk_ten_day_schedule_and_order_independent_replay(): void {
        $this->enable();$a=$this->actor();$items=$this->items($a,10);
        $args=['items'=>$items,'approval_ref'=>$this->approve($a,$items),'idempotency_key'=>'bulk-schedule-001'];
        $s=new SocialMediaScheduleTools();$r=$s->call('bambodia_social_bulk_schedule',$args,$a,true);
        $this->assertCount(10,$r['items']);$this->assertSame('bulk_schedule',$r['operation']);
        $this->assertSame(10,SocialMediaPost::where('status','scheduled')->count());
        $this->assertDatabaseCount('social_media_publications',10);
        $this->assertTrue($s->call('bambodia_social_bulk_schedule',array_replace($args,['items'=>array_reverse($items)]),$a,true)['replayed']);
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);Http::assertNothingSent();
    }
    public function test_expired_cross_actor_and_changed_approval_are_rejected(): void {
        $this->enable();$a=$this->actor();$other=$this->actor();$items=$this->items($a);
        $this->travelTo(now()->startOfSecond());
        $ref=$this->approve($a,$items);
        $args=$items[0]+['approval_ref'=>$ref,'idempotency_key'=>'expiry-schedule-001'];
        $s=new SocialMediaScheduleTools();
        $this->denied(fn()=>$s->call('bambodia_social_schedule',$args,$other,true));
        $this->denied(fn()=>$s->call('bambodia_social_schedule',array_replace($args,['scheduled_at'=>now('Asia/Phnom_Penh')->addDays(2)->format('Y-m-d\TH:i')]),$a,true));
        $this->travel(10)->minutes();
        $this->denied(fn()=>$s->call('bambodia_social_schedule',$args,$a,true));
        $this->assertNull(DB::table('mcp_social_schedule_approvals')->value('consumed_at'));
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('mcp_social_schedule_operations',0);Http::assertNothingSent();
        $this->travelBack();
    }
    public function test_corrupt_snapshot_prevents_entire_bulk_schedule(): void {
        $this->enable();$a=$this->actor();$items=$this->items($a,2);
        $path='social-media/snapshots/'.Str::uuid();Storage::disk('local')->put($path,'fixture');
        SocialMediaPost::findOrFail($items[1]['post_id'])->attachments()->create(['disk'=>'local','path'=>$path,'mime'=>'image/png','bytes'=>7,'sha256'=>hash('sha256','fixture'),'position'=>1]);
        $ref=$this->approve($a,$items);Storage::disk('local')->put($path,'changed');
        $this->denied(fn()=>(new SocialMediaScheduleTools())->call('bambodia_social_bulk_schedule',['items'=>$items,'approval_ref'=>$ref,'idempotency_key'=>'rollback-schedule-001'],$a,true));
        $this->assertSame(2,SocialMediaPost::where('status','draft')->count());
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('mcp_social_schedule_operations',0);
        $this->assertNull(DB::table('mcp_social_schedule_approvals')->value('consumed_at'));Http::assertNothingSent();
    }
    public function test_dashboard_review_and_password_confirmation_do_not_schedule(): void {
        $this->enable();$a=$this->actor();$items=$this->items($a);
        $this->actingAs($a,'web');
        $url=route('dashboard.social-media.mcp.index');
        $this->get($url)->assertOk()->assertSee('Review a schedule');
        $p=app(SocialMediaSchedulePreview::class)->preview(['items'=>$items],$a,true);
        $this->post(route('dashboard.social-media.mcp.review'),['items_json'=>json_encode($items)])->assertOk()->assertSee('Fixture Page')->assertSee('Current account password');
        $data=['items_json'=>json_encode($items),'preview_digest'=>$p['preview_digest'],'confirm'=>1,'password'=>'TestPassword123!'];
        $this->post(route('dashboard.social-media.mcp.approve'),array_replace($data,['password'=>'wrong password']))->assertStatus(422);
        $this->post(route('dashboard.social-media.mcp.approve'),$data)->assertOk()->assertSee('Approval issued')->assertDontSee('TestPassword123!');
        $this->assertDatabaseCount('mcp_social_schedule_approvals',1);
        $this->assertDatabaseCount('social_media_publications',0);Http::assertNothingSent();
    }


    public function test_failure_after_first_publication_rolls_back_entire_batch_and_allows_retry(): void {
        $this->enable();$a=$this->actor();$items=$this->items($a,2);
        $args=['items'=>$items,'approval_ref'=>$this->approve($a,$items),'idempotency_key'=>'injected-rollback-001'];
        $injected=false;
        \App\Models\SocialMediaPublication::creating(function($row)use($items,&$injected){
            if(!$injected&&(int)$row->post_id===$items[1]['post_id']){
                $this->assertDatabaseHas('social_media_publications',['post_id'=>$items[0]['post_id'],'status'=>'scheduled']);
                $this->assertDatabaseHas('social_media_posts',['id'=>$items[0]['post_id'],'status'=>'scheduled']);
                $this->assertNotNull(DB::table('mcp_social_schedule_approvals')->value('consumed_at'));
                $this->assertSame(1,AuditEvent::where('event','social_media.publication.confirmed')->count());
                $injected=true;
                throw new \RuntimeException('Injected second publication failure');
            }
        });
        $s=new SocialMediaScheduleTools();
        try{$s->call('bambodia_social_bulk_schedule',$args,$a,true);$this->fail('Expected injected failure');}
        catch(\RuntimeException $e){$this->assertSame('Injected second publication failure',$e->getMessage());}
        $this->assertTrue($injected);
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('mcp_social_schedule_operations',0);
        $this->assertNull(DB::table('mcp_social_schedule_approvals')->value('consumed_at'));
        $this->assertSame(2,SocialMediaPost::where('status','draft')->count());
        $this->assertSame(0,AuditEvent::where('event','social_media.publication.confirmed')->count());
        $receipt=$s->call('bambodia_social_bulk_schedule',$args,$a,true);
        $this->assertTrue($receipt['scheduled']);$this->assertFalse($receipt['replayed']);
        $this->assertDatabaseCount('social_media_publications',2);
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);
        $this->assertNotNull(DB::table('mcp_social_schedule_approvals')->value('consumed_at'));
        $this->assertSame(2,AuditEvent::where('event','social_media.publication.confirmed')->count());
        Http::assertNothingSent();
    }
}
