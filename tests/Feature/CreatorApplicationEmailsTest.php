<?php

namespace Tests\Feature;

use App\Models\CreatorApplication;
use App\Models\EmailDelivery;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Support\CreatorApplicationEmails;
use App\Support\EmailOutbox;
use App\Support\EmailTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CreatorApplicationEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $u=User::query()->create(['name'=>'Synthetic '.$role,'email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>$role]);
        $u->forceFill(['email_verified_at'=>now()])->save();
        return $u;
    }

    private function details(): array
    {
        return ['specialization'=>'Design fixtures','experience'=>str_repeat('Synthetic private portfolio information. ',3),'portfolio_url'=>'https://example.test/private'];
    }

    private function enable(): void
    {
        foreach (CreatorApplicationEmails::EVENTS as $event) {
            $this->assertFalse(EmailTemplates::defaults($event)['enabled']);
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        }
    }

    public function test_default_off_and_unsupported_resume_and_freelancer_workflows_stay_inert(): void
    {
        Mail::fake();
        $buyer=$this->user('customer');
        $this->actingAs($buyer)->post(route('creator.apply.store'),$this->details())->assertRedirect();
        $app=CreatorApplication::query()->sole();
        $this->actingAs($this->user('admin'))->patch(route('dashboard.creator-applications.decide',$app),['decision'=>'approved'])->assertRedirect();
        $this->assertSame('freelancer',$buyer->fresh()->role);
        foreach (['freelancer.application.submitted','freelancer.application.approved','freelancer.application.rejected','freelancer.resume.submitted','freelancer.resume.approved','freelancer.resume.rejected'] as $event) {
            $this->assertSame('not_connected',EmailTemplates::defaults($event)['connection']);
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
            $this->assertNull(EmailOutbox::queue($event,$buyer->id,'fixture',[],'/account'));
        }
        $this->actingAs($buyer->fresh())->patch(route('resume.update'),['headline'=>'Synthetic resume headline','summary'=>str_repeat('Summary fixture. ',4),'experience'=>str_repeat('Experience fixture. ',4),'skills'=>'Design','is_visible'=>true])->assertRedirect();
        $this->assertDatabaseCount('email_deliveries',0);
        Mail::assertNothingSent();
    }

    public function test_authorized_recipient_scope_resubmission_and_stale_delivery_rejection(): void
    {
        Mail::fake();
        $buyer=$this->user('customer');$admin=$this->user('admin');$super=$this->user('super_admin');$staff=$this->user('staff');
        $inactive=$this->user('admin');$inactive->update(['account_status'=>'suspended']);
        $this->enable();
        $this->actingAs($buyer)->post(route('creator.apply.store'),$this->details())->assertRedirect();
        $app=CreatorApplication::query()->sole();
        $this->assertDatabaseCount('email_deliveries',3);
        $submission=EmailDelivery::query()->where('event',CreatorApplicationEmails::EVENTS[0])->sole();
        $review=EmailDelivery::query()->where('event',CreatorApplicationEmails::EVENTS[1])->where('user_id',$admin->id)->sole();
        $this->assertTrue(CreatorApplicationEmails::stillApplies($submission,$buyer));
        $this->assertTrue(CreatorApplicationEmails::stillApplies($review,$admin));
        $this->assertFalse(CreatorApplicationEmails::stillApplies($review,$staff));
        $this->assertFalse(CreatorApplicationEmails::stillApplies($review,$super));
        $this->assertDatabaseMissing('email_deliveries',['user_id'=>$staff->id]);
        $this->assertDatabaseMissing('email_deliveries',['user_id'=>$inactive->id]);
        $this->assertStringNotContainsString('private portfolio',json_encode($submission->context));
        $this->post(route('creator.apply.store'),$this->details())->assertConflict();
        $this->assertDatabaseCount('email_deliveries',3);
        $this->actingAs($admin)->patch(route('dashboard.creator-applications.decide',$app),['decision'=>'rejected','review_note'=>'Private review note'])->assertRedirect();
        $rejected=EmailDelivery::query()->where('event',CreatorApplicationEmails::EVENTS[3])->sole();
        $this->assertTrue(CreatorApplicationEmails::stillApplies($rejected,$buyer));
        $this->assertStringNotContainsString('Private review note',json_encode($rejected->context));
        $this->assertFalse(CreatorApplicationEmails::stillApplies($review,$admin));
        $this->actingAs($buyer)->post(route('creator.apply.store'),$this->details())->assertRedirect();
        $this->assertFalse(CreatorApplicationEmails::stillApplies($rejected,$buyer));
        $this->assertFalse(CreatorApplicationEmails::stillApplies($submission,$buyer));
        $this->assertSame(2,EmailDelivery::query()->where('event',CreatorApplicationEmails::EVENTS[0])->count());
        $this->actingAs($admin)->patch(route('dashboard.creator-applications.decide',$app),['decision'=>'approved'])->assertRedirect();
        $approved=EmailDelivery::query()->where('event',CreatorApplicationEmails::EVENTS[2])->sole();
        $this->assertTrue(CreatorApplicationEmails::stillApplies($approved,$buyer->fresh()));
        $this->assertSame('freelancer',$buyer->fresh()->role);
        $this->patch(route('dashboard.creator-applications.decide',$app),['decision'=>'approved'])->assertConflict();
        $this->assertDatabaseCount('email_deliveries',8);
        Mail::assertNothingSent();
    }
}
