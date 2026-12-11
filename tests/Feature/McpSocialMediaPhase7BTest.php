<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,MediaAsset,SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaDraftTools,SocialMediaToolContracts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http,Storage};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpSocialMediaPhase7BTest extends TestCase
{
    use RefreshDatabase;
    private function actor(string $role='super_admin'): User {
        $n=User::count()+1;
        return User::create(['name'=>'Draft '.$n,'username'=>'draft_test_'.$n,'email'=>'draft_test_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>$role,'locale'=>'en']);
    }
    private function enable(): void {
        config(['social_media.enabled'=>true,'mcp_social.draft_enabled'=>true]);
        Http::fake();Storage::fake('local');
    }
    private function denied(callable $fn): void {
        try{$fn();$this->fail('Expected validation denial');}
        catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
    }
    private function asset(User $u,string $name='photo',string $review='approved',string $rights='owned'): MediaAsset {
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jD1sAAAAASUVORK5CYII=');
        Storage::disk('local')->put('fixtures/'.$name.'.png',$png);
        return MediaAsset::create(['user_id'=>$u->id,'original_name'=>$name.'.png','storage_path'=>'fixtures/'.$name.'.png',
            'storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1,'height'=>1,'review_status'=>$review,
            'alt_text'=>'Synthetic test image','rights_basis'=>$rights,'rights_holder'=>'Fixture rights holder','rights_note'=>'Synthetic test fixture']);
    }
    public function test_default_gate_and_contract(): void {
        $this->assertFalse(config('mcp_social.draft_enabled'));
        $defs=array_column(SocialMediaToolContracts::definitions(),null,'name');
        $this->assertSame(4,$defs['bambodia_social_draft_create']['inputSchema']['properties']['media_public_ids']['maxItems']);
        $this->assertCount(10,$defs);
        $a=$this->actor();config(['social_media.enabled'=>true]);
        $this->denied(fn()=>(new SocialMediaDraftTools())->call('bambodia_social_draft_create',['body'=>'Draft','idempotency_key'=>'gate-default-off'],$a,true));
        $this->assertDatabaseCount('social_media_posts',0);
    }
    public function test_create_update_replay_and_stale_version(): void {
        $this->enable();$a=$this->actor();$s=new SocialMediaDraftTools();
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>'123','name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now()]);
        $asset=$this->asset($a);
        $args=['body'=>'Initial draft','destination_ids'=>[$page->id],'media_public_ids'=>[(string)$asset->public_id],'idempotency_key'=>'create-operation-001'];
        $first=$s->call('bambodia_social_draft_create',$args,$a,true);
        $this->assertFalse($first['replayed']);$this->assertSame(1,$first['version']);$this->assertSame(1,$first['attachment_count']);
        $post=SocialMediaPost::findOrFail($first['post_id']);$media=$post->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($media->path);
        $this->assertSame($media->sha256,hash('sha256',Storage::disk('local')->get($media->path)));
        $this->assertTrue($s->call('bambodia_social_draft_create',$args,$a,true)['replayed']);
        $this->denied(fn()=>$s->call('bambodia_social_draft_create',array_replace($args,['body'=>'Changed']),$a,true));
        $edit=['post_id'=>$post->id,'version'=>1,'body'=>'Updated draft','idempotency_key'=>'update-operation-001'];
        $second=$s->call('bambodia_social_draft_update',$edit,$a,true);
        $this->assertSame(2,$second['version']);$this->assertSame([$page->id],$second['destination_ids']);
        $this->assertSame($media->id,$post->attachments()->firstOrFail()->id);
        $this->assertTrue($s->call('bambodia_social_draft_update',$edit,$a,true)['replayed']);
        $this->denied(fn()=>$s->call('bambodia_social_draft_update',array_replace($edit,['idempotency_key'=>'stale-operation-001']),$a,true));
        $remove=$s->call('bambodia_social_draft_update',array_replace($edit,['version'=>2,'media_public_ids'=>[],'idempotency_key'=>'remove-operation-001']),$a,true);
        $this->assertSame(0,$remove['attachment_count']);
        Storage::disk('local')->assertExists($media->path);
        $this->assertDatabaseCount('social_media_posts',1);
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('mcp_social_draft_operations',3);
        $this->assertSame(1,AuditEvent::where('event','social_media.draft.created')->count());
        $this->assertSame(2,AuditEvent::where('event','social_media.draft.updated')->count());
        Http::assertNothingSent();
    }
    public function test_denials_for_scope_role_ownership_destination_and_published_post(): void {
        $this->enable();$a=$this->actor();$b=$this->actor();$customer=$this->actor('customer');$s=new SocialMediaDraftTools();
        $args=['body'=>'Draft','idempotency_key'=>'denied-operation-001'];
        $this->denied(fn()=>$s->call('bambodia_social_draft_create',$args,$a,false));
        $this->denied(fn()=>$s->call('bambodia_social_draft_create',$args,$customer,true));
        $member=SocialMediaPage::create(['connected_by'=>$b->id,'provider'=>'linkedin_member','provider_page_id'=>'999','name'=>'Other profile','access_token'=>'fixture','verified_at'=>now(),'expires_at'=>now()->addDays(5)]);
        $this->denied(fn()=>$s->call('bambodia_social_draft_create',$args+['destination_ids'=>[$member->id]],$a,true));
        $this->denied(fn()=>$s->call('bambodia_social_schedule',$args,$a,true));
        $other=SocialMediaPost::create(['created_by'=>$b->id,'body'=>'Other','page_ids'=>[],'version'=>1,'status'=>'draft']);
        $published=SocialMediaPost::create(['created_by'=>$a->id,'body'=>'Published','page_ids'=>[],'version'=>1,'status'=>'published']);
        foreach([$other,$published] as $post)$this->denied(fn()=>$s->call('bambodia_social_draft_update',$args+['post_id'=>$post->id,'version'=>1],$a,true));
        $this->assertDatabaseCount('mcp_social_draft_operations',0);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }
    public function test_media_failure_rolls_back_draft_ledger_and_private_snapshot(): void {
        $this->enable();$a=$this->actor();$s=new SocialMediaDraftTools();
        $good=$this->asset($a,'good');$bad=$this->asset($a,'bad');
        Storage::disk('local')->put($bad->storage_path,'not a valid image');
        $this->denied(fn()=>$s->call('bambodia_social_draft_create',['body'=>'Rollback','media_public_ids'=>[(string)$good->public_id,(string)$bad->public_id],'idempotency_key'=>'rollback-operation-001'],$a,true));
        $this->assertDatabaseCount('social_media_posts',0);
        $this->assertDatabaseCount('social_media_attachments',0);
        $this->assertDatabaseCount('mcp_social_draft_operations',0);
        $this->assertSame([],Storage::disk('local')->allFiles('social-media/snapshots'));
        Storage::disk('local')->assertExists($good->storage_path);
        foreach([$this->asset($a,'pending','pending'),$this->asset($a,'rights','approved','unspecified')] as $asset){
            $this->denied(fn()=>$s->call('bambodia_social_draft_create',['body'=>'Rejected','media_public_ids'=>[(string)$asset->public_id],'idempotency_key'=>'pending-operation-001'],$a,true));
        }
        $this->assertDatabaseCount('social_media_posts',0);Http::assertNothingSent();
    }
}
