<?php

namespace App\Support;

use App\Models\EmailDelivery;
use App\Models\MarketplaceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Aggregate reporting over existing records; never queues messages or modifies consent. */
final class CustomerGrowthInsights
{
    private static function accounts(): Builder
    {
        return User::query()->whereIn('role', ['customer', 'subscriber']);
    }

    public static function report(AdminDashboardFilters $filters, bool $commerce, bool $marketing): array
    {
        $all = self::accounts();
        $cohort = $filters->dated(self::accounts());
        $active = (clone $all)->where('account_status', 'active');
        $verified = (clone $active)->whereNotNull('email_verified_at');
        $cohortVerified = (clone $cohort)->where('account_status', 'active')->whereNotNull('email_verified_at');
        $total = (clone $cohort)->count();
        $activated = (clone $cohortVerified)->count();

        return [
            'accounts'=>(clone $all)->count(),
            'active'=>(clone $active)->count(),
            'verified'=>(clone $verified)->count(),
            'registered'=>$total,
            'activated'=>$activated,
            'activation_rate'=>$total ? 100*$activated/$total : null,
            'roles'=>[
                'customer'=>(clone $all)->where('role', 'customer')->count(),
                'subscriber'=>(clone $all)->where('role', 'subscriber')->count(),
            ],
            'trend'=>$filters->trend('Account registrations', 'Currently customers or subscribers, by registration date.', 'users', $cohort),
            'buyers'=>$commerce && config('commerce.enabled') ? self::buyers($filters) : null,
            'marketing'=>$marketing ? self::marketing($filters) : null,
        ];
    }

    private static function buyers(AdminDashboardFilters $filters): array
    {
        // Reuse settlement eligibility (including production live-mode), excluding refunds and cancelled orders.
        // All order cohorts use completion date, not order creation date, and the current customer/subscriber role.
        $eligible = MarketplaceOrder::query()->where('status', 'completed')->whereHas('paidAttempt')
            ->whereNotNull('completed_at')->whereIn('buyer_id', self::accounts()->select('id'));
        $current = (clone $eligible)->whereBetween('completed_at', [$filters->start, $filters->end]);
        $prior = (clone $eligible)->where('completed_at', '<', $filters->start)->select('buyer_id');
        $buyers = (clone $current)->distinct()->count('buyer_id');
        $returning = (clone $current)->whereIn('buyer_id', $prior)->distinct()->count('buyer_id');
        $repeated = DB::query()->fromSub(
            (clone $current)->select('buyer_id')->groupBy('buyer_id')->havingRaw('COUNT(*) >= 2'),
            'repeat_buyers'
        )->count();

        return [
            'buyers'=>$buyers,
            'orders'=>(clone $current)->count(),
            'first_time'=>$buyers-$returning,
            'returning'=>$returning,
            'repeat_in_period'=>$repeated,
            'returning_share'=>$buyers ? 100*$returning/$buyers : null,
            'repeat_share'=>$buyers ? 100*$repeated/$buyers : null,
        ];
    }

    private static function marketing(AdminDashboardFilters $filters): array
    {
        $reachable=EmailOutbox::subscribers()->whereIn('role', ['customer','subscriber']);
        $events=array_filter(EmailTemplates::catalog(), fn (array $template) => $template['category'] === 'Reminders');
        $deliveries=EmailDelivery::query()->whereIn('event', array_keys($events))
            ->whereIn('user_id', self::accounts()->select('id'))
            ->whereBetween('created_at', [$filters->start, $filters->end])
            ->selectRaw('event, status, COUNT(*) as total')->groupBy('event', 'status')->get();
        $rows=[];
        foreach ($events as $event=>$template) {
            $row=['label'=>$template['label'], 'enabled'=>(bool)(EmailOutbox::template($event)['enabled'] ?? false)];
            foreach (['queued','sending','sent','failed','skipped'] as $status) {
                $row[$status]=(int)($deliveries->first(fn ($delivery) => $delivery->event === $event && $delivery->status === $status)?->total ?? 0);
            }
            $rows[]=$row;
        }

        return ['reachable'=>$reachable->count(), 'rows'=>$rows, 'delivery_ready'=>EmailOutbox::deliveryReady()];
    }
}
