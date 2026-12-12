<?php

namespace Tests\Feature;

use App\Models\{EmailDelivery, EmailTemplate, User};
use App\Support\{EmailActionLinks, EmailOutbox, EmailTemplates, IdentityReviewEmails};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class IdentityReviewEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role): User
    {
        $user = User::query()->create(['name'=>'Synthetic '.$role,'email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>$role]);
        $user->forceFill(['email_verified_at'=>now()])->save();
        return $user;
    }

    private function verify(User $target)
    {
        return $this->post(route('dashboard.account-verifications.verify',$target), [
            'method'=>'document_review', 'note'=>'Private synthetic reviewer note; never include in mail.', 'confirmation'=>'VERIFY',
        ]);
    }

    private function revoke(User $target)
    {
        return $this->post(route('dashboard.account-verifications.revoke',$target), [
            'note'=>'Private synthetic revocation reason.', 'confirmation'=>'REVOKE',
        ]);
    }

    public function test_defaults_and_unsupported_document_and_staff_approval_workflows_remain_inert(): void
    {
        Mail::fake();
        $admin=$this->member('admin');$target=$this->member('customer');
        foreach (IdentityReviewEmails::EVENTS as $event) {
            $this->assertSame('connected',EmailTemplates::defaults($event)['connection']);
            $this->assertFalse(EmailTemplates::defaults($event)['enabled']);
            $this->assertNull(EmailOutbox::queue($event,$target->id,'fixture',[],'/account'));
        }
        foreach (['account.kyc.requested','account.kyc.submitted','account.kyc.review_requested','account.kyc.additional_documents','account.kyc.approved','account.kyc.rejected','staff.approval.requested','staff.approved','staff.rejected','admin.approval.requested'] as $event) {
            $this->assertSame('not_connected',EmailTemplates::defaults($event)['connection']);
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
            $this->assertFalse(EmailOutbox::template($event)['enabled']);
            $this->assertNull(EmailOutbox::queue($event,$target->id,'fixture',[],'/account'));
        }
        // Preserve the existing enabled legacy decision template when both
        // specialized identity templates are disabled.
        $this->assertTrue(EmailTemplates::defaults('account.profile_verified')['enabled']);
        $this->assertTrue(EmailOutbox::template('account.profile_verified')['enabled']);
        $this->actingAs($admin);
        $this->verify($target)->assertRedirect();
        $this->assertSame('verified',$target->fresh()->account_review_status);
        $this->assertDatabaseCount('email_deliveries',1);
        $this->assertDatabaseHas('email_deliveries',['event'=>'account.profile_verified','user_id'=>$target->id]);
        $this->revoke($target)->assertRedirect();
        $this->assertSame('revoked',$target->fresh()->account_review_status);
        $this->assertDatabaseCount('email_deliveries',2);
        $this->assertSame(2,EmailDelivery::query()->where('event','account.profile_verified')->where('user_id',$target->id)->count());
        foreach (IdentityReviewEmails::EVENTS as $event) {
            $this->assertDatabaseMissing('email_deliveries',['event'=>$event]);
        }
        foreach (EmailDelivery::query()->get() as $delivery) {
            $this->assertArrayNotHasKey('source_id',$delivery->context);
            $this->assertStringNotContainsString('Private synthetic',json_encode($delivery->context));
        }
        // An administrator's explicit legacy disable must also remain effective.
        EmailTemplate::query()->create(['event'=>'account.profile_verified','enabled'=>false]);
        $this->verify($target)->assertRedirect();
        $this->assertSame('verified',$target->fresh()->account_review_status);
        $this->assertDatabaseCount('email_deliveries',2);
        Mail::assertNothingSent();
    }

    public function test_specialization_privacy_latest_review_binding_and_legacy_fallback(): void
    {
        Mail::fake();
        $admin=$this->member('admin');$target=$this->member('customer');$outsider=$this->member('customer');
        foreach (['account.profile_verified',...IdentityReviewEmails::EVENTS] as $event) {
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        }
        $this->actingAs($outsider);
        $this->verify($target)->assertForbidden();
        $this->assertDatabaseCount('email_deliveries',0);
        $this->actingAs($admin);
        $this->verify($target)->assertRedirect();
        $verified=EmailDelivery::query()->sole();
        $this->assertSame('account.identity.verified',$verified->event);
        $this->assertTrue(IdentityReviewEmails::stillApplies($verified,$target->fresh()));
        $this->assertFalse(IdentityReviewEmails::stillApplies($verified,$outsider));
        $this->assertStringNotContainsString('Private synthetic',json_encode($verified->context));
        $this->assertArrayNotHasKey('method',$verified->context);
        $this->verify($target)->assertConflict();
        $this->assertDatabaseCount('email_deliveries',1);
        $this->revoke($target)->assertRedirect();
        $revoked=EmailDelivery::query()->where('event','account.identity.revoked')->sole();
        $this->assertTrue(IdentityReviewEmails::stillApplies($revoked,$target->fresh()));
        $this->assertFalse(IdentityReviewEmails::stillApplies($verified,$target->fresh()));
        $this->assertStringNotContainsString('Private synthetic',json_encode($revoked->context));
        $this->verify($target)->assertRedirect();
        $this->assertFalse(IdentityReviewEmails::stillApplies($verified,$target->fresh()));
        $this->assertFalse(IdentityReviewEmails::stillApplies($revoked,$target->fresh()));
        $latest=EmailDelivery::query()->latest('id')->firstOrFail();
        $this->assertTrue(IdentityReviewEmails::stillApplies($latest,$target->fresh()));
        $this->assertFalse(IdentityReviewEmails::stillApplies($latest,$target->fresh()->forceFill(['email_verified_at'=>null])));
        $this->assertSame('/account',EmailActionLinks::previewPath('account.identity.verified'));
        $this->assertSame('/account',EmailActionLinks::previewPath('account.identity.revoked'));
        EmailTemplate::query()->findOrFail('account.identity.revoked')->update(['enabled'=>false]);
        $this->revoke($target)->assertRedirect();
        $fallback=EmailDelivery::query()->where('event','account.profile_verified')->sole();
        $this->assertArrayNotHasKey('source_id',$fallback->context);
        $this->assertStringNotContainsString('Private synthetic',json_encode($fallback->context));
        $this->assertDatabaseCount('email_deliveries',4);
        $this->assertSame(4,DB::table('user_account_review_events')->where('user_id',$target->id)->count());
        Mail::assertNothingSent();
    }
}
