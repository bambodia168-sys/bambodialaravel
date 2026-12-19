<?php

namespace App\Support;

use App\Models\MarketplaceListing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/** Fixed, aggregate counters only. No query text, account, IP, session, cookies or identifiers. */
final class MarketplaceSearchMetrics
{
    public const RETENTION_DAYS = 90;
    private const PREFIX = 'marketplace:search-metrics:v2:';
    private const OUTCOMES = ['keyword_found', 'keyword_empty', 'browse_found', 'browse_empty'];

    private static function storeName(): ?string
    {
        $default = config('cache.default');
        if ($default === 'redis' || (!app()->isProduction() && $default === 'array')) return $default;
        // File cache increments are not an atomic counter; use the framework's
        // configured database cache directly without changing the global cache.
        return config('cache.stores.database.driver') === 'database' ? 'database' : null;
    }

    private static function key(string $day, string $type, string $outcome): string
    {
        // A fixed ring of 90 daily slots bounds physical database-cache storage.
        // Use a UTC calendar-day number, independent of local DST day length.
        $slot = intdiv(CarbonImmutable::parse($day, 'UTC')->timestamp, 86400) % self::RETENTION_DAYS;
        return self::PREFIX.$slot.':'.$type.':'.$outcome;
    }

    public static function record(string $type, bool $keyword, bool $found): void
    {
        $store = self::storeName();
        if ($store === null || !in_array($type, ['all', ...MarketplaceListing::TYPES], true)) return;
        $outcome = ($keyword ? 'keyword_' : 'browse_').($found ? 'found' : 'empty');
        $key = self::key(now()->toDateString(), $type, $outcome);
        try {
            // Initial add establishes bounded retention; Redis/database increment preserves the expiry.
            $cache = Cache::store($store);
            if (!$cache->add($key, 1, now()->startOfDay()->addDays(self::RETENTION_DAYS))) {
                $cache->increment($key);
            }
        } catch (\Throwable) {
            // Analytics are best-effort. A cache outage must not break public discovery.
        }
    }

    public static function report(AdminDashboardFilters $filters): array
    {
        $start = $filters->start->max($filters->end->startOfDay()->subDays(self::RETENTION_DAYS - 1));
        $types = $filters->type === 'all' ? ['all', ...MarketplaceListing::TYPES] : [$filters->type];
        $rows = array_fill_keys($types, array_fill_keys(self::OUTCOMES, 0));
        $keys = [];
        foreach ($types as $type) {
            for ($day = $start->startOfDay(); $day->lte($filters->end); $day = $day->addDay()) {
                foreach (self::OUTCOMES as $outcome) {
                    $keys[self::key($day->toDateString(), $type, $outcome)] = [$type, $outcome];
                }
            }
        }
        $store = self::storeName();
        $available = $store !== null;
        if ($available) {
            try {
                foreach (array_chunk(array_keys($keys), 250) as $batch) {
                    foreach (Cache::store($store)->many($batch) as $key => $count) {
                        if (!isset($keys[$key]) || !is_numeric($count)) continue;
                        [$type, $outcome] = $keys[$key];
                        $rows[$type][$outcome] += max(0, (int)$count);
                    }
                }
            } catch (\Throwable) {
                $available = false;
                $rows = array_fill_keys($types, array_fill_keys(self::OUTCOMES, 0));
            }
        }
        $totals = array_fill_keys(self::OUTCOMES, 0);
        foreach ($rows as $counts) {
            foreach ($counts as $key => $count) $totals[$key] += $count;
        }
        return ['available'=>$available, 'range'=>$start->format('d M Y').' – '.$filters->end->format('d M Y'),
            'rows'=>$rows, 'totals'=>$totals, 'retention_days'=>self::RETENTION_DAYS];
    }
}
