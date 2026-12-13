<?php

namespace App\Support;

use App\Models\{AuditEvent, EmailDelivery, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class AccountSecurityEmails
{
    public const AUDIT_EVENTS = [
        'auth.password.reset.completed' => 'account.password.changed',
        'auth.two_factor.enabled' => 'account.two_factor.enabled',
        'auth.two_factor.disabled' => 'account.two_factor.disabled',
        'auth.passkey.registered' => 'account.passkey.added',
        'auth.passkey.removed' => 'account.passkey.removed',
    ];
    public const EVENTS = ['account.password.changed', 'account.two_factor.enabled', 'account.two_factor.disabled', 'account.passkey.added', 'account.passkey.removed'];

    private static function eligible(User $user): bool
    {
        return $user->account_status === 'active' && $user->hasVerifiedEmail();
    }

    // Bind to the verified mailbox without retaining the email address, password,
    // credential material, authentication token, IP or device metadata.
    private static function mailbox(User $user): string
    {
        return hash_hmac('sha256', 'security-email-v1:'.$user->id.':'.$user->email.':'.$user->email_verified_at?->format('Y-m-d H:i:s.u'), config('app.key'));
    }

    public static function queue(AuditEvent $audit, User $user): bool
    {
        $event = self::AUDIT_EVENTS[$audit->event] ?? null;
        if ($event === null || ! $audit->exists || (int) $audit->actor_id !== (int) $user->id
            || ! (EmailOutbox::template($event)['enabled'] ?? false)) return false;
        $recipient = User::query()->find($user->id);
        if (! $recipient || ! self::eligible($recipient) || ! self::eligible($user)
            || ! hash_equals(self::mailbox($user), self::mailbox($recipient))) return false;
        $source = AuditEvent::query()->find($audit->id);
        if (! $source || $source->event !== $audit->event || (int) $source->actor_id !== (int) $recipient->id
            || $recipient->email_verified_at->gt($source->created_at)) return false;
        $delivery = EmailOutbox::queue($event, (int) $recipient->id, 'audit-'.$source->id,
            ['source_id' => (int) $source->id, 'snapshot' => self::mailbox($recipient)], route('account.security', absolute: false));
        // A deduplicated record may belong to an earlier verified mailbox.
        // Never treat it as a successful specialization for a different address.
        return $delivery !== null && self::stillApplies($delivery, $recipient);
    }

    public static function queueBestEffort(AuditEvent $audit, User $user): void
    {
        try {
            self::queue($audit, $user);
        } catch (\Throwable $exception) {
            // A completed passkey change must not be presented as failed because
            // of optional notification storage. Never log credential content.
            Log::warning('Optional security notification could not be queued.', ['type'=>$exception::class]);
        }
    }

    public static function passwordResetCompleted(User $user, Request $request): void
    {
        try {
            $audit = AuditEvent::record('auth.password.reset.completed', $user, $request);
            self::queue($audit, $user);
        } catch (\Throwable $exception) {
            Log::warning('Completed password reset notification could not be recorded.', ['type'=>$exception::class]);
        }
    }

    public static function stillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        if ($delivery->event === 'account.password.changed' && AdministrativeAccountEmails::hasAdministrativeBinding($delivery)) {
            return AdministrativeAccountEmails::stillApplies($delivery,$recipient);
        }
        $id = $delivery->context['source_id'] ?? null;
        $snapshot = $delivery->context['snapshot'] ?? null;
        if (! in_array($delivery->event, self::EVENTS, true) || ! is_int($id) || $id <= 0
            || ! is_string($snapshot) || $delivery->email_campaign_id !== null
            || (int) $delivery->user_id !== (int) $recipient->id || ! self::eligible($recipient)
            || ! hash_equals(self::mailbox($recipient), $snapshot)
            || ($delivery->context['target_path'] ?? null) !== route('account.security', absolute: false)) return false;
        $audit = AuditEvent::query()->find($id);
        // These report historical, completed changes; later opposite changes do
        // not erase the legitimate earlier security event.
        return $audit !== null && (int) $audit->actor_id === (int) $recipient->id
            && (self::AUDIT_EVENTS[$audit->event] ?? null) === $delivery->event
            && $recipient->email_verified_at->lte($audit->created_at);
    }
}
