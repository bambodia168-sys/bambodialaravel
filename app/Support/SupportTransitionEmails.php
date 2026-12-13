<?php

namespace App\Support;

use App\Models\{EmailDelivery, SupportTicket, User};
use Illuminate\Support\Str;

final class SupportTransitionEmails
{
    public const STATUS_EVENTS = ['support.pending', 'support.in_progress', 'support.resolved', 'support.closed', 'support.reopened'];
    public const EVENTS = ['support.assigned', ...self::STATUS_EVENTS];

    public static function selectStatus(string $previous, string $current): ?string
    {
        if ($previous === $current) return null;
        $event = $current === 'open' ? 'support.reopened' : 'support.'.$current;
        return in_array($event, self::STATUS_EVENTS, true) && (EmailOutbox::template($event)['enabled'] ?? false)
            ? $event : null;
    }

    public static function assigned(SupportTicket $ticket): void
    {
        if ($ticket->status === 'closed' || ! $ticket->assigned_to) return;
        $recipient = User::query()->find($ticket->assigned_to);
        if (! $recipient || ! UserManagementAccess::allows($recipient, 'support_center') || ! $recipient->hasVerifiedEmail()) return;
        EmailOutbox::queue('support.assigned', (int) $recipient->id, 'assignment-'.Str::uuid(),
            ['source_id' => (int) $ticket->id], route('dashboard.support.show', $ticket->public_id, false));
    }

    public static function ownerReopened(SupportTicket $ticket, string $previous): void
    {
        if ($ticket->status !== 'open' || self::selectStatus($previous, 'open') === null) return;
        $owner = $ticket->owner;
        if (! $owner) return;
        EmailOutbox::queue('support.reopened', (int) $owner->id, 'reopened-'.Str::uuid(),
            ['source_id' => (int) $ticket->id], route($owner->supportTicketRoutePrefix().'.show', $ticket->public_id, false));
    }

    /** All existing controller mutations run inside their locked ticket transaction.
     * Invalidate earlier queued/failed cycles even if the new template is disabled.
     * Already claimed/transmitted messages cannot be recalled.
     */
    public static function invalidateChanged(SupportTicket $ticket): void
    {
        if ($ticket->wasChanged(['status','user_id'])) self::invalidate($ticket, self::STATUS_EVENTS);
        if ($ticket->wasChanged(['assigned_to','user_id']) || ($ticket->wasChanged('status') && $ticket->status === 'closed')) {
            self::invalidate($ticket, ['support.assigned']);
        }
    }

    public static function invalidate(SupportTicket $ticket, array $events): void
    {
        EmailDelivery::query()->whereIn('event', $events)->where('context->source_id', (int) $ticket->id)
            ->whereIn('status', ['queued','failed'])->update(['status'=>'skipped']);
    }

    public static function routeAllowed(string $event, string $name): bool
    {
        return $event === 'support.assigned'
            ? in_array($name, ['dashboard.support','dashboard.support.show'], true)
            : SupportConversationEmails::routeAllowed('support.created', $name);
    }

    public static function stillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        $id = $delivery->context['source_id'] ?? null;
        if (! in_array($delivery->event, self::EVENTS, true) || ! is_int($id) || $id <= 0
            || $delivery->email_campaign_id !== null || (int) $delivery->user_id !== (int) $recipient->id
            || $recipient->account_status !== 'active' || ! $recipient->hasVerifiedEmail()
            || ! in_array($delivery->fresh()?->status, ['queued','sending'], true)) return false;
        $ticket = SupportTicket::query()->find($id);
        if (! $ticket) return false;
        $path = $delivery->context['target_path'] ?? null;
        if ($delivery->event === 'support.assigned') {
            return $ticket->status !== 'closed' && (int) $ticket->assigned_to === (int) $recipient->id
                && UserManagementAccess::allows($recipient, 'support_center')
                && $path === route('dashboard.support.show', $ticket->public_id, false);
        }
        $status = $delivery->event === 'support.reopened' ? 'open' : substr($delivery->event, strlen('support.'));
        return $ticket->status === $status && (int) $ticket->user_id === (int) $recipient->id
            && $path === route($recipient->supportTicketRoutePrefix().'.show', $ticket->public_id, false);
    }
}
