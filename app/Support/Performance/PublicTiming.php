<?php

namespace App\Support\Performance;

use GuzzleHttp\TransferStats;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

final class PublicTiming
{
    public const ROUTES=['home'=>'/','search'=>'/search?type=service','creators'=>'/creators','login'=>'/login'];
    private const MAX_LOG_BYTES=2097152;

    public static function sample(): array
    {
        $base=rtrim((string)config('app.url'),'/');
        $parts=parse_url($base);
        if (!is_array($parts) || !in_array($parts['scheme']??null,['http','https'],true) || !isset($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \RuntimeException('Invalid site origin.');
        }
        $results=[];
        foreach (self::ROUTES as $key=>$path) {
            $stats=[]; $start=microtime(true);
            try {
                $response=Http::timeout(10)->connectTimeout(5)->withoutRedirecting()
                    ->withHeaders(['User-Agent'=>'BambodiaPublicPerformance/1.0'])
                    ->withOptions(['on_stats'=>static function (TransferStats $info) use (&$stats): void {
                        $stats=$info->getHandlerStats();
                    }])->get($base.$path);
                $results[$key]=[
                    'http'=>$response->status(),
                    'ttfb_ms'=>isset($stats['starttransfer_time']) ? round($stats['starttransfer_time']*1000,1) : null,
                    'total_ms'=>round((microtime(true)-$start)*1000,1),
                    'bytes'=>strlen($response->body()),
                ];
            } catch (\Throwable) {
                // Store only status and aggregate elapsed time. Never log URLs,
                // response content, headers, cookies or exceptions.
                $results[$key]=['http'=>0,'ttfb_ms'=>null,'total_ms'=>round((microtime(true)-$start)*1000,1),'bytes'=>0];
            }
        }
        self::append(['at'=>now()->toIso8601String(),'routes'=>$results]);
        return $results;
    }

    private static function path(): string
    {
        return Storage::disk('local')->path('performance/public-timings.jsonl');
    }

    private static function append(array $sample): void
    {
        $path=self::path();
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path),0700,true) && !is_dir(dirname($path))) {
            throw new \RuntimeException('Private performance directory unavailable.');
        }
        $lock=fopen($path.'.lock','c');
        if (!$lock) throw new \RuntimeException('Performance lock unavailable.');
        try {
            if (!flock($lock,LOCK_EX)) throw new \RuntimeException('Performance lock failed.');
            clearstatcache(true,$path);
            if (is_file($path) && filesize($path)>=self::MAX_LOG_BYTES) {
                if (!rename($path,$path.'.previous')) throw new \RuntimeException('Performance rotation failed.');
            }
            if (file_put_contents($path,json_encode($sample,JSON_THROW_ON_ERROR)."\n",FILE_APPEND)===false) {
                throw new \RuntimeException('Performance log write failed.');
            }
            chmod($path,0600);
        } finally { fclose($lock); }
    }

    public static function report(int $hours=24): array
    {
        $hours=max(1,min(168,$hours));
        $cutoff=now()->subHours($hours)->timestamp;
        $out=[];
        foreach (self::ROUTES as $key=>$_) $out[$key]=['samples'=>0,'success'=>0,'times'=>[]];
        foreach ([self::path().'.previous',self::path()] as $path) {
            if (!is_file($path)) continue;
            foreach (file($path,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $row=json_decode($line,true);
                if (!is_array($row) || strtotime($row['at']??'')<$cutoff) continue;
                foreach ($out as $key=>&$summary) {
                    $r=$row['routes'][$key]??null;
                    if (!is_array($r)) continue;
                    $summary['samples']++;
                    if (($r['http']??null)===200) {
                        $summary['success']++;
                        if (is_numeric($r['ttfb_ms']??null)) $summary['times'][]=(float)$r['ttfb_ms'];
                    }
                }
                unset($summary);
            }
        }
        foreach ($out as &$summary) {
            sort($summary['times']);
            $n=count($summary['times']);
            $summary['p50_ttfb_ms']=$n ? $summary['times'][(int)ceil(.5*$n)-1] : null;
            $summary['p95_ttfb_ms']=$n ? $summary['times'][(int)ceil(.95*$n)-1] : null;
            unset($summary['times']);
        }
        unset($summary);
        return $out;
    }
}
