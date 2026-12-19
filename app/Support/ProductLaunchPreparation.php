<?php

namespace App\Support;

use App\Models\MarketplaceListing;
use App\Models\ProductFileVersion;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/** Launch planning only. No status, rights, file, entitlement or price changes. */
final class ProductLaunchPreparation
{
    /** Catalog metadata checks are advisory, not publication or checkout approval. */
    public static function catalog(MarketplaceListing $product): array
    {
        $product->loadMissing(['category', 'licenseDefinition', 'extendedLicenseDefinition', 'coverAsset']);
        $category = $product->category;
        $regular = $product->licenseDefinition;
        $extended = $product->extendedLicenseDefinition;
        $price = $product->regular_price ?? $product->price;

        return [
            'Title and description' => mb_strlen(trim((string) $product->title)) >= 4
                && mb_strlen((string) $product->title) <= 180
                && mb_strlen(trim((string) $product->description)) >= 40
                && mb_strlen((string) $product->description) <= 10000,
            'Active product category' => $category !== null && $category->type === 'product' && $category->is_active,
            'Regular price and currency format' => $price !== null && is_numeric($price)
                && (float) $price >= 0 && (float) $price <= 9999999999.99
                && preg_match('/^[A-Z]{3}$/D', (string) $product->currency) === 1,
            'Applicable active Regular License' => $regular?->status === 'active' && $regular->allowsTier('regular'),
            'Extended License (if offered)' => $product->extended_price === null
                || ($extended?->status === 'active' && $extended->allowsTier('extended')),
            'Creator-owned static cover record' => self::hasCoverRecord($product),
        ];
    }

    public static function hasCoverRecord(MarketplaceListing $product): bool
    {
        $cover = $product->coverAsset;
        return $cover !== null && (int) $cover->user_id === (int) $product->user_id
            && in_array($cover->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
            && in_array($cover->storage_disk ?: 'local', ['local', 'r2'], true)
            && filled($cover->storage_path);
    }

    /** Explicit, actor-scoped check; never hashes every release or accesses the network in a catalog list. */
    public static function checkFiles(MarketplaceListing $product, int $actorId): array
    {
        $result = RateLimiter::attempt('product-launch-file-check:'.$actorId, 5,
            fn () => self::verifyFiles($product), 60);

        return is_array($result) ? $result : ['limited' => true];
    }

    private static function verifyFiles(MarketplaceListing $product): array
    {
        $product->loadMissing('coverAsset');
        $coverState = 'No qualifying cover record';
        if (self::hasCoverRecord($product)) {
            try {
                $cover = $product->coverAsset;
                $coverState = Storage::disk($cover->storage_disk ?: 'local')->exists($cover->storage_path)
                    ? 'Cover file found' : 'Cover file missing';
            } catch (\Exception) {
                $coverState = 'Cover file could not be verified';
            }
        }
        // Check only the newest pending or approved original. No scanning, opening, or
        // releasing files; existing final review and entitlement checks remain authoritative.
        $version = ProductFileVersion::query()->where('marketplace_listing_id', $product->id)
            ->whereIn('status', ['pending', 'approved'])->latest('id')->first();
        $releaseState = 'No pending or approved original';
        if ($version) {
            try {
                $size = (int) $version->byte_size;
                $releaseState = $size > 0 && $size <= ProductVault::MAX_UPLOAD_KB * 1024
                    && ProductVault::verifiedPath($version->storage_path, $version->sha256, $size) !== null
                    ? 'Latest eligible original verified'
                    : 'Latest eligible original missing or failed integrity';
            } catch (\Exception) {
                $releaseState = 'Latest eligible original could not be verified';
            }
        }

        return [
            'limited' => false,
            'checked_at' => now()->toIso8601String(),
            'cover' => $coverState,
            'release' => $releaseState,
            'version' => $version?->version,
            'release_status' => $version?->status,
        ];
    }
}
