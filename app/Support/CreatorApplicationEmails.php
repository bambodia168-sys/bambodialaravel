<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\CreatorApplication;
use App\Models\EmailDelivery;
use App\Models\User;

/** Called only from the existing locked application transitions, within their transaction. */
final class CreatorApplicationEmails
{
    public const EVENTS = [
        'creator.application.submitted',
        'creator.application.review_requested',
        'creator.application.approved',
        'creator.application.rejected',
    ];

    private static function cycle(CreatorApplication $application): int
    {
        // The submission audit is recorded inside the same transaction. Its
        // monotonic ID distinguishes resubmissions even within the same second.
        return (int) AuditEvent::query()->where('actor_id', $application->user_id)
            ->where('event', self::EVENTS[0])->max('id');
    }

    private static function reviewer(User $user, CreatorApplication $application): bool
    {
        return $user->account_status === 'active'
            && $user->hasVerifiedEmail()
            && in_array($user->role, ['admin', 'super_admin'], true)
            && (int) $user->id !== (int) $application->user_id;
    }

    private static function queue(string $event, CreatorApplication $application, int $recipient, int $cycle, string $route): void
    {
        EmailOutbox::queue($event, $recipient, 'creator-application-'.$application->id.'-'.$cycle,
            ['source_id' => $application->id, 'snapshot' => $cycle], route($route, absolute: false));
    }

    public static function submitted(CreatorApplication $application): void
    {
        if ($application->status !== 'pending') return;
        $cycle = self::cycle($application);
        if ($cycle <= 0) return;
        self::queue(self::EVENTS[0], $application, $application->user_id, $cycle, 'creator.apply');
        if (! (EmailOutbox::template(self::EVENTS[1])['enabled'] ?? false)) return;

        User::query()->whereIn('role', ['admin', 'super_admin'])->where('account_status', 'active')
            ->whereNotNull('email_verified_at')->where('id', '!=', $application->user_id)
            ->chunkById(100, function ($reviewers) use ($application, $cycle): void {
                foreach ($reviewers as $reviewer) {
                    if (self::reviewer($reviewer, $application)) {
                        self::queue(self::EVENTS[1], $application, $reviewer->id, $cycle, 'dashboard.creator-applications');
                    }
                }
            });
    }

    public static function decided(CreatorApplication $application): void
    {
        $route = match ($application->status) {
            'approved' => 'creator',
            'rejected' => 'creator.apply',
            default => null,
        };
        if ($route === null) return;
        self::queue('creator.application.'.$application->status, $application, $application->user_id, self::cycle($application), $route);
    }

    public static function stillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        $source = $delivery->context['source_id'] ?? null;
        $cycle = $delivery->context['snapshot'] ?? null;
        if (! is_int($source) || $source <= 0 || ! is_int($cycle) || $cycle < 0
            || (int) $delivery->user_id !== (int) $recipient->id
            || $recipient->account_status !== 'active' || ! $recipient->hasVerifiedEmail()) return false;
        $application = CreatorApplication::query()->find($source);
        if (! $application || self::cycle($application) !== $cycle) return false;

        if ($delivery->event === self::EVENTS[1]) {
            return $cycle > 0 && $application->status === 'pending'
                && self::reviewer($recipient, $application)
                && ($delivery->context['target_path'] ?? null) === route('dashboard.creator-applications', absolute: false);
        }
        if ((int) $application->user_id !== (int) $recipient->id) return false;
        $eligible = in_array($recipient->role, ['customer', 'subscriber'], true);
        [$valid, $route] = match ($delivery->event) {
            self::EVENTS[0] => [$cycle > 0 && $application->status === 'pending' && $eligible, 'creator.apply'],
            self::EVENTS[2] => [$application->status === 'approved' && $recipient->role === 'freelancer', 'creator'],
            self::EVENTS[3] => [$application->status === 'rejected' && $eligible, 'creator.apply'],
            default => [false, 'creator.apply'],
        };
        return $valid && ($delivery->context['target_path'] ?? null) === route($route, absolute: false);
    }
}
