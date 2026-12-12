<?php

namespace Tests\Feature;

use App\Models\{EmailDelivery, EmailTemplate, SupportTicket, User};
use App\Support\{EmailActionLinks, EmailOutbox, EmailTemplates, SupportConversationEmails};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SupportConversationEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role): User
    {
        $user=User::query()->create(['name'=>'Synthetic '.$role,'email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>$role]);
        $user->forceFill(['email_verified_at'=>now()])->save();
        return $user;
    }

    public function test_ticket_receipt_is_default_off_and_uses_only_owned_source(): void
    {
        Mail::fake();
        $owner=$this->member('customer');$other=$this->member('customer');
        foreach (SupportConversationEmails::EVENTS as $event) {
            $this->assertSame('connected',EmailTemplates::defaults($event)['connection']);
            $this->assertFalse(EmailOutbox::template($event)['enabled']);
        }
        $this->actingAs($owner)->post('/account/support-tickets',['subject'=>'Private synthetic subject one','message'=>'<p>Private synthetic support body one.</p>'])->assertRedirect();
        $this->assertDatabaseCount('email_deliveries',0);
        EmailTemplate::query()->create(['event'=>'support.created','enabled'=>true]);
        $this->post('/account/support-tickets',['subject'=>'Private synthetic subject two','message'=>'<p>Private synthetic support body two.</p>'])->assertRedirect();
        $ticket=SupportTicket::query()->latest('id')->firstOrFail();
        $delivery=EmailDelivery::query()->sole();
        $this->assertSame('support.created',$delivery->event);
        $this->assertTrue(SupportConversationEmails::stillApplies($delivery,$owner));
        $this->assertFalse(SupportConversationEmails::stillApplies($delivery,$other));
        $this->assertStringNotContainsString('Private synthetic',json_encode($delivery->context));
        SupportConversationEmails::ticketCreated($ticket,$owner);
        $this->assertDatabaseCount('email_deliveries',1);
        $this->delete('/account/support-tickets/'.$ticket->public_id)->assertRedirect();
        $this->assertFalse(SupportConversationEmails::stillApplies($delivery,$owner));
        Mail::assertNothingSent();
    }

    public function test_directional_replies_preserve_tray_and_legacy_fallback_and_revalidate_access(): void
    {
        Mail::fake();
        $owner=$this->member('customer');$agent=$this->member('staff');$other=$this->member('customer');
        $ticket=SupportTicket::query()->create(['user_id'=>$owner->id,'assigned_to'=>$agent->id,'subject'=>'Private synthetic subject','status'=>'open']);
        $ticket->messages()->create(['user_id'=>$owner->id,'body'=>'<p>Private initial message.</p>']);
        foreach (['support.replied','support.customer_reply','support.staff_reply'] as $event) {
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        }
        $this->actingAs($other)->post('/account/support-tickets/'.$ticket->public_id.'/reply',['message'=>'<p>Unauthorized response.</p>'])->assertNotFound();
        $this->assertDatabaseCount('email_deliveries',0);
        $this->actingAs($owner)->post('/account/support-tickets/'.$ticket->public_id.'/reply',['message'=>'<p>Private customer reply.</p>'])->assertRedirect();
        $customer=EmailDelivery::query()->where('event','support.customer_reply')->sole();
        $this->assertTrue(SupportConversationEmails::stillApplies($customer,$agent));
        $this->assertFalse(SupportConversationEmails::stillApplies($customer,$other));
        $this->actingAs($agent)->post('/dashboard/support-center/'.$ticket->public_id.'/reply',['message'=>'<p>Private staff reply.</p>','status'=>'pending'])->assertRedirect();
        $staff=EmailDelivery::query()->where('event','support.staff_reply')->sole();
        $this->assertTrue(SupportConversationEmails::stillApplies($staff,$owner));
        $this->assertFalse(SupportConversationEmails::stillApplies($staff,$agent));
        foreach ([$customer,$staff] as $delivery) {
            $this->assertStringNotContainsString('Private',json_encode($delivery->context));
        }
        $this->assertDatabaseCount('email_deliveries',2);
        $this->assertDatabaseHas('account_notifications',['user_id'=>$owner->id,'event'=>'support.replied']);
        $this->assertDatabaseHas('account_notifications',['user_id'=>$agent->id,'event'=>'support.replied']);
        $this->assertSame('/dashboard/support-center',EmailActionLinks::previewPath('support.customer_reply'));
        $this->assertNull(EmailActionLinks::resolve('support.customer_reply','/account'));
        $ticket->update(['assigned_to'=>null]);
        $this->assertFalse(SupportConversationEmails::stillApplies($customer,$agent));
        $ticket->update(['assigned_to'=>$agent->id]);
        DB::table('user_permission_overrides')->insert(['user_id'=>$agent->id,'permission'=>'support_center','allowed'=>false]);
        $this->assertFalse(SupportConversationEmails::stillApplies($customer,$agent->fresh()));
        $this->assertFalse(SupportConversationEmails::stillApplies($staff,$owner));
        EmailTemplate::query()->findOrFail('support.customer_reply')->update(['enabled'=>false]);
        $this->actingAs($owner)->post('/account/support-tickets/'.$ticket->public_id.'/reply',['message'=>'<p>Private fallback reply.</p>'])->assertRedirect();
        $legacy=EmailDelivery::query()->where('event','support.replied')->sole();
        $this->assertArrayNotHasKey('source_id',$legacy->context);
        $this->assertDatabaseCount('email_deliveries',3);
        Mail::assertNothingSent();
    }
}
