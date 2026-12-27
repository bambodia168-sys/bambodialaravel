<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\MarketplaceOrder;
use App\Support\ProjectTrackingManagement as Manager;
use App\Support\TrackingWorkspaceView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ProjectTrackingManagementController extends Controller
{
    private function api(Request $request): bool
    {
        return $request->attributes->has('bambodia_api_owner');
    }

    public function index(Request $request)
    {
        $actor = Manager::actor($request);
        $values = $request->validate([
            'q' => ['nullable','string','max:120'],
            'filter' => ['nullable',Rule::in(Manager::FILTERS)],
            'status' => ['nullable',Rule::in(TrackingWorkspaceView::STAGES)],
            'layout' => ['nullable',Rule::in(['grid','list','board','timeline','calendar','reports'])],
            'month' => ['nullable','date_format:Y-m','regex:/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/'],
        ]);
        $filter = $values['filter'] ?? 'all';
        $stage = $values['status'] ?? '';
        $search = trim($values['q'] ?? '');
        $layout = $values['layout'] ?? 'grid';
        $month = TrackingWorkspaceView::month($values['month'] ?? null);
        $today = now()->toDateString();
        $query = Manager::query()->leftJoin('order_tracking_oversight as oversight', 'oversight.marketplace_order_id', '=', 'marketplace_orders.id')
            ->select('marketplace_orders.id', 'marketplace_orders.number', 'marketplace_orders.public_reference',
                'marketplace_orders.listing_title', 'marketplace_orders.buyer_name', 'marketplace_orders.seller_name', 'oversight.id as oversight_id', 'oversight.state as oversight_state',
                'oversight.priority as oversight_priority', 'oversight.follow_up_on as oversight_follow_up_on', 'oversight.archived_at as oversight_archived_at')
            ->when($filter === 'archived', fn (Builder $q) => $q->whereNotNull('oversight.archived_at'),
                fn (Builder $q) => $q->whereNull('oversight.archived_at'))
            ->when($filter === 'unmanaged', fn (Builder $q) => $q->whereNull('oversight.id'))
            ->when($filter === 'followups', fn (Builder $q) => $q->whereNotNull('oversight.follow_up_on')
                ->where('oversight.follow_up_on', '<=', now()->toDateString())->where('oversight.state', '!=', 'resolved'))
            ->when($stage !== '', fn (Builder $q) => $q->whereHas('serviceInquiry', fn (Builder $i) =>
                $stage === 'awaiting_requirements' ? $i->where(fn (Builder $s) => $s->whereNull('delivery_status')->orWhere('delivery_status', $stage))
                    : $i->where('delivery_status', $stage)))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $m) => $m->matchingReference($search)
                ->orWhere('listing_title', 'like', '%'.$search.'%')));
        $orders = $query->with('serviceInquiry')->orderByDesc('marketplace_orders.id')->paginate(12)->withQueryString();
        $ids = $orders->getCollection()->modelKeys();
        $tasksByOrder = DB::table('order_tracking_tasks')->whereIn('marketplace_order_id', $ids)->get()->groupBy('marketplace_order_id');
        if ($this->api($request)) {
            AuditEvent::record('developer.api.projects.read', $actor, $request);
            return response()->json(['data' => $orders->getCollection()->map(fn ($order) => $this->summary($order, $tasksByOrder->get($order->id, collect()))),
                'meta' => ['page'=>$orders->currentPage(),'last_page'=>$orders->lastPage(),'total'=>$orders->total()]])->header('Cache-Control','private, no-store');
        }
        $stats = DB::table('marketplace_orders')->whereIn('marketplace_orders.id',Manager::query()->select('marketplace_orders.id'))->leftJoin('order_tracking_oversight as oversight','oversight.marketplace_order_id','=','marketplace_orders.id')
            ->join('service_inquiries as project_stage','project_stage.marketplace_order_id','=','marketplace_orders.id')
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN oversight.archived_at IS NULL AND COALESCE(project_stage.delivery_status, 'awaiting_requirements') <> 'accepted' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN project_stage.delivery_status = 'accepted' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN oversight.archived_at IS NULL AND oversight.follow_up_on <= ? AND oversight.state <> 'resolved' THEN 1 ELSE 0 END) as followups,
                SUM(CASE WHEN oversight.id IS NULL THEN 1 ELSE 0 END) as unmanaged,
                SUM(CASE WHEN oversight.archived_at IS NOT NULL THEN 1 ELSE 0 END) as archived", [now()->toDateString()])->first();
        $events = collect();
        if (in_array($layout,['timeline','calendar'],true)) {
            $latestApproved = DB::table('order_tracking_extension_requests')->selectRaw('MAX(id)')
                ->whereIn('marketplace_order_id',$ids)->where('status','approved')->groupBy('marketplace_order_id');
            $targets = DB::table('order_tracking_extension_requests')->whereIn('id',$latestApproved)->pluck('proposed_due_on','marketplace_order_id');
            $events = $orders->getCollection()->flatMap(fn ($order) => TrackingWorkspaceView::events(
                $tasksByOrder->get($order->id,collect()),$targets->get($order->id),$order->listing_title,
                route('dashboard.tracking.show',$order->reference()).'#admin-tasks'
            ))->sortBy('date')->values();
        }
        return response()->view('tracking.admin.index', compact('orders','tasksByOrder','filter','stage','search','layout','stats','events','month','today'))->header('Cache-Control','private, no-store');
    }

    public function show(Request $request, string $reference)
    {
        $actor = Manager::actor($request);
        $order = Manager::order($reference);
        $record = Manager::record($order);
        $tasks = DB::table('order_tracking_tasks')->where('marketplace_order_id', $order->id)->orderBy('position')->get();
        $resources = DB::table('order_tracking_resources')->where('marketplace_order_id', $order->id)->latest('id')->limit(40)->get();
        $target = DB::table('order_tracking_extension_requests')->where('marketplace_order_id', $order->id)
            ->where('status','approved')->latest('id')->value('proposed_due_on');
        $events = DB::table('order_tracking_oversight_events as events')->leftJoin('users','users.id','=','events.actor_id')
            ->where('events.marketplace_order_id',$order->id)->select('events.*','users.name as actor_name')->latest('events.id')->limit(30)->get();
        $locked = Manager::locked($order);
        if ($this->api($request)) {
            AuditEvent::record('developer.api.projects.read', $actor, $request);
            // Explicit fields: no payment, chat, attachments, one-time notes or account credentials.
            return response()->json(['data' => $this->summary($order, $tasks, $record) + [
                'oversight' => $record ? collect((array)$record)->only(['state','priority','follow_up_on','note','archived_at','created_at','updated_at'])->all() : null,
                'tasks' => $tasks->map(fn ($task) => collect((array)$task)->only(['id','title','status','due_on','position'])->all()),
                'resources' => $resources->map(fn ($resource) => collect((array)$resource)->only(['id','kind','title','url','status','measured_on','performance_score','lcp_ms','tbt_ms','ttfb_ms'])->all()),
                'approved_target' => $target, 'delivery_locked' => $locked,
            ]])->header('Cache-Control','private, no-store');
        }
        return response()->view('tracking.admin.show', compact('order','record','tasks','resources','target','events','locked'))->header('Cache-Control','private, no-store');
    }

    private function summary(MarketplaceOrder $order, $tasks, $record = null): array
    {
        $stage = $order->serviceInquiry->deliveryStatus();
        return ['reference'=>$order->reference(),'title'=>$order->listing_title,'delivery_stage'=>$stage,
            'progress'=>TrackingWorkspaceView::progress($stage,$tasks),'tasks_count'=>$tasks->count(),
            'completed_tasks'=>$tasks->where('status','completed')->count(),
            'oversight_state'=>$record?->state ?? $order->oversight_state,'priority'=>$record?->priority ?? $order->oversight_priority,
            'follow_up_on'=>$record?->follow_up_on ?? $order->oversight_follow_up_on,'archived_at'=>$record?->archived_at ?? $order->oversight_archived_at];
    }

    private function finish(Request $request, string $reference, string $action, ?int $id = null, int $status = 200)
    {
        if ($this->api($request)) {
            return response()->json(['data'=>['reference'=>$reference,'action'=>$action,'id'=>$id]],$status)->header('Cache-Control','private, no-store');
        }
        return redirect()->route('dashboard.tracking.show',$reference)->with('status', __('tracking_admin.saved'));
    }

    public function store(Request $request, string $reference)
    {
        $actor = Manager::actor($request);
        $values = Manager::recordValues($request);
        $id = DB::transaction(function () use ($request,$reference,$actor,$values) {
            $order = Manager::order($reference,true);
            abort_if(Manager::record($order),409);
            $id = DB::table('order_tracking_oversight')->insertGetId($values + [
                'marketplace_order_id'=>$order->id,'created_by'=>$actor->id,'updated_by'=>$actor->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            Manager::activity($request,$order,'record_created',$id);
            return $id;
        },3);
        return $this->finish($request,$reference,'record_created',$id,201);
    }

    public function update(Request $request, string $reference)
    {
        $actor = Manager::actor($request);
        $values = Manager::recordValues($request);
        $id = DB::transaction(function () use ($request,$reference,$actor,$values) {
            $order = Manager::order($reference,true);
            $record = Manager::record($order);
            abort_unless($record,404);
            abort_if($record->archived_at !== null,409);
            DB::table('order_tracking_oversight')->where('id',$record->id)->update($values + ['updated_by'=>$actor->id,'updated_at'=>now()]);
            Manager::activity($request,$order,'record_updated',$record->id);
            return $record->id;
        },3);
        return $this->finish($request,$reference,'record_updated',$id);
    }

    public function archive(Request $request, string $reference)
    {
        return $this->archiveRecord($request,$reference,true);
    }

    public function restore(Request $request, string $reference)
    {
        return $this->archiveRecord($request,$reference,false);
    }

    private function archiveRecord(Request $request, string $reference, bool $archive)
    {
        $actor = Manager::actor($request);
        $action = $archive ? 'record_archived' : 'record_restored';
        $id = DB::transaction(function () use ($request,$reference,$actor,$archive,$action) {
            $order = Manager::order($reference,true);
            $record = Manager::record($order);
            abort_unless($record,404);
            abort_if(($record->archived_at !== null) === $archive,409);
            DB::table('order_tracking_oversight')->where('id',$record->id)->update([
                'archived_at'=>$archive ? now() : null,'updated_by'=>$actor->id,'updated_at'=>now(),
            ]);
            Manager::activity($request,$order,$action,$record->id);
            return $record->id;
        },3);
        return $this->finish($request,$reference,$action,$id);
    }

    public function storeTask(Request $request, string $reference)
    {
        $actor = Manager::actor($request);
        $values = Manager::taskValues($request);
        $id = DB::transaction(function () use ($request,$reference,$actor,$values) {
            $order = Manager::order($reference,true);
            abort_if(Manager::locked($order),409);
            $last = (int) DB::table('order_tracking_tasks')->where('marketplace_order_id',$order->id)->max('position');
            abort_if($last >= 20,409);
            $id = DB::table('order_tracking_tasks')->insertGetId($values + [
                'marketplace_order_id'=>$order->id,'created_by'=>$actor->id,'position'=>$last+1,
                'completed_at'=>$values['status']==='completed' ? now() : null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            Manager::activity($request,$order,'task_created',$id);
            return $id;
        },3);
        return $this->finish($request,$reference,'task_created',$id,201);
    }

    public function updateTask(Request $request, string $reference, int $task)
    {
        Manager::actor($request);
        $values = Manager::taskValues($request);
        DB::transaction(function () use ($request,$reference,$task,$values) {
            $order = Manager::order($reference,true);
            abort_if(Manager::locked($order),409);
            $query = DB::table('order_tracking_tasks')->where('marketplace_order_id',$order->id)->where('id',$task);
            $existing = $query->lockForUpdate()->first();
            abort_unless($existing,404);
            $query->update($values + ['completed_at'=>$values['status']==='completed' ? ($existing->completed_at ?? now()) : null,'updated_at'=>now()]);
            Manager::activity($request,$order,'task_updated',$task);
        },3);
        return $this->finish($request,$reference,'task_updated',$task);
    }

    public function destroyTask(Request $request, string $reference, int $task)
    {
        Manager::actor($request);
        DB::transaction(function () use ($request,$reference,$task) {
            $order = Manager::order($reference,true);
            abort_if(Manager::locked($order),409);
            $query = DB::table('order_tracking_tasks')->where('marketplace_order_id',$order->id);
            abort_unless((clone $query)->where('id',$task)->delete()===1,404);
            foreach ($query->orderBy('position')->get() as $index=>$remaining) {
                if ((int) $remaining->position !== $index+1) {
                    DB::table('order_tracking_tasks')->where('marketplace_order_id',$order->id)->where('id',$remaining->id)->update(['position'=>$index+1]);
                }
            }
            Manager::activity($request,$order,'task_removed',$task);
        },3);
        return $this->finish($request,$reference,'task_removed',$task);
    }

    public function storeResource(Request $request, string $reference)
    {
        $actor = Manager::actor($request);
        $values = Manager::resourceValues($request);
        $id = DB::transaction(function () use ($request,$reference,$actor,$values) {
            $order = Manager::order($reference,true);
            abort_if(Manager::locked($order),409);
            abort_if(DB::table('order_tracking_resources')->where('marketplace_order_id',$order->id)->count()>=40,409);
            $id = DB::table('order_tracking_resources')->insertGetId($values + [
                'marketplace_order_id'=>$order->id,'created_by'=>$actor->id,'created_at'=>now(),'updated_at'=>now(),
            ]);
            Manager::activity($request,$order,'resource_created',$id);
            return $id;
        },3);
        return $this->finish($request,$reference,'resource_created',$id,201);
    }

    public function updateResource(Request $request, string $reference, int $resource)
    {
        Manager::actor($request);
        $values = Manager::resourceValues($request);
        DB::transaction(function () use ($request,$reference,$resource,$values) {
            $order = Manager::order($reference,true);
            abort_if(Manager::locked($order),409);
            $query = DB::table('order_tracking_resources')->where('marketplace_order_id',$order->id)->where('id',$resource);
            abort_unless($query->lockForUpdate()->first(),404);
            $query->update($values + ['updated_at'=>now()]);
            Manager::activity($request,$order,'resource_updated',$resource);
        },3);
        return $this->finish($request,$reference,'resource_updated',$resource);
    }

    public function destroyResource(Request $request, string $reference, int $resource)
    {
        Manager::actor($request);
        DB::transaction(function () use ($request,$reference,$resource) {
            $order = Manager::order($reference,true);
            abort_if(Manager::locked($order),409);
            abort_unless(DB::table('order_tracking_resources')->where('marketplace_order_id',$order->id)->where('id',$resource)->delete()===1,404);
            Manager::activity($request,$order,'resource_removed',$resource);
        },3);
        return $this->finish($request,$reference,'resource_removed',$resource);
    }

    public function notify(Request $request, string $reference)
    {
        Manager::actor($request);
        $data = $request->validate([
            'audience'=>['required',Rule::in(['customer','creator','both'])],
            'title'=>['required','string','max:180'],
            'message'=>['required','string','max:500'],
        ]);
        DB::transaction(function () use ($request,$reference,$data) {
            Manager::notify($request,Manager::order($reference,true),$data);
        },3);
        return $this->finish($request,$reference,'notice_sent',status:201);
    }
}

