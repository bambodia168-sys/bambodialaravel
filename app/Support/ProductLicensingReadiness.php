<?php

namespace App\Support;

use App\Models\LicenseDefinition;
use App\Models\MarketplaceListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/** Read-only launch inventory; never grants rights or changes an existing license. */
final class ProductLicensingReadiness
{
    public const LAUNCH_STATUSES = ['draft', 'pending', 'in_review', 'rejected'];

    private static function products(?int $ownerId): Builder
    {
        return MarketplaceListing::query()->where('marketplace_listings.type', 'product')
            ->whereIn('marketplace_listings.status', self::LAUNCH_STATUSES)
            ->when($ownerId !== null, fn (Builder $query) => $query->where('marketplace_listings.user_id', $ownerId));
    }

    public static function summary(?int $ownerId = null): array
    {
        $products = self::products($ownerId);
        $regular = self::tierCounts($products, 'regular');
        $extended = self::tierCounts((clone $products)->whereNotNull('extended_price'), 'extended');

        return [
            'regular' => $regular,
            'extended' => $extended,
            'definitions' => [
                'regular' => LicenseDefinition::query()->where('status', 'active')->where('tier', 'regular')->count(),
                'extended' => LicenseDefinition::query()->where('status', 'active')->where('tier', 'extended')->count(),
                'unclassified' => LicenseDefinition::query()->where('status', 'active')->whereNull('tier')->count(),
            ],
        ];
    }

    private static function tierCounts(Builder $products, string $tier): array
    {
        $field = $tier === 'regular' ? 'license_definition_id' : 'extended_license_definition_id';
        $counts = (clone $products)->leftJoin('license_definitions as launch_terms', 'marketplace_listings.'.$field, '=', 'launch_terms.id')
            ->selectRaw("COUNT(*) AS total_count,
                SUM(CASE WHEN launch_terms.status = 'active' AND launch_terms.tier = ? THEN 1 ELSE 0 END) AS typed_count,
                SUM(CASE WHEN launch_terms.status = 'active' AND launch_terms.tier IS NULL THEN 1 ELSE 0 END) AS legacy_count,
                SUM(CASE WHEN marketplace_listings.".$field." IS NULL THEN 1 ELSE 0 END) AS missing_count", [$tier])
            ->toBase()->first();

        $total = (int) $counts->total_count;
        $typed = (int) $counts->typed_count;
        $legacy = (int) $counts->legacy_count;
        $missing = (int) $counts->missing_count;

        return ['total' => $total, 'typed' => $typed, 'unclassified' => $legacy,
            'missing' => $missing, 'invalid' => $total - $typed - $legacy - $missing];
    }

    public static function queue(?int $ownerId = null): LengthAwarePaginator
    {
        return self::products($ownerId)
            ->with(['licenseDefinition:id,name,tier,status,version,public_id,slug',
                'extendedLicenseDefinition:id,name,tier,status,version,public_id,slug'])
            ->orderByDesc('id')
            ->paginate(15, ['id', 'title', 'public_id', 'type', 'user_id', 'status',
                'license_definition_id', 'extended_license_definition_id', 'extended_price'], 'license_launch_page')
            ->withQueryString()
            ->fragment('license-launch');
    }

    public static function state(MarketplaceListing $product, string $tier): string
    {
        if ($tier === 'extended' && $product->extended_price === null) {
            return 'not_offered';
        }

        $definition = $tier === 'regular' ? $product->licenseDefinition : $product->extendedLicenseDefinition;
        $id = $tier === 'regular' ? $product->license_definition_id : $product->extended_license_definition_id;

        if ($id === null) return 'missing';
        if (! $definition || $definition->status !== 'active') return 'invalid';
        if ($definition->tier === null) return 'unclassified';
        return $definition->tier === $tier ? 'typed' : 'invalid';
    }
}
