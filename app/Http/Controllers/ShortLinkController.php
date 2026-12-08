<?php

namespace App\Http\Controllers;

use App\Models\ShortLink;
use App\Support\SocialMedia\ShortLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ShortLinkController extends Controller
{
    public function __invoke(Request $request, string $code, ShortLinkService $links): RedirectResponse
    {
        abort_unless(config('short_links.redirect_enabled') === true, 404);

        $link = ShortLink::query()->where('code', $code)->where('is_active', true)->firstOrFail();
        abort_unless($links->validDestination($link->original_url), 404);

        if ($link->tracking_enabled && $request->isMethod('GET')) {
            ShortLink::query()->whereKey($link->id)->where('is_active', true)
                ->where('tracking_enabled', true)->increment('click_count');
        }

        return redirect()->away($link->original_url, 302, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
