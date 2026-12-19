<?php

namespace Tests\Feature;

use App\Models\CreatorApplication;
use App\Models\MarketplaceListing;
use App\Models\User;
use App\Support\AdminDashboardFilters;
use App\Support\CreatorSuccessInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CreatorSuccessInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, bool $verified=false): User
    {
        $user=User::query()->create(['name'=>'Creator success fixture','email'=>Str::uuid().'@example.test',
            'password'=>'TestOnlyRandomPassword2026!','role'=>$role]);
        if ($verified) $user->forceFill(['email_verified_at'=>now()])->save();
        return $user;
    }

    private function listing(User $owner, string $type, string $status, string $title): MarketplaceListing
    {
        return MarketplaceListing::query()->create(['user_id'=>$owner->id,'type'=>$type,'status'=>$status,
            'title'=>$title,'description'=>'Sample listing for creator readiness reporting.']);
    }

    public function test_admin_reports_aggregate_creator_accounts_profiles_public_inventory_and_pending_records(): void
    {
        $creator=$this->user('freelancer',true);
        $other=$this->user('freelancer');
        $admin=$this->user('super_admin',true);
        $applicant=$this->user('customer');
        $creator->creatorProfile()->create(['headline'=>'Private fixture headline','biography'=>'Private fixture biography','is_public'=>false]);
        $admin->creatorProfile()->create(['headline'=>'Admin creator','biography'=>'Admin profile','is_public'=>true]);
        $this->listing($creator,'service','published','Public service');
        $this->listing($creator,'product','draft','Private draft title');
        $this->listing($other,'project','pending','Private pending project');
        $this->listing($admin,'service','published','Admin service');
        $application=CreatorApplication::query()->create(['user_id'=>$applicant->id,'specialization'=>'Design','experience'=>'Private application experience','status'=>'pending']);
        $application->forceFill(['updated_at'=>now()->subDays(8)])->save();
        $filters=AdminDashboardFilters::fromRequest(Request::create('/dashboard','GET',['period'=>'year']));
        $r=CreatorSuccessInsights::report($filters);
        $this->assertSame(2,$r['active']);
        $this->assertSame(1,$r['verified']);
        $this->assertSame(1,$r['profile_complete']);
        $this->assertSame(0,$r['public_profiles']);
        $this->assertSame(1,$r['creators_with_listings']);
        $this->assertSame(1,$r['drafts']);
        $this->assertSame(1,$r['review']);
        $this->assertSame(1,$r['public_types']['service']);
        $this->assertSame(1,$r['pending_total']);
        $this->assertSame(1,$r['pending_older']);
        $this->assertStringNotContainsString('Private fixture',json_encode($r));
        $this->assertStringNotContainsString('Private draft',json_encode($r));
    }

    public function test_studio_checklist_is_owner_only_and_never_publishes_or_reads_other_creators(): void
    {
        $creator=$this->user('freelancer',true);
        $other=$this->user('freelancer',true);
        $creator->creatorProfile()->create(['headline'=>'Creator headline','biography'=>'Creator bio','is_public'=>false]);
        $own=$this->listing($creator,'product','draft','My draft product');
        $this->listing($other,'product','draft','Other creator secret product');
        $r=CreatorSuccessInsights::ownReadiness($creator);
        $this->assertSame([true,true,true,false],array_column($r['milestones'],'done'));
        $this->assertCount(1,$r['products']);
        $this->assertSame('My draft product',$r['products'][0]['title']);
        $this->assertNotEmpty($r['products'][0]['blockers']);
        $this->assertFalse($creator->creatorProfile->is_public);
        $this->assertSame('draft',$own->refresh()->status);
        $this->actingAs($creator)->get('/studio?='.$creator->public_id)->assertOk()
            ->assertSee('Creator readiness checklist')->assertSee('My draft product')
            ->assertDontSee('Other creator secret product');
    }

    public function test_admin_center_requires_active_admin_role_and_handles_empty_dashboard(): void
    {
        $url=route('dashboard',['tab'=>'creator-success','period'=>'year']);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->user('customer'))->get($url)->assertForbidden();
        $this->actingAs($this->user('staff'))->get($url)->assertForbidden();
        $this->actingAs($this->user('admin'))->get($url)->assertOk()->assertSee('Creator Success Center');
        $this->actingAs($this->user('super_admin'))->get($url)->assertOk()->assertSee('Creator application pipeline');
    }
}
