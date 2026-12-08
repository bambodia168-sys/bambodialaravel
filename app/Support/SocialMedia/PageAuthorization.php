<?php
namespace App\Support\SocialMedia;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Provider requests are fixed-origin and never include arbitrary redirect/paging URLs. */
final class PageAuthorization
{
    public function settings(string $provider): array
    {
        if(!in_array($provider,['facebook','linkedin','linkedin_member'],true))throw new RuntimeException('Unsupported provider.');
        $c=config('social_media.'.($provider==='linkedin_member'?'linkedin':$provider));
        $pattern=$provider==='facebook'?'/^v[0-9]+\.[0-9]+$/D':'/^[0-9]{4}(0[1-9]|1[0-2])$/D';
        if(!is_array($c)||!filled($c['client_id']??null)||!filled($c['client_secret']??null)||!preg_match($pattern,(string)($c['version']??'')))throw new RuntimeException('Provider configuration is incomplete.');
        return $c;
    }
    public function authorizeUrl(string $provider,string $state,string $callback): string
    {
        $c=$this->settings($provider);
        $url=$provider==='facebook'?'https://www.facebook.com/'.$c['version'].'/dialog/oauth':'https://www.linkedin.com/oauth/v2/authorization';
        $scope=match($provider){
            'facebook'=>'pages_show_list,pages_read_engagement,pages_manage_posts',
            'linkedin'=>'rw_organization_admin w_organization_social',
            'linkedin_member'=>'openid profile w_member_social',
        };
        return $url.'?'.http_build_query(['client_id'=>$c['client_id'],'redirect_uri'=>$callback,'state'=>$state,'response_type'=>'code','scope'=>$scope],'','&',PHP_QUERY_RFC3986);
    }
    private function http()
    {
        return Http::acceptJson()->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false]);
    }
    public function exchange(string $provider,string $code,string $callback): array
    {
        $c=$this->settings($provider);
        $url=$provider==='facebook'?'https://graph.facebook.com/'.$c['version'].'/oauth/access_token':'https://www.linkedin.com/oauth/v2/accessToken';
        $params=['client_id'=>$c['client_id'],'client_secret'=>$c['client_secret'],'code'=>$code,'redirect_uri'=>$callback,'grant_type'=>'authorization_code'];
        $response=$this->http()->asForm()->post($url,$params);
        $data=$response->json();
        if(!$response->successful()||!is_array($data)||!is_string($data['access_token']??null)||$data['access_token']==='')throw new RuntimeException('Provider authorization unsuccessful.');
        $expires=isset($data['expires_in'])&&is_numeric($data['expires_in'])&&$data['expires_in']>0?now()->addSeconds((int)$data['expires_in'])->toIso8601String():null;
        if($provider==='linkedin_member'){
            // OAuth may omit scope when the grant matches the request; reject an explicit partial grant.
            if(array_key_exists('scope',$data)){
                if(!is_string($data['scope'])||array_diff(['openid','profile','w_member_social'],preg_split('/[\s,]+/',trim($data['scope']))))throw new RuntimeException('Required member permissions are missing.');
            }
            if($expires===null)throw new RuntimeException('Member token expiration unavailable.');
        }
        return ['token'=>$data['access_token'],'expires'=>$expires];
    }
    /** Manual import uses an already-authorized User Token, not the local OAuth app. */
    public function facebookVersion(): string
    {
        $version=config('social_media.facebook.version');
        if(!is_string($version)||!preg_match('/^v[0-9]+\.[0-9]+$/D',$version))throw new RuntimeException('FACEBOOK_VERSION');
        return $version;
    }

    public function discoverFacebookUserToken(string $token): array
    {
        if(!preg_match('/\A[\x21-\x7E]{1,8192}\z/',$token))throw new RuntimeException('FACEBOOK_INVALID_TOKEN');
        // Only exchange a token that Meta positively identifies as issued by our app.
        // Other authorized apps retain the original permission/discovery flow.
        $metadata=$this->facebookDebug($token);
        if($metadata!==null){
            if(($metadata['is_valid']??false)!==true)throw new RuntimeException('FACEBOOK_INVALID_TOKEN');
            if(($metadata['type']??null)!=='USER')throw new RuntimeException('FACEBOOK_PERMISSION_CHECK');
            $c=$this->facebookAppCredentials();
            try{
                $exchange=$this->http()->get('https://graph.facebook.com/'.$this->facebookVersion().'/oauth/access_token',[
                    'grant_type'=>'fb_exchange_token','client_id'=>$c['client_id'],
                    'client_secret'=>$c['client_secret'],'fb_exchange_token'=>$token,
                ]);
                $candidate=$exchange->json('access_token');
                if($exchange->successful()&&is_string($candidate)&&preg_match('/\A[\x21-\x7E]{1,8192}\z/',$candidate))$token=$candidate;
            }catch(\Throwable){/* A validated original token can still be used for discovery. */}
        }
        return $this->discoverFacebook($this->facebookVersion(),$token,null);
    }

    private function facebookAppCredentials(): ?array
    {
        $c=config('social_media.facebook');
        return is_array($c)&&is_string($c['client_id']??null)&&preg_match('/\A[0-9]{1,30}\z/',$c['client_id'])
            &&is_string($c['client_secret']??null)&&filled($c['client_secret'])?$c:null;
    }

    // No raw provider response, URL or exception is returned to the UI or logs.
    private function facebookDebug(string $token): ?array
    {
        $c=$this->facebookAppCredentials();
        if($c===null)return null;
        try{
            $r=$this->http()->withToken($c['client_id'].'|'.$c['client_secret'])
                ->get('https://graph.facebook.com/'.$this->facebookVersion().'/debug_token',['input_token'=>$token]);
            $data=$r->json('data');
            if(!$r->successful()||!is_array($data)||(string)($data['app_id']??'')!==$c['client_id'])return null;
            return $data;
        }catch(\Throwable){return null;}
    }

    /** Validate a Page bearer. Direct tokens require authoritative type and scope metadata;
     * discovered tokens already have provider-verified user grants and content tasks. */
    public function verifyFacebookPageToken(string $token,?string $expectedId=null,bool $direct=false): array
    {
        if(!preg_match('/\A[\x21-\x7E]{1,8192}\z/',$token))throw new RuntimeException('FACEBOOK_INVALID_TOKEN');
        $debug=$this->facebookDebug($token);
        if($direct&&$debug===null)throw new RuntimeException('FACEBOOK_PAGE_DEBUG_REQUIRED');
        if($debug!==null){
            if(($debug['is_valid']??false)!==true)throw new RuntimeException('FACEBOOK_INVALID_TOKEN');
            if(($debug['type']??null)!=='PAGE')throw new RuntimeException('FACEBOOK_PAGE_TYPE');
            if(!is_array($debug['scopes']??null)||array_diff(['pages_read_engagement','pages_manage_posts'],$debug['scopes']))
                throw new RuntimeException('FACEBOOK_PERMISSIONS');
            foreach(['expires_at','data_access_expires_at'] as $field){
                $value=$debug[$field]??null;
                if(is_numeric($value)&&(int)$value>0&&(int)$value<=time())throw new RuntimeException('FACEBOOK_INVALID_TOKEN');
            }
        }
        $response=$this->http()->withToken($token)->get('https://graph.facebook.com/'.$this->facebookVersion().'/me',['fields'=>'id,name']);
        $this->facebookResponse($response,'FACEBOOK_PAGE_IDENTITY');
        $id=(string)$response->json('id');$name=$response->json('name');
        if(!preg_match('/\A[1-9][0-9]{0,29}\z/',$id)||!is_string($name)||trim($name)===''
            ||($expectedId!==null&&!hash_equals($expectedId,$id))
            ||(isset($debug['profile_id'])&&!hash_equals((string)$debug['profile_id'],$id)))
            throw new RuntimeException('FACEBOOK_PAGE_IDENTITY');
        foreach($debug['granular_scopes']??[] as $scope){
            if(in_array($scope['scope']??null,['pages_read_engagement','pages_manage_posts'],true)&&isset($scope['target_ids'])
                &&(!is_array($scope['target_ids'])||!in_array($id,array_map('strval',$scope['target_ids']),true)))
                throw new RuntimeException('FACEBOOK_PERMISSIONS');
        }
        $expires=$debug['expires_at']??null;
        $known=is_numeric($expires)&&(int)$expires>=0;
        return ['id'=>$id,'name'=>mb_substr(trim($name),0,191),'token'=>$token,
            'expires'=>$known&&(int)$expires>0?\Illuminate\Support\Carbon::createFromTimestampUTC((int)$expires)->toIso8601String():null,
            'expiry_verified'=>$known];
    }

    private function facebookResponse($response,string $fallback): void
    {
        if($response->successful()&&!$response->json('error'))return;
        $code=(int)$response->json('error.code',0);
        throw new RuntimeException(match(true){
            in_array($code,[102,190],true)=>'FACEBOOK_INVALID_TOKEN',
            in_array($code,[10,200,294],true)=>'FACEBOOK_PERMISSIONS',
            $response->status()===429||in_array($code,[4,17,32,613],true)=>'FACEBOOK_RATE_LIMIT',
            default=>$fallback,
        });
    }

    private function discoverFacebook(string $version,string $token,?string $expires): array
    {
        $base='https://graph.facebook.com/'.$version;
        $permissions=$this->http()->withToken($token)->get($base.'/me/permissions');
        $this->facebookResponse($permissions,'FACEBOOK_PERMISSION_CHECK');
        $grants=$permissions->json('data');
        if(!is_array($grants))throw new RuntimeException('FACEBOOK_PERMISSION_CHECK');
        $granted=collect($grants)->where('status','granted')->pluck('permission')->all();
        if(array_diff(['pages_show_list','pages_read_engagement','pages_manage_posts'],$granted))throw new RuntimeException('FACEBOOK_PERMISSIONS');
        $out=[];$after=null;$seen=[];
        for($i=0;$i<10;$i++){
            $query=['fields'=>'id,name,access_token,tasks','limit'=>50];
            if($after!==null)$query['after']=$after;
            $response=$this->http()->withToken($token)->get($base.'/me/accounts',$query);
            $this->facebookResponse($response,'FACEBOOK_PAGE_DISCOVERY');
            $rows=$response->json('data');
            if(!is_array($rows))throw new RuntimeException('FACEBOOK_PAGE_DISCOVERY');
            foreach($rows as $row){
                if(!is_array($row))continue;
                $id=(string)($row['id']??'');$pageToken=$row['access_token']??null;$name=$row['name']??null;
                if(!preg_match('/^[1-9][0-9]{0,29}$/D',$id)||!is_array($row['tasks']??null)
                    ||!array_intersect(['CREATE_CONTENT','MANAGE','PROFILE_PLUS_CREATE_CONTENT','PROFILE_PLUS_FULL_CONTROL'],$row['tasks'])
                    ||!is_string($pageToken)||!preg_match('/\A[\x21-\x7E]{1,8192}\z/',$pageToken)
                    ||!is_string($name)||trim($name)==='')continue;
                $out[$id]=['id'=>$id,'name'=>mb_substr(trim($name),0,191),'token'=>$pageToken,'expires'=>$expires];
            }
            if(!$response->json('paging.next'))break;
            $after=$response->json('paging.cursors.after');
            if(!is_string($after)||$after===''||strlen($after)>2048||isset($seen[$after])||$i===9)throw new RuntimeException('FACEBOOK_PAGINATION');
            $seen[$after]=true;
        }
        return array_values($out);
    }

    public function discover(string $provider,string $token,?string $expires): array
    {
        $c=$this->settings($provider);
        if($provider==='linkedin_member'){
            // Identity comes from LinkedIn UserInfo using the freshly exchanged bearer, never browser input.
            $response=$this->http()->withToken($token)->get('https://api.linkedin.com/v2/userinfo');
            $id=$response->json('sub');$name=$response->json('name');
            if(!$response->successful()||!is_string($id)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$id)||!is_string($name)||trim($name)===''||$expires===null)throw new RuntimeException('Member identity unavailable.');
            return [['id'=>$id,'name'=>mb_substr(trim($name),0,191),'token'=>$token,'expires'=>$expires]];
        }
        $out=[];
        if($provider==='facebook'){
            return $this->discoverFacebook($c['version'],$token,$expires);
        }else{
            $http=$this->http()->withToken($token)->withHeaders(['LinkedIn-Version'=>$c['version'],'X-Restli-Protocol-Version'=>'2.0.0']);
            for($i=0;$i<10;$i++){
                $response=$http->get('https://api.linkedin.com/rest/organizationAcls',['q'=>'roleAssignee','state'=>'APPROVED','start'=>$i*50,'count'=>50]);
                if(!$response->successful())throw new RuntimeException('Organization discovery failed.');
                $rows=$response->json('elements',[]);
                foreach($rows as $row){
                    if(($row['state']??null)!=='APPROVED'||!in_array($row['role']??null,['ADMINISTRATOR','CONTENT_ADMINISTRATOR'],true)||!preg_match('/^urn:li:organization:([0-9]{1,30})$/D',(string)($row['organization']??''),$m))continue;
                    $id=$m[1];
                    if(isset($out[$id]))continue;
                    $org=$http->get('https://api.linkedin.com/rest/organizations/'.$id);
                    if(!$org->successful()||(string)$org->json('id')!==$id)continue;
                    $out[$id]=['id'=>$id,'name'=>mb_substr((string)($org->json('localizedName')?:'Organization '.$id),0,191),'token'=>$token,'expires'=>$expires];
                }
                if(count($rows)<50)break;
                if($i===9)throw new RuntimeException('Organization discovery exceeds the supported limit.');
            }
        }
        return array_values($out);
    }
}
