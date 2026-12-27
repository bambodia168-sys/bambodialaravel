<?php

namespace App\Http\Controllers;

use App\Models\AccountNotification;
use App\Models\AuditEvent;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\FreelanceContract;
use App\Models\ServiceInquiry;
use App\Support\TrackingWorkspaceView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ProjectTrackingController extends Controller
{
    private const TYPES = ['service', 'project', 'freelance'];
    private const TASK_STATUSES = ['planned', 'in_progress', 'completed'];
    public const RESOURCE_KINDS = ['repository', 'pull_request', 'pipeline', 'deployment', 'bug', 'documentation', 'performance'];
    public const RESOURCE_STATUSES = ['reference', 'pending', 'passed', 'failed', 'resolved'];

    public function creatorIndex(Request $request): Response
    {
        return $this->index($request, 'creator');
    }

    public function customerIndex(Request $request): Response
    {
        return $this->index($request, 'account');
    }

    public function index(Request $request, string $workspace): Response
    {
        abort_unless(config('commerce.enabled'), 404);
        abort_unless(in_array($workspace, ['creator', 'account'], true), 404);
        abort_if($workspace === 'creator' && ! $request->user()->isCreator(), 403);

        $filters = $request->validate([
            'type' => ['nullable', Rule::in(['all', ...self::TYPES])],
            'status' => ['nullable', Rule::in(['all', 'awaiting_requirements', 'in_progress', 'delivered',
                'revision_requested', 'accepted'])],
            'q' => ['nullable', 'string', 'max:120'],
            'view' => ['nullable', Rule::in(TrackingWorkspaceView::PORTFOLIO_VIEWS)],
            'month' => ['nullable', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/'],
        ]);
        $type = $filters['type'] ?? 'all';
        $status = $filters['status'] ?? 'all';
        $search = trim($filters['q'] ?? '');
        $view = $filters['view'] ?? 'overview';
        $month = TrackingWorkspaceView::month($filters['month'] ?? null);
        $ownerKey = $workspace === 'creator' ? 'seller_id' : 'buyer_id';
        $matchingOrders = MarketplaceOrder::query()->where($ownerKey, $request->user()->id)
            ->where('status', 'completed')
            ->whereHas('paidAttempt')
            ->whereIn('marketplace_listing_id', MarketplaceListing::query()->select('id')
                ->whereIn('type', self::TYPES)
                ->when($type !== 'all', fn (Builder $query) => $query->where('type', $type)))
            ->whereHas('serviceInquiry', fn (Builder $query) => $query
                ->whereColumn('client_id', 'marketplace_orders.buyer_id')
                ->whereColumn('creator_id', 'marketplace_orders.seller_id')
                ->whereColumn('marketplace_listing_id', 'marketplace_orders.marketplace_listing_id')
                ->when($status !== 'all', fn (Builder $filter) => $status === 'awaiting_requirements'
                    ? $filter->where(fn (Builder $q) => $q->whereNull('delivery_status')
                        ->orWhere('delivery_status', $status))
                    : $filter->where('delivery_status', $status)))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->matchingReference($search)->orWhere('listing_title', 'like', '%'.$search.'%')));
        $stageTotals = ServiceInquiry::query()
            ->whereIn('marketplace_order_id', (clone $matchingOrders)->select('marketplace_orders.id'))
            ->selectRaw('delivery_status, COUNT(*) as total')->groupBy('delivery_status')->get()
            ->groupBy(fn ($row) => $row->delivery_status ?? 'awaiting_requirements')
            ->map(fn ($rows) => (int) $rows->sum('total'));
        $orders = (clone $matchingOrders)->with(['serviceInquiry', 'paidAttempt'])
            ->latest('id')->paginate(12)->withQueryString();
        $contracts = FreelanceContract::query()
            ->where(fn (Builder $q) => $q->where('client_id', $request->user()->id)
                ->orWhere(fn (Builder $sub) => $sub->where('freelancer_id', $request->user()->id)
                    ->where('status', '!=', 'draft')))
            ->withCount(['milestones', 'milestones as accepted_milestones_count' =>
                fn (Builder $q) => $q->where('status', 'accepted')])
            ->latest('updated_at')->limit(5)->get();
        $listingTypes = MarketplaceListing::query()
            ->whereIn('id', $orders->getCollection()->pluck('marketplace_listing_id')->all())
            ->pluck('type', 'id');

        // Schedule data is bounded to the current page (12 verified orders).
        // No cross-account fetches, external APIs, or per-card queries.
        $ids = $orders->getCollection()->modelKeys();
        $tasksByOrder = DB::table('order_tracking_tasks')->whereIn('marketplace_order_id', $ids)
            ->orderBy('position')->get()->groupBy('marketplace_order_id');
        $latestApproved = DB::table('order_tracking_extension_requests')
            ->selectRaw('MAX(id)')->whereIn('marketplace_order_id', $ids)->where('status', 'approved')
            ->groupBy('marketplace_order_id');
        $targetDates = DB::table('order_tracking_extension_requests')->whereIn('id', $latestApproved)
            ->pluck('proposed_due_on', 'marketplace_order_id');
        $today = now()->toDateString();
        $projects = $orders->getCollection()->map(function ($order) use ($tasksByOrder, $targetDates, $today) {
            $tasks = $tasksByOrder->get($order->id, collect());
            $stage = $order->serviceInquiry->deliveryStatus();
            $target = $targetDates->get($order->id);
            $active = in_array($stage, ['awaiting_requirements', 'in_progress', 'revision_requested'], true);
            $overdue = $active ? $tasks->filter(fn ($task) => TrackingWorkspaceView::isOverdue($task, $today))->count() : 0;
            return [
                'order' => $order, 'stage' => $stage, 'tasks' => $tasks,
                'progress' => TrackingWorkspaceView::progress($stage, $tasks),
                'completed' => $tasks->where('status', 'completed')->count(),
                'overdue' => $overdue, 'target' => $target,
                'risk' => $active && ($overdue > 0 || ($target && $target < $today)),
            ];
        });
        $events = $projects->flatMap(fn ($project) => TrackingWorkspaceView::events(
            $project['tasks'], $project['target'], $project['order']->listing_title,
            route('tracking.orders.show', $project['order']->reference())
        ))->sortBy('date')->values();

        return response()->view('tracking.index', compact('orders', 'workspace', 'status', 'type', 'search',
            'listingTypes', 'contracts', 'view', 'month', 'projects', 'events', 'today', 'stageTotals'
        ))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $reference): Response
    {
        $order = $this->verifiedOrder($request, $reference);
        $filters = $request->validate([
            'task_view' => ['nullable', Rule::in(TrackingWorkspaceView::TASK_VIEWS)],
            'month' => ['nullable', 'date_format:Y-m', 'regex:/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/'],
        ]);
        $taskView = $filters['task_view'] ?? 'list';
        $month = TrackingWorkspaceView::month($filters['month'] ?? null);
        $today = now()->toDateString();
        $inquiry = $order->serviceInquiry;
        $inquiry->load(['client:id,name', 'creator:id,name']);
        $messageTotal = $inquiry->messages()->whereNull('tracking_topic_id')->count();
        $messages = $inquiry->messages()->whereNull('tracking_topic_id')->with(['sender:id,name', 'sender.userProfile', 'trackingAttachments'])
            ->latest('id')->limit(30)->get()->reverse()->values();
        $hasEarlierMessages = $messageTotal > $messages->count();
        $oneTimeNotes = \App\Models\TrackingOneTimeNote::query()
            ->where('marketplace_order_id', $order->id)
            ->where(fn (Builder $q) => $q->where('created_by', $request->user()->id)
                ->orWhere('recipient_id', $request->user()->id))
            ->latest('id')->limit(8)->get();
        $deliveries = $inquiry->deliveries()->latest('id')
            ->paginate(8, ['*'], 'deliveries');
        $currentDelivery = $inquiry->deliveries()->latest('id')->first();
        $tasks = DB::table('order_tracking_tasks')
            ->where('marketplace_order_id', $order->id)->orderBy('position')->get();
        $extensions = DB::table('order_tracking_extension_requests')
            ->where('marketplace_order_id', $order->id)->latest('id')->limit(10)->get();
        $pendingExtension = $extensions->firstWhere('status', 'pending');
        $targetDate = DB::table('order_tracking_extension_requests')->where('marketplace_order_id', $order->id)
            ->where('status', 'approved')->latest('id')->value('proposed_due_on');
        $completed = $tasks->where('status', 'completed')->count();
        $deliveryStatus = $inquiry->deliveryStatus();
        $progress = TrackingWorkspaceView::progress($deliveryStatus, $tasks);
        $events = TrackingWorkspaceView::events($tasks, $targetDate, $order->listing_title,
            route('tracking.orders.show', $order->reference()))->sortBy('date')->values();
        $overdueTasks = $tasks->filter(fn ($task) => TrackingWorkspaceView::isOverdue($task, $today))->count();

        $timeline = collect([[
            'time' => $order->completed_at, 'title' => 'Verified order opened',
            'description' => 'The private delivery workspace became available.', 'type' => 'order',
        ]]);
        foreach ($tasks as $task) {
            $timeline->push([
                'time' => $task->status === 'completed' ? $task->completed_at : $task->created_at,
                'title' => $task->status === 'completed' ? 'Task completed' : 'Task planned',
                'description' => $task->title, 'type' => 'task',
            ]);
        }
        foreach ($inquiry->messages()->with('sender:id,name')->latest('id')->limit(30)->get() as $message) {
            $timeline->push([
                'time' => $message->created_at,
                'title' => str_starts_with($message->body, "Order requirements\n\n")
                    ? 'Requirements submitted' : 'Message from '.($message->sender?->name ?? 'participant'),
                'description' => str_starts_with($message->body, "Order requirements\n\n")
                    ? 'Buyer supplied the project brief.' : 'Private conversation updated.',
                'type' => 'message',
            ]);
        }
        foreach ($inquiry->deliveries()->latest('id')->limit(20)->get() as $delivery) {
            $timeline->push(['time' => $delivery->created_at,
                'title' => 'Deliverable submitted', 'description' => 'A delivery is ready for customer review.',
                'type' => 'delivery']);
            if ($delivery->decided_at) {
                $timeline->push(['time' => $delivery->decided_at,
                    'title' => $delivery->decision === 'accepted' ? 'Delivery accepted' : 'Changes requested',
                    'description' => 'Customer decision recorded.', 'type' => 'review']);
            }
        }
        foreach ($extensions as $extension) {
            $timeline->push(['time' => $extension->created_at,
                'title' => 'Schedule change requested', 'description' => 'Proposed date: '.$extension->proposed_due_on,
                'type' => 'extension']);
            if ($extension->responded_at) {
                $timeline->push(['time' => $extension->responded_at,
                    'title' => $extension->status === 'approved' ? 'Schedule change approved' : 'Schedule change declined',
                    'description' => 'Decision logged by the other participant.', 'type' => 'extension']);
            }
        }
        $timeline = $timeline->filter(fn (array $entry) => $entry['time'] !== null)
            ->sortByDesc('time')->take(24)->values();

        $resources = DB::table('order_tracking_resources')->where('marketplace_order_id', $order->id)
            ->latest('id')->limit(40)->get();
        $creatorView = (int) $request->user()->id === (int) $order->seller_id;
        $listingType = MarketplaceListing::query()->whereKey($order->marketplace_listing_id)->value('type');
        return response()->view('tracking.show', compact(
            'order', 'inquiry', 'messages', 'messageTotal', 'hasEarlierMessages', 'oneTimeNotes', 'deliveries', 'currentDelivery',
            'tasks', 'extensions', 'pendingExtension', 'targetDate', 'completed',
            'deliveryStatus', 'progress', 'timeline', 'creatorView', 'listingType',
            'taskView', 'month', 'today', 'events', 'overdueTasks', 'resources'
        ))->header('Cache-Control', 'private, no-store');
    }

    public function addTask(Request $request, string $reference): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference, sellerOnly: true);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:5', 'max:180'],
            'due_on' => ['nullable', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);
        DB::transaction(function () use ($request, $order, $data) {
            $order = $this->lockOrder($request, $order->id, sellerOnly: true);
            abort_if(in_array($order->serviceInquiry->deliveryStatus(), ['accepted','delivered'], true), 409,
                'Tasks cannot be added during customer review or after acceptance.');
            $last = (int) DB::table('order_tracking_tasks')->where('marketplace_order_id', $order->id)->max('position');
            abort_if($last >= 20, 409, 'A maximum of twenty tracking tasks is supported.');
            DB::table('order_tracking_tasks')->insert([
                'marketplace_order_id' => $order->id, 'created_by' => $request->user()->id,
                'title' => $data['title'], 'due_on' => $data['due_on'] ?? null,
                'position' => $last + 1, 'status' => 'planned', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->notify($request, $order, 'task_added', 'New tracking task',
                'Your project workspace has a new task.');
        }, 3);
        return $this->back($order, 'Tracking task added.');
    }

    public function updateTask(Request $request, string $reference, int $task): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference, sellerOnly: true);
        $data = $request->validate([
            'status' => ['required', Rule::in(self::TASK_STATUSES)],
            'task_view' => ['nullable', Rule::in(TrackingWorkspaceView::TASK_VIEWS)],
        ]);
        DB::transaction(function () use ($request, $order, $task, $data) {
            $locked = $this->lockOrder($request, $order->id, sellerOnly: true);
            abort_if(in_array($locked->serviceInquiry->deliveryStatus(), ['accepted', 'delivered'], true), 409,
                'This delivery is under review or already accepted.');
            $record = DB::table('order_tracking_tasks')->where('marketplace_order_id', $locked->id)
                ->where('id', $task)->lockForUpdate()->first();
            abort_unless($record !== null, 404);
            DB::table('order_tracking_tasks')->where('id', $record->id)->update([
                'status' => $data['status'], 'completed_at' => $data['status'] === 'completed' ? now() : null,
                'updated_at' => now(),
            ]);
            $this->notify($request, $locked, 'task_updated', 'Tracking task updated',
                'The creator updated project checklist progress.');
        }, 3);
        if (($data['task_view'] ?? null) === 'board') {
            return redirect()->route('tracking.orders.show', ['reference' => $order->reference(), 'task_view' => 'board'])
                ->withFragment('tracking-tasks')->with('status', 'Task progress updated.');
        }
        return $this->back($order, 'Task progress updated.');
    }

    public function addResource(Request $request, string $reference): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference, sellerOnly: true);
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::RESOURCE_KINDS)],
            'title' => ['required', 'string', 'max:160'],
            'url' => ['bail', 'required', 'string', 'max:2048', 'url:https', function ($attribute, $value, $fail) {
                $parts = parse_url($value);
                if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
                    || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                    $fail(__('tracking.invalid_resource_url'));
                }
            }],
            'status' => ['required', Rule::in(self::RESOURCE_STATUSES)],
            'measured_on' => ['exclude_unless:kind,performance', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'performance_score' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:100'],
            'lcp_ms' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:3600000'],
            'tbt_ms' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:3600000'],
            'ttfb_ms' => ['exclude_unless:kind,performance', 'nullable', 'integer', 'min:0', 'max:3600000'],
        ]);
        if ($data['kind'] === 'performance' && collect(['performance_score','lcp_ms','tbt_ms','ttfb_ms'])
            ->every(fn ($field) => ! isset($data[$field]))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['performance_score' => __('tracking.metric_required')]);
        }
        DB::transaction(function () use ($request, $order, $data) {
            $locked = $this->lockOrder($request, $order->id, sellerOnly: true);
            abort_if(in_array($locked->serviceInquiry->deliveryStatus(), ['accepted','delivered'], true), 409);
            abort_if(DB::table('order_tracking_resources')->where('marketplace_order_id', $locked->id)->count() >= 40, 409);
            DB::table('order_tracking_resources')->insert($data + [
                'marketplace_order_id' => $locked->id, 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->notify($request, $locked, 'resource_added', 'Project reference added', 'The creator added a project reference.');
        }, 3);
        return redirect()->route('tracking.orders.show', $order->reference())->withFragment('tracking-resources')
            ->with('status', __('tracking.resource_added'));
    }

    public function updateResource(Request $request, string $reference, int $resource): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference, sellerOnly: true);
        $data = $request->validate(['status' => ['required', Rule::in(self::RESOURCE_STATUSES)]]);
        DB::transaction(function () use ($request, $order, $resource, $data) {
            $locked = $this->lockOrder($request, $order->id, sellerOnly: true);
            abort_if(in_array($locked->serviceInquiry->deliveryStatus(), ['accepted','delivered'], true), 409);
            $record = DB::table('order_tracking_resources')->where('marketplace_order_id', $locked->id)
                ->where('id', $resource)->lockForUpdate()->first();
            abort_unless($record !== null, 404);
            if ($record->status !== $data['status']) {
                DB::table('order_tracking_resources')->where('id', $resource)
                    ->update(['status'=>$data['status'], 'updated_at'=>now()]);
                $this->notify($request, $locked, 'resource_updated', 'Project reference updated', 'The creator updated a project reference.');
            }
        }, 3);
        return redirect()->route('tracking.orders.show', $order->reference())->withFragment('tracking-resources')
            ->with('status', __('tracking.resource_updated'));
    }

    public function deleteResource(Request $request, string $reference, int $resource): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference, sellerOnly: true);
        DB::transaction(function () use ($request, $order, $resource) {
            $locked = $this->lockOrder($request, $order->id, sellerOnly: true);
            abort_if(in_array($locked->serviceInquiry->deliveryStatus(), ['accepted','delivered'], true), 409);
            $deleted = DB::table('order_tracking_resources')->where('marketplace_order_id', $locked->id)
                ->where('id', $resource)->delete();
            abort_unless($deleted === 1, 404);
            $this->notify($request, $locked, 'resource_removed', 'Project reference removed', 'The creator removed a project reference.');
        }, 3);
        return redirect()->route('tracking.orders.show', $order->reference())->withFragment('tracking-resources')
            ->with('status', __('tracking.resource_removed'));
    }

    public function requestExtension(Request $request, string $reference): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference);
        $data = $request->validate([
            'proposed_due_on' => ['required', 'date', 'after:today', 'before_or_equal:'.now()->addYear()->toDateString()],
            'reason' => ['required', 'string', 'min:20', 'max:2500'],
        ]);
        DB::transaction(function () use ($order, $request, $data) {
            $locked = $this->lockOrder($request, $order->id);
            abort_if($locked->serviceInquiry->deliveryStatus() === 'accepted', 409,
                'Completed delivery dates cannot be changed.');
            abort_if(DB::table('order_tracking_extension_requests')
                ->where('marketplace_order_id', $locked->id)->where('status', 'pending')->exists(),
                409, 'Another schedule request is awaiting a decision.');
            DB::table('order_tracking_extension_requests')->insert([
                'marketplace_order_id' => $locked->id, 'requested_by' => $request->user()->id,
                'proposed_due_on' => $data['proposed_due_on'], 'reason' => $data['reason'],
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->notify($request, $locked, 'schedule_requested', 'Project schedule change requested',
                'The other participant requested a new tracking target date.');
        }, 3);
        return $this->back($order, 'Schedule change requested. The other party must approve it.');
    }

    public function decideExtension(Request $request, string $reference, int $extension): RedirectResponse
    {
        $order = $this->verifiedOrder($request, $reference);
        $values = $request->validate(['decision' => ['required', Rule::in(['approved', 'declined'])]]);
        DB::transaction(function () use ($request, $order, $extension, $values) {
            $locked = $this->lockOrder($request, $order->id);
            abort_if($locked->serviceInquiry->deliveryStatus() === 'accepted', 409);
            $record = DB::table('order_tracking_extension_requests')
                ->where('marketplace_order_id', $locked->id)->where('id', $extension)->lockForUpdate()->first();
            abort_unless($record !== null, 404);
            abort_unless($record->status === 'pending', 409);
            abort_if((int) $record->requested_by === (int) $request->user()->id, 403,
                'Your own request needs a decision by the other participant.');
            DB::table('order_tracking_extension_requests')->where('id', $record->id)->update([
                'status' => $values['decision'], 'responded_by' => $request->user()->id,
                'responded_at' => now(), 'updated_at' => now(),
            ]);
            $this->notify($request, $locked, 'schedule_'.$values['decision'],
                'Project schedule request '.$values['decision'],
                'The other participant has answered your tracking schedule request.');
        }, 3);
        return $this->back($order, 'Schedule decision recorded.');
    }

    private function verifiedOrder(Request $request, string $reference, bool $sellerOnly = false): MarketplaceOrder
    {
        return \App\Support\VerifiedTrackingOrder::resolve($request, $reference, $sellerOnly);
    }

    private function lockOrder(Request $request, int $id, bool $sellerOnly = false): MarketplaceOrder
    {
        $order = MarketplaceOrder::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        return $this->verifiedOrder($request, $order->reference(), $sellerOnly);
    }

    private function notify(Request $request, MarketplaceOrder $order, string $event, string $title, string $body): void
    {
        $recipient = (int) $order->buyer_id === (int) $request->user()->id
            ? (int) $order->seller_id : (int) $order->buyer_id;
        AccountNotification::deliver($recipient, 'order.tracking.'.$event, $title, $body,
            route('tracking.orders.show', $order->reference(), false));
        AuditEvent::record('order.tracking.'.$event, $request->user(), $request);
    }

    private function back(MarketplaceOrder $order, string $message): RedirectResponse
    {
        return redirect()->route('tracking.orders.show', $order->reference())
            ->with('status', $message);
    }
}

