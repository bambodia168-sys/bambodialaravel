<?php

namespace App\Support;

use App\Models\EmailDelivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Manual account review is not a document collection or formal KYC workflow. */
final class IdentityReviewEmails
{
    public const EVENTS = ['account.identity.verified', 'account.identity.revoked'];

    public static function select(string $decision): ?string
    {
        $event = 'account.identity.'.$decision;
        return in_array($event, self::EVENTS, true) && (EmailOutbox::template($event)['enabled'] ?? false)
            ? $event : null;
    }

    public static function stillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        $id = $delivery->context['source_id'] ?? null;
        if (! in_array($delivery->event, self::EVENTS, true)
            || ! is_int($id) || $id <= 0 || $delivery->email_campaign_id !== null
            || (int) $delivery->user_id !== (int) $recipient->id
            || $recipient->account_status !== 'active' || ! $recipient->hasVerifiedEmail()
            || ($delivery->context['target_path'] ?? null) !== route('account', absolute: false)) {
            return false;
        }

        $review = DB::table('user_account_review_events')->where('user_id', $recipient->id)
            ->orderByDesc('id')->first(['id', 'decision']);
        return $review !== null && (int) $review->id === $id
            && in_array($review->decision, ['verified', 'revoked'], true)
            && $recipient->account_review_status === $review->decision
            && $delivery->event === 'account.identity.'.$review->decision;
    }
}
