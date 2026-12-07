<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\{AuditEvent, ShortLink, SocialMediaPost};
use App\Support\SocialMedia\{PostLinkShortener, ShortLinkService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ShortLinkManagerController extends Controller
{
    private function enabled(): void
    {
        abort_unless(config('social_media.enabled') === true
            && (config('short_links.creation_enabled') === true
                || config('short_links.redirect_enabled') === true), 404);
    }

    // Deliberately protect references in all saved posts, even drafts,
    // cancelled posts and uncertain provider outcomes. Never inspect providers.
    private function referenced(ShortLink $link): bool
    {
        return SocialMediaPost::query()->where(function ($query) use ($link) {
            $pattern = '%'.$link->code.'%';
            $query->where('body', 'like', $pattern)->orWhere('publishing_body', 'like', $pattern);
        })->exists();
    }

    public function index(Request $request, PostLinkShortener $shortener, ShortLinkService $service)
    {
        $this->enabled();
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:active,inactive']);
        $links = ShortLink::query()->where('created_by', $request->user()->id)
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search) {
                $query->where('code', 'like', '%'.$search.'%')
                    ->orWhere('original_url', 'like', '%'.$search.'%');
            }))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->latest('id')->paginate(15)->withQueryString();

        $protected = [];
        $available = [];
        foreach ($links as $link) {
            $protected[$link->id] = $this->referenced($link);
            $available[$link->id] = $link->is_active && config('short_links.redirect_enabled') === true
                && $service->validDestination($link->original_url);
        }

        return view('dashboard.social-media.short-links', [
            'links' => $links, 'filters' => $filters, 'protected' => $protected,
            'available' => $available, 'canCreate' => $shortener->available(),
        ]);
    }

    public function store(Request $request, PostLinkShortener $shortener, ShortLinkService $service)
    {
        $this->enabled();
        abort_unless($shortener->available(), 404);
        $data = $request->validate(['url' => 'required|string|max:2048', 'tracking_enabled' => 'sometimes|boolean']);
        DB::transaction(function () use ($request, $data, $service) {
            $link = $service->create($request->user(), $data['url'], (bool) ($data['tracking_enabled'] ?? false));
            if ($link->wasRecentlyCreated) {
                AuditEvent::record('social_media.short_link.created', $request->user(), $request);
            }
        }, 3);

        return redirect()->route('dashboard.social-media.short-links.index')->with('status', 'Short link saved. Copy it from the list.');
    }

    public function availability(Request $request, int $link, ShortLinkService $service)
    {
        $this->enabled();
        $data = $request->validate(['active' => 'required|boolean', 'password' => 'required|current_password']);
        if (!(bool) $data['active']) {
            $request->validate(['unshared' => 'accepted']);
        }

        DB::transaction(function () use ($request, $link, $data, $service) {
            $record = ShortLink::query()->where('created_by', $request->user()->id)->lockForUpdate()->findOrFail($link);
            $active = (bool) $data['active'];
            if ($record->is_active === $active) {
                return;
            }
            if (!$active) {
                abort_if($this->referenced($record), 409, 'This link is referenced by a saved post and must remain available.');
            } else {
                abort_unless($service->validDestination($record->original_url), 422, 'The destination is no longer approved.');
            }
            // Only availability can change; never accept a destination, code, owner,
            // tracking policy or count from this request.
            $record->update(['is_active' => $active]);
            AuditEvent::record($active ? 'social_media.short_link.restored' : 'social_media.short_link.disabled', $request->user(), $request);
        }, 3);

        return redirect()->route('dashboard.social-media.short-links.index')->with('status', 'Link availability updated.');
    }
}
