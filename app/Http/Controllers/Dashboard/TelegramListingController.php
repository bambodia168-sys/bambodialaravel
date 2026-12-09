<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\SocialMedia\{ListingContent,TelegramListingPublisher,TelegramListingMedia,PostLinkShortener,ShortLinkService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TelegramListingController extends Controller
{
    private function item(ListingContent $catalog,string $type,string $publicId,bool $separate=false): array
    {
        abort_unless(config('social_media.enabled') && config('telegram_listings.enabled'),404);
        $item=$catalog->find($type,$publicId);
        // Canonical public origin; never use request Host as the Telegram destination URL.
        $parts=parse_url($item['url']);
        abort_unless(is_array($parts) && isset($parts['path']) && str_starts_with($parts['path'],'/'),422);
        $url='https://bambodia.com'.$parts['path'].(isset($parts['query'])?'?'.$parts['query']:'');
        $item['body']=str_replace($item['url'],$url,$item['body']);
        $item['url']=$url;
        abort_unless(mb_strlen($item['body'],'UTF-8')<=3000,422);
        if($separate)abort_unless($item['image_asset_id']!==null,422,'Separate photo and text requires a listing photo.');
        if($item['image_asset_id']!==null&&!$separate)$item['body']=app(TelegramListingMedia::class)->caption($item,$url);
        if($separate)abort_unless(strlen(mb_convert_encoding($item['body'],'UTF-16LE','UTF-8'))/2<=4096,422);
        return $item;
    }

    private function fingerprint(array $item,TelegramListingPublisher $publisher,bool $separate=false): string
    {
        $payload=[$item['body'],$item['image_asset_id'],$item['image_revision'],$publisher->chatId(),app(PostLinkShortener::class)->available()];
        if($separate)$payload[]='telegram_separate_v1';
        return hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR));
    }

    private function existing(array $item,TelegramListingPublisher $publisher)
    {
        return DB::table('telegram_listing_publications')->where([
            'listing_type'=>$item['type'],'listing_public_id'=>$item['public_id'],'chat_id'=>$publisher->chatId(),
        ])->first();
    }

    public function preview(Request $request,ListingContent $catalog,TelegramListingPublisher $publisher,string $type,string $publicId)
    {
        $separate=$request->query('telegram_format')==='separate';
        $item=$this->item($catalog,$type,$publicId,$separate);
        $existing=$this->existing($item,$publisher);
        $ready=$publisher->configured() && config('telegram_listings.publishing_enabled')===true;
        $fingerprint=$this->fingerprint($item,$publisher,$separate);
        $willShorten=app(PostLinkShortener::class)->available();
        return view('dashboard.social-media.telegram-listing',compact('item','existing','ready','fingerprint','willShorten','separate'));
    }

    public function publish(Request $request,ListingContent $catalog,TelegramListingPublisher $publisher,string $type,string $publicId)
    {
        $separate=$request->input('telegram_format')==='separate';
        $item=$this->item($catalog,$type,$publicId,$separate);
        abort_unless(config('telegram_listings.publishing_enabled')===true && $publisher->configured(),403);
        $data=$request->validate(['fingerprint'=>'required|string|size:64','confirm'=>'accepted','telegram_format'=>'nullable|in:caption,separate']);
        abort_unless(hash_equals($this->fingerprint($item,$publisher,$separate),$data['fingerprint']),409,'Listing changed. Preview again.');
        $back=route('dashboard.social-media.listings.telegram.preview',['type'=>$type,'publicId'=>$publicId]);
        if ($this->existing($item,$publisher)) return redirect($back)->with('status','A publication record already exists. No duplicate was sent.');
        abort_unless($publisher->verifyDestination(),422,'Telegram group verification failed. No message was sent.');
        // Recheck eligibility and preview after the read-only network request.
        $item=$this->item($catalog,$type,$publicId,$separate);
        abort_unless(hash_equals($this->fingerprint($item,$publisher,$separate),$data['fingerprint']),409,'Listing changed. Preview again.');
        $key=['listing_type'=>$type,'listing_public_id'=>$publicId,'chat_id'=>$publisher->chatId()];
        // Read and validate the actual approved image before reserving a public send.
        $photo=$item['image_asset_id']!==null?app(TelegramListingMedia::class)->photo($item['composer_media_key']):null;
        // Short links are allocated only after explicit confirmation; GET never writes.
        $reserved=DB::transaction(function() use (&$item,$photo,$request,$key) {
            if(app(PostLinkShortener::class)->available()){
                $link=app(ShortLinkService::class)->create($request->user(),$item['url']);
                $short=$link->publicUrl();
                $item['body']=str_replace($item['url'],$short,$item['body']);
                $item['url']=$short;
            }
            return DB::table('telegram_listing_publications')->insertOrIgnore($key+[
                'created_by'=>$request->user()->id,'status'=>'sending','body'=>$item['body'],'created_at'=>now(),'updated_at'=>now(),
            ]);
        });
        if ($reserved!==1) return redirect($back)->with('status','A publication record already exists. No duplicate was sent.');
        $messageId=null;
        if($separate){
            try{
                $result=$publisher->sendSeparate($item['body'],$photo,fn(string $id)=>DB::table('telegram_listing_publications')->where($key)->where('status','sending')->whereNull('message_id')->update(['message_id'=>$id,'updated_at'=>now()])===1,$item['url']);
                $messageId=$result['id']??null;
            }catch(\Throwable){/* The photo may already be public. Never retry. */}
        }else $messageId=$publisher->send($item,$photo);
        DB::table('telegram_listing_publications')->where($key)->where('status','sending')->update([
            'status'=>$messageId===null?'unconfirmed':'published','updated_at'=>now(),
        ]+($messageId!==null?['message_id'=>$messageId]:[]));
        return redirect($back)->with('status',$messageId===null?'Delivery unconfirmed. Check the Telegram group before taking any further action.':'Listing published to Telegram.');
    }
}
