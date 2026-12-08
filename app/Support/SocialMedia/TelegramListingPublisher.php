<?php
namespace App\Support\SocialMedia;

use Illuminate\Support\Facades\Http;
use Throwable;

final class TelegramListingPublisher
{
    public function configured(): bool
    {
        return preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,150}$/D', (string)config('telegram_listings.bot_token')) === 1
            && preg_match('/^-100[0-9]{5,16}$/D', $this->chatId()) === 1;
    }

    public function composerAvailable(): bool
    {
        return config('social_media.enabled')===true && config('telegram_listings.enabled')===true
            && config('telegram_listings.publishing_enabled')===true && config('telegram_listings.composer_enabled')===true
            && $this->configured();
    }

    public function chatId(): string
    {
        return (string)config('telegram_listings.chat_id');
    }

    // Never log provider responses, request URLs or exceptions containing the bot token.
    private function call(string $method, array $body, ?array $photo=null): ?array
    {
        try {
            $http = Http::acceptJson()->connectTimeout(5)->timeout(45)->withOptions(['allow_redirects'=>false]);
            if($photo!==null){
                $http=$http->attach('photo',$photo['bytes'],$photo['filename'],['Content-Type'=>$photo['mime']]);
                if(isset($body['reply_markup']))$body['reply_markup']=json_encode($body['reply_markup'],JSON_THROW_ON_ERROR);
            }
            $response=$http->post('https://api.telegram.org/bot'.config('telegram_listings.bot_token').'/'.$method,$body);
            $data = $response->json();
            if ($response->successful() && is_array($data) && ($data['ok']??false)===true && is_array($data['result']??null)) {
                return $data['result'];
            }
        } catch (Throwable) {
            // A timed-out public POST might already have been delivered. Never retry automatically.
        }
        return null;
    }

    public function verifyDestination(): bool
    {
        if (!config('telegram_listings.enabled') || !$this->configured()) return false;
        $chat = $this->call('getChat', ['chat_id'=>$this->chatId()]);
        return is_array($chat)
            && (string)($chat['id']??'')===$this->chatId()
            && ($chat['type']??'')==='supergroup'
            && strtolower((string)($chat['username']??''))==='bambodia';
    }

    public function sendComposer(string $text,?array $photo=null): ?string
    {
        if(!$this->composerAvailable())return null;
        $units=strlen(mb_convert_encoding($text,'UTF-16LE','UTF-8'))/2;
        if($units<1||$units>($photo===null?4096:1024))return null;
        $body=['chat_id'=>$this->chatId()];
        // Use the approved saved text exactly as reviewed; never shorten again at send time.
        // Add an inline button only for an unambiguous branded short URL.
        if(preg_match('~(?<![A-Za-z0-9])https://bambodia\.com/s/[a-z0-9]{8}(?![A-Za-z0-9/?#])~',$text,$link)){
            $body['reply_markup']=['inline_keyboard'=>[[['text'=>'View on Bambodia','url'=>$link[0]]]]];
        }
        $message=$photo===null?$this->call('sendMessage',$body+['text'=>$text]):$this->call('sendPhoto',$body+['caption'=>$text],$photo);
        $id=(string)($message['message_id']??'');
        return (string)($message['chat']['id']??'')===$this->chatId()&&preg_match('/^[1-9][0-9]{0,19}$/D',$id)?$id:null;
    }

    public function send(array $item, ?array $photo=null): ?string
    {
        if (!config('social_media.enabled') || !config('telegram_listings.enabled') || !config('telegram_listings.publishing_enabled') || !$this->configured()) return null;
        // No parse_mode: listing text is data, not executable markup.
        $body=['chat_id'=>$this->chatId(),'reply_markup'=>['inline_keyboard'=>[[['text'=>'View listing on Bambodia','url'=>$item['url']]]]]];
        if($photo!==null){
            if(strlen(mb_convert_encoding($item['body'],'UTF-16LE','UTF-8'))/2>1024)return null;
            $message=$this->call('sendPhoto',$body+['caption'=>$item['body']],$photo);
        }else{
            $message=$this->call('sendMessage',$body+['text'=>$item['body'],'link_preview_options'=>['url'=>$item['url'],'prefer_large_media'=>true]]);
        }
        $id = (string)($message['message_id']??'');
        return (string)($message['chat']['id']??'')===$this->chatId() && preg_match('/^[1-9][0-9]{0,19}$/D',$id) ? $id : null;
    }
}
