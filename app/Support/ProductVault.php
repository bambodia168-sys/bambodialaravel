<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class ProductVault
{
    public const MAX_UPLOAD_KB = 1048576; // 1 GiB, transferred in bounded chunks
    public const DIRECT_UPLOAD_KB = 25600;
    public const CHUNK_BYTES = 8 * 1024 * 1024;
    public const ALLOWED_TYPES = [
        'zip', 'rar', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx',
        'txt', 'csv', 'mp4', 'webm', 'mov', 'mkv', 'mp3', 'wav', 'flac', 'ogg', 'm4a',
        'jpg', 'jpeg', 'png', 'webp', 'gif',
    ];
    public const TARGETS = [
        'universal' => 'Universal / documents',
        'website' => 'Website / web application',
        'macos-universal' => 'macOS Universal',
        'windows-x64' => 'Windows x64', 'windows-arm64' => 'Windows ARM64',
        'macos-arm64' => 'macOS Apple Silicon', 'macos-x64' => 'macOS Intel',
        'linux-x64' => 'Linux x64', 'linux-arm64' => 'Linux ARM64',
    ];

    public static function accept(): string
    {
        return '.'.implode(',.', self::ALLOWED_TYPES);
    }

    public static function validVersion(string $version): bool
    {
        return preg_match('/^(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})$/D', $version) === 1;
    }

    public static function inspect(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        $size = $file->getSize();
        if (! in_array($extension, self::ALLOWED_TYPES, true) || ! is_string($path)
            || ! is_file($path) || ! is_int($size) || $size < 1 || $size > self::MAX_UPLOAD_KB * 1024) {
            self::invalid('Unsupported, empty, or oversized original. Maximum file size is 1 GiB.');
        }
        $head = file_get_contents($path, false, null, 0, 8192);
        if ($head === false) self::invalid('Cannot read the original file.');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $office = ['docx'=>'word/document.xml', 'xlsx'=>'xl/workbook.xml', 'pptx'=>'ppt/presentation.xml'];
        if ($extension === 'zip' || isset($office[$extension])) {
            self::inspectZip($path, $extension, $office, $size);
        } elseif ($extension === 'pdf') {
            if (!str_starts_with($head, '%PDF-')) self::invalid('This is not a valid PDF file.');
        } elseif ($extension === 'rar') {
            // RAR content is never extracted by Bambodia. ClamAV limits and encrypted-archive
            // blocking apply before approval, and independent inspection is still required.
            if (!str_starts_with($head, "Rar!\x1a\x07\x00") && !str_starts_with($head, "Rar!\x1a\x07\x01\x00")) self::invalid('Invalid RAR archive signature.');
            if (!in_array($mime,['application/x-rar','application/vnd.rar','application/x-rar-compressed'],true)) self::invalid('Invalid RAR archive type.');
        } elseif (in_array($extension,['doc','xls','ppt'],true)) {
            if (!str_starts_with($head, "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1")
                || !in_array($mime, ['application/msword','application/vnd.ms-excel','application/vnd.ms-powerpoint','application/x-ole-storage','application/CDFV2','application/vnd.ms-office'], true)) self::invalid('Invalid legacy Office document.');
        } elseif (in_array($extension,['txt','csv'],true)) {
            if (!in_array($mime,['text/plain','text/csv','application/csv'],true) || str_contains($head,"\0")) self::invalid('Invalid plain text or CSV document.');
        } else {
            $types = [
                'mp4'=>['video/mp4'], 'mov'=>['video/quicktime'], 'webm'=>['video/webm'], 'mkv'=>['video/x-matroska'],
                'mp3'=>['audio/mpeg'], 'wav'=>['audio/x-wav','audio/wav','audio/vnd.wave'], 'flac'=>['audio/flac','audio/x-flac'],
                'ogg'=>['audio/ogg','application/ogg'], 'm4a'=>['audio/mp4','audio/x-m4a','video/mp4'],
                'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'], 'webp'=>['image/webp'], 'gif'=>['image/gif'],
            ];
            if (!in_array($mime,$types[$extension]??[],true)) self::invalid('The file content does not match its allowed extension.');
        }
        $checksum = hash_file('sha256',$path);
        if ($checksum === false) self::invalid('File integrity could not be calculated.');
        return ['type'=>$extension, 'mime'=>'application/octet-stream', 'sha256'=>$checksum];
    }

    private static function inspectZip(string $path, string $extension, array $office, int $archiveSize): void
    {
        if (!class_exists(ZipArchive::class)) self::invalid('ZIP processing is not installed on this server.');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) self::invalid('Invalid or damaged archive.');
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > 10000) self::invalid('Archives must contain 1–10,000 entries.');
            $uncompressed = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) self::invalid('Unreadable ZIP entry.');
                $name = $stat['name'];
                $normalized = str_replace('\\','/',$name);
                if ($name === '' || str_contains($name,"\0") || str_starts_with($normalized,'/')
                    || preg_match('/^[a-zA-Z]:/',$normalized) || preg_match('#(^|/)\.\.(/|$)#',$normalized)
                    || preg_match('/[\x00-\x1f\x7f]/',$name)) self::invalid('Archive contains an unsafe path or filename.');
                if ($zip->getExternalAttributesIndex($i,$opsys,$attr) && $opsys === ZipArchive::OPSYS_UNIX
                    && !in_array((($attr >> 16) & 0170000),[0,0100000,0040000],true)) self::invalid('Archives cannot include links or special files.');
                if (($stat['encryption_method']??0) !== 0) self::invalid('Encrypted archives cannot be screened.');
                $size = (int)($stat['size']??0);
                $compressed = (int)($stat['comp_size']??0);
                $uncompressed += $size;
                // Leave room for ClamAV container overhead and nested content.
                if ($archiveSize + $uncompressed > 1900 * 1048576 || ($size > 1048576 && $size > max(1,$compressed)*300)) self::invalid('Archive expands beyond safe screening limits.');
                if (isset($office[$extension]) && preg_match('#(^|/)vbaProject\.bin$#i',$normalized)) self::invalid('Macro-enabled Office documents are not supported.');
            }
            if (isset($office[$extension]) && ($zip->locateName('[Content_Types].xml') === false || $zip->locateName($office[$extension]) === false)) self::invalid('Invalid Open XML Office document structure.');
        } finally {
            $zip->close();
        }
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['artifact'=>$message]);
    }

    public static function persist(UploadedFile $file, int $ownerId, int $productId, string $type): string
    {
        if (!in_array($type,self::ALLOWED_TYPES,true)) self::invalid('Unsupported original format.');
        $path = 'marketplace/originals/'.$ownerId.'/'.$productId.'/'.bin2hex(random_bytes(32)).'.'.$type;
        $saved = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        if ($saved === false) self::invalid('File could not be saved in private storage.');
        return $path;
    }

    public static function availablePath(string $storedPath, int $size): ?string
    {
        if (!preg_match('#^marketplace/originals/[0-9]+/[0-9]+/[a-f0-9]{64}\.([a-z0-9]+)$#D',$storedPath,$match)
            || !in_array($match[1],self::ALLOWED_TYPES,true) || $size < 1 || $size > self::MAX_UPLOAD_KB*1024) return null;
        $disk=Storage::disk('local');
        if (!$disk->exists($storedPath)) return null;
        $absolute=$disk->path($storedPath);
        if (!is_file($absolute) || is_link($absolute) || filesize($absolute)!==$size) return null;
        return $absolute;
    }

    public static function verifiedPath(string $storedPath,string $sha256,int $size): ?string
    {
        $path=self::availablePath($storedPath,$size);
        if($path===null) return null;
        $hash=hash_file('sha256',$path);
        return is_string($hash) && hash_equals($sha256,$hash) ? $path : null;
    }
}
