<?php

namespace App\Support;

use App\Models\MarketplaceCategory;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\SavedListing;
use App\Models\ServiceInquiry;

/** Read-only aggregate operational evidence, not predictions or individual customer profiling. */
final class MarketplaceDemandInsights
{
    public static function report(AdminDashboardFilters $filters, bool $canCommerce): array
    {
        $types = $filters->type === 'all' ? MarketplaceListing::TYPES : [$filters->type];
        $public = MarketplaceListing::query()->publiclyAvailable()->whereIn('type', $types);
        $scopedPublic = (clone $public)->select('id');
        $supply = (clone $public)->selectRaw('type, COUNT(*) as total, COUNT(DISTINCT user_id) as creators')
            ->groupBy('type')->get()->keyBy('type');
        $saved = SavedListing::query()->whereIn('marketplace_listing_id', clone $scopedPublic)
            ->whereBetween('saved_listings.created_at', [$filters->start, $filters->end])
            ->join('marketplace_listings', 'marketplace_listings.id', '=', 'saved_listings.marketplace_listing_id')
            ->selectRaw('marketplace_listings.type, COUNT(*) as total')->groupBy('marketplace_listings.type')
            ->pluck('total', 'marketplace_listings.type');
        $inquiries = ServiceInquiry::query()->whereIn('marketplace_listing_id', clone $scopedPublic)
            ->whereBetween('service_inquiries.created_at', [$filters->start, $filters->end])
            ->join('marketplace_listings', 'marketplace_listings.id', '=', 'service_inquiries.marketplace_listing_id')
            ->selectRaw('marketplace_listings.type, COUNT(*) as total')->groupBy('marketplace_listings.type')
            ->pluck('total', 'marketplace_listings.type');

        $rows = [];
        foreach ($types as $type) {
            $rows[$type] = [
                'public'=>(int)($supply->get($type)?->total ?? 0),
                'creators'=>(int)($supply->get($type)?->creators ?? 0),
                'saves'=>(int)($saved[$type] ?? 0),
                'inquiries'=>(int)($inquiries[$type] ?? 0),
            ];
        }
        $categories = MarketplaceCategory::query()->where('is_active',true)->whereIn('type',$types)
            ->withCount(['listings'=>fn ($listings) => $listings->publiclyAvailable()->whereIn('type',$types)])
            ->orderBy('listings_count')->orderBy('id')->limit(12)->get(['id','name','type']);
        return [
            'rows'=>$rows,
            'public'=>(clone $public)->count(),
            'creators'=>(clone $public)->distinct()->count('user_id'),
            'saves'=>array_sum(array_column($rows,'saves')),
            'inquiries'=>array_sum(array_column($rows,'inquiries')),
            'categories'=>$categories,
            'orders'=>$canCommerce ? MarketplaceIntelligence::orderCohort($filters->orders(MarketplaceOrder::query())) : null,
            'search'=>MarketplaceSearchMetrics::report($filters),
        ];
    }
}
