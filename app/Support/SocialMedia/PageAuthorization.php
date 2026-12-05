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
    /** Import a user grant for this app; the administrator supplies only the User Access Token. */
    public function discoverFacebookUserToken(string $token): array
    {
        $c=$this->settings('facebook');
        $base='https://graph.facebook.com/'.$c['version'];
        $response=$this->http()->withToken($c['client_id'].'|'.$c['client_secret'])
            ->get($base.'/debug_token',['input_token'=>$token]);
        $data=$response->json('data');
        if(!$response->successful()||!is_array($data)||($data['is_valid']??false)!==true
            ||($data['type']??null)!=='USER'||(string)($data['app_id']??'')!==(string)$c['client_id']
            ||!preg_match('/^[0-9]{1,30}$/D',(string)($data['user_id']??''))
            ||!is_array($data['scopes']??null)
            ||array_diff(['pages_show_list','pages_read_engagement','pages_manage_posts'],$data['scopes'])){
            throw new RuntimeException('Invalid or insufficient Facebook user grant.');
        }
        $expiry=[];
        foreach(['expires_at','data_access_expires_at'] as $field){
            $value=$data[$field]??null;
            if(!is_int($value)||$value<0||($value>0&&$value<=time()))throw new RuntimeException('User grant expiry unavailable or expired.');
            if($value>0)$expiry[]=$value;
        }
        if(!$expiry)throw new RuntimeException('User grant expiry unavailable.');
        // Use the earliest grant expiry conservatively; Page tokens can be revoked earlier.
        return $this->discover('facebook',$token,now()->setTimestamp(min($expiry))->toIso8601String());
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
            $base='https://graph.facebook.com/'.$c['version'];
            // Require the publishing scope as well as a Page content task.
            $permissions=$this->http()->withToken($token)->get($base.'/me/permissions');
            if(!$permissions->successful())throw new RuntimeException('Unable to verify Page permissions.');
            $granted=collect($permissions->json('data',[]))->where('status','granted')->pluck('permission')->all();
            if(array_diff(['pages_show_list','pages_read_engagement','pages_manage_posts'],$granted))throw new RuntimeException('Required Page permissions are missing.');
            $after=null;
            for($i=0;$i<10;$i++){
                $query=['fields'=>'id,name,access_token,tasks','limit'=>50];
                if($after!==null)$query['after']=$after;
                $response=$this->http()->withToken($token)->get($base.'/me/accounts',$query);
                if(!$response->successful())throw new RuntimeException('Page discovery failed.');
                foreach($response->json('data',[]) as $row){
                    $id=(string)($row['id']??'');
                    if(!preg_match('/^[0-9]{1,30}$/D',$id)||!in_array('CREATE_CONTENT',(array)($row['tasks']??[]),true)||!is_string($row['access_token']??null)||!filled($row['access_token']))continue;
                    $out[$id]=['id'=>$id,'name'=>mb_substr((string)($row['name']??'Facebook Page'),0,191),'token'=>$row['access_token'],'expires'=>$expires];
                }
                if(!$response->json('paging.next'))break;
                $after=$response->json('paging.cursors.after');
                if(!is_string($after)||$after==='')throw new RuntimeException('Page pagination incomplete.');
                if($i===9)throw new RuntimeException('Page discovery exceeds the supported limit.');
            }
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
