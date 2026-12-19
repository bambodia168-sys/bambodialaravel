<?php

namespace App\Support;

use App\Models\MarketplaceListing;
use App\Models\ProductFileVersion;
use Illuminate\Database\Eloquent\Collection;

/** Read-only catalog triage. Neither storage integrity nor checkout eligibility is certified here. */
final class ProductLaunchReadiness
{
    public static function summary(): array
    {
        $products = MarketplaceListing::query()->where('type', 'product')->where('status', '!=', 'deleted');
        $statuses = (clone $products)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        return [
            'total' => (int) $statuses->sum(),
            'draft' => (int) ($statuses['draft'] ?? 0),
            'review' => (int) ($statuses['pending'] ?? 0) + (int) ($statuses['in_review'] ?? 0),
            'public' => (clone $products)->publiclyAvailable()->count(),
        ];
    }

    /** A bounded page of products, evaluated against existing release policies without reading vault files. */
    public static function inspect(Collection $products): array
    {
        $products->loadMissing(['licenseDefinition', 'extendedLicenseDefinition', 'coverAsset']);
        $releases = [];
        foreach (ProductFileVersion::query()->whereIn('marketplace_listing_id', $products->modelKeys())
            ->where('status', 'approved')->orderByDesc('id')->cursor() as $version) {
            $id = $version->marketplace_listing_id;
            $releases[$id] ??= ['approved' => true, 'screened' => false, 'rights' => false, 'qualified' => false];
            $screened = VaultReleaseGate::screened($version);
            $rights = VaultReleaseGate::rightsReviewed($version);
            $releases[$id]['screened'] = $releases[$id]['screened'] || $screened;
            $releases[$id]['rights'] = $releases[$id]['rights'] || $rights;
            $releases[$id]['qualified'] = $releases[$id]['qualified'] || $version->isApproved();
        }

        $results = [];
        foreach ($products as $product) {
            $license = $product->licenseDefinition;
            $extended = $product->extendedLicenseDefinition;
            $cover = $product->coverAsset;
            $release = $releases[$product->id] ?? ['approved' => false, 'screened' => false, 'rights' => false, 'qualified' => false];
            $checks = [
                'Regular license' => $license?->status === 'active' && $license->allowsTier('regular'),
                'Extended license (if offered)' => $product->extended_price === null
                    || ($extended?->status === 'active' && $extended->allowsTier('extended')),
                'Creator-owned static cover record' => $cover !== null && (int) $cover->user_id === (int) $product->user_id
                    && in_array($cover->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true)
                    && in_array($cover->storage_disk ?: 'local', ['local', 'r2'], true) && filled($cover->storage_path),
                'Approved vault release' => $release['approved'],
                'Current clean scan on an approved release' => $release['screened'],
                'Verified rights on an approved release' => $release['rights'],
                'One approved release meets both policies' => $release['qualified'],
            ];
            $blockers = array_keys(array_filter($checks, fn (bool $value) => ! $value));
            $results[$product->id] = [
                'checks' => $checks, 'blockers' => $blockers,
                'state' => $blockers ? 'Needs attention' : 'Recorded checks pass',
            ];
        }
        return $results;
    }
}
