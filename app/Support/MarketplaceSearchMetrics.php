<?php

namespace App\Support;

use App\Models\MarketplaceListing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/** Fixed, aggregate counters only. No query text, account, IP, session, cookies or identifiers. */
final class MarketplaceSearchMetrics
{
    public const RETENTION_DAYS = 90;
    private const PREFIX = 'marketplace:search-metrics:v1:';
    private const OUTCOMES = ['keyword_found', 'keyword_empty', 'browse_found', 'browse_empty'];

    private static function available(): bool
    {
        return config('cache.default') === 'redis'
            || (!app()->isProduction() && config('cache.default') === 'array');
    }

    private static function key(string $day, string $type, string $outcome): string
    {
        return self::PREFIX.$day.':'.$type.':'.$outcome;
    }

    public static function record(string $type, bool $keyword, bool $found): void
    {
        if (!self::available() || !in_array($type, ['all', ...MarketplaceListing::TYPES], true)) return;
        $outcome = ($keyword ? 'keyword_' : 'browse_').($found ? 'found' : 'empty');
        $key = self::key(now()->toDateString(), $type, $outcome);
        try {
            // Initial add sets bounded retention atomically; increment does not extend TTL in Redis.
            if (!Cache::add($key, 1, now()->addDays(self::RETENTION_DAYS))) {
                Cache::increment($key);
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
        $available = self::available();
        if ($available) {
            try {
                foreach (Cache::many(array_keys($keys)) as $key => $count) {
                    if (!isset($keys[$key]) || !is_numeric($count)) continue;
                    [$type, $outcome] = $keys[$key];
                    $rows[$type][$outcome] += max(0, (int)$count);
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
