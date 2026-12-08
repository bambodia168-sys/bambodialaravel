<?php
namespace App\Support\SocialMedia;

use App\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TelegramListingMedia
{
    public function caption(array $item,string $url): string
    {
        // Leave room for the full URL even if short links are disabled; count UTF-16 units.
        $prefix=Str::limit($item['title'],180,'…')."\n\n".$item['type_label']." | Bambodia Marketplace\n\n";
        $suffix="\n\nView listing on Bambodia:\n".$url."\n\n#Bambodia";
        $units=fn($s)=>strlen(mb_convert_encoding($s,'UTF-16LE','UTF-8'))/2;
        $text=$item['description'];
        while($units($prefix.$text.$suffix)>1000 && mb_strlen($text)>0)$text=mb_substr($text,0,-1);
        if($text!==$item['description'])$text=rtrim(mb_substr($text,0,max(0,mb_strlen($text)-1))).'…';
        $caption=$prefix.$text.$suffix;
        if($units($caption)>1024)throw ValidationException::withMessages(['media'=>'The listing caption is too long.']);
        return $caption;
    }

    public function photo(int $id): array
    {
        $asset=MediaAsset::findOrFail($id);
        $disk=$asset->storage_disk?:'local';
        $allowed=['image/jpeg','image/png','image/webp','image/gif'];
        $reject=fn()=>ValidationException::withMessages(['media'=>'The approved listing image could not be safely uploaded. Check the original media.']);
        if(!$asset->isApproved()||!in_array($asset->mime_type,$allowed,true)||!in_array($disk,['local','r2'],true)||(int)$asset->bytes<1||(int)$asset->bytes>10*1024*1024)throw $reject();
        try{
            $stream=Storage::disk($disk)->readStream($asset->storage_path);
            if(!is_resource($stream))throw $reject();
            try{$bytes=stream_get_contents($stream,10*1024*1024+1);}finally{fclose($stream);}
            if(!is_string($bytes)||strlen($bytes)!==(int)$asset->bytes)throw $reject();
            $info=@getimagesizefromstring($bytes);
            if(!$info||$info['mime']!==$asset->mime_type||$info[0]<1||$info[1]<1||$info[0]+$info[1]>10000||$info[0]*$info[1]>20000000||max($info[0],$info[1])/min($info[0],$info[1])>20)throw $reject();
            $mime=$info['mime'];
            if(in_array($mime,['image/webp','image/gif'],true)){
                if(!function_exists('imagecreatefromstring')||!function_exists('imagejpeg'))throw $reject();
                $image=@imagecreatefromstring($bytes);
                if(!$image)throw $reject();
                ob_start();
                try{$ok=imagejpeg($image,null,90);$converted=ob_get_contents();}finally{ob_end_clean();imagedestroy($image);}
                if(!$ok||!is_string($converted)||strlen($converted)>10*1024*1024)throw $reject();
                $bytes=$converted;$mime='image/jpeg';
            }
            return ['bytes'=>$bytes,'mime'=>$mime,'filename'=>$mime==='image/png'?'listing.png':'listing.jpg'];
        }catch(\Throwable){throw $reject();}
    }
}
