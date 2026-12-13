<?php

namespace Tests\Feature;

use App\Models\{EmailDelivery, EmailTemplate, SupportTicket, User};
use App\Support\{EmailActionLinks, EmailOutbox, EmailTemplates, SupportTransitionEmails};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SupportTransitionEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role): User
    {
        $user=User::query()->create(['name'=>'Synthetic '.$role,'email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>$role]);
        $user->forceFill(['email_verified_at'=>now()])->save();
        return $user;
    }

    private function ticket(User $owner): SupportTicket
    {
        $ticket=SupportTicket::query()->create(['user_id'=>$owner->id,'subject'=>'Private synthetic subject','status'=>'open']);
        $ticket->messages()->create(['user_id'=>$owner->id,'body'=>'<p>Private synthetic body.</p>']);
        return $ticket;
    }

    private function change(SupportTicket $ticket,string $status)
    {
        return $this->patch('/dashboard/support-center/'.$ticket->public_id.'/status',['status'=>$status]);
    }

    private function assign(SupportTicket $ticket,?int $id)
    {
        return $this->patch('/dashboard/support-center/'.$ticket->public_id.'/assign',['assigned_to'=>$id]);
    }

    public function test_default_off_and_legacy_status_fallback(): void
    {
        Mail::fake();
        $owner=$this->member('customer');$staff=$this->member('staff');$ticket=$this->ticket($owner);
        foreach (SupportTransitionEmails::EVENTS as $event) {
            $this->assertSame('connected',EmailTemplates::defaults($event)['connection']);
            $this->assertFalse(EmailOutbox::template($event)['enabled']);
        }
        EmailTemplate::query()->create(['event'=>'support.status_changed','enabled'=>true]);
        $this->actingAs($staff);
        $this->assign($ticket,$staff->id)->assertRedirect();
        $this->change($ticket,'pending')->assertRedirect();
        $this->assertDatabaseCount('email_deliveries',2);
        $this->assertSame(2,EmailDelivery::query()->where('event','support.status_changed')->where('user_id',$owner->id)->count());
        $this->assertDatabaseCount('account_notifications',2);
        $this->change($ticket,'pending')->assertRedirect();
        $this->assertDatabaseCount('email_deliveries',2);
        Mail::assertNothingSent();
    }

    public function test_assignment_cycles_and_capability_revalidation(): void
    {
        Mail::fake();
        $owner=$this->member('customer');$staff=$this->member('staff');$other=$this->member('admin');$ticket=$this->ticket($owner);
        EmailTemplate::query()->create(['event'=>'support.assigned','enabled'=>true]);
        EmailTemplate::query()->create(['event'=>'support.status_changed','enabled'=>false]);
        $this->actingAs($owner);$this->assign($ticket,$staff->id)->assertForbidden();
        $this->actingAs($staff);$this->assign($ticket,$staff->id)->assertRedirect();
        $first=EmailDelivery::query()->sole();
        $this->assertTrue(SupportTransitionEmails::stillApplies($first,$staff));
        $this->assertFalse(SupportTransitionEmails::stillApplies($first,$owner));
        $this->assign($ticket,$staff->id)->assertRedirect();
        $this->assertDatabaseCount('email_deliveries',1);
        $first->update(['status'=>'failed']);
        $this->assign($ticket,$other->id)->assertRedirect();
        $this->assertSame('skipped',$first->fresh()->status);
        $this->assertFalse($first->fresh()->retryFailed());
        $second=EmailDelivery::query()->latest('id')->firstOrFail();
        $this->assign($ticket,$staff->id)->assertRedirect();
        $third=EmailDelivery::query()->latest('id')->firstOrFail();
        $this->assertSame('skipped',$second->fresh()->status);
        $this->assertFalse(SupportTransitionEmails::stillApplies($first,$staff));
        $this->assertTrue(SupportTransitionEmails::stillApplies($third,$staff));
        DB::table('user_permission_overrides')->insert(['user_id'=>$staff->id,'permission'=>'support_center','allowed'=>false]);
        $this->assertFalse(SupportTransitionEmails::stillApplies($third,$staff->fresh()));
        $this->actingAs($other);$this->assign($ticket,null)->assertRedirect();
        $this->assertSame('skipped',$third->fresh()->status);
        $this->assertSame('/dashboard/support-center',EmailActionLinks::previewPath('support.assigned'));
        $this->assertNull(EmailActionLinks::resolve('support.assigned','/account'));
        Mail::assertNothingSent();
    }

    public function test_status_cycles_reply_precedence_and_owner_reopening(): void
    {
        Mail::fake();
        $owner=$this->member('customer');$staff=$this->member('admin');$ticket=$this->ticket($owner);
        foreach ([...SupportTransitionEmails::STATUS_EVENTS,'support.staff_reply'] as $event) EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        EmailTemplate::query()->create(['event'=>'support.status_changed','enabled'=>false]);
        $this->actingAs($staff);
        $this->change($ticket,'pending')->assertRedirect();
        $first=EmailDelivery::query()->sole();
        $this->assertTrue(SupportTransitionEmails::stillApplies($first,$owner));
        $this->change($ticket,'in_progress')->assertRedirect();
        $this->change($ticket,'pending')->assertRedirect();
        $this->assertSame('skipped',$first->fresh()->status);
        $this->assertFalse(SupportTransitionEmails::stillApplies($first,$owner));
        $this->post('/dashboard/support-center/'.$ticket->public_id.'/reply',['message'=>'<p>Private synthetic reply.</p>','status'=>'resolved'])->assertRedirect();
        $resolved=EmailDelivery::query()->where('event','support.resolved')->sole();
        $this->assertTrue(SupportTransitionEmails::stillApplies($resolved,$owner));
        $this->assertDatabaseMissing('email_deliveries',['event'=>'support.staff_reply']);
        $this->assertStringNotContainsString('Private synthetic',json_encode($resolved->context));
        $this->actingAs($owner)->post('/account/support-tickets/'.$ticket->public_id.'/reply',['message'=>'<p>Private synthetic reopening.</p>'])->assertRedirect();
        $reopened=EmailDelivery::query()->where('event','support.reopened')->sole();
        $this->assertSame('skipped',$resolved->fresh()->status);
        $this->assertTrue(SupportTransitionEmails::stillApplies($reopened,$owner));
        $this->actingAs($staff);$this->change($ticket,'closed')->assertRedirect();
        $closed=EmailDelivery::query()->where('event','support.closed')->sole();
        $this->assertSame('skipped',$reopened->fresh()->status);
        $this->assertTrue(SupportTransitionEmails::stillApplies($closed,$owner));
        $this->assertFalse(SupportTransitionEmails::stillApplies($closed,$staff));
        EmailTemplate::query()->findOrFail('support.reopened')->update(['enabled'=>false]);
        $this->change($ticket,'open')->assertRedirect();
        $this->assertSame('skipped',$closed->fresh()->status);
        $this->assertSame(6,EmailDelivery::query()->count());
        $this->assertSame('/support-center/tickets',EmailActionLinks::previewPath('support.closed'));
        $this->assertNull(EmailActionLinks::resolve('support.closed','/dashboard/support-center'));
        Mail::assertNothingSent();
    }
}
