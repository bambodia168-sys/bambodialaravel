<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Support\Media\PreviewVariants;
use Illuminate\Console\Command;

final class PreparePreviewVariants extends Command
{
    protected $signature = 'performance:prepare-previews {--limit=12} {--seconds=45}';
    protected $description = 'Prepare bounded, private responsive image derivatives';

    public function handle(): int
    {
        $limit=max(1,min(50,(int)$this->option('limit')));
        $seconds=max(5,min(90,(int)$this->option('seconds')));
        $start=microtime(true);
        $counts=['generated'=>0,'current'=>0,'skipped'=>0,'failed'=>0];
        $processed=0;
        foreach (MediaAsset::query()->where('review_status','approved')
            ->whereIn('mime_type',['image/jpeg','image/png','image/webp'])
            ->whereBetween('bytes',[1,8*1024*1024])->orderBy('id')->lazyById(100) as $asset) {
            if ($processed>=$limit || microtime(true)-$start>=$seconds) break;
            try {
                $outcome=PreviewVariants::prepare($asset);
                $counts[$outcome]++;
                if ($outcome!=='current') $processed++;
            } catch (\Throwable) {
                // Never expose private storage URLs, signed credentials or object paths.
                $counts['failed']++;
                $processed++;
            }
        }
        $this->info(json_encode($counts,JSON_THROW_ON_ERROR));
        return $counts['failed']===0 ? self::SUCCESS : self::FAILURE;
    }
}
