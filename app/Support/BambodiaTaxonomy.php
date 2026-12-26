<?php

namespace App\Support;

use App\Models\MarketplaceCategory;
use Illuminate\Support\Str;

final class BambodiaTaxonomy
{
    private const LEGACY_JOB = [
        'development' => 'Web Development',
        'design' => 'Visual Design',
        'writing' => 'Editorial Writing',
        'marketing' => 'Digital Marketing',
        'business' => 'Business Services',
        'other' => 'General Work',
    ];

    /** Real active database categories, with legacy fallback until seeded. */
    public static function jobChoices(): array
    {
        $choices = MarketplaceCategory::query()
            ->where('type', 'job')->where('is_active', true)
            ->whereNull('parent_id')
            ->orderBy('sort_order')->orderBy('name')
            ->pluck('name', 'slug')->all();

        return $choices ?: self::LEGACY_JOB;
    }

    /** Include old codes only for searching or editing existing jobs. */
    public static function jobFilterChoices(): array
    {
        // Public job cards and filter controls share the same request-local
        // snapshot. Never persist category labels across requests, and leave
        // jobChoices() (including submission/validation reads) independent.
        return RequestReadMemo::remember(self::class.'.job_filter_choices', static function (): array {
            // Obtain both the historical catalog and active, top-level choices
            // from one ordered read. Preserve the former union precedence and
            // legacy fallback, including inactive and nested historical labels.
            $categories = MarketplaceCategory::query()
                ->where('type', 'job')->orderBy('sort_order')->orderBy('name')
                ->get(['name', 'slug', 'is_active', 'parent_id']);

            $historical = $categories->pluck('name', 'slug')->all();
            $choices = $categories
                ->filter(fn (MarketplaceCategory $category): bool => $category->is_active && $category->parent_id === null)
                ->pluck('name', 'slug')->all();

            return ($choices ?: self::LEGACY_JOB) + $historical + self::LEGACY_JOB;
        });
    }

    public static function jobEditorChoices(?string $current): array
    {
        $choices = self::jobChoices();
        if ($current !== null && $current !== '' && ! isset($choices[$current])) {
            $choices[$current] = self::jobFilterChoices()[$current] ?? Str::headline($current);
        }
        return $choices;
    }

    public static function jobLabel(?string $slug): string
    {
        if ($slug === null || $slug === '') {
            return 'Uncategorized';
        }
        return self::jobFilterChoices()[$slug] ?? Str::headline($slug);
    }
}
