<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Local, private, resumable staging. Never expose the session file or path.
 * Lock creation/pruning globally; individual upload I/O is separately locked.
 */
final class ProductReleaseUpload
{
    private const MAX_SESSIONS = 20;
    private const MAX_OWNER_SESSIONS = 2;
    private const TTL = 86400;
    private const DISK_RESERVE = 4 * 1024 * 1024 * 1024;

    private static function root(): string
    {
        $root = Storage::disk('local')->path('marketplace/upload-sessions');
        if (!is_dir($root)) File::ensureDirectoryExists($root,0700,true);
        abort_if(is_link($root) || !is_dir($root),503,'Private upload storage is unavailable.');
        return $root;
    }

    private static function globalLock(string $root)
    {
        $lock = fopen($root.'/.lock','c+b');
        abort_unless(is_resource($lock) && flock($lock,LOCK_EX),503,'Private upload storage is busy.');
        return $lock;
    }

    private static function unlock($lock): void
    {
        flock($lock,LOCK_UN);
        fclose($lock);
    }

    private static function meta(string $dir): ?array
    {
        if (!is_dir($dir) || is_link($dir) || !is_file($dir.'/meta.json') || is_link($dir.'/meta.json')) return null;
        $m = json_decode((string)file_get_contents($dir.'/meta.json'),true);
        return is_array($m) ? $m : null;
    }

    private static function dirs(string $root): array
    {
        return array_values(array_filter(glob($root.'/*',GLOB_ONLYDIR)?:[],fn($p)=>preg_match('/^[a-f0-9-]{36}$/D',basename($p))===1 && !is_link($p)));
    }

    private static function size(string $dir): int
    {
        clearstatcache(true,$dir.'/payload');
        abort_if(is_link($dir.'/payload'),503,'Upload storage is unavailable.');
        return is_file($dir.'/payload') ? (int)filesize($dir.'/payload') : 0;
    }

    private static function status(array $m,string $dir): array
    {
        $received=self::size($dir);
        abort_if($received > $m['size'],409,'Upload size is inconsistent. Cancel and restart.');
        return ['upload_id'=>basename($dir),'received'=>$received,'size'=>$m['size'],'chunk_bytes'=>ProductVault::CHUNK_BYTES,'expires_at'=>$m['expires_at']];
    }

    public static function start(int $owner,int $product,array $data): array
    {
        $root=self::root();
        $lock=self::globalLock($root);
        try {
            $dir=$root.'/'.$data['upload_id'];
            $m=['owner'=>$owner,'product'=>$product,'filename'=>$data['filename'],'size'=>(int)$data['size'],'fingerprint'=>$data['fingerprint'],'expires_at'=>time()+self::TTL];
            if (is_dir($dir)) {
                $old=self::meta($dir);
                abort_unless($old && $old['owner']===$owner && $old['product']===$product,404);
                abort_unless($old['expires_at']>time(),410,'Upload expired. Cancel it and restart.');
                abort_unless($old['filename']===$m['filename'] && $old['size']===$m['size'] && $old['fingerprint']===$m['fingerprint'],409,'Select the same file to resume this upload.');
                return self::status($old,$dir);
            }
            $dirs=self::dirs($root);
            $active=0; $owned=0; $reserved=0;
            foreach ($dirs as $item) {
                $other=self::meta($item);
                if (!$other || $other['expires_at']<=time()) continue;
                $active++;
                if ($other['owner']===$owner) $owned++;
                // Reserve remaining bytes plus the complete immutable copy.
                $reserved+=max(0, (int)$other['size']-self::size($item))+(int)$other['size'];
            }
            abort_if($active>=self::MAX_SESSIONS || $owned>=self::MAX_OWNER_SESSIONS,429,'Too many active uploads. Finish or cancel an existing upload first.');
            $free=disk_free_space($root);
            abort_unless($free!==false && $free >= self::DISK_RESERVE+$reserved+2*$m['size'],507,'Insufficient private disk capacity for this release.');
            abort_unless(mkdir($dir,0700),503,'Unable to start private upload.');
            if (file_put_contents($dir.'/meta.json',json_encode($m,JSON_THROW_ON_ERROR),LOCK_EX)===false) {
                File::deleteDirectory($dir);
                abort(503,'Unable to save upload metadata.');
            }
            return self::status($m,$dir);
        } finally {
            self::unlock($lock);
        }
    }

    /** Acquire a scoped session lock while preventing concurrent removal. */
    public static function withSession(int $owner,int $product,string $id,callable $callback,bool $allowExpired=false): mixed
    {
        abort_unless(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id),404);
        $root=self::root(); $dir=$root.'/'.$id;
        $global=self::globalLock($root);
        $lock=null;
        try {
            $m=self::meta($dir);
            abort_unless($m && $m['owner']===$owner && $m['product']===$product,404);
            abort_unless($allowExpired || $m['expires_at']>time(),410,'Upload expired. Cancel it and restart.');
            $lock=fopen($dir.'/.lock','c+b');
            abort_unless(is_resource($lock) && flock($lock,LOCK_EX|LOCK_NB),409,'Upload is busy. Retry shortly.');
        } finally {
            self::unlock($global);
        }
        try {
            return $callback($m,$dir);
        } finally {
            self::unlock($lock);
        }
    }

    public static function progress(int $owner,int $product,string $id): array
    {
        return self::withSession($owner,$product,$id,fn($m,$dir)=>self::status($m,$dir));
    }

    public static function append(int $owner,int $product,string $id,int $offset,UploadedFile $chunk): array
    {
        return self::withSession($owner,$product,$id,function($m,$dir) use ($offset,$chunk) {
            $received=self::size($dir);
            // Never append a repeated or out-of-order range.
            abort_unless($offset===$received,409,'Upload offset changed. Fetch its progress before retrying.');
            $length=$chunk->getSize();
            abort_unless($length===min(ProductVault::CHUNK_BYTES,$m['size']-$received) && $length>0,422,'Invalid chunk length.');
            abort_unless(disk_free_space($dir)>self::DISK_RESERVE+$length,507,'Insufficient disk capacity.');
            $out=fopen($dir.'/payload','c+b'); $in=fopen($chunk->getRealPath(),'rb');
            abort_unless(is_resource($out) && is_resource($in),503,'Unable to read or stage chunk.');
            try {
                fseek($out,$received);
                $bytes=stream_copy_to_stream($in,$out,$length);
                if ($bytes!==$length || !fflush($out)) {
                    ftruncate($out,$received);
                    abort(503,'Chunk was not stored completely. Retry the upload.');
                }
            } finally { fclose($in); fclose($out); }
            return self::status($m,$dir);
        });
    }

    public static function complete(int $owner,int $product,string $id,callable $finalize): mixed
    {
        return self::withSession($owner,$product,$id,function($m,$dir) use ($finalize) {
            abort_unless(self::size($dir)===$m['size'],409,'The original is not fully uploaded.');
            abort_unless(disk_free_space($dir)>self::DISK_RESERVE+$m['size'],507,'Insufficient disk capacity to save the immutable original.');
            $result=$finalize(new UploadedFile($dir.'/payload',$m['filename'],null,null,true));
            self::remove($dir);
            return $result;
        });
    }

    private static function remove(string $dir): void
    {
        $global=self::globalLock(dirname($dir));
        try { File::deleteDirectory($dir); } finally { self::unlock($global); }
    }

    public static function cancel(int $owner,int $product,string $id): void
    {
        self::withSession($owner,$product,$id,fn($m,$dir)=>self::remove($dir),true);
    }

    public static function prune(): int
    {
        $root=self::root(); $global=self::globalLock($root); $count=0;
        try {
            foreach (self::dirs($root) as $dir) {
                $m=self::meta($dir);
                if ($m && $m['expires_at']>time()) continue;
                $lock=fopen($dir.'/.lock','c+b');
                if (!is_resource($lock)) continue;
                try {
                    if (flock($lock,LOCK_EX|LOCK_NB) && File::deleteDirectory($dir)) $count++;
                } finally { fclose($lock); }
            }
        } finally { self::unlock($global); }
        return $count;
    }
}
