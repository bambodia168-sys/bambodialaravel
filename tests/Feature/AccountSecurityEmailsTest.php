<?php

namespace Tests\Feature;

use App\Models\{AuditEvent, EmailDelivery, EmailTemplate, User};
use App\Support\{AccountSecurityEmails, EmailActionLinks, EmailOutbox, EmailTemplates};
use App\Support\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Mail, Notification, Password};
use Illuminate\Support\Str;
use Tests\TestCase;

final class AccountSecurityEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        $user = User::query()->create(['name'=>'Synthetic member','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'customer']);
        $user->forceFill(['email_verified_at'=>now()->subMinute()])->save();
        return $user;
    }

    public function test_security_source_deduplication_and_verified_mailbox_binding(): void
    {
        Mail::fake();
        $user=$this->member(); $other=$this->member();
        foreach (AccountSecurityEmails::AUDIT_EVENTS as $source=>$event) {
            $this->assertSame('connected',EmailTemplates::defaults($event)['connection']);
            $this->assertFalse(EmailOutbox::template($event)['enabled']);
            $audit=AuditEvent::record($source,$user);
            $this->assertFalse(AccountSecurityEmails::queue($audit,$user));
            EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
            $this->assertFalse(AccountSecurityEmails::queue($audit,$other));
            $this->assertTrue(AccountSecurityEmails::queue($audit,$user));
            $this->assertTrue(AccountSecurityEmails::queue($audit,$user));
            $delivery=EmailDelivery::query()->where('event',$event)->sole();
            $this->assertTrue(AccountSecurityEmails::stillApplies($delivery,$user));
            $this->assertFalse(AccountSecurityEmails::stillApplies($delivery,$other));
            $this->assertSame(['source_id','snapshot','target_path'],array_keys($delivery->context));
            $this->assertStringNotContainsString($user->email,json_encode($delivery->context));
            $this->assertSame('/account/security',EmailActionLinks::previewPath($event));
            $this->assertNull(EmailActionLinks::resolve($event,'/account'));
        }
        $this->assertDatabaseCount('email_deliveries',5);
        $delivery=EmailDelivery::query()->firstOrFail();
        $user->forceFill(['email'=>Str::uuid().'@example.test','email_verified_at'=>now()])->save();
        $this->assertFalse(AccountSecurityEmails::stillApplies($delivery,$user));
        $this->assertFalse(AccountSecurityEmails::queue(AuditEvent::query()->findOrFail($delivery->context['source_id']),$user));
        Mail::assertNothingSent();
    }

    public function test_native_password_broker_completion_only_notifies_after_valid_token(): void
    {
        Mail::fake(); Notification::fake();
        $user=$this->member();
        EmailTemplate::query()->create(['event'=>'account.password.changed','enabled'=>true]);
        $this->post('/reset-password',['token'=>'invalid','email'=>$user->email,'password'=>'NewFixtureOnly123!','password_confirmation'=>'NewFixtureOnly123!'])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('audit_events',['event'=>'auth.password.reset.completed']);
        $this->assertDatabaseCount('email_deliveries',0);
        $token=Password::broker()->createToken($user);
        $this->post('/reset-password',['token'=>$token,'email'=>$user->email,'password'=>'NewFixtureOnly123!','password_confirmation'=>'NewFixtureOnly123!'])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('NewFixtureOnly123!',$user->fresh()->password));
        $this->assertFalse(Password::broker()->tokenExists($user,$token));
        $delivery=EmailDelivery::query()->where('event','account.password.changed')->sole();
        $this->assertTrue(AccountSecurityEmails::stillApplies($delivery,$user->fresh()));
        $this->assertStringNotContainsString($token,json_encode($delivery->context));
        $this->assertStringNotContainsString('NewFixtureOnly123!',json_encode($delivery->context));
        $this->post('/reset-password',['token'=>$token,'email'=>$user->email,'password'=>'AnotherFixture123!','password_confirmation'=>'AnotherFixture123!'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('email_deliveries',1);
        Mail::assertNothingSent(); Notification::assertNothingSent();
    }

    public function test_two_factor_specialization_preserves_legacy_fallback(): void
    {
        Mail::fake();
        $user=$this->member();
        EmailTemplate::query()->create(['event'=>'account.two_factor_changed','enabled'=>true]);
        EmailTemplate::query()->create(['event'=>'account.two_factor.enabled','enabled'=>true]);
        $this->actingAs($user)->post('/account/security/two-factor/begin',['current_password'=>'FixtureOnly123!'])->assertRedirect();
        $secret=session('twofactor.enroll_secret');
        $this->assertIsString($secret);
        $this->post('/account/security/two-factor/enable',['code'=>Totp::code($secret,intdiv(now()->timestamp,30))])->assertRedirect();
        $delivery=EmailDelivery::query()->where('event','account.two_factor.enabled')->sole();
        $this->assertTrue(AccountSecurityEmails::stillApplies($delivery,$user->fresh()));
        $this->assertDatabaseMissing('email_deliveries',['event'=>'account.two_factor_changed']);
        $this->assertStringNotContainsString($secret,json_encode($delivery->context));
        $this->post('/account/security/two-factor/disable',['current_password'=>'wrong','code'=>'000000'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseCount('email_deliveries',1);
        $this->post('/account/security/two-factor/disable',['current_password'=>'FixtureOnly123!','code'=>Totp::code($secret,intdiv(now()->timestamp,30))])->assertRedirect();
        $this->assertDatabaseMissing('user_two_factors',['user_id'=>$user->id]);
        $this->assertDatabaseHas('email_deliveries',['event'=>'account.two_factor_changed','user_id'=>$user->id]);
        $this->assertDatabaseMissing('email_deliveries',['event'=>'account.two_factor.disabled']);
        $this->assertDatabaseCount('email_deliveries',2);
        Mail::assertNothingSent();
    }
}
