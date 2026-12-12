<?php

namespace App\Support;

use App\Models\{EmailDelivery, SupportMessage, SupportTicket, User};

final class SupportConversationEmails
{
    public const EVENTS = ['support.created', 'support.customer_reply', 'support.staff_reply'];

    public static function select(string $event): ?string
    {
        return in_array($event, self::EVENTS, true) && (EmailOutbox::template($event)['enabled'] ?? false)
            ? $event : null;
    }

    public static function ticketCreated(SupportTicket $ticket, User $owner): void
    {
        if ((int) $ticket->user_id !== (int) $owner->id) return;
        EmailOutbox::queue('support.created', (int) $owner->id, 'ticket-'.$ticket->id,
            ['source_id' => (int) $ticket->id], route($owner->supportTicketRoutePrefix().'.show', $ticket->public_id, false));
    }

    public static function routeAllowed(string $event, string $name): bool
    {
        return $event === 'support.customer_reply'
            ? in_array($name, ['dashboard.support', 'dashboard.support.show'], true)
            : in_array($name, ['support.tickets', 'support.show', 'account.support.index', 'account.support.show',
                'dashboard.support-tickets.index', 'dashboard.support-tickets.show',
                'studio.support-tickets.index', 'studio.support-tickets.show'], true);
    }

    public static function stillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        $id = $delivery->context['source_id'] ?? null;
        if (! in_array($delivery->event, self::EVENTS, true) || ! is_int($id) || $id <= 0
            || $delivery->email_campaign_id !== null || (int) $delivery->user_id !== (int) $recipient->id
            || $recipient->account_status !== 'active' || ! $recipient->hasVerifiedEmail()) return false;

        $message = $delivery->event === 'support.created' ? null : SupportMessage::query()->find($id);
        $ticket = SupportTicket::query()->find($delivery->event === 'support.created' ? $id : $message?->support_ticket_id);
        if (! $ticket) return false;
        $path = $delivery->context['target_path'] ?? null;
        if ($delivery->event === 'support.created') {
            return (int) $ticket->user_id === (int) $recipient->id
                && $path === route($recipient->supportTicketRoutePrefix().'.show', $ticket->public_id, false);
        }
        if (! $message) return false;
        if ($delivery->event === 'support.customer_reply') {
            return (int) $message->user_id === (int) $ticket->user_id
                && (int) $ticket->assigned_to === (int) $recipient->id
                && (int) $ticket->user_id !== (int) $recipient->id
                && $ticket->status !== 'closed'
                && UserManagementAccess::allows($recipient, 'support_center')
                && $path === route('dashboard.support.show', $ticket->public_id, false)
                && (int) $ticket->messages()->reorder()->min('id') !== (int) $message->id;
        }
        $author = $message->author;
        return (int) $ticket->user_id === (int) $recipient->id
            && (int) $message->user_id !== (int) $ticket->user_id
            && $author !== null && UserManagementAccess::allows($author, 'support_center')
            && $path === route($recipient->supportTicketRoutePrefix().'.show', $ticket->public_id, false);
    }
}
