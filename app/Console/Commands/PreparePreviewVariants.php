<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Support\Media\PreviewVariants;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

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
        // Advance across failed/skipped assets instead of repeatedly spending the
        // entire budget on the same earliest records. Revisit them next cycle.
        $key='performance:preview-variant-cursor:v2';
        $cursor=max(0,(int)Cache::get($key,0));
        $processed=$scanned=0;
        $exhausted=true;
        foreach (MediaAsset::query()->where('review_status','approved')
            ->whereIn('mime_type',['image/jpeg','image/png','image/webp'])
            ->whereBetween('bytes',[1,8*1024*1024])->where('id','>',$cursor)->orderBy('id')->lazyById(100) as $asset) {
            if ($processed>=$limit || $scanned>=500 || microtime(true)-$start>=$seconds) {
                $exhausted=false;
                break;
            }
            $cursor=(int)$asset->id;
            $scanned++;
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
        if ($exhausted) Cache::forget($key);
        else Cache::put($key,$cursor,now()->addDays(7));
        $this->info(json_encode($counts,JSON_THROW_ON_ERROR));
        return $counts['failed']===0 ? self::SUCCESS : self::FAILURE;
    }
}
