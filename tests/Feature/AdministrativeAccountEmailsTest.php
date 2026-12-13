<?php

namespace Tests\Feature;

use App\Mail\PlatformEmail;
use App\Models\{EmailDelivery, EmailTemplate, User};
use App\Support\{AccountSecurityEmails, AdministrativeAccountEmails, EmailActionLinks, EmailOutbox, EmailTemplates};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Mail};
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdministrativeAccountEmailsTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $role='customer'): User
    {
        $user=User::query()->create(['name'=>'Synthetic '.$role,'email'=>Str::uuid().'@example.test',
            'password'=>'FixtureOnly123!','role'=>$role,'locale'=>'en']);
        $user->forceFill(['email_verified_at'=>now()->subMinute()])->save();
        return $user;
    }

    private function updateMember(User $user,array $changes=[])
    {
        return $this->patch(route('dashboard.users.update',$user),array_merge([
            'name'=>$user->name,'email'=>$user->email,'role'=>$user->role,'locale'=>'en',
            'account_status'=>$user->fresh()->account_status,
        ],$changes));
    }

    public function test_status_cycles_preserve_legacy_and_reject_old_sources(): void
    {
        Mail::fake();
        $admin=$this->member('super_admin'); $user=$this->member();
        foreach (AdministrativeAccountEmails::STATUS_EVENTS as $event) {
            $this->assertSame('connected',EmailTemplates::defaults($event)['connection']);
            $this->assertFalse(EmailOutbox::template($event)['enabled']);
        }
        EmailTemplate::query()->create(['event'=>'account.details_changed','enabled'=>true]);
        $this->actingAs($admin);
        $this->updateMember($user,['account_status'=>'suspended'])->assertRedirect();
        $this->assertDatabaseHas('email_deliveries',['event'=>'account.details_changed','user_id'=>$user->id]);
        $this->assertDatabaseMissing('email_deliveries',['event'=>'account.suspended']);
        $this->post(route('dashboard.users.restore',$user))->assertRedirect();
        foreach(AdministrativeAccountEmails::STATUS_EVENTS as $event) EmailTemplate::query()->create(['event'=>$event,'enabled'=>true]);
        $this->updateMember($user,['account_status'=>'suspended'])->assertRedirect();
        $first=EmailDelivery::query()->where('event','account.suspended')->sole();
        $this->assertTrue(AdministrativeAccountEmails::stillApplies($first,$user->fresh()));
        $this->assertFalse(AdministrativeAccountEmails::stillApplies($first,$admin));
        $this->updateMember($user,['account_status'=>'suspended'])->assertRedirect();
        $this->assertSame(1,EmailDelivery::query()->where('event','account.suspended')->count());
        $first->update(['status'=>'failed']);
        $this->post(route('dashboard.users.restore',$user))->assertRedirect();
        $restored=EmailDelivery::query()->where('event','account.restored')->sole();
        $this->assertSame('skipped',$first->fresh()->status);
        $this->assertFalse($first->fresh()->retryFailed());
        $this->assertTrue(AdministrativeAccountEmails::stillApplies($restored,$user->fresh()));
        $this->updateMember($user,['account_status'=>'suspended'])->assertRedirect();
        $this->assertFalse(AdministrativeAccountEmails::stillApplies($first,$user->fresh()));
        $this->assertSame('skipped',$restored->fresh()->status);
        $latest=EmailDelivery::query()->where('event','account.suspended')->latest('id')->firstOrFail();
        $this->assertTrue(AdministrativeAccountEmails::stillApplies($latest,$user->fresh()));
        // Restore/archive share the authenticated throttle bucket. Keep middleware
        // enabled and advance beyond its real one-minute window.
        $this->travel(61)->seconds();
        $this->delete(route('dashboard.users.archive',$user),['confirmation'=>'ARCHIVE','reason'=>'Synthetic archive reason'])->assertRedirect();
        $this->assertSame('skipped',$latest->fresh()->status);
        $this->assertFalse(AdministrativeAccountEmails::stillApplies($latest,$user->fresh()));
        $this->assertSame('/support-center',EmailActionLinks::previewPath('account.suspended'));
        $this->assertSame('/account',EmailActionLinks::previewPath('account.restored'));
        $this->assertNull(EmailActionLinks::resolve('account.suspended','/account'));
        Mail::assertNothingSent();
    }

    public function test_administrative_password_source_is_distinct_and_mailbox_bound(): void
    {
        Mail::fake();
        $admin=$this->member('super_admin'); $user=$this->member(); $other=$this->member();
        EmailTemplate::query()->create(['event'=>'account.password.changed','enabled'=>true]);
        EmailTemplate::query()->create(['event'=>'account.details_changed','enabled'=>false]);
        $this->actingAs($other);
        $this->updateMember($user,['password'=>'NewFixtureOnly123!','password_confirmation'=>'NewFixtureOnly123!'])->assertForbidden();
        $this->actingAs($admin);
        $this->updateMember($user,['password'=>'NewFixtureOnly123!','password_confirmation'=>'NewFixtureOnly123!'])->assertRedirect();
        $this->assertTrue(Hash::check('NewFixtureOnly123!',$user->fresh()->password));
        $delivery=EmailDelivery::query()->where('event','account.password.changed')->sole();
        $this->assertTrue(AccountSecurityEmails::stillApplies($delivery,$user->fresh()));
        $this->assertFalse(AccountSecurityEmails::stillApplies($delivery,$other));
        $this->assertTrue(AdministrativeAccountEmails::queue($delivery->context['source_id'],$user->fresh()));
        $this->assertDatabaseCount('email_deliveries',1);
        $this->assertStringNotContainsString('NewFixtureOnly123!',json_encode($delivery->context));
        $this->assertStringNotContainsString($user->email,json_encode($delivery->context));
        $this->assertDatabaseHas('user_management_events',['id'=>$delivery->context['source_id'],'actor_id'=>$admin->id,'user_id'=>$user->id,'action'=>'security.password_changed']);
        $user->forceFill(['email'=>Str::uuid().'@example.test','email_verified_at'=>now()])->save();
        $this->assertFalse(AccountSecurityEmails::stillApplies($delivery,$user->fresh()));
        Mail::assertNothingSent();
    }

    public function test_worker_only_allows_bound_verified_suspension(): void
    {
        config(['mail.default'=>'array','mail.mailers.array.transport'=>'array']);
        Mail::fake();
        $admin=$this->member('super_admin'); $user=$this->member();
        EmailTemplate::query()->create(['event'=>'account.suspended','enabled'=>true]);
        EmailTemplate::query()->create(['event'=>'account.details_changed','enabled'=>true]);
        $this->actingAs($admin);
        $this->updateMember($user,['account_status'=>'suspended'])->assertRedirect();
        $real=EmailDelivery::query()->where('event','account.suspended')->sole();
        $forged=EmailOutbox::queue('account.suspended',(int)$user->id,'forged',[], '/support-center');
        $this->assertNotNull($forged);
        $this->assertTrue(AdministrativeAccountEmails::stillApplies($real,$user->fresh()));
        $this->assertFalse(AdministrativeAccountEmails::stillApplies($forged,$user->fresh()));
        (new EmailOutbox())->run();
        Mail::assertSent(PlatformEmail::class,1);
        Mail::assertSent(PlatformEmail::class,fn(PlatformEmail $mail)=>$mail->hasTo($user->email));
        $this->assertSame('skipped',$forged->fresh()->status);
        $this->assertSame('skipped',EmailDelivery::query()->where('event','account.details_changed')->sole()->status);
        // Simulate a retry against a mailbox which has since lost verification.
        // The worker changed the database row through a different model instance.
        // Reload before resetting the test delivery, otherwise queued is not dirty.
        $real->refresh();
        $real->update(['status'=>'queued']);
        $this->assertSame('queued',$real->fresh()->status);
        $user->forceFill(['email_verified_at'=>null])->save();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertFalse(AdministrativeAccountEmails::stillApplies($real->fresh(),$user->fresh()));
        (new EmailOutbox())->run();
        $this->assertSame('skipped',$real->fresh()->status);
        Mail::assertSent(PlatformEmail::class,1);
    }
}
