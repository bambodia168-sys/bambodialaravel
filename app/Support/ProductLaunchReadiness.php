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
            ->selectRaw('marketplace_listing_id, status, COUNT(*) as total')
            ->groupBy('marketplace_listing_id', 'status')->get() as $count) {
            $releases[$count->marketplace_listing_id]['counts'][$count->status] = (int) $count->total;
        }
        foreach (ProductFileVersion::query()->whereIn('marketplace_listing_id', $products->modelKeys())
            ->whereIn('status', ['pending', 'approved'])->orderByDesc('id')->cursor() as $version) {
            $id = $version->marketplace_listing_id;
            $screened = VaultReleaseGate::screened($version);
            $rights = VaultReleaseGate::rightsReviewed($version);
            if ($version->status === 'pending') {
                $releases[$id]['prepared'] = ($releases[$id]['prepared'] ?? 0) + (int)(
                    $screened && $rights && $version->inspected_at !== null && $version->inspected_by !== null
                );
                continue;
            }
            $releases[$id]['approved'] = true;
            $releases[$id]['screened'] = ($releases[$id]['screened'] ?? false) || $screened;
            $releases[$id]['rights'] = ($releases[$id]['rights'] ?? false) || $rights;
            $releases[$id]['qualified'] = ($releases[$id]['qualified'] ?? false) || $version->isApproved();
        }

        $results = [];
        foreach ($products as $product) {
            $license = $product->licenseDefinition;
            $extended = $product->extendedLicenseDefinition;
            $cover = $product->coverAsset;
            $release = ($releases[$product->id] ?? []) + ['approved' => false, 'screened' => false,
                'rights' => false, 'qualified' => false, 'counts' => [], 'prepared' => 0];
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
            $counts = array_replace(['pending'=>0,'approved'=>0,'rejected'=>0,'disabled'=>0], $release['counts']);
            $actions = [];
            if (!$checks['Regular license']) $actions[] = 'Owner selects an applicable active Regular License.';
            if (!$checks['Extended license (if offered)']) $actions[] = 'Owner reviews the Extended License offer.';
            if (!$checks['Creator-owned static cover record']) $actions[] = 'Owner selects a qualifying static cover.';
            if ($release['qualified']) {
                $stage = 'Approved release recorded';
            } elseif ($release['approved']) {
                $stage = 'Approved release needs renewed checks';
                $actions[] = 'Reviewer checks the approved file, current scan and distribution-rights evidence.';
            } elseif ($release['prepared'] > 0) {
                $stage = 'Pending release has recorded review prerequisites';
                $actions[] = $product->status === 'published'
                    ? 'Reviewer completes final release approval through the File Vault.'
                    : 'Complete normal catalog review first; final vault approval requires a published product.';
            } elseif ($counts['pending'] > 0) {
                $stage = 'Private release pending review';
                $actions[] = 'Reviewer completes current malware screening, inspection and independent rights review.';
            } elseif (array_sum($counts) > 0) {
                $stage = 'No pending or approved release';
                $actions[] = 'Resolve the rejected or disabled release before submitting a new original version.';
            } else {
                $stage = 'No original release uploaded';
                $actions[] = 'Owner uploads the real original file and documented distribution authorization.';
            }
            $results[$product->id] = [
                'checks' => $checks, 'blockers' => $blockers,
                'state' => $blockers ? 'Needs attention' : 'Recorded checks pass',
                'release_counts' => $counts, 'pending_prepared' => $release['prepared'],
                'release_stage' => $stage, 'next_actions' => $actions,
            ];
        }
        return $results;
    }
}
