<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,SocialMediaPage,SocialMediaPost,SocialMediaPublication,User};
use App\Support\Mcp\{SocialMediaSchedulePreview,SocialMediaScheduleApproval,SocialMediaScheduleTools,SocialMediaScheduleChangeTools};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http,Storage};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpSocialMediaPhase7ETest extends TestCase
{
    use RefreshDatabase;
    private function enable(): void {
        config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,'mcp_social.change_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake();Storage::fake('local');
    }
    private function actor(): User {
        $n=User::count()+1;
        return User::create(['name'=>'Change '.$n,'username'=>'change_test_'.$n,'email'=>'change_test_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
    }
    private function date(int $days): string {
        return now('Asia/Phnom_Penh')->addDays($days)->format('Y-m-d\TH:i');
    }
    private function approve(User $actor,array $args): string {
        $preview=app(SocialMediaSchedulePreview::class)->preview($args,$actor,true);
        $this->actingAs($actor,'web');
        $r=Request::create('/fixture-approval','POST',$args+['preview_digest'=>$preview['preview_digest'],'confirm'=>true,'password'=>'TestPassword123!']);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        return app(SocialMediaScheduleApproval::class)->issue($r)['approval_ref'];
    }
    private function scheduled(User $actor,int $destinations=1): SocialMediaPost {
        $ids=[];
        for($i=1;$i<=$destinations;$i++){
            $page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>$actor->id.'-'.$i,
                'name'=>'Fixture Page '.$i,'access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
            $ids[]=$page->id;
        }
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Original caption','page_ids'=>$ids,'version'=>1,'status'=>'draft']);
        $item=['post_id'=>$post->id,'version'=>1,'scheduled_at'=>$this->date(10)];
        $ref=$this->approve($actor,['items'=>[$item]]);
        app(SocialMediaScheduleTools::class)->call('bambodia_social_schedule',$item+['approval_ref'=>$ref,'idempotency_key'=>'original-schedule-001'],$actor,true);
        return $post->fresh();
    }
    private function denied(callable $fn): void {
        try{$fn();$this->fail('Expected validation rejection');}
        catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
    }
    private function change(SocialMediaPost $post,?string $date=null): array {
        return ['operation'=>$date===null?'cancel_schedule':'reschedule','post_id'=>$post->id]+($date===null?[]:['scheduled_at'=>$date]);
    }
    public function test_reschedule_and_cancel_preserve_content_and_replay(): void {
        $this->assertFalse(config('mcp_social.change_enabled'));
        $this->enable();$a=$this->actor();$post=$this->scheduled($a,2);
        $old=$post->publications()->orderBy('id')->get();
        $change=$this->change($post,$this->date(15));
        $preview=app(SocialMediaSchedulePreview::class)->preview(['change'=>$change],$a,true);
        $this->assertSame('reschedule',$preview['operation']);$this->assertCount(2,$preview['items'][0]['destinations']);
        $this->assertArrayHasKey('current_scheduled_at',$preview['items'][0]['destinations'][0]);
        $this->assertSame($change,$preview['approval_change']);
        $args=['post_id'=>$post->id,'scheduled_at'=>$change['scheduled_at'],'approval_ref'=>$this->approve($a,['change'=>$change]),'idempotency_key'=>'reschedule-operation-001'];
        $s=app(SocialMediaScheduleChangeTools::class);
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',$args,$a,false));
        $r=$s->call('bambodia_social_reschedule',$args,$a,true);
        $this->assertSame('scheduled',$r['status']);$this->assertFalse($r['replayed']);
        $this->assertTrue($s->call('bambodia_social_reschedule',$args,$a,true)['replayed']);
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',array_replace($args,['idempotency_key'=>'reschedule-operation-002']),$a,true));
        $fresh=$post->publications()->orderBy('id')->get();
        $this->assertSame($old->pluck('id')->all(),$fresh->pluck('id')->all());
        $this->assertSame($old->pluck('approval_hash')->all(),$fresh->pluck('approval_hash')->all());
        $this->assertSame($change['scheduled_at'],$fresh->first()->scheduled_at->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
        $this->assertSame('Original caption',$post->fresh()->body);
        config(['social_media.live_publishing_enabled'=>false,'social_media.scheduled_publishing_enabled'=>false]);
        $cancel=$this->change($post);
        $cargs=['post_id'=>$post->id,'approval_ref'=>$this->approve($a,['change'=>$cancel]),'idempotency_key'=>'cancel-operation-001'];
        $r=$s->call('bambodia_social_cancel_schedule',$cargs,$a,true);
        $this->assertSame('cancelled',$r['status']);
        $this->assertTrue($s->call('bambodia_social_cancel_schedule',$cargs,$a,true)['replayed']);
        $this->assertSame('cancelled',$post->fresh()->status);
        $this->assertSame('Original caption',$post->fresh()->body);
        $this->assertSame(2,$post->publications()->where('status','cancelled')->count());
        $this->assertDatabaseCount('social_media_publications',2);
        $this->assertDatabaseCount('mcp_social_schedule_operations',3);
        $this->assertSame(1,AuditEvent::where('event','social_media.publication.rescheduled')->count());
        $this->assertSame(1,AuditEvent::where('event','social_media.publication.cancelled')->count());
        Http::assertNothingSent();
    }
    public function test_stale_expired_cross_actor_cross_operation_and_claimed_batches_rejected(): void {
        $this->enable();$a=$this->actor();$other=$this->actor();$post=$this->scheduled($a);
        $change=$this->change($post,$this->date(15));$s=app(SocialMediaScheduleChangeTools::class);
        $ref=$this->approve($a,['change'=>$change]);
        $args=['post_id'=>$post->id,'scheduled_at'=>$change['scheduled_at'],'approval_ref'=>$ref,'idempotency_key'=>'reject-operation-001'];
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',$args,$other,true));
        $this->denied(fn()=>$s->call('bambodia_social_cancel_schedule',array_diff_key($args,['scheduled_at'=>1]),$a,true));
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',array_replace($args,['scheduled_at'=>$this->date(16)]),$a,true));
        $post->publications()->update(['scheduled_at'=>now()->addDays(12)]);
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',$args,$a,true));
        $args['approval_ref']=$this->approve($a,['change'=>$change]);
        $post->publications()->update(['claimed_at'=>now()]);
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',$args,$a,true));
        $this->denied(fn()=>app(SocialMediaSchedulePreview::class)->preview(['change'=>$this->change($post)],$a,true));
        $post->publications()->update(['claimed_at'=>null]);
        DB::table('mcp_social_schedule_approvals')->where('reference_hash',hash('sha256',$args['approval_ref']))->update(['expires_at'=>now()]);
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',$args,$a,true));
        $post->publications()->update(['scheduled_at'=>now()->subMinute()]);
        $this->denied(fn()=>app(SocialMediaSchedulePreview::class)->preview(['change'=>$this->change($post)],$a,true));
        $this->assertSame(1,DB::table('mcp_social_schedule_approvals')->whereNotNull('consumed_at')->count());
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);
        $this->assertSame('scheduled',$post->fresh()->status);Http::assertNothingSent();
    }
    public function test_change_rollback_after_first_destination_write(): void {
        $this->enable();$a=$this->actor();$post=$this->scheduled($a,2);
        $change=$this->change($post);$ref=$this->approve($a,['change'=>$change]);
        $args=['post_id'=>$post->id,'approval_ref'=>$ref,'idempotency_key'=>'cancel-rollback-001'];
        $ids=$post->publications()->orderBy('id')->pluck('id')->all();
        $injected=false;
        SocialMediaPublication::updating(function($row)use($ids,&$injected){
            if(!$injected&&(int)$row->id===(int)$ids[1]&&$row->status==='cancelled'){
                $this->assertDatabaseHas('social_media_publications',['id'=>$ids[0],'status'=>'cancelled']);
                $injected=true;throw new \RuntimeException('Injected cancellation failure');
            }
        });
        $s=app(SocialMediaScheduleChangeTools::class);
        try{$s->call('bambodia_social_cancel_schedule',$args,$a,true);$this->fail('Expected failure');}
        catch(\RuntimeException $e){$this->assertSame('Injected cancellation failure',$e->getMessage());}
        $this->assertTrue($injected);
        $this->assertSame(2,$post->publications()->where('status','scheduled')->count());
        $this->assertNull(DB::table('mcp_social_schedule_approvals')->where('reference_hash',hash('sha256',$ref))->value('consumed_at'));
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);
        $this->assertSame(0,AuditEvent::where('event','social_media.publication.cancelled')->count());
        $this->assertSame('cancelled',$s->call('bambodia_social_cancel_schedule',$args,$a,true)['status']);
        $this->assertSame(2,$post->publications()->where('status','cancelled')->count());Http::assertNothingSent();
    }
    public function test_dashboard_change_review_requires_password_and_does_not_mutate(): void {
        $this->enable();$a=$this->actor();$post=$this->scheduled($a);$change=$this->change($post);
        $this->actingAs($a,'web');
        $args=['change'=>$change];$p=app(SocialMediaSchedulePreview::class)->preview($args,$a,true);
        $this->post(route('dashboard.social-media.mcp.review'),['items_json'=>json_encode($args)])->assertOk()->assertSee('cancel schedule')->assertSee('Cancel every listed future publication')->assertSee('Current account password');
        $data=['items_json'=>json_encode($args),'preview_digest'=>$p['preview_digest'],'confirm'=>1,'password'=>'TestPassword123!'];
        $this->post(route('dashboard.social-media.mcp.approve'),array_replace($data,['password'=>'wrong']))->assertStatus(422);
        $this->post(route('dashboard.social-media.mcp.approve'),$data)->assertOk()->assertSee('Approval issued')->assertDontSee('TestPassword123!');
        $this->assertSame('scheduled',$post->fresh()->status);
        $this->assertSame(1,$post->publications()->where('status','scheduled')->count());
        $this->assertDatabaseCount('mcp_social_schedule_operations',1);
        $this->assertDatabaseCount('mcp_social_schedule_approvals',2);Http::assertNothingSent();
    }


    public function test_private_media_bytes_and_metadata_survive_changes_and_corruption_blocks_reschedule(): void {
        $this->enable();$a=$this->actor();
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>'media-fixture',
            'name'=>'Media fixture','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $post=SocialMediaPost::create(['created_by'=>$a->id,'body'=>'Media caption','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        $bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD1sAAAAASUVORK5CYII=');
        $path='social-media/snapshots/'.\Illuminate\Support\Str::uuid();
        Storage::disk('local')->put($path,$bytes);
        $media=$post->attachments()->create(['disk'=>'local','path'=>$path,'mime'=>'image/png','bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'position'=>1]);
        $item=['post_id'=>$post->id,'version'=>1,'scheduled_at'=>$this->date(10)];
        app(SocialMediaScheduleTools::class)->call('bambodia_social_schedule',$item+['approval_ref'=>$this->approve($a,['items'=>[$item]]),'idempotency_key'=>'media-original-schedule'],$a,true);
        $before=$media->fresh()->getAttributes();
        $change=$this->change($post,$this->date(15));
        $ref=$this->approve($a,['change'=>$change]);
        $args=['post_id'=>$post->id,'scheduled_at'=>$change['scheduled_at'],'approval_ref'=>$ref,'idempotency_key'=>'media-reschedule-001'];
        $s=app(SocialMediaScheduleChangeTools::class);
        Storage::disk('local')->put($path,str_repeat('x',strlen($bytes)));
        $this->denied(fn()=>$s->call('bambodia_social_reschedule',$args,$a,true));
        $this->assertNull(DB::table('mcp_social_schedule_approvals')->where('reference_hash',hash('sha256',$ref))->value('consumed_at'));
        $this->assertSame($item['scheduled_at'],$post->publications()->firstOrFail()->scheduled_at->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i'));
        Storage::disk('local')->put($path,$bytes);
        $this->assertSame('scheduled',$s->call('bambodia_social_reschedule',$args,$a,true)['status']);
        $this->assertSame($before,$media->fresh()->getAttributes());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $cancel=$this->change($post);
        $this->assertSame('cancelled',$s->call('bambodia_social_cancel_schedule',['post_id'=>$post->id,'approval_ref'=>$this->approve($a,['change'=>$cancel]),'idempotency_key'=>'media-cancel-001'],$a,true)['status']);
        $this->assertSame($before,$media->fresh()->getAttributes());
        $this->assertSame($bytes,Storage::disk('local')->get($path));
        $this->assertSame('Media caption',$post->fresh()->body);
        $this->assertDatabaseCount('social_media_attachments',1);
        Http::assertNothingSent();
    }
}
