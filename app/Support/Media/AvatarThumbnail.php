<?php

namespace App\Support\Media;

use Illuminate\Support\Facades\Storage;

/** Optional, private card-size derivatives. Original avatars are never changed. */
final class AvatarThumbnail
{
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_PIXELS = 8000000;
    private const SIZE = 256;

    private static function source(?string $path): ?array
    {
        if (!is_string($path) || !preg_match('~^profile-avatars/[a-zA-Z0-9_-]{1,100}\.(png|jpe?g|webp)$~iD', $path)) return null;

        $file = Storage::disk('public')->path($path);
        clearstatcache(true, $file);
        if (!is_file($file)) return null;
        $size = filesize($file);
        $modified = filemtime($file);
        if (!$size || $size > self::MAX_BYTES || $modified === false) return null;

        $key = hash('sha256', $path);
        $fingerprint = hash('sha256', $size.':'.$modified);
        $target = Storage::disk('local')->path('avatar-thumbnails-v1/'.$key.'/'.$fingerprint.'.webp');

        return [$file, $target, $size];
    }

    public static function fileFor(?string $path): ?string
    {
        $source = self::source($path);
        return $source && is_file($source[1]) ? $source[1] : null;
    }

    /** Run only via the bounded background command, never in an HTTP request. */
    public static function prepare(?string $path): string
    {
        if (!function_exists('imagewebp') || !function_exists('imagecreatefromstring')) return 'skipped';
        $source = self::source($path);
        if (!$source) return 'skipped';
        [$file, $target, $originalSize] = $source;
        if (is_file($target)) return 'current';

        $bytes = file_get_contents($file, false, null, 0, self::MAX_BYTES + 1);
        if (!is_string($bytes) || strlen($bytes) !== $originalSize) return 'skipped';
        $size = @getimagesizefromstring($bytes);
        if (!$size || !in_array($size['mime'] ?? '', ['image/png','image/jpeg','image/webp'], true)
            || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) return 'skipped';
        // GD cannot safely normalize all EXIF orientations or animated artwork.
        if (($size['mime'] === 'image/jpeg' && str_contains(substr($bytes, 0, 65536), "Exif\0\0"))
            || ($size['mime'] === 'image/png' && str_contains($bytes, 'acTL'))
            || ($size['mime'] === 'image/webp' && (str_contains($bytes, 'ANIM') || str_contains($bytes, 'ANMF')))) return 'skipped';

        $input = @imagecreatefromstring($bytes);
        if (!$input) return 'skipped';
        $output = null;
        $temporary = null;
        try {
            $ratio = min(1, self::SIZE / max($size[0], $size[1]));
            $width = max(1, (int) round($size[0] * $ratio));
            $height = max(1, (int) round($size[1] * $ratio));
            $output = imagecreatetruecolor($width, $height);
            if (!$output) return 'skipped';
            imagealphablending($output, false);
            imagesavealpha($output, true);
            imagefill($output, 0, 0, imagecolorallocatealpha($output, 0, 0, 0, 127));
            if (!imagecopyresampled($output, $input, 0, 0, 0, 0, $width, $height, $size[0], $size[1])) return 'skipped';

            $directory = dirname($target);
            if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) return 'skipped';
            $temporary = tempnam($directory, '.avatar-');
            if (!$temporary) return 'skipped';
            if (!imagewebp($output, $temporary, 80)) return 'skipped';
            clearstatcache(true, $temporary);
            $encoded = @getimagesize($temporary);
            if (!$encoded || ($encoded['mime'] ?? '') !== 'image/webp' || $encoded[0] !== $width
                || $encoded[1] !== $height || filesize($temporary) >= $originalSize) return 'skipped';
            // Do not publish a stale derivative when the source changed during processing.
            if ((self::source($path)[1] ?? null) !== $target) return 'skipped';
            chmod($temporary, 0600);
            if (!rename($temporary, $target)) return 'skipped';
            return 'generated';
        } finally {
            if ($temporary && is_file($temporary)) @unlink($temporary);
            if ($output) imagedestroy($output);
            imagedestroy($input);
        }
    }
}
