<?php

namespace App\Support\Invoices;

use App\Models\MarketplaceInvoiceDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Fixed private local disk. Atomic no-overwrite publication of bounded bytes. */
final class InvoicePdfStorage
{
    public const DISK='invoice_private';

    public function key(string $id,string $hash): string
    {
        if(!preg_match('/^[a-f0-9-]{36}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Invalid document key.');
        return $id.'/'.$hash.'.pdf';
    }

    private function path(string $key,bool $create): string
    {
        if(!preg_match('#^[a-f0-9-]{36}/[a-f0-9]{64}\.pdf$#D',$key)) throw new RuntimeException('Invalid document key.');
        $root=rtrim(Storage::disk(self::DISK)->path(''),'/');
        // The dedicated disk is fixed to storage/app/private/invoice-pdfs.
        if(config('filesystems.disks.'.self::DISK.'.driver')!=='local' || is_link($root)
            || (is_dir($root) && realpath($root)!==$root)) throw new RuntimeException('Unsafe invoice storage.');
        if($create && !is_dir($root) && !@mkdir($root,0700,true) && !is_dir($root)) throw new RuntimeException('Invoice storage unavailable.');
        if(realpath($root)!==$root) throw new RuntimeException('Unsafe invoice storage root.');
        $dir=$root.'/'.dirname($key);
        if(is_link($dir)) throw new RuntimeException('Unsafe invoice directory.');
        if($create && !is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('Invoice storage unavailable.');
        if(realpath($dir)!==$dir) throw new RuntimeException('Unsafe invoice directory.');
        $path=$root.'/'.$key;
        if(is_link($path)) throw new RuntimeException('Unsafe invoice artifact.');
        return $path;
    }

    public function publish(string $id,string $bytes): array
    {
        $hash=hash('sha256',$bytes);$key=$this->key($id,$hash);$path=$this->path($key,true);
        if(strlen($bytes)>MultilingualInvoicePdfRenderer::MAX_BYTES || !str_starts_with($bytes,'%PDF-1.4')) throw new RuntimeException('Invalid PDF artifact.');
        if(!is_file($path)){
            $tmp=tempnam(dirname($path),'.invoice-');
            if($tmp===false) throw new RuntimeException('Invoice storage unavailable.');
            try {
                if(!chmod($tmp,0600)||file_put_contents($tmp,$bytes,LOCK_EX)!==strlen($bytes)) throw new RuntimeException('Invoice artifact write failed.');
                // link is atomic and refuses an existing destination.
                if(!@link($tmp,$path) && !is_file($path)) throw new RuntimeException('Invoice artifact publication failed.');
            } finally { @unlink($tmp); }
        }
        if($this->read($key,$hash,strlen($bytes))!==$bytes) throw new RuntimeException('Invoice artifact mismatch.');
        return ['storage_disk'=>self::DISK,'storage_key'=>$key,'content_sha256'=>$hash,'byte_size'=>strlen($bytes)];
    }

    public function read(string $key,string $hash,int $size): string
    {
        if($size<1||$size>MultilingualInvoicePdfRenderer::MAX_BYTES||!preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Invalid invoice metadata.');
        $path=$this->path($key,false);
        if(!is_file($path)) throw new RuntimeException('Invoice artifact unavailable.');
        $bytes=@file_get_contents($path,false,null,0,MultilingualInvoicePdfRenderer::MAX_BYTES+1);
        if(!is_string($bytes)||strlen($bytes)!==$size||!hash_equals($hash,hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-1.4')) throw new RuntimeException('Invoice artifact integrity failure.');
        return $bytes;
    }

    public function verified(MarketplaceInvoiceDocument $doc,string $id,string $kind='original'): string
    {
        if($doc->storage_disk!==self::DISK||$doc->kind!==$kind||!in_array($doc->template_version,$kind==='void'?['invoice-void-v1']:['invoice-v1','invoice-v2'],true)
            ||($doc->template_version==='invoice-v1' && $doc->byte_size>InvoicePdfRenderer::MAX_BYTES)
            ||$doc->storage_key!==$this->key($id,$doc->content_sha256)) throw new RuntimeException('Invalid invoice artifact metadata.');
        return $this->read($doc->storage_key,$doc->content_sha256,$doc->byte_size);
    }
}
