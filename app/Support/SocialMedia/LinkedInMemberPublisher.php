<?php
namespace App\Support\SocialMedia;

use App\Models\SocialMediaPage;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Adapted from LearnCambodia PR #190: self-service Share on LinkedIn, no organization/read scope. */
final class LinkedInMemberPublisher
{
    private function http(string $token)
    {
        return Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(20)
            ->withOptions(['allow_redirects'=>false]);
    }

    public function publish(SocialMediaPage $page,string $body,?array $photo): array
    {
        $id=$page->provider_page_id;
        if(config('social_media.enabled')!==true||config('social_media.live_publishing_enabled')!==true
            ||config('social_media.linkedin_member_publishing_enabled')!==true
            ||$page->provider!==SocialMediaPage::MEMBER_PROVIDER||!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/',$id)
            ||!$page->verified_at||$page->disconnected_at||!$page->expires_at?->isFuture()){
            return ['status'=>'failed','code'=>'member_publication_unavailable'];
        }
        $token=$page->access_token;
        if(!is_string($token)||$token==='')return ['status'=>'failed','code'=>'member_identity_rejected'];
        // Reverify the exact saved OIDC subject before every public write.
        try{
            $identity=$this->http($token)->get('https://api.linkedin.com/v2/userinfo');
            $sub=$identity->json('sub');
            if(!$identity->successful()||!is_string($sub)||!hash_equals($id,$sub))return ['status'=>'failed','code'=>'member_identity_rejected'];
        }catch(\Throwable){return ['status'=>'failed','code'=>'member_identity_rejected'];}
        $share=['shareCommentary'=>['text'=>$body],'shareMediaCategory'=>'NONE'];
        if($photo!==null){
            try{$asset=$this->uploadImage($id,$token,$photo);}
            catch(\Throwable){return ['status'=>'failed','code'=>'member_image_upload_rejected'];}
            $share['shareMediaCategory']='IMAGE';
            $share['media']=[['status'=>'READY','media'=>$asset]];
        }
        // Never retry a public POST. The existing worker quarantines interrupted requests.
        $response=$this->http($token)->withHeaders(['X-Restli-Protocol-Version'=>'2.0.0'])
            ->post('https://api.linkedin.com/v2/ugcPosts',[
                'author'=>'urn:li:person:'.$id,'lifecycleState'=>'PUBLISHED',
                'specificContent'=>['com.linkedin.ugc.ShareContent'=>$share],
                'visibility'=>['com.linkedin.ugc.MemberNetworkVisibility'=>'PUBLIC'],
            ]);
        $remote=$response->header('x-restli-id');
        if($response->status()===201&&is_string($remote)&&preg_match('/\Aurn:li:(share|ugcPost):[0-9]+\z/',$remote))
            return ['status'=>'published','id'=>$remote,'code'=>'provider_acknowledged'];
        return in_array($response->status(),[400,401,403,404,422],true)
            ?['status'=>'failed','code'=>'member_public_request_rejected']
            :['status'=>'unconfirmed','code'=>'public_request_unconfirmed'];
    }

    private function uploadImage(string $id,string $token,array $photo): string
    {
        $bytes=$photo['bytes']??null;$mime=$photo['mime']??null;
        if(!is_string($bytes)||strlen($bytes)<1||strlen($bytes)>5*1024*1024||!in_array($mime,['image/jpeg','image/png'],true))
            throw new RuntimeException('Invalid image.');
        $init=$this->http($token)->withHeaders(['X-Restli-Protocol-Version'=>'2.0.0'])
            ->post('https://api.linkedin.com/v2/assets?action=registerUpload',[
                'registerUploadRequest'=>[
                    'owner'=>'urn:li:person:'.$id,
                    'recipes'=>['urn:li:digitalmediaRecipe:feedshare-image'],
                    'serviceRelationships'=>[['relationshipType'=>'OWNER','identifier'=>'urn:li:userGeneratedContent']],
                    'supportedUploadMechanism'=>['SYNCHRONOUS_UPLOAD'],
                ],
            ]);
        $asset=$init->json('value.asset');
        $mechanism=$init->json('value.uploadMechanism');
        $upload=is_array($mechanism)?($mechanism['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest']??null):null;
        $url=is_array($upload)?($upload['uploadUrl']??null):null;
        $parts=is_string($url)&&strlen($url)<=8192?parse_url($url):false;
        if(!$init->successful()||!is_string($asset)||!preg_match('/\Aurn:li:digitalmediaAsset:([A-Za-z0-9_-]{1,128})\z/',$asset,$match)
            ||!$parts||($parts['scheme']??'')!=='https'||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment']))
            throw new RuntimeException('Image registration rejected.');
        $prefix=match($parts['host']??''){'api.linkedin.com'=>'/mediaUpload/','www.linkedin.com'=>'/dms-uploads/',default=>null};
        $path=$parts['path']??'';
        $legacy=$prefix!==null&&$path===$prefix.$match[1].'/feedshare-uploadedImage/0';
        $modern=($parts['host']??'')==='www.linkedin.com'
            &&preg_match('~\A/dms-uploads/sp/sync/[A-Za-z0-9_-]{1,256}/'.preg_quote($match[1],'~').'/uploaded-image/[A-Za-z0-9_-]{1,256}/0\z~',$path);
        parse_str($parts['query']??'',$query);
        if((!$legacy&&!$modern)||($query['sync']??null)!=='1')throw new RuntimeException('Invalid image upload destination.');
        $response=$this->http($token)->timeout(45)->withHeaders(['media-type-family'=>'STILLIMAGE'])
            ->withBody($bytes,$mime)->put($url);
        if(!$response->successful()||$response->status()===202)throw new RuntimeException('Image upload not confirmed.');
        return $asset;
    }
}
