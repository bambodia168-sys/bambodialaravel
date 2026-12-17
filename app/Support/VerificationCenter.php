<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

final class VerificationCenter
{
    public const ROLES = ['customer', 'subscriber', 'freelancer'];
    public const DECISIONS = ['verified'=>'Verified', 'renewed'=>'Renewed', 'revoked'=>'Revoked', 'invalidated'=>'Invalidated'];
    public const STATUSES = ['unreviewed'=>'Not reviewed', 'verified'=>'Verified', 'revoked'=>'Revoked'];

    public static function roles(User $actor): array
    {
        return $actor->role === 'super_admin' ? User::ROLES : self::ROLES;
    }

    // All metrics, lists and history share the same review scope. Self-review
    // is not eligible, and ordinary administrators cannot see privileged targets.
    public static function accounts(User $actor): Builder
    {
        abort_unless(in_array($actor->role, ['super_admin', 'admin'], true) && $actor->account_status === 'active', 403);

        return User::query()->whereIn('role', self::roles($actor))->where('id', '<>', $actor->id);
    }

    public static function events(User $actor): QueryBuilder
    {
        return DB::table('user_account_review_events as events')
            ->whereIn('events.user_id', self::accounts($actor)->select('id')->toBase());
    }

    public static function search(Builder $accounts, string $search): Builder
    {
        return $accounts->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
            $match = '%'.$search.'%';
            $q->where('name', 'like', $match)->orWhere('email', 'like', $match)
                ->orWhere('username', 'like', $match)->orWhere('public_id', 'like', $match);
        }));
    }

    public static function metrics(User $actor): array
    {
        $accounts = self::accounts($actor);
        $counts = (clone $accounts)->select('account_review_status')->selectRaw('COUNT(*) as total')
            ->groupBy('account_review_status')->pluck('total', 'account_review_status');
        $oldReview = (clone $accounts)->where('account_review_status', 'verified')
            ->where('account_verified_at', '<=', now()->subDays(90))->count();

        return [
            'total' => (clone $accounts)->count(),
            'unreviewed' => (int) ($counts['unreviewed'] ?? 0),
            'verified' => (int) ($counts['verified'] ?? 0),
            'revoked' => (int) ($counts['revoked'] ?? 0),
            'ready' => (clone $accounts)->where('account_status', 'active')->whereIn('account_review_status', ['unreviewed', 'revoked'])->count(),
            'unconfirmed' => (clone $accounts)->whereNull('email_verified_at')->count(),
            'older' => $oldReview,
            'inconsistent' => self::inconsistent(clone $accounts)->count(),
        ];
    }

    public static function inconsistent(Builder $accounts): Builder
    {
        return $accounts->where(function ($q) {
            $q->where(fn ($q) => $q->where('account_review_status', 'verified')->whereNull('account_verified_at'))
                ->orWhere(fn ($q) => $q->where('account_review_status', '!=', 'verified')->whereNotNull('account_verified_at'))
                ->orWhere(fn ($q) => $q->where('account_review_status', 'verified')->where('account_status', '!=', 'active'))
                ->orWhereNotIn('account_review_status', array_keys(self::STATUSES));
        });
    }

    public static function analytics(User $actor, int $days): array
    {
        $events = self::events($actor)->where('events.created_at', '>=', now()->subDays($days));
        $decisions = (clone $events)->select('events.decision')->selectRaw('COUNT(*) as total')
            ->groupBy('events.decision')->pluck('total', 'decision');
        $methods = (clone $events)->whereIn('events.decision', ['verified','renewed'])->select('events.method')
            ->selectRaw('COUNT(*) as total')->groupBy('events.method')->orderByDesc('total')->get();

        return ['decisions'=>$decisions, 'methods'=>$methods, 'total'=>(clone $events)->count(),
            'reviewers'=>(clone $events)->whereNotNull('events.reviewer_id')->distinct()->count('events.reviewer_id')];
    }
}
