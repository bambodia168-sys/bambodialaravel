<?php
namespace App\Support\SocialMedia;

use App\Models\{SocialMediaPage,SocialMediaPost,SocialMediaPublication};
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use RuntimeException;

/** All public requests are one-shot. Processing polls are GET-only until LinkedIn is ready. */
final class VideoPublisher extends ProviderPublisher
{
    private function result(string $status,string $code,array $extra=[]): array
    {
        return ['status'=>$status,'code'=>$code]+$extra;
    }
    private function validatedFile($item): string
    {
        if($item->disk!=='local'||$item->mime!=='video/mp4'||!preg_match('~^social-media/snapshots/[a-f0-9-]{36}$~D',$item->path))throw new RuntimeException('Invalid snapshot.');
        $file=Storage::disk('local')->path($item->path);
        if(!is_file($file)||is_link($file)||filesize($file)!==(int)$item->bytes||filesize($file)>min(104857600,1024*max(1,(int)config('social_media.video_max_kb')))||!hash_equals($item->sha256,hash_file('sha256',$file)))throw new RuntimeException('Video integrity rejected.');
        // Conservative common subset; no network protocols or shell interpolation.
        $probe=new Process(['/usr/bin/ffprobe','-v','error','-protocol_whitelist','file','-f','mov','-show_entries','format=duration:stream=codec_type,codec_name,width,height','-of','json',$file]);
        $probe->setTimeout(15);$probe->mustRun();
        $data=json_decode($probe->getOutput(),true,32,JSON_THROW_ON_ERROR);
        $duration=(float)($data['format']['duration']??0);
        $streams=collect($data['streams']??[]);
        $video=$streams->where('codec_type','video');
        $audio=$streams->where('codec_type','audio');
        $v=$video->first();
        if($duration<3||$duration>600||$video->count()!==1||($v['codec_name']??null)!=='h264'||min($v['width']??0,$v['height']??0)<256||max($v['width']??0,$v['height']??0)>4096||$audio->count()>1||($audio->count()&&$audio->first()['codec_name']!=='aac'))throw new RuntimeException('Unsupported video format.');
        return $file;
    }
    private function memberVideoEnabled(SocialMediaPage $page,SocialMediaPublication $row): bool
    {
        return config('social_media.linkedin_member_publishing_enabled')===true
            && config('social_media.linkedin_member_video_enabled')===true
            && $page->provider===SocialMediaPage::MEMBER_PROVIDER
            && (int)$page->connected_by===(int)$row->approved_by
            && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$page->provider_page_id)
            && $page->verified_at && !$page->disconnected_at && $page->expires_at?->isFuture();
    }
    private function memberIdentity(SocialMediaPage $page): bool
    {
        try{
            $r=$this->http()->withToken($page->access_token)->get('https://api.linkedin.com/v2/userinfo');
            $sub=$r->json('sub');
            return $r->successful()&&is_string($sub)&&hash_equals($page->provider_page_id,$sub);
        }catch(\Throwable){return false;}
    }
    // LearnCambodia PR #191: the observed signed asset-specific URL is preserved verbatim.
    public static function validMemberVideoUploadUrl(string $url,string $urn): bool
    {
        if(strlen($url)>8192||preg_match('/[\x00-\x20\x7F\\\\]/',$url)
            ||!preg_match('/\Aurn:li:video:([A-Za-z0-9_-]{1,128})\z/',$urn,$asset))return false;
        $parsed=parse_url($url);
        if(!$parsed||($parsed['scheme']??'')!=='https'||($parsed['host']??'')!=='www.linkedin.com'
            ||isset($parsed['user'])||isset($parsed['pass'])||isset($parsed['port'])||isset($parsed['fragment'])
            ||($parsed['query']??'')==='')return false;
        $path=$parsed['path']??'';
        return $path==='/dms-uploads/'.$asset[1].'/uploadedVideo'
            ||(bool)preg_match('~\A/dms-uploads/[A-Za-z0-9_-]{2}/[A-Za-z0-9_-]{2}/'.preg_quote($asset[1],'~').'/uploadedVideo/[A-Za-z0-9_-]{15}\z~',$path);
    }
    public function validVideoPartition(array $instructions,int $size,string $urn,bool $member): bool
    {
        if($size<1||!$instructions||count($instructions)>64)return false;
        $next=0;
        foreach($instructions as $part){
            if(!is_array($part))return false;
            $first=$part['firstByte']??null;$last=$part['lastByte']??null;$url=$part['uploadUrl']??null;
            if(!is_int($first)||!is_int($last)||$first!==$next||$last<$first||$last>=$size||$last-$first+1>8*1024*1024
                ||!is_string($url)||strlen($url)>8192||preg_match('/[\x00-\x20\x7F\\\\]/',$url)
                ||($member?!self::validMemberVideoUploadUrl($url,$urn):(!$this->uploadUrl($url)||parse_url($url,PHP_URL_FRAGMENT)!==null)))return false;
            $next=$last+1;
        }
        return $next===$size;
    }
    public function start(SocialMediaPost $post,SocialMediaPage $page,SocialMediaPublication $row): array
    {
        if(config('social_media.enabled')!==true||config('social_media.live_publishing_enabled')!==true||config('social_media.video_enabled')!==true)return $this->result('failed','video_disabled');
        $member=$page->provider===SocialMediaPage::MEMBER_PROVIDER;
        if($member&&!$this->memberVideoEnabled($page,$row))return $this->result('failed','member_video_disabled');
        try{
            $item=$post->attachments()->sole();
            if($member&&(int)$item->bytes>PublicationBatch::memberVideoMaxBytes())throw new RuntimeException('Member video exceeds limit.');
            $file=$this->validatedFile($item);
        }catch(\Throwable){return $this->result('failed','video_validation_rejected');}
        $id=$member?$page->provider_page_id:$this->id($page->provider_page_id);
        if($page->provider==='facebook'){
            $version=$this->authorization->facebookVersion();
            $identity=$this->http()->withToken($page->access_token)->get($this->facebook($page).'/me',['fields'=>'id']);
            if(!$identity->successful()||(string)$identity->json('id')!==$id){
                $code=(int)$identity->json('error.code',0);$sub=(int)$identity->json('error.error_subcode',0);
                return $this->result('failed',match(true){
                    $code===190&&$sub===463=>'facebook_token_expired',
                    in_array($code,[102,190],true)=>'facebook_token_invalid',
                    in_array($code,[10,200,294],true)=>'facebook_permission_rejected',
                    default=>'page_authorization_rejected',
                });
            }
            $stream=fopen($file,'rb');
            try{$r=$this->http()->timeout(180)->withToken($page->access_token)->attach('source',$stream,'video.mp4',['Content-Type'=>'video/mp4'])->post('https://graph-video.facebook.com/'.$version.'/'.$id.'/videos',['description'=>$post->publishingBody(),'published'=>'true']);}
            finally{fclose($stream);}
            $video=(string)$r->json('id');
            if(!$r->successful()||!preg_match('/^[0-9]{1,30}$/D',$video))return $this->result('unconfirmed','video_request_unconfirmed');
            return $this->result('processing','video_processing',['video_id'=>$video,'state'=>['stage'=>'facebook_wait','started'=>time()]]);
        }
        if(!$member&&$page->provider!=='linkedin')return $this->result('failed','unsupported_provider');
        if($member?!$this->memberIdentity($page):!collect($this->authorization->discover('linkedin',$page->access_token,$page->expires_at?->toIso8601String()))->contains(fn($p)=>$p['id']===$id))return $this->result('failed','page_authorization_rejected');
        $owner=($member?'urn:li:person:':'urn:li:organization:').$id;$http=$this->linkedin($page);$size=filesize($file);
        $r=$http->post('https://api.linkedin.com/rest/videos?action=initializeUpload',['initializeUploadRequest'=>['owner'=>$owner,'fileSizeBytes'=>$size,'uploadCaptions'=>false,'uploadThumbnail'=>false]]);
        $video=(string)$r->json('value.video');$instructions=$r->json('value.uploadInstructions');$token=$r->json('value.uploadToken');
        if(!$r->successful()||!preg_match('/^urn:li:video:[A-Za-z0-9_-]+$/D',$video)||!is_array($instructions)||!count($instructions)||count($instructions)>64||!is_string($token)||strlen($token)>8192)return $this->result('unconfirmed','video_initialization_unconfirmed');
        // Retain provider ID before upload. Never repeat initialization following interruption.
        $row->update(['provider_video_id'=>$video,'processing_state'=>['stage'=>'linkedin_upload','started'=>time(),'completed_parts'=>0]]);
        if(!$this->validVideoPartition($instructions,$size,$video,$member))return $this->result('unconfirmed','invalid_upload_instructions');
        $offset=0;$etags=[];$stream=fopen($file,'rb');
        try{
            foreach($instructions as $part){
                $first=$part['firstByte']??null;$last=$part['lastByte']??null;$url=$part['uploadUrl']??null;
                $length=$last-$first+1;
                if($length>8*1024*1024)return $this->result('unconfirmed','invalid_upload_instructions');
                $bytes=stream_get_contents($stream,$length);
                if(strlen($bytes)!==$length)return $this->result('unconfirmed','video_read_incomplete');
                $partResponse=$this->http()->withBody($bytes,'application/octet-stream')->put($url);
                $etag=trim((string)$partResponse->header('ETag'),'"');
                if(!$partResponse->successful()||$partResponse->status()===202||$etag===''||strlen($etag)>2048||preg_match('/[\x00-\x1F\x7F]/',$etag))return $this->result('unconfirmed','video_part_unconfirmed');
                $etags[]=$etag;$offset+=$length;
                $row->update(['processing_state'=>['stage'=>'linkedin_upload','started'=>time(),'completed_parts'=>count($etags)]]);
            }
        }finally{fclose($stream);}
        if($offset!==$size)return $this->result('unconfirmed','video_upload_incomplete');
        $final=$http->post('https://api.linkedin.com/rest/videos?action=finalizeUpload',['finalizeUploadRequest'=>['video'=>$video,'uploadToken'=>$token,'uploadedPartIds'=>$etags]]);
        if(!$final->successful()||$final->status()===202)return $this->result('unconfirmed','video_finalize_unconfirmed');
        return $this->result('processing','video_processing',['video_id'=>$video,'state'=>['stage'=>'linkedin_wait','started'=>time()]]);
    }
    public function advance(SocialMediaPost $post,SocialMediaPage $page,SocialMediaPublication $row): array
    {
        if(config('social_media.enabled')!==true||config('social_media.live_publishing_enabled')!==true||config('social_media.video_enabled')!==true)return $this->result('processing','video_paused');
        $state=$row->processing_state??[];$video=$row->provider_video_id;
        if(time()-(int)($state['started']??0)>86400)return $this->result('unconfirmed','processing_timeout');
        if($page->provider==='facebook'&&($state['stage']??null)==='facebook_wait'&&preg_match('/^[0-9]{1,30}$/D',(string)$video)){
            $r=$this->http()->withToken($page->access_token)->get($this->facebook($page).'/'.$video,['fields'=>'id,status,published,from']);
            if(!$r->successful()||(string)$r->json('id')!==$video)return $this->result('processing','video_status_pending');
            if($r->json('status.video_status')==='error')return $this->result('failed','video_processing_failed');
            if($r->json('status.video_status')==='ready'&&$r->json('published')===true&&(string)$r->json('from.id')===$page->provider_page_id)return $this->result('published','provider_verified',['video_id'=>$video]);
            return $this->result('processing','video_status_pending');
        }
        $member=$page->provider===SocialMediaPage::MEMBER_PROVIDER;
        if($member&&!$this->memberVideoEnabled($page,$row))return $this->result('processing','video_paused');
        if((!$member&&$page->provider!=='linkedin')||($state['stage']??null)!=='linkedin_wait'||!preg_match('/^urn:li:video:[A-Za-z0-9_-]+$/D',(string)$video))return $this->result('unconfirmed','unknown_video_state');
        $owner=$member?'urn:li:person:'.$page->provider_page_id:'urn:li:organization:'.$this->id($page->provider_page_id);$http=$this->linkedin($page);
        $r=$http->get('https://api.linkedin.com/rest/videos/'.rawurlencode($video));
        if(!$r->successful())return $member&&in_array($r->status(),[400,401,403,422],true)?$this->result('failed','video_status_rejected'):$this->result('processing','video_status_pending');
        if($r->json('id')!==$video||$r->json('owner')!==$owner)return $this->result('failed','video_identity_rejected');
        if($r->json('status')==='PROCESSING_FAILED')return $this->result('failed','video_processing_failed');
        if($r->json('status')!=='AVAILABLE')return $this->result('processing','video_status_pending');
        if($member?!$this->memberIdentity($page):!collect($this->authorization->discover('linkedin',$page->access_token,$page->expires_at?->toIso8601String()))->contains(fn($p)=>$p['id']===$page->provider_page_id))return $this->result('failed','page_authorization_rejected');
        if($member&&!$this->memberVideoEnabled($page,$row))return $this->result('failed','member_video_disabled');
        // The worker has atomically claimed this row. Never resend this POST on ambiguity.
        $row->update(['processing_state'=>['stage'=>'linkedin_public_request','started'=>$state['started']]]);
        $r=$http->post('https://api.linkedin.com/rest/posts',['author'=>$owner,'commentary'=>$post->publishingBody(),'visibility'=>'PUBLIC','distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],'content'=>['media'=>['id'=>$video]],'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false]);
        $remote=(string)$r->header('x-restli-id');
        if($r->status()===201&&preg_match('/^urn:li:(share|ugcPost):[0-9]+$/D',$remote))return $this->result('published','provider_acknowledged',['id'=>$remote,'video_id'=>$video]);
        return $this->result('unconfirmed','public_request_unconfirmed');
    }
    public function checkVideo(SocialMediaPage $page,string $video): bool
    {
        if($page->provider!=='facebook'||!preg_match('/^[0-9]{1,30}$/D',$video))return false;
        $r=$this->http()->withToken($page->access_token)->get($this->facebook($page).'/'.$video,['fields'=>'id,status,published,from']);
        return $r->successful()&&(string)$r->json('id')===$video&&$r->json('status.video_status')==='ready'&&$r->json('published')===true&&(string)$r->json('from.id')===$page->provider_page_id;
    }
}
