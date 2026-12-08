<?php
namespace App\Support\SocialMedia;

use App\Models\{AuditEvent,MediaAsset,SocialMediaAttachment,SocialMediaPost};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ListingDraftAttachment
{
    private array $snapshots=[];

    public function key(Request $request): ?string
    {
        return $request->validate(['listing_media'=>['nullable','string','regex:/^(product|project|freelance|service|job):[0-9]{9}:[1-9][0-9]{0,18}:[a-f0-9]{64}$/D']])['listing_media']??null;
    }

    public function transaction(callable $callback): mixed
    {
        try{return DB::transaction($callback);}
        catch(\Throwable $error){
            foreach($this->snapshots as $path){
                try{
                    if(!SocialMediaAttachment::where('path',$path)->exists())Storage::disk('local')->delete($path);
                }catch(\Throwable){
                    // Never delete a possibly referenced snapshot on an uncertain DB outcome.
                }
            }
            throw $error;
        }finally{$this->snapshots=[];}
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['listing_media'=>$message]);
    }

    public function attach(SocialMediaPost $post,?string $key,Request $request): void
    {
        if(!$key)return;
        [$type,$publicId,$assetId]=explode(':',$key,4);
        // Resolve from the approved listing, never from a client URL or path.
        $catalog=app(ListingContent::class);
        $item=$catalog->find($type,$publicId);
        if(!hash_equals((string)$item['composer_media_key'],$key))$this->reject('The listing photo changed or is no longer approved. Insert the listing again.');
        $asset=MediaAsset::whereKey($assetId)->where('review_status','approved')->lockForUpdate()->first();
        if(!$asset||$item['image_asset_id']!=$asset->id)$this->reject('The listing photo is no longer available.');
        if(!hash_equals((string)$catalog->find($type,$publicId)['composer_media_key'],$key))$this->reject('The listing photo changed. Insert the listing again.');
        $items=$post->attachments()->get();
        if($items->contains(fn($a)=>(int)$a->media_asset_id===(int)$asset->id))return;
        if($items->count()>=4||$items->contains('mime','video/mp4'))$this->reject('Remove an existing attachment before adding the listing photo. Use up to four photos or one video.');
        $photo=app(TelegramListingMedia::class)->photo((int)$asset->id);
        $bytes=$photo['bytes'];$mime=$photo['mime'];
        $dimensions=@getimagesizefromstring($bytes);
        if(strlen($bytes)>5*1024*1024||!$dimensions||!in_array($mime,['image/jpeg','image/png'],true)||$dimensions['mime']!==$mime||$dimensions[0]<1||$dimensions[1]<1||$dimensions[0]>8192||$dimensions[1]>8192||$dimensions[0]*$dimensions[1]>36000000)$this->reject('The listing photo exceeds the composer media limits. Choose a smaller approved photo.');
        $path='social-media/snapshots/'.Str::uuid();
        $this->snapshots[]=$path;
        if(!Storage::disk('local')->put($path,$bytes,['visibility'=>'private']))$this->reject('Unable to save the private listing photo.');
        $post->attachments()->create(['media_asset_id'=>$asset->id,'disk'=>'local','path'=>$path,'mime'=>$mime,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'position'=>($items->max('position')??0)+1]);
        AuditEvent::record('social_media.attachment.added',$request->user(),$request);
    }
}
