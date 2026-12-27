<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Presentation-only helpers. Inputs are already scoped by VerifiedTrackingOrder
 * or the participant-scoped portfolio query; no new data access or permissions.
 */
final class TrackingWorkspaceView
{
    public const STAGES = ['awaiting_requirements', 'in_progress', 'revision_requested', 'delivered', 'accepted'];
    public const TASK_STAGES = ['planned', 'in_progress', 'completed'];
    public const PORTFOLIO_VIEWS = ['overview', 'list', 'board', 'tasks', 'timeline', 'calendar', 'reports'];
    public const TASK_VIEWS = ['list', 'board', 'timeline', 'calendar'];

    public static function progress(string $stage, Collection $tasks): int
    {
        return match ($stage) {
            'awaiting_requirements' => 10,
            'in_progress' => $tasks->isEmpty() ? 45 : 35 + (int) round(35 * $tasks->where('status', 'completed')->count() / $tasks->count()),
            'revision_requested' => 65,
            'delivered' => 85,
            'accepted' => 100,
            default => 0,
        };
    }

    public static function isOverdue(object $task, string $today): bool
    {
        return $task->status !== 'completed' && $task->due_on && $task->due_on < $today;
    }

    public static function month(?string $month = null): CarbonImmutable
    {
        return $month ? CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth() : CarbonImmutable::now()->startOfMonth();
    }

    /**
     * Exact recorded target dates only (not guessed start dates or dependencies).
     */
    public static function events(Collection $tasks, ?string $targetDate, string $orderTitle, string $url): Collection
    {
        return $tasks->filter(fn ($task) => $task->due_on !== null)
            ->map(fn ($task) => [
                'date' => $task->due_on,
                'title' => $task->title,
                'project' => $orderTitle,
                'status' => $task->status,
                'url' => $url,
            ])->when($targetDate, fn ($events) => $events->push([
                'date' => $targetDate, 'title' => __('tracking.agreed_date'), 'project' => $orderTitle,
                'status' => 'agreed', 'url' => $url,
            ]))->values();
    }
}
