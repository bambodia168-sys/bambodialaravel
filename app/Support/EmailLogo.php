<?php

namespace App\Support;

use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class EmailLogo
{
    public const MIMES = ['image/png', 'image/jpeg', 'image/gif'];
    public const LIMIT = 2097152;

    public static function choices(Request $request)
    {
        return MediaAsset::query()->where('user_id', $request->user()->id)
            ->where('review_status', 'approved')->whereIn('mime_type', self::MIMES)
            ->where('bytes', '<=', self::LIMIT);
    }

    public static function image(Request $request, array $settings): ?array
    {
        if ($settings['logo'] !== 'custom') {
            return null;
        }

        if ($request->hasFile('logo_upload') && $request->filled('media_id')) {
            throw ValidationException::withMessages(['logo_upload' => 'Choose either an upload or a library image, not both.']);
        }

        if ($request->hasFile('logo_upload')) {
            $bytes = file_get_contents($request->file('logo_upload')->getRealPath());
        } elseif ($request->filled('media_id')) {
            $asset = self::choices($request)->where('public_id', $request->input('media_id'))->first();
            if (! $asset || ! in_array($asset->storage_disk ?: 'local', ['local', 'r2'], true)) {
                throw ValidationException::withMessages(['media_id' => 'Choose an approved image from your own Media Library.']);
            }
            $stream = Storage::disk($asset->storage_disk ?: 'local')->readStream($asset->storage_path);
            if (! is_resource($stream)) {
                throw ValidationException::withMessages(['media_id' => 'The selected image could not be read.']);
            }
            try {
                $bytes = stream_get_contents($stream, self::LIMIT + 1);
            } finally {
                fclose($stream);
            }
        } else {
            return null;
        }

        if (! $request->boolean('publish_logo')) {
            throw ValidationException::withMessages(['publish_logo' => 'Confirm this image may be published as a public email logo.']);
        }
        $info = is_string($bytes) && strlen($bytes) <= self::LIMIT ? @getimagesizefromstring($bytes) : false;
        if (! $info || ! in_array($info['mime'], self::MIMES, true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 2000 || $info[1] > 2000) {
            throw ValidationException::withMessages(['logo_upload' => 'Use a valid PNG, JPEG or GIF, up to 2 MB and 2000 × 2000 pixels.']);
        }

        return ['bytes' => $bytes, 'mime' => $info['mime']];
    }

    public static function store(array $image): string
    {
        $extension = match ($image['mime']) {
            'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif',
        };
        $path = 'email-branding/'.bin2hex(random_bytes(24)).'.'.$extension;
        if (! Storage::disk('public')->put($path, $image['bytes'], 'public')) {
            throw ValidationException::withMessages(['logo_upload' => 'The public email logo could not be stored.']);
        }

        return $path;
    }
}
