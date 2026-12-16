<?php

namespace Tests\Feature;

use App\Models\{ContractMilestone, EmailDelivery, EmailTemplate, FreelanceContract, FreelancerResume, JobProposal, MarketplaceCategory, MarketplaceJob, MarketplaceListing, MilestoneSubmission, ServiceInquiry, User};
use App\Support\{CollaborationEmails, EmailActionLinks, EmailTemplates};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CollaborationEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $u=User::query()->create(['name'=>'Fixture '.$role,'email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>$role]);
        $u->forceFill(['email_verified_at'=>now()])->save();
        return $u;
    }

    private function proposal(User $client, User $freelancer): JobProposal
    {
        $job=MarketplaceJob::query()->create(['client_id'=>$client->id,'title'=>'Synthetic design job','description'=>str_repeat('Synthetic job fixture. ',5),'category'=>'design','currency'=>'USD','status'=>'published']);
        return JobProposal::query()->create(['marketplace_job_id'=>$job->id,'freelancer_id'=>$freelancer->id,'cover_message'=>str_repeat('Private proposal fixture. ',3),'status'=>'submitted']);
    }

    public function test_default_off_and_specialization_replaces_legacy_notice_without_duplicate(): void
    {
        Mail::fake();
        $client=$this->user('customer');$freelancer=$this->user('freelancer');
        $proposal=$this->proposal($client,$freelancer);
        foreach (CollaborationEmails::EVENTS as $event) {
            $this->assertFalse(EmailTemplates::defaults($event)['enabled']);
            $this->assertSame('connected',EmailTemplates::defaults($event)['connection']);
            $this->assertNull(CollaborationEmails::select($event));
        }
        CollaborationEmails::proposalSubmitted($proposal);
        $this->assertDatabaseCount('email_deliveries',0);
        EmailTemplate::query()->create(['event'=>'job.proposal.submitted','enabled'=>true]);
        CollaborationEmails::proposalSubmitted($proposal);
        CollaborationEmails::proposalSubmitted($proposal);
        $this->assertDatabaseCount('email_deliveries',1);
        $submitted=EmailDelivery::query()->sole();
        $this->assertTrue(CollaborationEmails::stillApplies($submitted,$freelancer));
        EmailTemplate::query()->create(['event'=>'job.proposal.decision','enabled'=>true]);
        EmailTemplate::query()->create(['event'=>'job.proposal.shortlisted','enabled'=>true]);
        $this->actingAs($client)->patch(route('jobs.proposals.decide',$proposal),['decision'=>'shortlisted'])->assertRedirect();
        $this->assertDatabaseHas('account_notifications',['event'=>'job.proposal.decision','user_id'=>$freelancer->id]);
        $this->assertDatabaseMissing('email_deliveries',['event'=>'job.proposal.decision']);
        $notice=EmailDelivery::query()->where('event','job.proposal.shortlisted')->sole();
        $this->assertTrue(CollaborationEmails::stillApplies($notice,$freelancer));
        $this->assertFalse(CollaborationEmails::stillApplies($notice,$client));
        $this->assertFalse(CollaborationEmails::stillApplies($submitted,$freelancer));
        $this->assertStringNotContainsString('Private proposal',json_encode($notice->context));
        $this->patch(route('jobs.proposals.decide',$proposal),['decision'=>'shortlisted'])->assertConflict();
        $this->assertDatabaseCount('email_deliveries',2);
        Mail::assertNothingSent();
    }

    public function test_legacy_fallback_and_restricted_preview_routes(): void
    {
        Mail::fake();
        $client=$this->user('customer');$freelancer=$this->user('freelancer');
        $proposal=$this->proposal($client,$freelancer);
        EmailTemplate::query()->create(['event'=>'job.proposal.decision','enabled'=>true]);
        $this->actingAs($client)->patch(route('jobs.proposals.decide',$proposal),['decision'=>'declined'])->assertRedirect();
        $this->assertDatabaseHas('email_deliveries',['event'=>'job.proposal.decision','user_id'=>$freelancer->id]);
        $this->assertDatabaseMissing('email_deliveries',['event'=>'job.proposal.declined']);
        $this->assertSame('/my-proposals',EmailActionLinks::previewPath('job.proposal.submitted'));
        $this->assertNull(EmailActionLinks::resolve('job.proposal.shortlisted','/account'));
        $this->assertNull(EmailActionLinks::resolve('contract.customer_message','/my-proposals'));
        $this->assertSame('/contracts',EmailActionLinks::previewPath('contract.milestone.accepted'));
        Mail::assertNothingSent();
    }

    public function test_directional_inquiry_notices_keep_private_content_out_and_preserve_in_app_events(): void
    {
        Mail::fake();
        $client=$this->user('customer');$creator=$this->user('freelancer');$outsider=$this->user('customer');
        $category=MarketplaceCategory::query()->create(['type'=>'service','name'=>'Fixture service','is_active'=>true,'created_by'=>$creator->id]);
        $listing=MarketplaceListing::query()->create(['user_id'=>$creator->id,'type'=>'service','title'=>'Synthetic service fixture','description'=>str_repeat('Fixture service details. ',5),'category_id'=>$category->id,'currency'=>'USD','status'=>'published']);
        foreach (['inquiry.received','inquiry.replied','inquiry.customer_message','inquiry.freelancer_message'] as $event) {
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        }
        $this->actingAs($client)->post(route('inquiries.store',$listing),['subject'=>'Synthetic private inquiry','body'=>str_repeat('Private inquiry payload. ',3)])->assertRedirect();
        $inquiry=ServiceInquiry::query()->sole();
        $this->actingAs($creator)->post(route('inquiries.reply',$inquiry),['body'=>'Private creator reply'])->assertRedirect();
        $this->actingAs($outsider)->post(route('inquiries.reply',$inquiry),['body'=>'Not authorized'])->assertNotFound();
        $this->assertDatabaseCount('email_deliveries',2);
        $this->assertDatabaseCount('account_notifications',2);
        $this->assertDatabaseHas('account_notifications',['event'=>'inquiry.received','user_id'=>$creator->id]);
        $this->assertDatabaseHas('account_notifications',['event'=>'inquiry.replied','user_id'=>$client->id]);
        foreach (['inquiry.customer_message'=>$creator,'inquiry.freelancer_message'=>$client] as $event=>$recipient) {
            $delivery=EmailDelivery::query()->where('event',$event)->sole();
            $this->assertTrue(CollaborationEmails::stillApplies($delivery,$recipient));
            $this->assertFalse(CollaborationEmails::stillApplies($delivery,$outsider));
            $this->assertStringNotContainsString('Private inquiry payload',json_encode($delivery->context));
            $this->assertStringNotContainsString('Private creator reply',json_encode($delivery->context));
            $this->assertSame('/inquiries/'.$inquiry->id,$delivery->context['target_path']);
        }
        Mail::assertNothingSent();
    }

    public function test_contract_chat_and_milestone_decisions_use_one_recipient_and_current_source(): void
    {
        Mail::fake();
        $client=$this->user('customer');$freelancer=$this->user('freelancer');$outsider=$this->user('customer');
        $proposal=$this->proposal($client,$freelancer);
        $proposal->update(['status'=>'shortlisted']);
        $contract=FreelanceContract::query()->create(['job_proposal_id'=>$proposal->id,'client_id'=>$client->id,'freelancer_id'=>$freelancer->id,'title'=>'Synthetic contract','scope'=>str_repeat('Fixture scope. ',8),'terms'=>str_repeat('Fixture terms. ',8),'currency'=>'USD','agreed_budget'=>'100.00','status'=>'active']);
        foreach (['contract.message.received','contract.customer_message','contract.freelancer_message','contract.milestone.reviewed','contract.milestone.accepted','contract.milestone.revision_requested'] as $event) {
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        }
        $this->actingAs($client)->post(route('contracts.messages.store',$contract),['body'=>'Private customer payload'])->assertRedirect();
        $this->actingAs($freelancer)->post(route('contracts.messages.store',$contract),['body'=>'Private freelancer payload'])->assertRedirect();
        $this->actingAs($outsider)->post(route('contracts.messages.store',$contract),['body'=>'Not authorized'])->assertNotFound();
        foreach (['contract.customer_message'=>$freelancer,'contract.freelancer_message'=>$client] as $event=>$recipient) {
            $delivery=EmailDelivery::query()->where('event',$event)->sole();
            $this->assertTrue(CollaborationEmails::stillApplies($delivery,$recipient));
            $this->assertFalse(CollaborationEmails::stillApplies($delivery,$outsider));
            $this->assertStringNotContainsString('Private customer payload',json_encode($delivery->context));
            $this->assertStringNotContainsString('Private freelancer payload',json_encode($delivery->context));
        }
        $milestone=ContractMilestone::query()->create(['freelance_contract_id'=>$contract->id,'sequence'=>1,'title'=>'Synthetic milestone','description'=>str_repeat('Fixture milestone. ',3),'amount'=>'100.00','status'=>'submitted']);
        $submission=fn()=>MilestoneSubmission::query()->create(['contract_milestone_id'=>$milestone->id,'submitted_by'=>$freelancer->id,'delivery_notes'=>str_repeat('Private delivery notes. ',3),'created_at'=>now()]);
        $submission();
        $this->actingAs($client)->post(route('contracts.milestones.review',$milestone),['decision'=>'revision_requested','feedback'=>'Private review feedback fixture'])->assertRedirect();
        $revision=EmailDelivery::query()->where('event','contract.milestone.revision_requested')->sole();
        $this->assertTrue(CollaborationEmails::stillApplies($revision,$freelancer));
        $this->assertFalse(CollaborationEmails::stillApplies($revision,$client));
        $this->assertStringNotContainsString('Private review feedback',json_encode($revision->context));
        $this->assertSame('revision_requested',$milestone->fresh()->status);
        $this->post(route('contracts.milestones.review',$milestone),['decision'=>'accepted','feedback'=>'Synthetic premature decision'])->assertConflict();
        $this->actingAs($freelancer)->post(route('contracts.milestones.deliver',$milestone),['delivery_notes'=>str_repeat('Private revised delivery notes. ',3)])->assertRedirect();
        $this->assertSame('submitted',$milestone->fresh()->status);
        $this->assertSame(2,$milestone->submissions()->count());
        $this->assertFalse(CollaborationEmails::stillApplies($revision,$freelancer));
        $this->actingAs($client)->post(route('contracts.milestones.review',$milestone),['decision'=>'accepted','feedback'=>'Synthetic accepted feedback'])->assertRedirect();
        $accepted=EmailDelivery::query()->where('event','contract.milestone.accepted')->sole();
        $this->assertTrue(CollaborationEmails::stillApplies($accepted,$freelancer));
        $this->assertDatabaseMissing('email_deliveries',['event'=>'contract.message.received']);
        $this->assertDatabaseMissing('email_deliveries',['event'=>'contract.milestone.reviewed']);
        $this->assertDatabaseCount('email_deliveries',4);
        $this->assertDatabaseHas('account_notifications',['event'=>'contract.milestone.submitted','user_id'=>$client->id]);
        $this->assertDatabaseCount('account_notifications',5);
        Mail::assertNothingSent();
    }
}
