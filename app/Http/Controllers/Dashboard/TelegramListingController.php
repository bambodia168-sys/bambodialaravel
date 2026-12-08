<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\SocialMedia\{ListingContent,TelegramListingPublisher};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TelegramListingController extends Controller
{
    private function item(ListingContent $catalog,string $type,string $publicId): array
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
        return $item;
    }

    private function existing(array $item,TelegramListingPublisher $publisher)
    {
        return DB::table('telegram_listing_publications')->where([
            'listing_type'=>$item['type'],'listing_public_id'=>$item['public_id'],'chat_id'=>$publisher->chatId(),
        ])->first();
    }

    public function preview(ListingContent $catalog,TelegramListingPublisher $publisher,string $type,string $publicId)
    {
        $item=$this->item($catalog,$type,$publicId);
        $existing=$this->existing($item,$publisher);
        $ready=$publisher->configured() && config('telegram_listings.publishing_enabled')===true;
        $fingerprint=hash('sha256',$item['body']."\n".$publisher->chatId());
        return view('dashboard.social-media.telegram-listing',compact('item','existing','ready','fingerprint'));
    }

    public function publish(Request $request,ListingContent $catalog,TelegramListingPublisher $publisher,string $type,string $publicId)
    {
        $item=$this->item($catalog,$type,$publicId);
        abort_unless(config('telegram_listings.publishing_enabled')===true && $publisher->configured(),403);
        $data=$request->validate(['fingerprint'=>'required|string|size:64','confirm'=>'accepted']);
        abort_unless(hash_equals(hash('sha256',$item['body']."\n".$publisher->chatId()),$data['fingerprint']),409,'Listing changed. Preview again.');
        $back=route('dashboard.social-media.listings.telegram.preview',['type'=>$type,'publicId'=>$publicId]);
        if ($this->existing($item,$publisher)) return redirect($back)->with('status','A publication record already exists. No duplicate was sent.');
        abort_unless($publisher->verifyDestination(),422,'Telegram group verification failed. No message was sent.');
        // Recheck eligibility and preview after the read-only network request.
        $item=$this->item($catalog,$type,$publicId);
        abort_unless(hash_equals(hash('sha256',$item['body']."\n".$publisher->chatId()),$data['fingerprint']),409,'Listing changed. Preview again.');
        $key=['listing_type'=>$type,'listing_public_id'=>$publicId,'chat_id'=>$publisher->chatId()];
        // Unique index prevents concurrent submissions from issuing duplicate public POSTs.
        $reserved=DB::table('telegram_listing_publications')->insertOrIgnore($key+[
            'created_by'=>$request->user()->id,'status'=>'sending','body'=>$item['body'],'created_at'=>now(),'updated_at'=>now(),
        ]);
        if ($reserved!==1) return redirect($back)->with('status','A publication record already exists. No duplicate was sent.');
        $messageId=$publisher->send($item);
        DB::table('telegram_listing_publications')->where($key)->where('status','sending')->update([
            'status'=>$messageId===null?'unconfirmed':'published','message_id'=>$messageId,'updated_at'=>now(),
        ]);
        return redirect($back)->with('status',$messageId===null?'Delivery unconfirmed. Check the Telegram group before taking any further action.':'Listing published to Telegram.');
    }
}
