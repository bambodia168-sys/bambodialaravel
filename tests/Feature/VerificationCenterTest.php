<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ManualAccountReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class VerificationCenterTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $role, string $name, array $extra = []): User
    {
        $user = User::query()->create([
            'name'=>$name, 'email'=>uniqid('review-', true).'@example.test',
            'password'=>'LongTestPassword123!', 'role'=>$role,
        ]);
        $user->forceFill($extra)->save();
        return $user->refresh();
    }

    private function event(User $member, User $reviewer, string $decision, string $note = 'Private evidence reference only', int $days = 0): void
    {
        DB::table('user_account_review_events')->insert([
            'user_id'=>$member->id, 'reviewer_id'=>$reviewer->id,
            'decision'=>$decision, 'method'=>$decision==='verified'?'contact_confirmation':null,
            'note'=>$note, 'created_at'=>now()->subDays($days),
        ]);
    }

    public function test_overview_and_queue_use_same_review_scope_and_real_data(): void
    {
        $admin = $this->account('admin', 'Scope reviewer');
        $old = $this->account('customer', 'Older confirmed account', [
            'account_review_status'=>'verified', 'email_verified_at'=>now(),
            'account_verified_at'=>now()->subDays(100), 'account_review_method'=>'contact_confirmation',
        ]);
        $waiting = $this->account('freelancer', 'Waiting unconfirmed account');
        $this->account('subscriber', 'Inactive not reviewed', ['account_status'=>'suspended']);
        $this->account('admin', 'Privileged target must be hidden');
        $this->account('customer', 'Record requires investigation', ['account_review_status'=>'verified']);
        $response = $this->actingAs($admin)->get(route('dashboard.account-verifications.index'));
        $response->assertOk()->assertSee('Account Verification Center')->assertSee('Needs attention')
            ->assertDontSee('Privileged target must be hidden');
        $this->assertFalse($response->viewData('users')->getCollection()->contains('id', $admin->id));
        $this->assertSame(4, $response->viewData('metrics')['total']);
        $this->assertSame(1, $response->viewData('metrics')['ready']);
        $this->assertSame(1, $response->viewData('metrics')['older']);
        $this->assertSame(1, $response->viewData('metrics')['inconsistent']);

        $this->get(route('dashboard.account-verifications.index', ['queue'=>'older','email'=>'confirmed','method'=>'contact_confirmation']))
            ->assertOk()->assertSee($old->name)->assertDontSee($waiting->name);
        $this->get(route('dashboard.account-verifications.index', ['role'=>'freelancer','queue'=>'awaiting','email'=>'unconfirmed']))
            ->assertOk()->assertSee($waiting->name)->assertDontSee($old->name);
        $this->get(route('dashboard.account-verifications.index', ['queue'=>'inconsistent']))
            ->assertOk()->assertSee('Record requires investigation')->assertDontSee($old->name);
    }

    public function test_history_excludes_privileged_targets_and_does_not_reveal_notes_in_global_list(): void
    {
        $admin = $this->account('admin', 'Authorized reviewer');
        $member = $this->account('customer', 'Visible Member');
        $privileged = $this->account('admin', 'Restricted member');
        $this->event($member, $admin, 'verified', 'Private review note for this account');
        $this->event($member, $admin, 'revoked', 'Earlier revocation', 60);
        $this->event($privileged, $admin, 'verified');
        $this->event($admin, $admin, 'verified');

        $r = $this->actingAs($admin)->get(route('dashboard.account-verifications.index', ['tab'=>'history','period'=>'30']));
        $r->assertOk()->assertSee('Visible Member')->assertDontSee('Restricted member')->assertDontSee('Private review note for this account');
        $this->assertSame(1, $r->viewData('history')->total());
        $r = $this->get(route('dashboard.account-verifications.index', ['tab'=>'history','period'=>'90','decision'=>'revoked']));
        $r->assertOk();
        $this->assertSame(1, $r->viewData('history')->total());
        $this->get(route('dashboard.account-verifications.show', $member))->assertOk()->assertSee('Private review note for this account');
        $this->get(route('dashboard.account-verifications.show', $privileged))->assertForbidden();
    }

    public function test_analytics_period_filters_and_aggregate_method_counts(): void
    {
        $admin = $this->account('admin', 'Reviewer');
        $member = $this->account('customer', 'Member');
        $privileged = $this->account('admin', 'Hidden');
        $this->event($member, $admin, 'verified');
        $this->event($member, $admin, 'revoked');
        $this->event($member, $admin, 'invalidated', 'Old invalidation', 60);
        $this->event($privileged, $admin, 'verified');

        $r = $this->actingAs($admin)->get(route('dashboard.account-verifications.index', ['tab'=>'analytics','period'=>'30']));
        $r->assertOk()->assertSee('Recorded approvals');
        $analytics = $r->viewData('analytics');
        $this->assertSame(2, $analytics['total']);
        $this->assertSame(1, $analytics['reviewers']);
        $this->assertSame(1, (int) $analytics['decisions']['verified']);
        $this->assertSame('contact_confirmation', $analytics['methods']->first()->method);
        $this->assertSame(1, (int) $analytics['methods']->first()->total);
        $r = $this->get(route('dashboard.account-verifications.index', ['tab'=>'analytics','period'=>'90']));
        $this->assertSame(3, $r->viewData('analytics')['total']);
    }

    public function test_all_sections_deny_staff_and_customers_and_invalid_filters_are_rejected(): void
    {
        foreach (['staff','customer'] as $role) {
            $actor = $this->account($role, 'Denied '.$role);
            foreach (['queue','history','analytics','standards'] as $tab) {
                $this->actingAs($actor)->get(route('dashboard.account-verifications.index', ['tab'=>$tab]))->assertForbidden();
            }
        }
        $admin = $this->account('admin', 'Reviewer');
        $this->actingAs($admin)->get(route('dashboard.account-verifications.index', ['tab'=>'standards']))
            ->assertOk()->assertSee('Evidence privacy')->assertSee('Separation of duties');
        $this->getJson(route('dashboard.account-verifications.index',['role'=>'super_admin']))->assertUnprocessable();
        $this->getJson(route('dashboard.account-verifications.index',['sort'=>'id desc; select 1']))->assertUnprocessable();
        $this->getJson(route('dashboard.account-verifications.index',['status'=>['verified']]))->assertUnprocessable();
    }

    public function test_details_paginate_immutable_history(): void
    {
        $admin = $this->account('admin', 'Reviewer');
        $member = $this->account('customer', 'Member');
        foreach (range(1, 26) as $i) {
            $this->event($member, $admin, 'verified', 'History item '.$i);
        }
        $r = $this->actingAs($admin)->get(route('dashboard.account-verifications.show', $member));
        $r->assertOk()->assertSee('Review readiness');
        $this->assertSame(26, $r->viewData('history')->total());
        $this->assertSame(25, $r->viewData('history')->count());
        $r = $this->get(route('dashboard.account-verifications.show', [$member, 'page'=>2]));
        $r->assertOk()->assertSee('History item 1');
        $this->assertSame(1, $r->viewData('history')->count());
    }

    public function test_verified_review_may_be_renewed_with_fresh_evidence_and_explicit_confirmation(): void
    {
        $reviewer = $this->account('admin','Reviewer');
        $member = $this->account('customer','Member');
        $route = route('dashboard.account-verifications.verify', $member);
        $initial = ['method'=>'contact_confirmation','note'=>'Completed first account review.','confirmation'=>'VERIFY'];
        $renew = ['action'=>'renew','method'=>'video_call','note'=>'Completed new ownership review.','confirmation'=>'RENEW','expected_review_event'=>0];
        $this->actingAs($reviewer)->post($route,$renew)->assertStatus(409);
        $this->post($route,$initial)->assertRedirect();
        $member->forceFill(['account_verified_at'=>now()->subDays(100)])->save();
        $renew['expected_review_event'] = DB::table('user_account_review_events')->where('user_id',$member->id)->max('id');
        $this->post($route,$initial)->assertStatus(409);
        $this->post($route,array_replace($renew,['confirmation'=>'VERIFY']))->assertSessionHasErrors('confirmation');
        $this->get(route('dashboard.account-verifications.show',$member))->assertOk()->assertSee('Renew manual review');
        $this->post($route,$renew)->assertRedirect();
        $member->refresh();
        $this->assertSame('verified',$member->account_review_status);
        $this->assertSame('video_call',$member->account_review_method);
        $this->assertTrue($member->account_verified_at->gt(now()->subDays(1)));
        $this->assertNull($member->email_verified_at);
        $this->assertDatabaseHas('user_account_review_events',['user_id'=>$member->id,'decision'=>'renewed','method'=>'video_call']);
        $this->assertDatabaseCount('user_account_review_events',2);
        $this->post($route,$renew)->assertStatus(409);
        $member->forceFill(['account_status'=>'suspended'])->save();
        $this->post($route,$renew)->assertStatus(409);
        $this->assertDatabaseCount('user_account_review_events',2);
    }

    public function test_transaction_rechecks_reviewer_permissions_instead_of_trusting_stale_session_model(): void
    {
        $admin = $this->account('admin','Reviewer');
        $member = $this->account('customer','Member');
        User::query()->whereKey($admin->id)->update(['role'=>'staff']);
        $request = Request::create('/internal-test','POST');
        $request->setUserResolver(fn () => $admin);
        try {
            ManualAccountReview::apply($request, $member, 'verified', 'contact_confirmation', 'Documented review by stale session');
            $this->fail('Stale authorization was accepted');
        } catch (HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->assertDatabaseCount('user_account_review_events',0);
        $this->assertSame('unreviewed',$member->fresh()->account_review_status);
    }
}
