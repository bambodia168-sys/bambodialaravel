<?php

namespace Tests\Feature;

use App\Models\FreelanceContract;
use App\Models\JobProposal;
use App\Models\MarketplaceJob;
use App\Models\User;
use App\Support\Mcp\ContractMilestoneWriteTools as Tools;
use App\Support\Mcp\ProjectStateVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpPhase5aContractMilestoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mcp.production_writes_enabled'=>true,'mcp_contract_drafts.milestone_writes_enabled'=>true]);
    }

    private function actor(string $role='super_admin'): User
    {
        return User::query()->create(['name'=>'Fixture','email'=>Str::uuid().'@example.test',
            'password'=>'LongExamplePassw0rd!','role'=>$role]);
    }

    private function draft(User $client, User $freelancer): FreelanceContract
    {
        $job=MarketplaceJob::query()->create(['client_id'=>$client->id,'title'=>'Fixture job','description'=>'Fixture only',
            'category'=>'development','budget'=>'100.00','status'=>'published']);
        $proposal=JobProposal::query()->create(['marketplace_job_id'=>$job->id,'freelancer_id'=>$freelancer->id,
            'cover_message'=>'Fixture only','proposed_budget'=>'100.00','status'=>'shortlisted']);
        $contract=FreelanceContract::query()->create(['job_proposal_id'=>$proposal->id,'client_id'=>$client->id,
            'freelancer_id'=>$freelancer->id,'title'=>'Fixture agreement','scope'=>'Private fixture scope','terms'=>'Private fixture terms',
            'agreed_budget'=>'100.00','currency'=>'USD','status'=>'draft']);
        $contract->milestones()->create(['sequence'=>1,'title'=>'Original milestone','description'=>'Private original milestone description.',
            'amount'=>'50.00','status'=>'planned']);
        $contract->milestones()->create(['sequence'=>2,'title'=>'Second milestone','description'=>'Private second milestone description.',
            'amount'=>'40.00','status'=>'planned']);
        return $contract;
    }

    private function args(FreelanceContract $contract, int $id): array
    {
        return ['contract_id'=>$contract->public_id,'milestone_id'=>$id,'expected_version'=>ProjectStateVersion::contract((int)$contract->id),
            'request_id'=>(string)Str::uuid(),'confirm'=>true];
    }

    private function fields(): array
    {
        return ['title'=>'Updated milestone','description'=>'A fully specified replacement milestone for this fixture.','amount'=>'60.00','due_on'=>null];
    }

    private function reject(callable $fn,string $field): void
    {
        try { $fn(); $this->fail('Expected rejection: '.$field); }
        catch (ValidationException $e) { $this->assertArrayHasKey($field,$e->errors()); }
    }

    public function test_gates_and_owner_version_validation(): void
    {
        $actor=$this->actor(); $foreign=$this->actor(); $draft=$this->draft($actor,$foreign);
        $args=[...$this->args($draft,(int)$draft->milestones()->first()->id),...$this->fields()];
        $tools=new Tools();
        $this->assertCount(2,Tools::definitions(true));
        $this->assertSame([],Tools::definitions(false));
        $this->reject(fn()=>$tools->call(Tools::UPDATE,$args,$actor,false,true),'access');
        $this->reject(fn()=>$tools->call(Tools::UPDATE,$args,$actor,true,false),'access');
        config(['mcp_contract_drafts.milestone_writes_enabled'=>false]);
        $this->assertSame([],Tools::definitions(true));
        $this->reject(fn()=>$tools->call(Tools::UPDATE,$args,$actor,true,true),'access');
        config(['mcp_contract_drafts.milestone_writes_enabled'=>true]);
        $this->reject(fn()=>$tools->call(Tools::UPDATE,$args,$foreign,true,true),'contract_id');
        $this->reject(fn()=>$tools->call(Tools::UPDATE,[...$args,'confirm'=>1],$actor,true,true),'confirm');
        $this->reject(fn()=>$tools->call(Tools::UPDATE,[...$args,'amount'=>60],$actor,true,true),'amount');
        $this->reject(fn()=>$tools->call(Tools::UPDATE,[...$args,'amount'=>'60.01'],$actor,true,true),'amount');
        $this->reject(fn()=>$tools->call(Tools::UPDATE,[...$args,'expected_version'=>str_repeat('a',64)],$actor,true,true),'expected_version');
        $this->reject(fn()=>$tools->call(Tools::UPDATE,[...$args,'status'=>'accepted'],$actor,true,true),'arguments');
        $this->assertDatabaseCount('mcp_project_operations',0);
        $this->assertDatabaseCount('contract_milestones',2);
    }

    public function test_update_delete_replay_and_no_notifications(): void
    {
        $actor=$this->actor(); $draft=$this->draft($actor,$this->actor());
        $id=(int)$draft->milestones()->first()->id; $tools=new Tools();
        $args=[...$this->args($draft,$id),...$this->fields()];
        $notifications=DB::table('account_notifications')->count();
        $r=$tools->call(Tools::UPDATE,$args,$actor,true,true);
        $this->assertFalse($r['replayed']);
        $this->assertDatabaseHas('contract_milestones',['id'=>$id,'title'=>'Updated milestone','amount'=>60]);
        $this->assertDatabaseHas('audit_events',['id'=>$r['audit_id'],'event'=>'mcp.phase5a.contract_milestone_update']);
        $this->assertSame([...$r,'replayed'=>true],$tools->call(Tools::UPDATE,$args,$actor,true,true));
        $this->reject(fn()=>$tools->call(Tools::UPDATE,[...$args,'title'=>'Changed request'],$actor,true,true),'request_id');
        $delete=$this->args($draft,$id);
        $d=$tools->call(Tools::DELETE,$delete,$actor,true,true);
        $this->assertSame('deleted',$d['status']);
        $this->assertDatabaseMissing('contract_milestones',['id'=>$id]);
        $this->assertSame([...$d,'replayed'=>true],$tools->call(Tools::DELETE,$delete,$actor,true,true));
        $this->assertDatabaseHas('audit_events',['id'=>$d['audit_id'],'event'=>'mcp.phase5a.contract_milestone_delete']);
        $this->assertDatabaseCount('mcp_project_operations',2);
        $this->assertSame($notifications,DB::table('account_notifications')->count());
        $this->assertSame('draft',$draft->fresh()->status);
        $this->assertSame('100.00',$draft->fresh()->agreed_budget);
    }

    public function test_cross_contract_and_offered_drafts_rejected(): void
    {
        $actor=$this->actor(); $other=$this->actor();
        $draft=$this->draft($actor,$other); $second=$this->draft($actor,$other);
        $tools=new Tools();
        $this->reject(fn()=>$tools->call(Tools::DELETE,$this->args($draft,(int)$second->milestones()->first()->id),$actor,true,true),'milestone_id');
        $draft->update(['status'=>'offered','offered_at'=>now()]);
        $this->reject(fn()=>$tools->call(Tools::DELETE,$this->args($draft,(int)$draft->milestones()->first()->id),$actor,true,true),'contract_id');
        $this->assertDatabaseCount('contract_milestones',4);
        $this->assertDatabaseCount('mcp_project_operations',0);
    }
}
