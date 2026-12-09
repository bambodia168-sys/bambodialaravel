<?php
namespace App\Support\SocialMedia;

use App\Models\{SocialMediaPage,SocialMediaPost,SocialMediaPublication};
use Illuminate\Support\Facades\{Http,Storage};
use RuntimeException;

/** No retry on public POST. Never use provider-supplied arbitrary redirect URLs. */
class ProviderPublisher
{
    public function __construct(protected PageAuthorization $authorization){}
    protected function http()
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(45)->withOptions(['allow_redirects'=>false]);
    }
    protected function linkedin(SocialMediaPage $page)
    {
        $c=$this->authorization->settings('linkedin');
        return $this->http()->withToken($page->access_token)->withHeaders(['LinkedIn-Version'=>$c['version'],'X-Restli-Protocol-Version'=>'2.0.0']);
    }
    protected function facebook(SocialMediaPage $page): string
    {
        return 'https://graph.facebook.com/'.$this->authorization->facebookVersion();
    }
    protected function id(string $id): string
    {
        if(!preg_match('/^[0-9]{1,30}$/D',$id))throw new RuntimeException('Invalid destination identifier.');
        return $id;
    }
    private function file($attachment): string
    {
        if($attachment->disk!=='local'||!preg_match('~^social-media/snapshots/[a-f0-9-]{36}$~D',$attachment->path)||!in_array($attachment->mime,['image/jpeg','image/png'],true))throw new RuntimeException('Unsupported media.');
        $file=Storage::disk('local')->path($attachment->path);
        if(!is_file($file)||filesize($file)!==(int)$attachment->bytes||filesize($file)>5*1024*1024||!hash_equals($attachment->sha256,hash_file('sha256',$file)))throw new RuntimeException('Media integrity rejected.');
        return $file;
    }
    public function publish(SocialMediaPost $post,SocialMediaPage $page,?SocialMediaPublication $publication=null): array
    {
        if(!config('social_media.enabled')||!config('social_media.live_publishing_enabled'))throw new RuntimeException('Live publishing disabled.');
        $items=$post->attachments()->orderBy('position')->get();
        if($page->provider===SocialMediaPage::TELEGRAM_PROVIDER){
            $telegram=app(TelegramListingPublisher::class);
            if(!$telegram->composerAvailable()||$page->provider_page_id!==$telegram->chatId()||app(PublicationBatch::class)->telegramRejection($post,'now',($publication?->processing_state['telegram_format']??null)==='separate')!==null)return ['status'=>'failed','code'=>'telegram_publication_unavailable'];
            $photo=null;
            if($items->isNotEmpty()){
                try{
                    $item=$items->first();$file=$this->file($item);$bytes=file_get_contents($file);
                    $info=is_string($bytes)?@getimagesizefromstring($bytes):false;
                    if(!is_string($bytes)||strlen($bytes)!==(int)$item->bytes||!hash_equals($item->sha256,hash('sha256',$bytes))||!$info||$info['mime']!==$item->mime||min($info[0],$info[1])<1||$info[0]+$info[1]>10000||max($info[0],$info[1])/min($info[0],$info[1])>20)throw new RuntimeException('Media integrity rejected.');
                    $photo=['bytes'=>$bytes,'mime'=>$item->mime,'filename'=>$item->mime==='image/png'?'post.png':'post.jpg'];
                }catch(\Throwable){return ['status'=>'failed','code'=>'telegram_media_integrity_rejected'];}
            }
            if(!$telegram->verifyDestination())return ['status'=>'failed','code'=>'telegram_destination_rejected'];
            if(($publication?->processing_state['telegram_format']??null)==='separate'){
                if($photo===null||$publication->status!=='publishing')return ['status'=>'failed','code'=>'telegram_separate_unavailable'];
                return $telegram->sendSeparate($post->publishingBody(),$photo,function(string $photoId)use($publication){
                    return \Illuminate\Support\Facades\DB::transaction(function()use($publication,$photoId){
                        $locked=SocialMediaPublication::whereKey($publication->id)->lockForUpdate()->first();
                        if(!$locked||$locked->status!=='publishing'||!hash_equals($locked->approval_hash,$publication->approval_hash)||($locked->processing_state['telegram_format']??null)!=='separate'||isset($locked->processing_state['photo_id']))return false;
                        return $locked->update(['processing_state'=>['telegram_format'=>'separate','photo_id'=>$photoId]]);
                    });
                });
            }
            $id=$telegram->sendComposer($post->publishingBody(),$photo);
            return $id===null?['status'=>'unconfirmed','code'=>'telegram_delivery_unconfirmed']:['status'=>'published','id'=>$id,'code'=>'provider_acknowledged'];
        }
        if($page->provider===SocialMediaPage::MEMBER_PROVIDER){
            if(config('social_media.linkedin_member_publishing_enabled')!==true||$items->count()>1||$items->contains('mime','video/mp4'))return ['status'=>'failed','code'=>'member_publication_unavailable'];
            $photo=null;
            if($items->isNotEmpty()){
                try{$item=$items->first();$file=$this->file($item);$bytes=file_get_contents($file);if(!is_string($bytes)||strlen($bytes)!==(int)$item->bytes||!hash_equals($item->sha256,hash('sha256',$bytes)))throw new RuntimeException('Media integrity rejected.');$photo=['bytes'=>$bytes,'mime'=>$item->mime];}
                catch(\Throwable){return ['status'=>'failed','code'=>'member_media_integrity_rejected'];}
            }
            return app(LinkedInMemberPublisher::class)->publish($page,$post->publishingBody(),$photo);
        }
        $id=$this->id($page->provider_page_id);
        if($items->count()>4||$items->contains('mime','video/mp4'))throw new RuntimeException('Unsupported media.');
        $files=$items->map(fn($a)=>$this->file($a))->all();
        if($page->provider==='facebook'){
            $base=$this->facebook($page);
            $http=$this->http()->withToken($page->access_token);
            $identity=$http->get($base.'/me',['fields'=>'id']);
            if(!$identity->successful()||(string)$identity->json('id')!==$id){
                $code=(int)$identity->json('error.code',0);$sub=(int)$identity->json('error.error_subcode',0);
                return ['status'=>'failed','code'=>match(true){
                    $code===190&&$sub===463=>'facebook_token_expired',
                    in_array($code,[102,190],true)=>'facebook_token_invalid',
                    in_array($code,[10,200,294],true)=>'facebook_permission_rejected',
                    default=>'page_authorization_rejected',
                }];
            }
            $media=[];
            foreach($files as $file){
                $stream=fopen($file,'rb');
                try{$response=$this->http()->withToken($page->access_token)->attach('source',$stream,'photo')->post($base.'/'.$id.'/photos',['published'=>'false']);}
                finally{fclose($stream);}
                $photo=(string)$response->json('id');
                if(!$response->successful()||!preg_match('/^[0-9]{1,30}$/D',$photo))return ['status'=>'unconfirmed','code'=>'media_upload_unconfirmed'];
                $media[]=['media_fbid'=>$photo];
            }
            $data=['message'=>$post->publishingBody()];
            if($media)$data['attached_media']=json_encode($media,JSON_THROW_ON_ERROR);
            $response=$http->asForm()->post($base.'/'.$id.'/feed',$data);
            $remote=(string)$response->json('id');
            if($response->successful()&&preg_match('/^'.preg_quote($id,'/').'_[0-9]+$/D',$remote))return ['status'=>'published','id'=>$remote,'code'=>'provider_acknowledged'];
            return ['status'=>'unconfirmed','code'=>'public_request_unconfirmed'];
        }
        if($page->provider!=='linkedin')throw new RuntimeException('Unknown provider.');
        $pages=$this->authorization->discover('linkedin',$page->access_token,$page->expires_at?->toIso8601String());
        if(!collect($pages)->contains(fn($p)=>$p['id']===$id))return ['status'=>'failed','code'=>'page_authorization_rejected'];
        $http=$this->linkedin($page);
        $owner='urn:li:organization:'.$id;
        $images=[];
        foreach($files as $file){
            $init=$http->post('https://api.linkedin.com/rest/images?action=initializeUpload',['initializeUploadRequest'=>['owner'=>$owner]]);
            $urn=(string)$init->json('value.image');$url=(string)$init->json('value.uploadUrl');
            if(!$init->successful()||!preg_match('/^urn:li:image:[A-Za-z0-9_-]+$/D',$urn)||!$this->uploadUrl($url))return ['status'=>'unconfirmed','code'=>'media_upload_unconfirmed'];
            // No OAuth token is sent to the signed upload origin.
            $upload=$this->http()->withBody(file_get_contents($file),'application/octet-stream')->put($url);
            if(!$upload->successful())return ['status'=>'unconfirmed','code'=>'media_upload_unconfirmed'];
            $images[]=['id'=>$urn];
        }
        $body=['author'=>$owner,'commentary'=>$post->publishingBody(),'visibility'=>'PUBLIC','distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false];
        if(count($images)===1)$body['content']=['media'=>$images[0]];
        elseif(count($images)>1)$body['content']=['multiImage'=>['images'=>$images]];
        $response=$http->post('https://api.linkedin.com/rest/posts',$body);
        $remote=(string)$response->header('x-restli-id');
        if($response->status()===201&&preg_match('/^urn:li:(share|ugcPost):[0-9]+$/D',$remote))return ['status'=>'published','id'=>$remote,'code'=>'provider_acknowledged'];
        return ['status'=>'unconfirmed','code'=>'public_request_unconfirmed'];
    }
    protected function uploadUrl(string $url): bool
    {
        $parts=parse_url($url);
        return is_array($parts)&&($parts['scheme']??'')==='https'&&($parts['host']??'')==='www.linkedin.com'&&!isset($parts['user'])&&!isset($parts['pass'])&&!isset($parts['port'])&&str_starts_with($parts['path']??'','/dms-uploads/');
    }
    public function check(SocialMediaPage $page,string $id): bool
    {
        if($page->provider==='facebook'&&preg_match('/^'.preg_quote($page->provider_page_id,'/').'_[0-9]+$/D',$id)){
            $r=$this->http()->withToken($page->access_token)->get($this->facebook($page).'/'.$id,['fields'=>'id,is_published']);
            return $r->successful()&&$r->json('id')===$id&&$r->json('is_published')===true;
        }
        if($page->provider==='linkedin'&&preg_match('/^urn:li:(share|ugcPost):[0-9]+$/D',$id)){
            $r=$this->linkedin($page)->get('https://api.linkedin.com/rest/posts/'.rawurlencode($id));
            return $r->successful()&&$r->json('id')===$id&&$r->json('author')==='urn:li:organization:'.$page->provider_page_id&&$r->json('lifecycleState')==='PUBLISHED';
        }
        return false;
    }
}
