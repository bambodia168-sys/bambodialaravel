<?php

namespace App\Http\Controllers;

use App\Models\AccountNotification;
use App\Models\AuditEvent;
use App\Models\ServiceInquiry;
use App\Models\ServiceInquiryMessage;
use App\Models\TrackingMessageAttachment;
use App\Models\TrackingOneTimeNote;
use App\Support\ContractArtifact;
use App\Support\TrackingYouTubeContent;
use App\Support\SupportTicketFiles;
use App\Support\VaultMalwareScanner;
use App\Support\VerifiedTrackingOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class TrackingConversationController extends Controller
{
    private const LIMIT = 30;

    private const TOPIC_LIMIT = 16;

    private function orderTopics($order)
    {
        return DB::table('tracking_conversation_topics')->where('marketplace_order_id', $order->id);
    }

    private function topic($order, ?int $id, bool $writing = false): ?object
    {
        if ($id === null) return null; // Existing inquiry messages remain the General conversation.
        $query = $this->orderTopics($order)->where('id', $id);
        $record = ($writing ? $query->lockForUpdate() : $query)->first();
        abort_unless($record, 404);
        abort_if($writing && $record->archived_at !== null, 409, 'This conversation is archived.');
        return $record;
    }

    private function lockOpenInquiry($order): ServiceInquiry
    {
        $inquiry = ServiceInquiry::query()->whereKey($order->serviceInquiry->id)->lockForUpdate()->firstOrFail();
        abort_unless($inquiry->status === 'open' && $inquiry->hasVerifiedOrder()
            && (int) $inquiry->client_id === (int) $order->buyer_id
            && (int) $inquiry->creator_id === (int) $order->seller_id, 409);
        return $inquiry;
    }

    private function topicDirectory(Request $request, $order): array
    {
        $counts = $order->serviceInquiry->messages()->selectRaw('tracking_topic_id, COUNT(*) AS total')
            ->groupBy('tracking_topic_id')->get()->keyBy(fn ($entry) => (int) $entry->tracking_topic_id);
        $open = $order->serviceInquiry->status === 'open';
        $topics = $this->orderTopics($order)->orderBy('id')->limit(self::TOPIC_LIMIT)->get();
        return [
            'topics' => array_merge([['id'=>0,'title'=>__('tracking_v3.general_chat'),'archived'=>false,
                'can_manage'=>false,'total'=>(int) ($counts->get(0)?->total ?? 0)]],
                $topics->map(fn ($topic) => ['id'=>(int) $topic->id,'title'=>$topic->title,
                    'archived'=>$topic->archived_at !== null,
                    'can_manage'=>$open && (int) $topic->created_by === (int) $request->user()->id,
                    'total'=>(int) ($counts->get((int) $topic->id)?->total ?? 0)])->all()),
            'can_create'=>$open && $topics->count() < self::TOPIC_LIMIT,
        ];
    }

    public function topics(Request $request, string $reference): JsonResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        return $this->privateJson($this->topicDirectory($request, $order));
    }

    public function createTopic(Request $request, string $reference): JsonResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        $values = $request->validate(['title'=>['required','string','min:2','max:80']]);
        $id = DB::transaction(function () use ($request, $order, $values) {
            $this->lockOpenInquiry($order);
            abort_if($this->orderTopics($order)->count() >= self::TOPIC_LIMIT, 409, 'Conversation limit reached.');
            return DB::table('tracking_conversation_topics')->insertGetId([
                'marketplace_order_id'=>$order->id,'created_by'=>$request->user()->id,
                'title'=>trim($values['title']),'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        return $this->privateJson(['id'=>$id] + $this->topicDirectory($request,$order), 201);
    }

    public function updateTopic(Request $request, string $reference, int $topic): JsonResponse
    {
        $order = VerifiedTrackingOrder::resolve($request,$reference);
        $values = $request->validate(['title'=>['sometimes','required','string','min:2','max:80'],
            'archived'=>['sometimes','required','boolean']]);
        DB::transaction(function () use ($request,$order,$topic,$values) {
            $this->lockOpenInquiry($order);
            $record = $this->orderTopics($order)->where('id',$topic)->lockForUpdate()->first();
            abort_unless($record && (int) $record->created_by === (int) $request->user()->id,404);
            $updates = ['updated_at'=>now()];
            if (isset($values['title'])) $updates['title'] = trim($values['title']);
            if (array_key_exists('archived',$values)) $updates['archived_at'] = $values['archived'] ? now() : null;
            $this->orderTopics($order)->where('id',$topic)->update($updates);
        });
        return $this->privateJson($this->topicDirectory($request,$order));
    }

    private function messageQuery($order, ?int $topic)
    {
        return $order->serviceInquiry->messages()->where('tracking_topic_id',$topic);
    }

    public function messages(Request $request, string $reference): JsonResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        $filters = $request->validate([
            'topic' => ['nullable', 'integer', 'min:1'],
            'after' => ['nullable', 'integer', 'min:0'],
            'before' => ['nullable', 'integer', 'min:1'],
            'known' => ['nullable','array','max:60'],
            'known.*' => ['integer','min:0','max:2147483647'],
        ]);
        abort_if(isset($filters['after'], $filters['before']), 422, 'Use only one message cursor.');
        $topic = isset($filters['topic']) ? (int) $filters['topic'] : null;
        $topicRecord = $this->topic($order, $topic);
        $query = $this->messageQuery($order, $topic)
            ->with(['sender:id,name', 'sender.userProfile', 'trackingAttachments'])
            ->when(isset($filters['after']), fn ($q) => $q->where('id', '>', $filters['after']))
            ->when(isset($filters['before']), fn ($q) => $q->where('id', '<', $filters['before']));
        // New messages advance forward; older messages page backward.
        $records = isset($filters['after'])
            ? $query->orderBy('id')->limit(self::LIMIT)->get()
            : $query->orderByDesc('id')->limit(self::LIMIT)->get()->reverse()->values();
        $first = $records->first()?->id;
        $last = $records->last()?->id;
        $hasMore = isset($filters['after'])
            ? ($last && $this->messageQuery($order, $topic)->where('id', '>', $last)->exists())
            : ($first && $this->messageQuery($order, $topic)->where('id', '<', $first)->exists());

        // A bounded revision check updates edited or withdrawn messages already displayed.
        $known = $filters['known'] ?? [];
        $ids = array_filter(array_keys($known), fn ($id) => ctype_digit((string) $id) && (int) $id > 0);
        $changes = collect();
        if ($ids !== []) {
            $changed = $this->messageQuery($order, $topic)->whereIn('id', $ids)
                ->get(['id','tracking_revision'])->filter(fn ($message) =>
                    (int) $message->tracking_revision !== (int) ($known[$message->id] ?? 0))->modelKeys();
            if ($changed !== []) {
                $changes = $this->messageQuery($order, $topic)->whereIn('id', $changed)
                    ->with(['sender:id,name','sender.userProfile','trackingAttachments'])->get();
            }
        }

        return $this->privateJson([
            'changes' => $changes->map(fn ($message) => $this->renderMessage($message, $order))->implode(''),
            'html' => $records->map(fn ($message) => $this->renderMessage($message, $order))->implode(''),
            'first_id' => $first, 'last_id' => $last,
            'has_more' => (bool) $hasMore,
            'archived' => $topicRecord?->archived_at !== null,
            'total' => $this->messageQuery($order, $topic)->count(),
        ]);
    }

    public function send(Request $request, string $reference): JsonResponse|RedirectResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        $inquiry = $order->serviceInquiry;
        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:40000'],
            'topic' => ['nullable','integer','min:1'],
        ]);
        $topic = isset($validated['topic']) ? (int) $validated['topic'] : null;
        $this->topic($order,$topic);
        $files = SupportTicketFiles::validate($request);
        $body = trim((string) ($validated['message'] ?? ''));
        if ($body === '' && $files !== []) {
            $body = '<p>Reference files attached.</p>';
        }
        $safeBody = TrackingYouTubeContent::prepare($body);
        $savedPaths = [];

        try {
            $message = DB::transaction(function () use ($request, $inquiry, $order, $safeBody, $files, $topic, &$savedPaths) {
                // Checking the locked inquiry prevents a message from being sent after closure.
                $locked = ServiceInquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();
                abort_unless($locked->status === 'open' && $locked->hasVerifiedOrder()
                    && (int) $locked->client_id === (int) $order->buyer_id
                    && (int) $locked->creator_id === (int) $order->seller_id, 409,
                    'This conversation is no longer available.');

                $this->topic($order,$topic,true);
                $message = $locked->messages()->create([
                    'sender_id' => $request->user()->id, 'body' => $safeBody,
                    'content_format' => 'html', 'tracking_managed' => true, 'tracking_topic_id' => $topic,
                ]);
                foreach ($files as $file) {
                    $this->storeAttachment($file, $order->id, $message, $request, $savedPaths);
                }
                $locked->touch();
                $recipient = (int) $locked->client_id === (int) $request->user()->id
                    ? (int) $locked->creator_id : (int) $locked->client_id;
                AccountNotification::deliver($recipient, 'inquiry.replied', 'New project tracking message',
                    'You have a new private message about an active order.',
                    route('tracking.orders.show', ['reference'=>$order->reference()] + ($topic ? ['conversation'=>$topic] : []), false).'#tracking-conversation');
                AuditEvent::record('inquiry.replied', $request->user(), $request);
                return $message;
            });
        } catch (Throwable $e) {
            // Database rollback never automatically deletes bytes in private local storage.
            if ($savedPaths !== []) {
                Storage::disk('local')->delete($savedPaths);
            }
            throw $e;
        }

        if ($request->expectsJson()) {
            $message->load(['sender:id,name', 'sender.userProfile', 'trackingAttachments']);
            return $this->privateJson([
                'message' => $this->renderMessage($message, $order),
                'id' => $message->id,
                'total' => $this->messageQuery($order,$topic)->count(),
            ], 201);
        }
        // Progressive fallback for clients without JavaScript: no "Message sent" banner.
        return redirect()->to(route('tracking.orders.show', ['reference'=>$order->reference()] + ($topic ? ['conversation'=>$topic] : [])).'#tracking-conversation');
    }

    /** Only the sender may edit a message created with the tracking composer.
     * Legacy briefs, delivery records, and other inquiry messages remain immutable here.
     */
    public function update(Request $request, string $reference, int $message): JsonResponse|RedirectResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        $values = $request->validate([
            'message' => ['nullable','string','max:40000'],
            'revision' => ['required','integer','min:0'],
            'remove_attachments' => ['nullable','array','max:4'],
            'remove_attachments.*' => ['required','uuid','distinct'],
        ]);
        $files = SupportTicketFiles::validate($request);
        $newPaths = [];
        $removedPaths = [];
        try {
            $record = DB::transaction(function () use ($request,$order,$message,$values,$files,&$newPaths,&$removedPaths) {
                $record = $this->editable($request,$order,$message);
                abort_unless((int) $record->tracking_revision === (int) $values['revision'],409,'This message changed. Reopen the editor and retry.');
                $attachments = $record->trackingAttachments()->where('marketplace_order_id',$order->id)->get();
                $remove = collect($values['remove_attachments'] ?? []);
                abort_unless($remove->diff($attachments->pluck('public_id'))->isEmpty(),422,'Invalid attachment selection.');
                $retained = $attachments->reject(fn ($item) => $remove->contains($item->public_id));
                if ($retained->count()+count($files)>SupportTicketFiles::MAX_COUNT
                    || $retained->sum('bytes')+array_sum(array_map(fn ($file) => $file->getSize(),$files))>20*1024*1024) {
                    throw ValidationException::withMessages(['attachments'=>'Keep up to four attachments, 20 MB combined.']);
                }
                $body = trim((string) ($values['message'] ?? ''));
                if ($body === '' && ($retained->isNotEmpty() || $files !== [])) {
                    $body = '<p>Reference files attached.</p>';
                }
                $safe = TrackingYouTubeContent::prepare($body);
                foreach ($attachments->filter(fn ($item) => $remove->contains($item->public_id)) as $item) {
                    $removedPaths[] = $item->storage_path;
                    $item->delete();
                    AuditEvent::record('order.tracking.chat.attachment_removed',$request->user(),$request);
                }
                foreach ($files as $file) {
                    $this->storeAttachment($file,$order->id,$record,$request,$newPaths);
                }
                $record->update(['body'=>$safe,'content_format'=>'html','tracking_edited_at'=>now(),
                    'tracking_revision'=>(int) $record->tracking_revision+1]);
                AuditEvent::record('order.tracking.chat.edited',$request->user(),$request);
                return $record;
            });
        } catch (Throwable $error) {
            if ($newPaths !== []) Storage::disk('local')->delete($newPaths);
            throw $error;
        }
        $this->removePrivateBytes($order->id,$removedPaths);
        return $this->mutationResponse($request,$order,$record);
    }

    public function withdraw(Request $request, string $reference, int $message): JsonResponse|RedirectResponse
    {
        $order = VerifiedTrackingOrder::resolve($request,$reference);
        $values = $request->validate(['revision'=>['required','integer','min:0']]);
        $removedPaths = [];
        $record = DB::transaction(function () use ($request,$order,$message,$values,&$removedPaths) {
            $record = $this->editable($request,$order,$message);
            abort_unless((int) $record->tracking_revision === (int) $values['revision'],409,'This message changed. Refresh and retry.');
            foreach ($record->trackingAttachments()->where('marketplace_order_id',$order->id)->get() as $file) {
                $removedPaths[] = $file->storage_path;
                $file->delete();
            }
            // Keep the inquiry timeline/audit identity, but redact the message and revoke its attachments.
            $record->update(['body'=>'[Message withdrawn]','content_format'=>'plain','tracking_withdrawn_at'=>now(),
                'tracking_revision'=>(int) $record->tracking_revision+1]);
            AuditEvent::record('order.tracking.chat.withdrawn',$request->user(),$request);
            return $record;
        });
        $this->removePrivateBytes($order->id,$removedPaths);
        return $this->mutationResponse($request,$order,$record);
    }

    private function editable(Request $request, $order, int $id): ServiceInquiryMessage
    {
        $inquiry = ServiceInquiry::query()->whereKey($order->serviceInquiry->id)->lockForUpdate()->firstOrFail();
        abort_unless($inquiry->status === 'open' && $inquiry->hasVerifiedOrder()
            && (int) $inquiry->client_id === (int) $order->buyer_id
            && (int) $inquiry->creator_id === (int) $order->seller_id,409);
        $message = $inquiry->messages()->whereKey($id)->where('sender_id',$request->user()->id)
            ->where('tracking_managed',true)->lockForUpdate()->firstOrFail();
        $this->topic($order,$message->tracking_topic_id === null ? null : (int) $message->tracking_topic_id,true);
        abort_if($message->tracking_withdrawn_at !== null,409,'This message was withdrawn.');
        return $message;
    }

    private function removePrivateBytes(int $orderId, array $paths): void
    {
        // Never remove arbitrary paths, even if an attachment record has been corrupted.
        foreach ($paths as $path) {
            if (preg_match('#^tracking-conversation/'.$orderId.'/[a-f0-9-]{36}$#D',$path)) {
                try { Storage::disk('local')->delete($path); }
                catch (Throwable $error) { Log::warning('tracking.attachment.cleanup_failed'); }
            }
        }
    }

    private function mutationResponse(Request $request, $order, ServiceInquiryMessage $record): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            $record->load(['sender:id,name','sender.userProfile','trackingAttachments']);
            return $this->privateJson(['message'=>$this->renderMessage($record,$order),'id'=>$record->id,
                'total'=>$this->messageQuery($order,$record->tracking_topic_id === null ? null : (int) $record->tracking_topic_id)->count()]);
        }
        return redirect()->to(route('tracking.orders.show',$order->reference()).'#tracking-conversation');
    }

    public function download(Request $request, string $reference, string $attachment): BinaryFileResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        $record = TrackingMessageAttachment::query()
            ->where('marketplace_order_id', $order->id)
            ->where('public_id', $attachment)
            ->whereHas('message', fn ($query) => $query->where('service_inquiry_id', $order->serviceInquiry->id))
            ->firstOrFail();
        abort_unless($record->scan_status === 'clean'
            && preg_match('#^tracking-conversation/'.(int)$order->id.'/[a-f0-9-]{36}$#D', $record->storage_path),
            404);
        $path = ContractArtifact::verifyStoredFile($record->storage_path, $record->sha256, (int) $record->bytes);
        abort_unless($path !== null, 409, 'File integrity verification failed.');
        AuditEvent::record('order.tracking.chat.attachment_downloaded', $request->user(), $request);
        return response()->download($path, $record->original_name, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }

    public function shareOnce(Request $request, string $reference): JsonResponse
    {
        // Require AJAX to keep private contents out of flashed session input.
        abort_unless($request->expectsJson(), 406);
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        $data = $request->validate([
            'label' => ['required', 'string', 'min:3', 'max:100'],
            'content' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $note = DB::transaction(function () use ($request, $order, $data) {
            $pending = TrackingOneTimeNote::query()
                ->where('marketplace_order_id', $order->id)
                ->whereNull('opened_at')->whereNull('revoked_at')
                ->where('expires_at', '>', now())->count();
            abort_if($pending >= 5, 409, 'Maximum five active one-time notes per order.');
            $recipient = (int) $order->buyer_id === (int) $request->user()->id
                ? (int) $order->seller_id : (int) $order->buyer_id;

            $record = TrackingOneTimeNote::query()->create([
                'marketplace_order_id' => $order->id,
                'created_by' => $request->user()->id,
                'recipient_id' => $recipient,
                'label' => trim($data['label']),
                'ciphertext' => Crypt::encryptString($data['content']),
                'expires_at' => now()->addDays(3),
            ]);
            AccountNotification::deliver($recipient, 'inquiry.replied', 'One-time handover available',
                'A private one-time note is available in Project Tracking.',
                route('tracking.orders.show', $order->reference(), false));
            AuditEvent::record('order.tracking.one_time.shared', $request->user(), $request);
            return $record;
        }, 3);

        return $this->privateJson([
            'note' => $this->renderNote($note, $order),
            'id' => $note->public_id,
        ], 201);
    }

    public function openOnce(Request $request, string $reference, string $note): JsonResponse
    {
        abort_unless($request->expectsJson(), 406);
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        // Locked, destructive read: only the recipient can use this once.
        $content = DB::transaction(function () use ($request, $order, $note) {
            $record = TrackingOneTimeNote::query()
                ->where('marketplace_order_id', $order->id)
                ->where('public_id', $note)->lockForUpdate()->firstOrFail();
            abort_unless((int) $record->recipient_id === (int) $request->user()->id, 404);
            abort_unless($record->isAvailable(), 410, 'This note has expired or was already opened.');
            $text = Crypt::decryptString($record->ciphertext);
            $record->update(['ciphertext' => null, 'opened_at' => now()]);
            AuditEvent::record('order.tracking.one_time.opened', $request->user(), $request);
            return $text;
        }, 3);

        return $this->privateJson(['content' => $content, 'opened' => true]);
    }

    public function revokeOnce(Request $request, string $reference, string $note): JsonResponse|RedirectResponse
    {
        $order = VerifiedTrackingOrder::resolve($request, $reference);
        DB::transaction(function () use ($request, $order, $note) {
            $record = TrackingOneTimeNote::query()
                ->where('marketplace_order_id', $order->id)
                ->where('public_id', $note)->lockForUpdate()->firstOrFail();
            abort_unless((int) $record->created_by === (int) $request->user()->id, 404);
            abort_unless($record->opened_at === null, 409, 'An opened note cannot be revoked.');
            $record->update(['ciphertext' => null, 'revoked_at' => now()]);
            AuditEvent::record('order.tracking.one_time.revoked', $request->user(), $request);
        }, 3);

        if ($request->expectsJson()) {
            return $this->privateJson(['revoked' => true]);
        }
        return redirect()->to(route('tracking.orders.show', $order->reference()).'#tracking-one-time');
    }

    private function renderMessage(ServiceInquiryMessage $message, $order): string
    {
        return view('tracking.partials.message', compact('message', 'order'))->render();
    }

    private function renderNote(TrackingOneTimeNote $note, $order): string
    {
        return view('tracking.partials.one-time-note', compact('note', 'order'))->render();
    }

    private function storeAttachment(UploadedFile $file, int $orderId, ServiceInquiryMessage $message, Request $request, array &$paths): void
    {
        abort_unless($file->isValid(), 422, 'Attachment upload failed.');
        $source = $file->getRealPath();
        $hash = $source && is_readable($source) ? hash_file('sha256', $source) : false;
        abort_unless(is_string($hash) && strlen($hash) === 64, 422, 'Attachment integrity cannot be verified.');
        $scan = app(VaultMalwareScanner::class)->scanFile($source);
        if (($scan['status'] ?? 'error') !== 'clean') {
            Log::warning('tracking.attachment.screening_failed', [
                'status' => $scan['status'] ?? 'error',
                'bytes' => $file->getSize(), 'mime_type' => $file->getMimeType(),
            ]);
            throw ValidationException::withMessages([
                'attachments' => ($scan['status'] ?? '') === 'infected'
                    ? 'This file was blocked by security scanning.'
                    : 'Attachment scanning is currently unavailable. Please retry later.',
            ]);
        }
        $path = 'tracking-conversation/'.$orderId.'/'.Str::uuid();
        $written = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        abort_unless($written === $path, 500, 'Unable to store attachment privately.');
        $paths[] = $path;
        $stored = Storage::disk('local')->path($path);
        abort_unless(is_file($stored) && is_readable($stored)
            && hash_equals($hash, hash_file('sha256', $stored)), 422,
            'Attachment copy failed integrity verification.');
        $filename = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $filename = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $filename)), 0, 180);
        TrackingMessageAttachment::query()->create([
            'marketplace_order_id' => $orderId,
            'service_inquiry_message_id' => $message->id,
            'uploaded_by' => $request->user()->id,
            'storage_path' => $path,
            'original_name' => $filename !== '' ? $filename : 'reference-file',
            'mime_type' => (string) $file->getMimeType(),
            'bytes' => $file->getSize(),
            'sha256' => $hash, 'scan_status' => 'clean',
        ]);
        AuditEvent::record('order.tracking.chat.attachment_uploaded', $request->user(), $request);
    }

    private function privateJson(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}

