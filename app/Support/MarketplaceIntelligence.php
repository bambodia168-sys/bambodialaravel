<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** Aggregate current order outcomes for the selected creation cohort, never a traffic conversion estimate. */
final class MarketplaceIntelligence
{
    public static function orderCohort(Builder $orders): array
    {
        $placed = (clone $orders)->count();
        $paid = (clone $orders)->whereHas('paidAttempt');
        $paidCount = (clone $paid)->count();
        $completed = (clone $paid)->where('status', 'completed')->count();

        return [
            'placed' => $placed,
            'paid' => $paidCount,
            'completed' => $completed,
            'delivery_pending' => (clone $orders)->deliveryPending()->count(),
            'paid_rate' => $placed > 0 ? round(100 * $paidCount / $placed, 1) : null,
        ];
    }
}
