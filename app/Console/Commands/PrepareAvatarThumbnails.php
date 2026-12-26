<?php

namespace App\Console\Commands;

use App\Models\UserProfile;
use App\Support\Media\AvatarThumbnail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class PrepareAvatarThumbnails extends Command
{
    protected $signature = 'performance:prepare-avatars {--limit=12} {--seconds=30}';
    protected $description = 'Prepare bounded private WebP thumbnails for public creator avatars';

    public function handle(): int
    {
        $limit = max(1, min(50, (int) $this->option('limit')));
        $seconds = max(5, min(60, (int) $this->option('seconds')));
        $start = microtime(true);
        $key = 'performance:avatar-thumbnail-cursor:v1';
        $cursor = max(0, (int) Cache::get($key, 0));
        $counts = ['generated'=>0, 'current'=>0, 'skipped'=>0, 'failed'=>0];
        $processed = $scanned = 0;
        $exhausted = true;

        foreach (UserProfile::query()->whereNotNull('avatar_path')
            ->whereHas('user.creatorProfile', fn ($query) => $query->where('is_public', true))
            ->where('id', '>', $cursor)->orderBy('id')->lazyById(100) as $profile) {
            if ($processed >= $limit || $scanned >= 200 || microtime(true) - $start >= $seconds) {
                $exhausted = false;
                break;
            }
            $cursor = (int) $profile->id;
            $scanned++;
            try {
                $result = AvatarThumbnail::prepare($profile->avatar_path);
                $counts[$result]++;
                if ($result !== 'current') $processed++;
            } catch (\Throwable) {
                $counts['failed']++;
                $processed++;
            }
        }

        if ($exhausted) Cache::forget($key);
        else Cache::put($key, $cursor, now()->addDays(7));
        $this->info(json_encode($counts, JSON_THROW_ON_ERROR));
        return $counts['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
