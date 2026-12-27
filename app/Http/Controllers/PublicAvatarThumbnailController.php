<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Media\AvatarThumbnail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

final class PublicAvatarThumbnailController extends Controller
{
    public function __invoke(Request $request, string $publicId): Response
    {
        $creator = User::query()->where('public_id', $publicId)
            ->with(['creatorProfile:user_id,is_public', 'userProfile:user_id,avatar_path'])
            ->firstOrFail();
        // Never expose a derivative for a private creator or deleted avatar.
        $original = $creator->profileAvatarUrl(true);
        abort_unless($original, 404);
        $accept = AcceptHeader::fromString((string) $request->headers->get('Accept', ''));
        $thumbnail = AvatarThumbnail::fileFor($creator->userProfile?->avatar_path);
        if (!$thumbnail || !$accept->has('image/webp') || $accept->get('image/webp')->getQuality() <= 0) {
            return redirect()->to($original)->header('Cache-Control', 'private, no-store, max-age=0')
                ->header('Vary', 'Accept');
        }

        $response = response()->file($thumbnail, [
            'Content-Type' => 'image/webp',
            'Vary' => 'Accept',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }
}
