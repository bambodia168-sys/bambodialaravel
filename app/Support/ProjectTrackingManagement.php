<?php

namespace App\Support;

use App\Models\AccountNotification;
use App\Models\AuditEvent;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\ProjectTrackingController;

final class ProjectTrackingManagement
{
    public const STATES = ['monitoring', 'action_required', 'resolved'];
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];
    public const TASK_STATUSES = ['planned', 'in_progress', 'completed'];
    public const FILTERS = ['all', 'followups', 'unmanaged', 'archived'];

    /** Same verified marketplace project boundary as the participant workspace. */
    public static function query(): Builder
    {
        return MarketplaceOrder::query()->where('marketplace_orders.status', 'completed')
            ->whereHas('paidAttempt')
            ->whereIn('marketplace_listing_id', MarketplaceListing::query()->select('id')
                ->whereIn('type', ['service', 'project', 'freelance']))
            ->whereHas('serviceInquiry', fn (Builder $q) => $q
                ->whereColumn('client_id', 'marketplace_orders.buyer_id')
                ->whereColumn('creator_id', 'marketplace_orders.seller_id')
                ->whereColumn('marketplace_listing_id', 'marketplace_orders.marketplace_listing_id'));
    }

    public static function order(string $reference, bool $lock = false): MarketplaceOrder
    {
        return self::query()->matchingReference($reference)
            ->when($lock, fn (Builder $q) => $q->lockForUpdate())
            ->with('serviceInquiry')->firstOrFail();
    }

    public static function record(MarketplaceOrder $order)
    {
        return DB::table('order_tracking_oversight')->where('marketplace_order_id', $order->id)->first();
    }

    public static function actor(Request $request): User
    {
        $actor = $request->attributes->get('bambodia_api_owner') ?? $request->user();
        abort_unless($actor instanceof User && UserManagementAccess::allows($actor, 'project_tracking'), 403);
        return $actor;
    }

    public static function locked(MarketplaceOrder $order): bool
    {
        return in_array($order->serviceInquiry->deliveryStatus(), ['delivered', 'accepted'], true);
    }

    public static function recordValues(Request $request): array
    {
        return $request->validate([
            'state' => ['required', Rule::in(self::STATES)],
            'priority' => ['required', Rule::in(self::PRIORITIES)],
            'follow_up_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
            'note' => ['nullable', 'string', 'max:3000'],
        ]) + ['follow_up_on' => null, 'note' => null];
    }

    public static function taskValues(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:180'],
            'status' => ['required', Rule::in(self::TASK_STATUSES)],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
        ]) + ['due_on' => null];
    }

    public static function resourceValues(Request $request): array
    {
        $values = $request->validate([
            'kind' => ['required', Rule::in(ProjectTrackingController::RESOURCE_KINDS)],
            'title' => ['required', 'string', 'max:160'],
            'url' => ['bail', 'required', 'string', 'max:2048', 'url:https', function ($attribute, $value, $fail) {
                $parts = parse_url($value);
                if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
                    || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                    $fail(__('tracking.invalid_resource_url'));
                }
            }],
            'status' => ['required', Rule::in(ProjectTrackingController::RESOURCE_STATUSES)],
            'measured_on' => ['exclude_unless:kind,performance', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'performance_score' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:100'],
            'lcp_ms' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:3600000'],
            'tbt_ms' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:3600000'],
            'ttfb_ms' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:3600000'],
        ]);
        if ($values['kind'] === 'performance' && collect(['performance_score','lcp_ms','tbt_ms','ttfb_ms'])
            ->every(fn ($field) => ! isset($values[$field]))) {
            throw ValidationException::withMessages(['performance_score' => __('tracking.metric_required')]);
        }
        return $values + array_fill_keys(['measured_on','performance_score','lcp_ms','tbt_ms','ttfb_ms'], null);
    }

    public static function activity(Request $request, MarketplaceOrder $order, string $action, ?int $id = null, ?string $audience = null): void
    {
        $actor = self::actor($request);
        DB::table('order_tracking_oversight_events')->insert([
            'marketplace_order_id' => $order->id, 'actor_id' => $actor->id, 'action' => $action,
            'subject_id' => $id, 'audience' => $audience, 'created_at' => now(),
        ]);
        AuditEvent::record('order.tracking.oversight_changed', $actor, $request);
    }

    /** Deliberately limited to existing project participants, never arbitrary recipients. */
    public static function notify(Request $request, MarketplaceOrder $order, array $data): void
    {
        $recipients = match ($data['audience']) {
            'customer' => [$order->buyer_id],
            'creator' => [$order->seller_id],
            'both' => [$order->buyer_id, $order->seller_id],
        };
        foreach (array_unique($recipients) as $recipient) {
            AccountNotification::deliver((int) $recipient, 'order.tracking.staff_notice',
                $data['title'], $data['message'], route('tracking.orders.show', $order->reference(), false));
        }
        self::activity($request, $order, 'notice_sent', audience: $data['audience']);
    }
}
