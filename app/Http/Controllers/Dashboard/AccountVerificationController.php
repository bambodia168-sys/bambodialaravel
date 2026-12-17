<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ManualAccountReview;
use App\Support\VerificationCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AccountVerificationController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $accounts = VerificationCenter::accounts($actor);
        $roles = VerificationCenter::roles($actor);
        $methods = ManualAccountReview::METHODS;
        $statuses = VerificationCenter::STATUSES;
        $decisions = VerificationCenter::DECISIONS;
        $tabs = ['queue'=>'Review queue', 'history'=>'Decision history', 'analytics'=>'Analytics', 'standards'=>'Review standards'];
        $data = $request->validate([
            'tab'=>['nullable', 'string', Rule::in(array_keys($tabs))],
            'search'=>['nullable', 'string', 'max:120'],
            'status'=>['nullable', 'string', Rule::in(array_keys($statuses))],
            'role'=>['nullable', 'string', Rule::in($roles)],
            'account'=>['nullable', 'string', Rule::in(['active','inactive'])],
            'email'=>['nullable', 'string', Rule::in(['confirmed','unconfirmed'])],
            'method'=>['nullable', 'string', Rule::in(array_keys($methods))],
            'queue'=>['nullable', 'string', Rule::in(['awaiting','older','inconsistent'])],
            'sort'=>['nullable', 'string', Rule::in(['newest','oldest','review_oldest','review_newest'])],
            'decision'=>['nullable', 'string', Rule::in(array_keys($decisions))],
            'period'=>['nullable', 'string', Rule::in(['30','90','365'])],
        ]);
        $tab = $data['tab'] ?? 'queue';
        $search = trim($data['search'] ?? '');
        $status = $data['status'] ?? '';
        $role = $data['role'] ?? '';
        $account = $data['account'] ?? '';
        $email = $data['email'] ?? '';
        $method = $data['method'] ?? '';
        $queue = $data['queue'] ?? '';
        $sort = $data['sort'] ?? 'newest';
        $decision = $data['decision'] ?? '';
        $period = (int) ($data['period'] ?? 30);
        $metrics = VerificationCenter::metrics($actor);
        $users = $history = $analytics = null;

        if ($tab === 'queue') {
            $users = VerificationCenter::search($accounts, $search)
                ->when($status !== '', fn ($q) => $q->where('account_review_status', $status))
                ->when($role !== '', fn ($q) => $q->where('role', $role))
                ->when($account !== '', fn ($q) => $q->where('account_status', $account === 'active' ? '=' : '!=', 'active'))
                ->when($email !== '', fn ($q) => $email === 'confirmed' ? $q->whereNotNull('email_verified_at') : $q->whereNull('email_verified_at'))
                ->when($method !== '', fn ($q) => $q->where('account_review_method', $method))
                ->when($queue === 'awaiting', fn ($q) => $q->where('account_status', 'active')->whereIn('account_review_status', ['unreviewed','revoked']))
                ->when($queue === 'older', fn ($q) => $q->where('account_review_status', 'verified')->where('account_verified_at', '<=', now()->subDays(90)))
                ->when($queue === 'inconsistent', fn ($q) => VerificationCenter::inconsistent($q));
            match ($sort) {
                'oldest' => $users->orderBy('id'),
                'review_oldest' => $users->orderByRaw('CASE WHEN account_verified_at IS NULL THEN 1 ELSE 0 END')->orderBy('account_verified_at')->orderBy('id'),
                'review_newest' => $users->orderByRaw('CASE WHEN account_verified_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('account_verified_at')->orderByDesc('id'),
                default => $users->orderByDesc('id'),
            };
            $users = $users->paginate(20)->withQueryString();
        } elseif ($tab === 'history') {
            $targets = VerificationCenter::search($accounts, $search)->select('id')->toBase();
            $history = VerificationCenter::events($actor)
                ->whereIn('events.user_id', $targets)
                ->join('users as members', 'members.id', '=', 'events.user_id')
                ->leftJoin('users as reviewers', 'reviewers.id', '=', 'events.reviewer_id')
                ->when($decision !== '', fn ($q) => $q->where('events.decision', $decision))
                ->where('events.created_at', '>=', now()->subDays($period))
                ->orderByDesc('events.id')
                ->paginate(25, ['events.user_id','events.decision','events.method','events.created_at','members.public_id','members.name as member_name','reviewers.name as reviewer_name'])
                ->withQueryString();
        } elseif ($tab === 'analytics') {
            $analytics = VerificationCenter::analytics($actor, $period);
        }

        return response()->view('dashboard.account-verifications', compact('users','search','status','role','account','email','method','queue','sort',
            'tab','tabs','metrics','roles','methods','statuses','decisions','history','decision','period','analytics'))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, User $user): Response
    {
        abort_unless(ManualAccountReview::canReview($request->user(), $user), 403);
        $user->load('userProfile');
        $latestReviewEvent = (int) DB::table('user_account_review_events')->where('user_id', $user->id)->max('id');
        $history = VerificationCenter::events($request->user())
            ->leftJoin('users as reviewers','reviewers.id','=','events.reviewer_id')
            ->where('events.user_id',$user->id)
            ->orderByDesc('events.id')
            ->paginate(25, ['events.decision','events.method','events.note','events.created_at','reviewers.name as reviewer_name']);
        return response()->view('dashboard.account-verification-show', [
            'member'=>$user, 'history'=>$history,
            'latestReviewEvent'=>$latestReviewEvent,
            'methods'=>ManualAccountReview::METHODS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function verify(Request $request, User $user): RedirectResponse
    {
        abort_unless(ManualAccountReview::canReview($request->user(),$user),403);
        $request->validate(['action'=>['nullable','string',Rule::in(['renew'])]]);
        $renew = $request->input('action') === 'renew';
        $data=$request->validate([
            'method'=>['required',Rule::in(array_keys(ManualAccountReview::METHODS))],
            'note'=>['required','string','min:12','max:1000'],
            'confirmation'=>['required', Rule::in([$renew ? 'RENEW' : 'VERIFY'])],
            'expected_review_event'=>[$renew ? 'required' : 'nullable', 'integer', 'min:0'],
        ]);
        ManualAccountReview::apply($request,$user,$renew ? 'renewed' : 'verified',$data['method'],$data['note'], $renew ? (int) $data['expected_review_event'] : null);
        return redirect()->route('dashboard.account-verifications.show',$user)
            ->with('status',$renew ? 'Account manual review renewed. Prior decisions remain in the history.' : 'Account manually verified. Email verification remains separate.');
    }

    public function revoke(Request $request, User $user): RedirectResponse
    {
        abort_unless(ManualAccountReview::canReview($request->user(),$user),403);
        $data=$request->validate([
            'note'=>['required','string','min:12','max:1000'],
            'confirmation'=>['required','in:REVOKE'],
        ]);
        ManualAccountReview::apply($request,$user,'revoked','revocation',$data['note']);
        return redirect()->route('dashboard.account-verifications.show',$user)
            ->with('status','Manual account verification revoked; audit history retained.');
    }
}
