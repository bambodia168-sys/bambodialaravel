<?php

namespace App\Support;

use App\Models\CommercePayment;
use App\Models\EmailDelivery;
use App\Models\MarketplaceOrder;
use App\Models\User;

final class OrderPaymentEmails
{
    public const EVENTS = [
        'commerce.order.created', 'commerce.order.cancelled',
        'commerce.payment.pending', 'commerce.payment.review_requested', 'commerce.payment.expired',
    ];

    public static function orderPlaced(MarketplaceOrder $order): void
    {
        if ($order->status === 'awaiting_payment') {
            self::buyer('commerce.order.created', $order, 'order-'.$order->number);
        }
    }

    public static function orderCancelled(MarketplaceOrder $order): void
    {
        if ($order->status === 'cancelled') {
            self::buyer('commerce.order.cancelled', $order, 'order-'.$order->number);
        }
    }

    public static function paymentSubmitted(MarketplaceOrder $order, CommercePayment $attempt): void
    {
        if ($attempt->status !== 'manual_review' || (int) $attempt->marketplace_order_id !== (int) $order->id) {
            return;
        }

        self::buyer('commerce.payment.pending', $order, 'payment-'.$attempt->number);
        if (! (EmailOutbox::template('commerce.payment.review_requested')['enabled'] ?? false)) {
            return;
        }

        User::query()->where('role', 'super_admin')->where('account_status', 'active')
            ->whereNotIn('id', [$order->buyer_id, $order->seller_id])
            ->chunkById(100, function ($reviewers) use ($order, $attempt): void {
                foreach ($reviewers as $reviewer) {
                    if (self::canReview($reviewer, $order)) {
                        EmailOutbox::queue('commerce.payment.review_requested', $reviewer->id,
                            'payment-'.$attempt->number, [
                                'order_number' => $order->reference(),
                                'source_id' => $attempt->id,
                            ], route('dashboard.orders.show', $order->reference(), false));
                    }
                }
            });
    }

    public static function paymentExpired(MarketplaceOrder $order, CommercePayment $attempt): void
    {
        if ($attempt->status === 'expired' && (int) $attempt->marketplace_order_id === (int) $order->id) {
            self::buyer('commerce.payment.expired', $order, 'payment-'.$attempt->number);
        }
    }

    private static function buyer(string $event, MarketplaceOrder $order, string $key): void
    {
        EmailOutbox::queue($event, $order->buyer_id, $key, [
            'order_number' => $order->reference(), 'title' => $order->listing_title,
            'amount' => $order->currency.' '.$order->total,
        ], route('account.orders.show', $order->reference(), false));
    }

    private static function canReview(User $recipient, MarketplaceOrder $order): bool
    {
        // The review PATCH route is super_admin-only, unlike order viewing.
        return $recipient->role === 'super_admin'
            && UserManagementAccess::allows($recipient, 'commerce_orders')
            && ! in_array((int) $recipient->id, [(int) $order->buyer_id, (int) $order->seller_id], true);
    }

    public static function reviewStillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        $source = $delivery->context['source_id'] ?? null;
        if (! is_int($source) && ! (is_string($source) && ctype_digit($source))) {
            return false;
        }
        $attempt = CommercePayment::query()->with('order')->find($source);
        return $attempt && $attempt->status === 'manual_review' && $attempt->order
            && $attempt->order->status === 'awaiting_payment'
            && self::canReview($recipient, $attempt->order)
            && ($delivery->context['target_path'] ?? null) === route('dashboard.orders.show', $attempt->order->reference(), false);
    }
}
