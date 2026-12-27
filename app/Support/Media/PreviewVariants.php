<?php

namespace App\Support\Media;

use App\Models\MediaAsset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\AcceptHeader;

/**
 * Optional, private, pre-generated raster previews. Never grant preview access;
 * controllers must authorize the original asset and confirm it still exists.
 */
final class PreviewVariants
{
    public const WIDTHS = [320, 640, 960, 1280];
    private const MIME = ['image/jpeg', 'image/png', 'image/webp'];
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const MAX_PIXELS = 12000000;
    private const VERSION = 'v1';

    /**
     * Approved assets retain their existing eligibility. Pending assets are
     * eligible only when a published marketplace listing already exposes the
     * featured image (or a published product exposes its cover). These are a
     * subset of the existing preview controller's public-access conditions.
     * This is derivative eligibility, never authorization or media approval.
     */
    public static function eligibleAssets(Builder $query): Builder
    {
        return $query->where(function (Builder $eligible): void {
            $eligible->where('review_status', 'approved')
                ->orWhere(function (Builder $pending): void {
                    $pending->where('review_status', 'pending')
                        ->where(function (Builder $published): void {
                            $published->whereHas('featuredListings', fn (Builder $listing) =>
                                $listing->where('status', 'published'))
                                ->orWhereHas('coverListings', fn (Builder $listing) =>
                                    $listing->where('status', 'published')->where('type', 'product'));
                        });
                });
        });
    }

    private static function eligible(MediaAsset $asset): bool
    {
        // Recheck current linkage for pending assets even if a derivative
        // exists from an earlier publication. Unlinked, draft and rejected
        // assets must not become eligible just because a file exists.
        return $asset->isApproved() || (
            $asset->review_status === 'pending' && $asset->exists
            && self::eligibleAssets(MediaAsset::query())->whereKey($asset->getKey())->exists()
        );
    }

    private static function directory(MediaAsset $asset): ?string
    {
        $id=(string)$asset->public_id;
        if (!preg_match('/^[0-9]{9}$/D',$id)) return null;
        return Storage::disk('local')->path('preview-variants-'.self::VERSION.'/'.$id);
    }

    private static function fingerprint(MediaAsset $asset): string
    {
        return hash('sha256',json_encode([
            self::VERSION,$asset->storage_disk ?: 'local',$asset->storage_path,
            $asset->mime_type,(int)$asset->bytes,(int)$asset->width,(int)$asset->height,
            $asset->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    private static function formats(): array
    {
        $formats=[];
        if (function_exists('imagewebp') || (class_exists(\Imagick::class) && \Imagick::queryFormats('WEBP'))) $formats[]='webp';
        if (function_exists('imageavif') || (class_exists(\Imagick::class) && \Imagick::queryFormats('AVIF'))) $formats[]='avif';
        return $formats;
    }

    private static function manifest(MediaAsset $asset): ?array
    {
        $dir=self::directory($asset);
        if (!$dir || !is_file($dir.'/manifest.json')) return null;
        try {
            $raw=file_get_contents($dir.'/manifest.json',false,null,0,16384);
            $data=json_decode($raw ?: '',true,16,JSON_THROW_ON_ERROR);
            if (($data['version'] ?? null)!==self::VERSION
                || !preg_match('/^[0-9a-f]{64}$/D',(string)($data['fingerprint']??''))
                || !is_array($data['variants'] ?? null)) return null;
            return $data;
        } catch (\Throwable) { return null; }
    }

    /** Prepared candidates for a view; the asset may be partially eager loaded. */
    public static function srcset(MediaAsset $asset, bool $detail=false): ?string
    {
        $data=self::manifest($asset);
        // The existing route still authorizes every candidate and checks the
        // full, current asset. Partially eager-loaded card assets may omit
        // review_status; a manifest is not an authorization credential.
        $status=$asset->getAttribute('review_status');
        if (!$data || ($status!==null && !in_array($status,['approved','pending'],true))) return null;
        if ($status==='pending' && !self::eligible($asset)) return null;
        $candidates=[];
        foreach (self::WIDTHS as $width) {
            if (!empty($data['variants'][$width])) {
                $candidates[]=$asset->previewUrl().'?width='.$width.' '.$width.'w';
            }
        }
        if (!$candidates) return null;
        // Preserve high-resolution detail views and modest-sized originals.
        $original=(int)($data['width']??0);
        if (($detail || $original<=1280) && $original>0 && empty($data['variants'][$original])) {
            $candidates[]=$asset->previewUrl().' '.$original.'w';
        }
        return implode(', ',$candidates);
    }

    /** Exact fixed width + explicit Accept negotiation. Missing/invalid variants
     * fall back to the original response; arbitrary dimensions never generate work.
     */
    public static function responseFile(Request $request, MediaAsset $asset): ?array
    {
        if (!in_array($asset->mime_type,self::MIME,true)) return null;
        $width=$request->query()['width'] ?? null;
        if (!is_string($width) || !ctype_digit($width) || !in_array((int)$width,self::WIDTHS,true)) return null;
        $data=self::manifest($asset);
        if (!$data || !hash_equals(self::fingerprint($asset),$data['fingerprint']) || !self::eligible($asset)) return null;
        $dir=self::directory($asset);
        $accept=AcceptHeader::fromString((string)$request->headers->get('Accept',''));
        $ranked=[];
        foreach (['avif','webp'] as $format) {
            $type='image/'.$format;
            // Require explicit browser support (wildcards are not enough).
            if (!$accept->has($type) || $accept->get($type)->getQuality()<=0) continue;
            $ranked[$format]=$accept->get($type)->getQuality();
        }
        arsort($ranked);
        foreach ($ranked as $format=>$quality) {
            $expected=$data['fingerprint'].'-'.(int)$width.'.'.$format;
            $file=$dir.'/'.$expected;
            if (($data['variants'][(int)$width][$format]??null)===$expected && is_file($file)) return [$file,'image/'.$format];
        }
        return null;
    }

    private static function writeAtomic(string $path,string $bytes): void
    {
        $tmp=tempnam(dirname($path),'.variant-');
        if (!$tmp) throw new \RuntimeException('Could not create derivative temporary file.');
        try {
            if (file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)) throw new \RuntimeException('Derivative write failed.');
            chmod($tmp,0600);
            if (!rename($tmp,$path)) throw new \RuntimeException('Derivative rename failed.');
        } finally { if (is_file($tmp)) @unlink($tmp); }
    }

    private static function readOriginal(MediaAsset $asset): ?string
    {
        $disk=$asset->storage_disk ?: 'local';
        if (!in_array($disk,['local','r2'],true) || (int)$asset->bytes<1 || (int)$asset->bytes>self::MAX_BYTES) return null;
        $stream=Storage::disk($disk)->readStream($asset->storage_path);
        if (!is_resource($stream)) return null;
        try {
            $bytes=stream_get_contents($stream,self::MAX_BYTES+1);
            return is_string($bytes) && strlen($bytes)<=self::MAX_BYTES ? $bytes : null;
        } finally { fclose($stream); }
    }

    /**
     * Called only by the scheduled/background command, never from an HTTP request.
     * Returns generated/current/skipped. Originals are never overwritten.
     */
    public static function prepare(MediaAsset $asset): string
    {
        if (!in_array($asset->mime_type,self::MIME,true) || !self::eligible($asset)) return 'skipped';
        $dir=self::directory($asset);
        if (!$dir || (int)$asset->bytes<1 || (int)$asset->bytes>self::MAX_BYTES) return 'skipped';
        $formats=self::formats();
        if (!$formats) return 'skipped';
        $fingerprint=self::fingerprint($asset);
        $manifest=self::manifest($asset);
        if ($manifest && hash_equals($fingerprint,$manifest['fingerprint']) && ($manifest['encoders']??null)===$formats) return 'current';
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('Private derivative directory unavailable.');
        $lock=fopen($dir.'/.lock','c');
        if (!$lock) throw new \RuntimeException('Derivative lock unavailable.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) return 'current';
            $manifest=self::manifest($asset);
            if ($manifest && hash_equals($fingerprint,$manifest['fingerprint']) && ($manifest['encoders']??null)===$formats) return 'current';
            $bytes=self::readOriginal($asset);
            if ($bytes===null) return 'skipped';
            $size=@getimagesizefromstring($bytes);
            if (!$size || ($size['mime']??null)!==$asset->mime_type
                || $size[0]<1 || $size[1]<1 || $size[0]*$size[1]>self::MAX_PIXELS
                || ($asset->mime_type==='image/webp' && (str_contains($bytes,'ANIM') || str_contains($bytes,'ANMF')))
                || ($asset->mime_type==='image/png' && str_contains($bytes,'acTL'))) return 'skipped';
            $data=['version'=>self::VERSION,'fingerprint'=>$fingerprint,'encoders'=>$formats,'width'=>$size[0],'variants'=>[]];
            if (class_exists(\Imagick::class)) {
                self::prepareImagick($bytes,$asset,$formats,$dir,$data);
            } elseif (function_exists('imagecreatefromstring')) {
                self::prepareGd($bytes,$asset,$formats,$dir,$data);
            }
            self::writeAtomic($dir.'/manifest.json',json_encode($data,JSON_THROW_ON_ERROR));
            // Remove only obsolete, generated derivative files in this exact directory.
            foreach (glob($dir.'/*') ?: [] as $file) {
                if (preg_match('/^[a-f0-9]{64}-(320|640|960|1280)\.(webp|avif)$/D',basename($file))
                    && !str_starts_with(basename($file),$fingerprint.'-')) @unlink($file);
            }
            return $data['variants'] ? 'generated' : 'skipped';
        } finally { fclose($lock); }
    }

    private static function saveVariant(string $bytes,string $format,int $width,string $dir,array &$data,int $originalBytes): void
    {
        if ($bytes==='' || strlen($bytes)>=$originalBytes) return;
        $size=@getimagesizefromstring($bytes);
        if (!$size || (int)$size[0]!==$width || ($size['mime']??null)!=='image/'.$format) return;
        $filename=$data['fingerprint'].'-'.$width.'.'.$format;
        self::writeAtomic($dir.'/'.$filename,$bytes);
        $data['variants'][$width][$format]=$filename;
    }

    private static function prepareImagick(string $bytes,MediaAsset $asset,array $formats,string $dir,array &$data): void
    {
        $source=new \Imagick();
        try {
            $source->readImageBlob($bytes);
            if ($source->getNumberImages()!==1) return;
            if (method_exists($source,'autoOrientImage')) $source->autoOrientImage();
            $data['width']=$source->getImageWidth();
            foreach (self::WIDTHS as $width) {
                if ($width>$source->getImageWidth()) continue;
                foreach ($formats as $format) {
                    // Preserve transparency: AVIF only for opaque sources, as
                    // some older HEIC delegates cannot reliably retain alpha.
                    if ($format==='avif' && $source->getImageAlphaChannel()) continue;
                    if (!\Imagick::queryFormats(strtoupper($format))) continue;
                    $image=clone $source;
                    try {
                        $height=max(1,(int)round($image->getImageHeight()*$width/$image->getImageWidth()));
                        $image->resizeImage($width,$height,\Imagick::FILTER_LANCZOS,1);
                        if ($image->getImageColorspace()!==\Imagick::COLORSPACE_SRGB) $image->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
                        $image->stripImage();
                        $image->setImageFormat($format);
                        $image->setImageCompressionQuality($format==='avif'?48:78);
                        if ($format==='avif') $image->setOption('heic:speed','6');
                        self::saveVariant($image->getImageBlob(),$format,$width,$dir,$data,strlen($bytes));
                    } catch (\ImagickException) {
                        // Optional codec failure does not prevent the original preview.
                    } finally { $image->clear(); }
                }
            }
        } finally { $source->clear(); }
    }

    private static function prepareGd(string $bytes,MediaAsset $asset,array $formats,string $dir,array &$data): void
    {
        // Without Imagick, leave JPEGs containing EXIF orientation to the browser.
        // A decoder that cannot normalize orientation must not change the artwork.
        if ($asset->mime_type==='image/jpeg' && str_contains(substr($bytes,0,65536),"Exif\0\0")) return;
        $source=@imagecreatefromstring($bytes);
        if (!$source) return;
        try {
            foreach (self::WIDTHS as $width) {
                if ($width>imagesx($source)) continue;
                $height=max(1,(int)round(imagesy($source)*$width/imagesx($source)));
                $image=imagecreatetruecolor($width,$height);
                if (!$image) continue;
                try {
                    imagealphablending($image,false);
                    imagesavealpha($image,true);
                    imagefill($image,0,0,imagecolorallocatealpha($image,0,0,0,127));
                    imagecopyresampled($image,$source,0,0,0,0,$width,$height,imagesx($source),imagesy($source));
                    foreach ($formats as $format) {
                        if ($format==='avif' && $asset->mime_type!=='image/jpeg') continue;
                        if (!function_exists($format==='webp'?'imagewebp':'imageavif')) continue;
                        ob_start();
                        try { $ok=$format==='webp'?imagewebp($image,null,78):imageavif($image,null,48,6); }
                        finally { $encoded=ob_get_clean(); }
                        if ($ok && is_string($encoded)) self::saveVariant($encoded,$format,$width,$dir,$data,strlen($bytes));
                    }
                } finally { imagedestroy($image); }
            }
        } finally { imagedestroy($source); }
    }
}
