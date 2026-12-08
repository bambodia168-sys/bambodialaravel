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

    public function chatId(): string
    {
        return (string)config('telegram_listings.chat_id');
    }

    // Never log provider responses, request URLs or exceptions containing the bot token.
    private function call(string $method, array $body): ?array
    {
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(15)
                ->withOptions(['allow_redirects'=>false])
                ->post('https://api.telegram.org/bot'.config('telegram_listings.bot_token').'/'.$method, $body);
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

    public function send(array $item): ?string
    {
        if (!config('social_media.enabled') || !config('telegram_listings.enabled') || !config('telegram_listings.publishing_enabled') || !$this->configured()) return null;
        // No parse_mode: listing text is data, not executable markup.
        $message = $this->call('sendMessage', [
            'chat_id'=>$this->chatId(),
            'text'=>$item['body'],
            'link_preview_options'=>['url'=>$item['url'],'prefer_large_media'=>true],
            'reply_markup'=>['inline_keyboard'=>[[['text'=>'View listing on Bambodia','url'=>$item['url']]]]],
        ]);
        $id = (string)($message['message_id']??'');
        return (string)($message['chat']['id']??'')===$this->chatId() && preg_match('/^[1-9][0-9]{0,19}$/D',$id) ? $id : null;
    }
}
