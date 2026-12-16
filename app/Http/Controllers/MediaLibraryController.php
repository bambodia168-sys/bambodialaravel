<?php

namespace App\Http\Controllers;

use App\Support\BuilderAccess;
use App\Support\UserManagementAccess;
use App\Models\AuditEvent;
use App\Models\ContentEntry;
use App\Models\MediaAsset;
use App\Support\MarketplaceManagement;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceJob;
use App\Support\Media\PrivateVideoStreamer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class MediaLibraryController extends Controller
{
    public function index(Request $request): View
    {
        $studio = $request->routeIs('studio.media.*', 'account.media.*', 'localized.*.studio.media.*', 'localized.*.account.media.*');
        $accountMedia = $request->routeIs('account.media.*', 'localized.*.account.media.*');
        $routePrefix = $accountMedia ? 'account.media' : ($studio ? 'studio.media' : 'dashboard.media');
        $assets = MediaAsset::query()
            ->with('owner:id,name,public_id')
            ->withCount('coverListings')
            ->when($studio, fn ($query) => $query->where('user_id', $request->user()->id))
            ->latest()->paginate(10)->withQueryString();

        return view('media.index', compact('assets', 'studio', 'accountMedia', 'routePrefix'));
    }

    public function create(Request $request): View
    {
        $accountMedia = $request->routeIs('account.media.*', 'localized.*.account.media.*');
        $studio = $accountMedia || $request->routeIs('studio.media.*', 'localized.*.studio.media.*');
        $routePrefix = $accountMedia ? 'account.media' : ($studio ? 'studio.media' : 'dashboard.media');

        return view('media.upload', compact('accountMedia', 'studio', 'routePrefix'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $fromBuilder = $request->routeIs('builder.media.store', 'localized.*.builder.media.store');
        $fromPost = $request->routeIs('dashboard.posts.media.store', 'localized.*.dashboard.posts.media.store');
        $fromAccount = $request->routeIs('account.media.*', 'localized.*.account.media.*');
        $studio = $request->routeIs('studio.media.*', 'localized.*.studio.media.*') || $fromAccount || $fromBuilder;
        if ($fromPost) {
            abort_unless(in_array($request->user()->role, ['admin', 'super_admin'], true), 403);
        }
        $featured = $fromBuilder && $request->has('featured_type');
        $ownerId = (int) $request->user()->id;
        if ($fromBuilder) {
            if ($featured) {
                $ownerId = $this->featuredUploadOwner($request);
            } else {
                abort_unless(in_array($request->user()->role, [
                    'freelancer', 'super_admin', 'customer', 'subscriber',
                ], true), 403);
            }
            $returnTo = (string) $request->input('return_to', '/builder');
            abort_unless(preg_match('~^/builder(?:\?type=(?:product|project|service|freelance|job)|\?=[0-9]{9})?$~D', $returnTo) === 1, 422);
        }
        $data = $this->validateMetadata($request, true, $featured);
        $file = $request->file('image');
        $mime = $file->getMimeType();
        $video = in_array($mime, ['video/mp4', 'video/webm'], true);
        $info = $video ? null : @getimagesize($file->getRealPath());

        if ($video) {
            $handle = fopen($file->getRealPath(), 'rb');
            $header = $handle ? fread($handle, 16) : '';
            if ($handle) {
                fclose($handle);
            }
            $signatureValid = $mime === 'video/mp4'
                ? (is_string($header) && substr($header, 4, 4) === 'ftyp')
                : (is_string($header) && str_starts_with($header, "\x1a\x45\xdf\xa3"));
            if (! $signatureValid) {
                throw ValidationException::withMessages(['image' => 'The video container is invalid.']);
            }
        } elseif ($info === false || ! in_array($info['mime'], [
            'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        ], true) || $info[0] < 1 || $info[1] < 1 || ($info[0] * $info[1]) > 24000000) {
            throw ValidationException::withMessages(['image' => 'Invalid image or image dimensions exceed the permitted limit.']);
        }
        $mime = $video ? $mime : $info['mime'];
        $limit = $video ? 20 * 1024 * 1024 : ($mime === 'image/gif' ? 8 * 1024 * 1024 : 4 * 1024 * 1024);
        if ($file->getSize() > $limit) {
            throw ValidationException::withMessages(['image' => 'Media exceeds the size limit for its format.']);
        }

        $extension = match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            'image/gif' => 'gif', 'video/mp4' => 'mp4', 'video/webm' => 'webm',
        };
        $path = 'marketplace/previews/'.$ownerId.'/'.bin2hex(random_bytes(24)).'.'.$extension;
        $storageDisk = config('filesystems.media_library_disk', 'local');
        abort_unless(in_array($storageDisk, ['local', 'r2'], true), 500, 'Invalid Media Library disk.');
        if (! Storage::disk($storageDisk)->putFileAs(dirname($path), $file, basename($path))) {
            throw ValidationException::withMessages(['image' => 'The image could not be saved securely.']);
        }

        try {
            $asset = MediaAsset::query()->create([
                ...($featured ? ['rights_basis' => 'unspecified', 'rights_holder' => ''] : []),
                ...$data,
                'user_id' => $ownerId,
                'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 180),
                'storage_path' => $path,
                'storage_disk' => $storageDisk,
                'mime_type' => $mime,
                'bytes' => $file->getSize(),
                'width' => $video ? 0 : $info[0],
                'height' => $video ? 0 : $info[1],
                'rights_basis' => 'unspecified',
                'rights_holder' => '',
                'review_status' => 'pending',
            ]);
        } catch (\Throwable $error) {
            Storage::disk($storageDisk)->delete($path);
            throw $error;
        }

        AuditEvent::record('media.uploaded', $request->user(), $request);

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $asset->id,
                'public_id' => $asset->public_id,
                'alt_text' => $asset->alt_text,
                'mime_type' => $asset->mime_type,
                'review_status' => $asset->review_status,
                'preview_url' => $asset->previewUrl(),
                'message' => 'Media uploaded to your private library. Ready to use.',
            ], 201);
        }

        if ($fromPost) {
            return redirect()->route('dashboard.posts.create')
                ->with('status', 'Media uploaded to your Media Library.');
        }
        return $fromBuilder
            ? redirect($returnTo)->with('status', 'Media uploaded privately. You can select it immediately.')
            : redirect()->route($fromAccount ? 'account.media.index' : ($studio ? 'studio.media.index' : 'dashboard.media.index'))
                ->with('status', 'Media uploaded to your private library.');
    }

    public function update(Request $request, MediaAsset $asset): RedirectResponse
    {
        $this->authorizeAsset($request, $asset);
        $values = $this->validateMetadata($request);
        $asset->update($values);

        return back()->with('status', 'Media details updated.');
    }

    public function destroy(Request $request, MediaAsset $asset): RedirectResponse
    {
        $this->authorizeAsset($request, $asset);

        $fileLocation = DB::transaction(function () use ($asset): array {
            $asset = MediaAsset::query()->lockForUpdate()->findOrFail($asset->id);
            abort_if($asset->coverListings()->exists() || $asset->featuredListings()->exists()
                || $asset->featuredJobs()->exists()
                || MarketplaceListing::query()->whereJsonContains('gallery_media_ids', $asset->id)->exists()
                || MarketplaceJob::query()->whereJsonContains('gallery_media_ids', $asset->id)->exists()
                || ContentEntry::query()->where('type', 'post')->where('featured_media_id', $asset->id)->exists(),
                409, 'This media is attached to a listing or job and cannot be deleted.');
            $path = $asset->storage_path;
            $asset->delete();
            return [$asset->storage_disk ?: 'local', $path];
        });

        Storage::disk($fileLocation[0])->delete($fileLocation[1]);
        AuditEvent::record('media.deleted', $request->user(), $request);

        return back()->with('status', 'Unlinked media item deleted.');
    }

    public function review(Request $request, MediaAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);

        DB::transaction(function () use ($asset, $data, $request): void {
            $asset = MediaAsset::query()->lockForUpdate()->findOrFail($asset->id);
            abort_unless($asset->review_status === 'pending', 409, 'This image is not awaiting review.');
            abort_unless(Storage::disk($asset->storage_disk ?: 'local')->exists($asset->storage_path), 409, 'The stored image is missing.');
            $asset->update([
                'review_status' => $data['decision'],
                'review_note' => $data['review_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            AuditEvent::record('media.review.'.$data['decision'], $request->user(), $request);
        });

        return back()->with('status', 'Media review recorded.');
    }

    private function ownsAttachedRecord(Request $request, MediaAsset $asset): bool
    {
        $actor = $request->user();
        $type = $request->query('listing_type');
        $reference = $request->query('listing');
        if (! $actor || $actor->account_status !== 'active'
            || ! in_array($type, [...MarketplaceListing::TYPES, 'job'], true)
            || ! is_string($reference) || ! preg_match('/^[0-9]{9}$/D', $reference)) {
            return false;
        }

        $record = $type === 'job'
            ? MarketplaceJob::query()->where('client_id', $actor->id)
            : MarketplaceListing::query()->where('user_id', $actor->id)->where('type', $type)->where('status', '!=', 'deleted');
        $listing = $record->where('public_id', $reference)->first();

        return $listing && in_array((int) $asset->id, array_map('intval', MarketplaceManagement::mediaIds($listing)), true);
    }

    public function preview(Request $request, string $publicId): Response
    {
        abort_unless(preg_match('/^\d{9}$/D', $publicId) === 1, 404);
        $asset = MediaAsset::query()->where('public_id', $publicId)->firstOrFail();
        $actor = $request->user();
        $owner = $actor && (int) $actor->id === (int) $asset->user_id;
        $admin = $actor && in_array($actor->role, ['super_admin', 'admin'], true);
        // Private assets are accessible to their owners and administrators.
        // Public access is granted only when linked to published content.
        $public = (
            MarketplaceListing::query()
                ->where('cover_media_id', $asset->id)
                ->where('status', 'published')
                ->where('type', 'product')->exists()
            || MarketplaceListing::query()
                ->where('featured_media_id', $asset->id)
                ->where('status', 'published')->exists()
            || MarketplaceJob::query()
                ->where('featured_media_id', $asset->id)
                ->where('status', 'published')->exists()
            || MarketplaceListing::query()
                ->whereJsonContains('gallery_media_ids', $asset->id)
                ->where('status', 'published')->exists()
            || MarketplaceJob::query()
                ->whereJsonContains('gallery_media_ids', $asset->id)
                ->where('status', 'published')->exists()
            || ContentEntry::query()->where('type', 'post')
                ->where('featured_media_id', $asset->id)
                ->where('status', 'published')->exists()
        );

        abort_unless($owner || $admin || $public || $this->ownsAttachedRecord($request, $asset), 404);

        return self::servePreview($request, $asset);
    }

    public static function servePreview(Request $request, MediaAsset $asset): Response
    {
        abort_unless(in_array($asset->mime_type, MediaAsset::ALLOWED_MIME, true), 404);
        $storageDisk = $asset->storage_disk ?: 'local';
        abort_unless(in_array($storageDisk, ['local', 'r2'], true), 404);
        $disk = Storage::disk($storageDisk);
        abort_unless($disk->exists($asset->storage_path), 404);
        $headers = [
            'Content-Type' => $asset->mime_type,
            'Content-Disposition' => 'inline; filename="bambodia-preview-'.$asset->public_id.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
        if ($storageDisk === 'local') {
            $response = response()->file($disk->path($asset->storage_path), $headers);
            // BinaryFileResponse can set "public" caching while preparing file
            // responses. Force private/no-store *after* constructing it, so
            // unpublished owner previews are never cached by shared proxies.
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            return $response;
        }
        if (in_array($asset->mime_type, ['video/mp4', 'video/webm'], true)) {
            return PrivateVideoStreamer::serve($request, $asset, $disk, $headers);
        }
        // Stream R2 objects through this access-controlled endpoint; never expose
        // permanent public R2 URLs or unrestricted object keys.
        return response()->stream(function () use ($disk, $asset): void {
            $stream = $disk->readStream($asset->storage_path);
            if (! is_resource($stream)) {
                return;
            }
            try {
                while (! feof($stream)) {
                    echo fread($stream, 8192);
                }
            } finally {
                fclose($stream);
            }
        }, 200, $headers);
    }

    private function authorizeAsset(Request $request, MediaAsset $asset): void
    {
        if ($request->routeIs('studio.media.*', 'account.media.*', 'localized.*.studio.media.*', 'localized.*.account.media.*')) {
            abort_unless((int) $asset->user_id === (int) $request->user()->id, 404);
            return;
        }
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
    }

    private function featuredUploadOwner(Request $request): int
    {
        $data = $request->validate([
            'featured_type' => ['required', Rule::in(BuilderAccess::TYPES)],
            'featured_listing' => ['nullable', 'string', 'regex:/^[0-9]{9}$/D'],
            'featured_managed' => ['sometimes', 'boolean'],
        ]);
        $actor = $request->user();
        abort_unless($actor->account_status === 'active', 403);
        $reference = $data['featured_listing'] ?? null;
        if ($request->boolean('featured_managed')) {
            abort_unless(UserManagementAccess::allows($actor, 'marketplace_review'), 403);
            abort_if($reference === null, 422);
            $record = MarketplaceManagement::record($data['featured_type'], $reference);
            abort_unless(MarketplaceManagement::mayEdit($record), 409);

            return MarketplaceManagement::ownerId($record);
        }

        BuilderAccess::assertEditable($actor, $data['featured_type'], $reference);

        return (int) $actor->id;
    }

    private function validateMetadata(Request $request, bool $withFile = false, bool $featured = false): array
    {
        $rules = [
            'alt_text' => ['required', 'string', 'min:4', 'max:180'],
        ];
        $library = $request->routeIs('dashboard.media.*', 'studio.media.*', 'account.media.*', 'localized.*.studio.media.*', 'localized.*.account.media.*', 'localized.*.dashboard.media.*');
        if ($library) {
            $rules = [
                'alt_text' => ['nullable', 'string', 'max:180'],
            ];
        }
        if ($withFile) {
            $rules['image'] = ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,mp4,webm',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm', 'max:20480'];
        }

        $data = $request->validate($rules);
        if ($library) {
            // Empty metadata records no ownership assertion and needs no schema change.
            $data['alt_text'] = $data['alt_text'] ?? ($withFile
                ? mb_substr(pathinfo($request->file('image')->getClientOriginalName(), PATHINFO_FILENAME), 0, 180)
                : '');
        }
        return $data;
    }
}
