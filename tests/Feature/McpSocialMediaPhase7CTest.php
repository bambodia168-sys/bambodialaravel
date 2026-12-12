<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaSchedulePreview,SocialMediaScheduleApproval};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpSocialMediaPhase7CTest extends TestCase
{
    use RefreshDatabase;
    private function actor(string $role='super_admin'): User {
        $n=User::count()+1;
        return User::create(['name'=>'Preview '.$n,'username'=>'preview_test_'.$n,'email'=>'preview_test_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>$role,'locale'=>'en']);
    }
    private function enable(): void {
        config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake();
    }
    private function page(User $actor): SocialMediaPage {
        return SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>(string)$actor->id,
            'name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
    }
    private function item(User $actor,SocialMediaPage $page,int $day=1): array {
        $p=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Fixture draft '.$day,'page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
        return ['post_id'=>$p->id,'version'=>1,'scheduled_at'=>now('Asia/Phnom_Penh')->addDays($day)->format('Y-m-d\TH:i')];
    }
    private function denied(callable $fn): void {
        try{$fn();$this->fail('Expected validation denial');}
        catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
    }
    private function approvalRequest(User $actor,array $items,string $digest,string $password='TestPassword123!'): Request {
        $this->actingAs($actor,'web');
        $r=Request::create('/fixture-approval','POST',['items'=>$items,'preview_digest'=>$digest,'confirm'=>true,'password'=>$password]);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        return $r;
    }
    public function test_ten_day_preview_is_deterministic_and_read_only(): void {
        $this->assertFalse(config('mcp_social.preview_enabled'));
        $this->assertFalse(config('mcp_social.approval_enabled'));
        $this->enable();$a=$this->actor();$page=$this->page($a);$items=[];
        for($i=1;$i<=10;$i++)$items[]=$this->item($a,$page,$i);
        $s=new SocialMediaSchedulePreview();
        $p=$s->preview(['items'=>$items],$a,true);
        $this->assertCount(10,$p['items']);$this->assertSame('bulk_schedule',$p['operation']);
        $this->assertSame('Asia/Phnom_Penh',$p['timezone']);$this->assertFalse($p['approved']);$this->assertFalse($p['scheduled']);
        $this->assertSame($p['preview_digest'],$s->preview(['items'=>array_reverse($items)],$a,true)['preview_digest']);
        $this->assertSame($items[0]['scheduled_at'],$p['items'][0]['scheduled_at_local']);
        $this->assertStringEndsWith('+00:00',$p['items'][0]['scheduled_at_utc']);
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('mcp_social_schedule_approvals',0);
        $this->assertSame(10,SocialMediaPost::where('status','draft')->count());Http::assertNothingSent();
    }
    public function test_preview_rejects_scope_ownership_duplicate_and_stale_state(): void {
        $this->enable();$a=$this->actor();$b=$this->actor();$item=$this->item($a,$this->page($a));$s=new SocialMediaSchedulePreview();
        $this->denied(fn()=>$s->preview(['items'=>[$item]],$a,false));
        $this->denied(fn()=>$s->preview(['items'=>[$item]],$b,true));
        $this->denied(fn()=>$s->preview(['items'=>[$item,$item]],$a,true));
        $this->denied(fn()=>$s->preview(['items'=>[array_replace($item,['version'=>2])]],$a,true));
        SocialMediaPost::findOrFail($item['post_id'])->update(['status'=>'published']);
        $this->denied(fn()=>$s->preview(['items'=>[$item]],$a,true));
        $this->assertDatabaseCount('social_media_publications',0);Http::assertNothingSent();
    }
    public function test_password_confirmed_approval_binds_digest_and_stores_only_hash(): void {
        $this->enable();$a=$this->actor();$items=[$this->item($a,$this->page($a))];
        $p=app(SocialMediaSchedulePreview::class)->preview(['items'=>$items],$a,true);
        $s=new SocialMediaScheduleApproval();
        $this->denied(fn()=>$s->issue($this->approvalRequest($a,$items,$p['preview_digest'],'wrong password')));
        $this->denied(fn()=>$s->issue($this->approvalRequest($a,$items,str_repeat('a',64))));
        $this->assertDatabaseCount('mcp_social_schedule_approvals',0);
        $r=$s->issue($this->approvalRequest($a,$items,$p['preview_digest']));
        $row=DB::table('mcp_social_schedule_approvals')->first();
        $this->assertSame(hash('sha256',$r['approval_ref']),$row->reference_hash);
        $this->assertSame($a->id,(int)$row->actor_id);$this->assertSame('schedule',$row->operation);
        $this->assertSame($p['preview_digest'],$row->preview_digest);$this->assertNull($row->consumed_at);
        $this->assertFalse($r['scheduled']);$this->assertDatabaseCount('social_media_publications',0);
        $this->assertSame('draft',SocialMediaPost::findOrFail($items[0]['post_id'])->status);Http::assertNothingSent();
    }


    public function test_exact_timezone_and_destination_expiry_boundaries(): void {
        $this->enable();$a=$this->actor();$page=$this->page($a);$item=$this->item($a,$page);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-12T00:00:00Z'));
        $item['scheduled_at']='2026-12-22T09:00';
        $s=new SocialMediaSchedulePreview();
        $p=$s->preview(['items'=>[$item]],$a,true);
        $this->assertSame('2026-12-22T02:00:00+00:00',$p['items'][0]['scheduled_at_utc']);
        $page->update(['expires_at'=>\Illuminate\Support\Carbon::parse('2026-12-22T02:00:00Z')]);
        $this->denied(fn()=>$s->preview(['items'=>[$item]],$a,true));
        $page->update(['expires_at'=>now()->addDays(60),'disconnected_at'=>now()]);
        $this->denied(fn()=>$s->preview(['items'=>[$item]],$a,true));
        $page->update(['disconnected_at'=>null]);
        $other=$this->actor();
        $member=SocialMediaPage::create(['connected_by'=>$other->id,'provider'=>'linkedin_member','provider_page_id'=>'other-profile',
            'name'=>'Other profile','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $post=SocialMediaPost::findOrFail($item['post_id']);
        $post->update(['page_ids'=>[$member->id]]);
        $this->denied(fn()=>$s->preview(['items'=>[$item]],$a,true));
        $post->update(['page_ids'=>[$page->id]]);
        foreach(['2026-12-12T07:00','2027-04-01T09:00','2026-12-32T09:00'] as $invalid){
            try{$s->preview(['items'=>[array_replace($item,['scheduled_at'=>$invalid])]],$a,true);$this->fail('Expected date rejection');}
            catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        }
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('mcp_social_schedule_approvals',0);Http::assertNothingSent();
        $this->travelBack();
    }

    public function test_approval_expiry_is_ten_minutes_and_changed_schedule_rejected(): void {
        $this->enable();$a=$this->actor();$items=[$this->item($a,$this->page($a))];
        $this->travelTo(now()->startOfSecond());
        $preview=app(SocialMediaSchedulePreview::class)->preview(['items'=>$items],$a,true);
        $s=new SocialMediaScheduleApproval();
        $changed=$items;$changed[0]['scheduled_at']=now('Asia/Phnom_Penh')->addDays(2)->format('Y-m-d\TH:i');
        $this->denied(fn()=>$s->issue($this->approvalRequest($a,$changed,$preview['preview_digest'])));
        $r=$s->issue($this->approvalRequest($a,$items,$preview['preview_digest']));
        $this->assertSame(now()->addMinutes(10)->toIso8601String(),$r['expires_at']);
        $this->assertSame(now()->addMinutes(10)->format('Y-m-d H:i:s'),(string)DB::table('mcp_social_schedule_approvals')->value('expires_at'));
        $this->assertDatabaseCount('social_media_publications',0);Http::assertNothingSent();
        $this->travelBack();
    }
}
