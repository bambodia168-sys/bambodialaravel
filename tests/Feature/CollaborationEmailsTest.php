<?php

namespace Tests\Feature;

use App\Models\{EmailDelivery, EmailTemplate, JobProposal, MarketplaceJob, User};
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
}
