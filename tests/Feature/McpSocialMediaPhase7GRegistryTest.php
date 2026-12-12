<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\{BambodiaMcpController,LegacyBambodiaMcpController};
use App\Models\{ApiToken,SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{McpAccessGrant,SocialMediaScheduleApproval,SocialMediaToolContracts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Http};
use PHPUnit\Framework\Attributes\{RunTestsInSeparateProcesses,PreserveGlobalState};
use Tests\TestCase;

/** Isolated authenticated-request attribute seam, not a live OAuth test. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class McpSocialMediaPhase7GRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        require base_path('tests/Support/mcp-phase7g-auth-seam.php');
        $legacy=getenv('MCP_PHASE7G_LEGACY_CONTROLLER');
        $this->assertIsString($legacy);
        $this->assertFileExists($legacy);
        require $legacy;
        config(['mcp.production_enabled'=>true,'mcp.production_writes_enabled'=>true,'commerce.enabled'=>true,
            'invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true,'mcp_contract_drafts.milestone_writes_enabled'=>true,
            'mcp_operational_read.enabled'=>true,'invoice_lifecycle.mcp_read_enabled'=>true,'invoice_lifecycle.mcp_write_enabled'=>true,
            'invoice_lifecycle.issuance_enabled'=>true,'invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.numbering_reconciled'=>true,
            'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.void_enabled'=>true,
            'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        Http::fake([]);Http::preventStrayRequests();
    }

    private function phase7gActor(string $role='super_admin'): User {
        $n=User::count()+1;
        return User::create(['name'=>'Registry '.$n,'username'=>'registry_test_'.$n,'email'=>'registry_test_'.$n.'@example.test',
            'password'=>'TestPassword123!','role'=>$role,'locale'=>'en']);
    }
    private function phase7gGrant(bool $read=true,bool $write=true): McpAccessGrant {
        return new McpAccessGrant(array_merge(['mcp:use'],$read?['mcp.read']:[],$write?['mcp.write']:[]));
    }
    private function phase7gEnable(): void {
        foreach(['registry','read','draft','preview','approval','schedule','change'] as $flag)config(['mcp_social.'.$flag.'_enabled'=>true]);
    }
    private function phase7gRpc(User $actor,object $token,string $method,array $params=[],bool $legacy=false): array {
        $r=Request::create('https://bambodia.com/mcp','POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json'],
            json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params],JSON_THROW_ON_ERROR));
        $r->attributes->set('bambodia_api_token',$token);
        $r->attributes->set('bambodia_api_owner',$actor);
        $response=app($legacy?LegacyBambodiaMcpController::class:BambodiaMcpController::class)->handle($r);
        $this->assertSame(200,$response->getStatusCode());
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $json=json_decode($response->getContent(),true,512,JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('result',$json);
        return $json['result'];
    }
    private function phase7gInvokeTool(User $actor,object $token,string $name,array $args=[]): array {
        return $this->phase7gRpc($actor,$token,'tools/call',['name'=>$name,'arguments'=>$args]);
    }
    private function phase7gResult(User $actor,object $token,string $name,array $args=[]): array {
        $r=$this->phase7gInvokeTool($actor,$token,$name,$args);
        $this->assertFalse($r['isError'],json_encode($r['content']));
        $this->assertSame($r['structuredContent'],json_decode($r['content'][0]['text'],true,512,JSON_THROW_ON_ERROR));
        return $r['structuredContent'];
    }
    private function phase7gDenied(User $actor,object $token,string $name): void {
        $r=$this->phase7gInvokeTool($actor,$token,$name);
        $this->assertTrue($r['isError']);
        $this->assertMatchesRegularExpression('/Social media (tool is unavailable or not authorized|OAuth authorization is required)/',$r['content'][0]['text']);
        $this->assertArrayNotHasKey('structuredContent',$r);
    }
    private function phase7gApproval(User $actor,array $args,array $preview): string {
        $this->actingAs($actor,'web');
        $r=Request::create('/fixture-approval','POST',$args+['preview_digest'=>$preview['preview_digest'],'confirm'=>true,'password'=>'TestPassword123!']);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn($guard=null)=>auth()->guard($guard??'web')->user());
        return app(SocialMediaScheduleApproval::class)->issue($r)['approval_ref'];
    }

    public function test_exact_legacy_57_definitions_and_additive_67_order_and_scope_metadata(): void {
        $a=$this->phase7gActor();$grant=$this->phase7gGrant();
        foreach(['registry','read','draft','preview','approval','schedule','change'] as $flag)$this->assertFalse(config('mcp_social.'.$flag.'_enabled'));
        $oldController=app(LegacyBambodiaMcpController::class);
        $this->assertCount(51,(new \ReflectionMethod($oldController,'definitions'))->invoke($oldController,true));
        $legacyResult=$this->phase7gRpc($a,$grant,'tools/list',[],true);
        $this->assertArrayHasKey('tools',$legacyResult,json_encode($legacyResult));
        $legacy=$legacyResult['tools'];
        $this->assertCount(57,$legacy);
        $this->assertCount(57,array_unique(array_column($legacy,'name')));
        $this->assertSame($legacy,$this->phase7gRpc($a,$grant,'tools/list')['tools']);
        $this->phase7gEnable();
        $all=$this->phase7gRpc($a,$grant,'tools/list')['tools'];
        $this->assertCount(67,$all);
        $this->assertCount(67,array_unique(array_column($all,'name')));
        $this->assertSame($legacy,array_slice($all,0,57));
        $social=array_slice($all,57);
        $this->assertSame(array_column(SocialMediaToolContracts::definitions(),'name'),array_column($social,'name'));
        foreach($social as $d){
            $write=in_array($d['name'],SocialMediaToolContracts::WRITE,true);
            $expected=[['type'=>'oauth2','scopes'=>$write?['mcp:use','mcp.write']:['mcp:use']]];
            $this->assertSame($expected,$d['securitySchemes']);
            $this->assertSame($expected,$d['_meta']['securitySchemes']);
        }
        $readOnly=$this->phase7gGrant(true,false);
        $oldRead=$this->phase7gRpc($a,$readOnly,'tools/list',[],true)['tools'];
        $newRead=$this->phase7gRpc($a,$readOnly,'tools/list')['tools'];
        $this->assertSame($oldRead,array_slice($newRead,0,count($oldRead)));
        $this->assertSame([...SocialMediaToolContracts::READ,...SocialMediaToolContracts::PREVIEW],array_column(array_slice($newRead,count($oldRead)),'name'));
        Http::assertNothingSent();
    }

    public function test_hidden_tools_missing_scopes_api_tokens_and_revoked_actor_fail_closed(): void {
        $a=$this->phase7gActor();$grant=$this->phase7gGrant();$names=array_column(SocialMediaToolContracts::definitions(),'name');
        foreach($names as $name)$this->phase7gDenied($a,$grant,$name);
        $this->phase7gEnable();
        foreach($names as $name)$this->phase7gDenied($a,$this->phase7gGrant(false,true),$name);
        foreach(SocialMediaToolContracts::WRITE as $name)$this->phase7gDenied($a,$this->phase7gGrant(true,false),$name);
        $api=new ApiToken(['scopes'=>['mcp.read','mcp.write']]);
        foreach($names as $name)$this->phase7gDenied($a,$api,$name);
        $apiDefs=$this->phase7gRpc($a,$api,'tools/list')['tools'];
        $this->assertSame($this->phase7gRpc($a,$api,'tools/list',[],true)['tools'],$apiDefs);
        foreach(['read','draft','preview','schedule','change','approval'] as $flag){
            config(['mcp_social.'.$flag.'_enabled'=>false]);
            $hidden=match($flag){
                'read'=>$names,'draft'=>['bambodia_social_draft_create','bambodia_social_draft_update'],
                'preview'=>['bambodia_social_schedule_preview','bambodia_social_schedule','bambodia_social_bulk_schedule','bambodia_social_reschedule','bambodia_social_cancel_schedule'],
                'schedule'=>['bambodia_social_schedule','bambodia_social_bulk_schedule'],
                'change'=>['bambodia_social_reschedule','bambodia_social_cancel_schedule'],
                'approval'=>['bambodia_social_schedule','bambodia_social_bulk_schedule','bambodia_social_reschedule','bambodia_social_cancel_schedule'],
            };
            $visible=array_column($this->phase7gRpc($a,$grant,'tools/list')['tools'],'name');
            foreach($hidden as $name){$this->assertNotContains($name,$visible);$this->phase7gDenied($a,$grant,$name);}
            config(['mcp_social.'.$flag.'_enabled'=>true]);
        }
        config(['mcp.production_writes_enabled'=>false]);
        foreach(SocialMediaToolContracts::WRITE as $name)$this->phase7gDenied($a,$grant,$name);
        config(['mcp.production_writes_enabled'=>true,'social_media.live_publishing_enabled'=>false,'social_media.scheduled_publishing_enabled'=>false]);
        $visible=array_column($this->phase7gRpc($a,$grant,'tools/list')['tools'],'name');
        $this->assertContains('bambodia_social_cancel_schedule',$visible);
        foreach(['bambodia_social_schedule','bambodia_social_bulk_schedule','bambodia_social_reschedule'] as $name){$this->assertNotContains($name,$visible);$this->phase7gDenied($a,$grant,$name);}
        config(['social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
        $other=$this->phase7gActor('customer');
        foreach($names as $name)$this->phase7gDenied($other,$grant,$name);
        User::whereKey($a->id)->update(['account_status'=>'suspended']);
        foreach($names as $name)$this->phase7gDenied($a,$grant,$name);
        foreach(['social_media_posts','social_media_publications','social_media_attachments','mcp_social_draft_operations','mcp_social_schedule_operations','mcp_social_schedule_approvals'] as $table)$this->assertDatabaseCount($table,0);
        Http::assertNothingSent();
    }

    public function test_all_ten_handlers_dispatch_with_fixture_authenticated_attributes(): void {
        $this->phase7gEnable();$a=$this->phase7gActor();$grant=$this->phase7gGrant();
        $page=SocialMediaPage::create(['connected_by'=>$a->id,'provider'=>'facebook','provider_page_id'=>'registry-fixture',
            'name'=>'Fixture Page','access_token'=>'fixture-only-token','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
        $dest=$this->phase7gResult($a,$grant,'bambodia_social_destinations_list');
        $this->assertSame([$page->id],array_column($dest['items'],'id'));
        $this->assertStringNotContainsString('fixture-only-token',json_encode($dest,JSON_THROW_ON_ERROR));
        $create=fn($i)=>$this->phase7gResult($a,$grant,'bambodia_social_draft_create',['body'=>'Fixture '.$i,'destination_ids'=>[$page->id],'idempotency_key'=>'registry-create-000'.$i]);
        $draft=$create(1);
        $this->assertSame(1,$draft['version']);
        $this->assertCount(1,$this->phase7gResult($a,$grant,'bambodia_social_posts_list')['items']);
        $this->assertSame('Fixture 1',$this->phase7gResult($a,$grant,'bambodia_social_post_get',['post_id'=>$draft['post_id']])['body']);
        $draft=$this->phase7gResult($a,$grant,'bambodia_social_draft_update',['post_id'=>$draft['post_id'],'version'=>1,'body'=>'Updated fixture','idempotency_key'=>'registry-update-0001']);
        $date=fn($days)=>now('Asia/Phnom_Penh')->addDays($days)->format('Y-m-d\TH:i');
        $item=['post_id'=>$draft['post_id'],'version'=>$draft['version'],'scheduled_at'=>$date(10)];
        $args=['items'=>[$item]];
        $p=$this->phase7gResult($a,$grant,'bambodia_social_schedule_preview',$args);
        $ref=$this->phase7gApproval($a,$args,$p);
        $this->assertTrue($this->phase7gResult($a,$grant,'bambodia_social_schedule',$item+['approval_ref'=>$ref,'idempotency_key'=>'registry-schedule-0001'])['scheduled']);
        $items=[];
        foreach([2,3] as $i){$d=$create($i);$items[]=['post_id'=>$d['post_id'],'version'=>$d['version'],'scheduled_at'=>$date(10+$i)];}
        $args=['items'=>$items];$p=$this->phase7gResult($a,$grant,'bambodia_social_schedule_preview',$args);
        $ref=$this->phase7gApproval($a,$args,$p);
        $this->assertCount(2,$this->phase7gResult($a,$grant,'bambodia_social_bulk_schedule',$args+['approval_ref'=>$ref,'idempotency_key'=>'registry-bulk-0001'])['items']);
        $change=['operation'=>'reschedule','post_id'=>$draft['post_id'],'scheduled_at'=>$date(15)];
        $args=['change'=>$change];$p=$this->phase7gResult($a,$grant,'bambodia_social_schedule_preview',$args);
        $ref=$this->phase7gApproval($a,$args,$p);
        $this->assertSame('scheduled',$this->phase7gResult($a,$grant,'bambodia_social_reschedule',array_diff_key($change,['operation'=>true])+['approval_ref'=>$ref,'idempotency_key'=>'registry-reschedule-0001'])['status']);
        $change=['operation'=>'cancel_schedule','post_id'=>$draft['post_id']];
        $args=['change'=>$change];$p=$this->phase7gResult($a,$grant,'bambodia_social_schedule_preview',$args);
        $ref=$this->phase7gApproval($a,$args,$p);
        $cancel=['post_id'=>$draft['post_id'],'approval_ref'=>$ref,'idempotency_key'=>'registry-cancel-0001'];
        $this->assertSame('cancelled',$this->phase7gResult($a,$grant,'bambodia_social_cancel_schedule',$cancel)['status']);
        $this->assertTrue($this->phase7gResult($a,$grant,'bambodia_social_cancel_schedule',$cancel)['replayed']);
        $this->assertSame('Updated fixture',SocialMediaPost::findOrFail($draft['post_id'])->body);
        $this->assertDatabaseCount('social_media_posts',3);
        $this->assertDatabaseCount('social_media_publications',3);
        $this->assertDatabaseCount('mcp_social_schedule_operations',4);
        $this->assertSame(4,DB::table('mcp_social_schedule_approvals')->whereNotNull('consumed_at')->count());
        Http::assertNothingSent();
    }
}
