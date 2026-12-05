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
    public function start(SocialMediaPost $post,SocialMediaPage $page,SocialMediaPublication $row): array
    {
        if(config('social_media.enabled')!==true||config('social_media.live_publishing_enabled')!==true||config('social_media.video_enabled')!==true)return $this->result('failed','video_disabled');
        $item=$post->attachments()->sole();
        try{$file=$this->validatedFile($item);}catch(\Throwable){return $this->result('failed','video_validation_rejected');}
        $id=$this->id($page->provider_page_id);
        if($page->provider==='facebook'){
            $c=$this->authorization->settings('facebook');
            $identity=$this->http()->withToken($page->access_token)->get($this->facebook($page).'/me',['fields'=>'id']);
            if(!$identity->successful()||(string)$identity->json('id')!==$id)return $this->result('failed','page_authorization_rejected');
            $stream=fopen($file,'rb');
            try{$r=$this->http()->timeout(180)->withToken($page->access_token)->attach('source',$stream,'video.mp4')->post('https://graph-video.facebook.com/'.$c['version'].'/'.$id.'/videos',['description'=>$post->body,'published'=>'true']);}
            finally{fclose($stream);}
            $video=(string)$r->json('id');
            if(!$r->successful()||!preg_match('/^[0-9]{1,30}$/D',$video))return $this->result('unconfirmed','video_request_unconfirmed');
            return $this->result('processing','video_processing',['video_id'=>$video,'state'=>['stage'=>'facebook_wait','started'=>time()]]);
        }
        if($page->provider!=='linkedin')return $this->result('failed','unsupported_provider');
        if(!collect($this->authorization->discover('linkedin',$page->access_token,$page->expires_at?->toIso8601String()))->contains(fn($p)=>$p['id']===$id))return $this->result('failed','page_authorization_rejected');
        $owner='urn:li:organization:'.$id;$http=$this->linkedin($page);$size=filesize($file);
        $r=$http->post('https://api.linkedin.com/rest/videos?action=initializeUpload',['initializeUploadRequest'=>['owner'=>$owner,'fileSizeBytes'=>$size,'uploadCaptions'=>false,'uploadThumbnail'=>false]]);
        $video=(string)$r->json('value.video');$instructions=$r->json('value.uploadInstructions');$token=$r->json('value.uploadToken');
        if(!$r->successful()||!preg_match('/^urn:li:video:[A-Za-z0-9_-]+$/D',$video)||!is_array($instructions)||!count($instructions)||count($instructions)>64||!is_string($token))return $this->result('unconfirmed','video_initialization_unconfirmed');
        // Retain provider ID before upload. Never repeat initialization following interruption.
        $row->update(['provider_video_id'=>$video,'processing_state'=>['stage'=>'linkedin_upload','started'=>time(),'completed_parts'=>0]]);
        $offset=0;$etags=[];$stream=fopen($file,'rb');
        try{
            foreach($instructions as $part){
                $first=$part['firstByte']??null;$last=$part['lastByte']??null;$url=$part['uploadUrl']??null;
                if(!is_int($first)||!is_int($last)||$first!==$offset||$last<$first||$first>=$size||!is_string($url)||!$this->uploadUrl($url))return $this->result('unconfirmed','invalid_upload_instructions');
                $length=min($last+1,$size)-$first;
                if($length>8*1024*1024)return $this->result('unconfirmed','invalid_upload_instructions');
                $bytes=stream_get_contents($stream,$length);
                if(strlen($bytes)!==$length)return $this->result('unconfirmed','video_read_incomplete');
                $partResponse=$this->http()->withBody($bytes,'application/octet-stream')->put($url);
                $etag=trim((string)$partResponse->header('ETag'),'"');
                if(!$partResponse->successful()||$etag===''||strlen($etag)>2048)return $this->result('unconfirmed','video_part_unconfirmed');
                $etags[]=$etag;$offset+=$length;
                $row->update(['processing_state'=>['stage'=>'linkedin_upload','started'=>time(),'completed_parts'=>count($etags)]]);
            }
        }finally{fclose($stream);}
        if($offset!==$size)return $this->result('unconfirmed','video_upload_incomplete');
        $final=$http->post('https://api.linkedin.com/rest/videos?action=finalizeUpload',['finalizeUploadRequest'=>['video'=>$video,'uploadToken'=>$token,'uploadedPartIds'=>$etags]]);
        if(!$final->successful())return $this->result('unconfirmed','video_finalize_unconfirmed');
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
        if($page->provider!=='linkedin'||($state['stage']??null)!=='linkedin_wait'||!preg_match('/^urn:li:video:[A-Za-z0-9_-]+$/D',(string)$video))return $this->result('unconfirmed','unknown_video_state');
        $owner='urn:li:organization:'.$this->id($page->provider_page_id);$http=$this->linkedin($page);
        $r=$http->get('https://api.linkedin.com/rest/videos/'.rawurlencode($video));
        if(!$r->successful()||$r->json('id')!==$video||$r->json('owner')!==$owner)return $this->result('processing','video_status_pending');
        if($r->json('status')==='PROCESSING_FAILED')return $this->result('failed','video_processing_failed');
        if($r->json('status')!=='AVAILABLE')return $this->result('processing','video_status_pending');
        if(!collect($this->authorization->discover('linkedin',$page->access_token,$page->expires_at?->toIso8601String()))->contains(fn($p)=>$p['id']===$page->provider_page_id))return $this->result('failed','page_authorization_rejected');
        // The worker has atomically claimed this row. Never resend this POST on ambiguity.
        $row->update(['processing_state'=>['stage'=>'linkedin_public_request','started'=>$state['started']]]);
        $r=$http->post('https://api.linkedin.com/rest/posts',['author'=>$owner,'commentary'=>$post->body,'visibility'=>'PUBLIC','distribution'=>['feedDistribution'=>'MAIN_FEED','targetEntities'=>[],'thirdPartyDistributionChannels'=>[]],'content'=>['media'=>['id'=>$video]],'lifecycleState'=>'PUBLISHED','isReshareDisabledByAuthor'=>false]);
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
