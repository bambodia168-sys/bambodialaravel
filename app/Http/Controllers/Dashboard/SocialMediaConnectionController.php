<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\{AuditEvent,SocialMediaPage};
use App\Support\SocialMedia\PageAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,Crypt,DB};
use Illuminate\Validation\ValidationException;
use Throwable;

final class SocialMediaConnectionController extends Controller
{
    private function enabled(): void
    {
        abort_unless(config('social_media.enabled')===true && config('social_media.oauth_enabled')===true,404);
    }
    private function callbackUrl(string $provider): string
    {
        return rtrim(config('app.url'),'/').'/dashboard/social-media/connect/'.$provider.'/callback';
    }
    private function safeRedirect(string $message,bool $error=false)
    {
        return redirect()->route('dashboard.social-media.pages')->with($error?'error':'status',$message)->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function begin(Request $request,string $provider,PageAuthorization $auth)
    {
        $this->enabled();
        $input=$request->validate(['password'=>'required|current_password','reconnect_page_id'=>'nullable|integer|min:1']);
        $reconnect=null;
        if(isset($input['reconnect_page_id'])){
            $page=SocialMediaPage::visibleTo($request->user()->id)->where('provider',$provider)->findOrFail($input['reconnect_page_id']);
            $reconnect=['id'=>$page->id,'remote'=>$page->provider_page_id];
        }
        if($request->exists('credential_key')){
            abort_unless($provider==='facebook',422);
            // credential_key is already excluded from Laravel validation flash data.
            $token=$request->input('credential_key');
            $method=$request->input('token_type','user');
            $request->session()->forget(['social_media_oauth','social_media_candidates']);
            if(!in_array($method,['user','page'],true))return $this->safeRedirect('Choose a valid Facebook token type.',true);
            if(!is_string($token)||strlen($token)>8192||!preg_match('/\A[\x21-\x7E]{1,8192}\z/',$token)){
                return $this->safeRedirect('Enter a valid Facebook User Access Token.',true);
            }
            try{
                $pages=$method==='page'?[$auth->verifyFacebookPageToken($token,$reconnect['remote']??null,true)]:$auth->discoverFacebookUserToken($token);
                if($reconnect!==null){
                    $pages=array_values(array_filter($pages,fn($row)=>$row['id']===$reconnect['remote']));
                    if(count($pages)!==1)throw new \RuntimeException('FACEBOOK_RECONNECT_IDENTITY');
                }
                if(!$pages)return $this->safeRedirect('No eligible Facebook Pages were returned. Check Page access and selected assets.',true);
                $request->session()->put('social_media_candidates',Crypt::encryptString(json_encode([
                    'actor'=>$request->user()->id,'provider'=>'facebook','selection'=>bin2hex(random_bytes(32)),
                    'expires'=>time()+300,'pages'=>$pages,'reconnect'=>$reconnect,'facebook_manual'=>$method,
                ],JSON_THROW_ON_ERROR)));
            }catch(Throwable $failure){
                // Only our fixed diagnostics reach the UI; never expose Graph response bodies,
                // request URLs, access tokens or exception messages.
                $message=match($failure->getMessage()){
                    'FACEBOOK_INVALID_TOKEN'=>'Facebook rejected the User Token. Generate a fresh User Token and try again.',
                    'FACEBOOK_PERMISSIONS'=>'Required Page permissions are missing. Grant pages_show_list, pages_read_engagement and pages_manage_posts.',
                    'FACEBOOK_PERMISSION_CHECK'=>'Facebook could not verify the User Token permissions. Use a User Token, not a Page or App token.',
                    'FACEBOOK_PAGE_DISCOVERY'=>'Facebook could not retrieve Pages. Check granted Page access and app authorization.',
                    'FACEBOOK_PAGINATION'=>'Facebook Page discovery was incomplete. Try again.',
                    'FACEBOOK_RATE_LIMIT'=>'Facebook rate limit reached. Try again later.',
                    'FACEBOOK_VERSION'=>'Facebook API version configuration is invalid.',
                    'FACEBOOK_RECONNECT_IDENTITY'=>'The original Page was not authorized by this User Token.',
                    'FACEBOOK_PAGE_DEBUG_REQUIRED'=>'Direct Page Token verification requires the issuing Meta app configured in Bambodia. Use a long-lived User Token to discover Pages from another authorized app.',
                    'FACEBOOK_PAGE_TYPE'=>'Select a Page Access Token, not a User or App token.',
                    'FACEBOOK_PAGE_IDENTITY'=>'Facebook Page identity could not be verified or does not match the original Page.',
                    default=>'Facebook connection failed. Check your User Token and try again.',
                };
                return $this->safeRedirect($message,true);
            }
            return redirect()->route('dashboard.social-media.select-pages')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
        }
        $state=bin2hex(random_bytes(32));
        try{$url=$auth->authorizeUrl($provider,$state,$this->callbackUrl($provider));}
        catch(Throwable){return $this->safeRedirect('Provider configuration is incomplete.',true);}
        $request->session()->forget('social_media_candidates');
        $request->session()->put('social_media_oauth',['state'=>$state,'provider'=>$provider,'actor'=>$request->user()->id,'expires'=>time()+600,'reconnect'=>$reconnect]);
        return redirect()->away($url)->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function callback(Request $request,string $provider,PageAuthorization $auth)
    {
        $this->enabled();
        $pending=$request->session()->pull('social_media_oauth');
        $state=$request->query('state');
        $code=$request->query('code');
        if(!is_array($pending)||$pending['actor']!==$request->user()->id||$pending['provider']!==$provider||$pending['expires']<time()||!is_string($state)||!hash_equals($pending['state'],$state)||!is_string($code)||$code===''||strlen($code)>8192)return $this->safeRedirect('Authorization expired or was rejected. Connect again.',true);
        // Claim the state independently of session persistence before remote calls.
        if(!Cache::add('social-media:oauth-used:'.hash('sha256',$state),true,now()->addMinutes(15)))return $this->safeRedirect('Authorization already used. Connect again.',true);
        try{
            $grant=$auth->exchange($provider,$code,$this->callbackUrl($provider));
            $pages=$auth->discover($provider,$grant['token'],$grant['expires']);
            if($pending['reconnect']??null){
                $pages=array_values(array_filter($pages,fn($row)=>$row['id']===$pending['reconnect']['remote']));
                if(count($pages)!==1)throw new \RuntimeException('Original destination was not authorized.');
            }
            // Encrypt before saving in session. Never serialize tokens to views.
            $request->session()->put('social_media_candidates',Crypt::encryptString(json_encode(['actor'=>$pending['actor'],'provider'=>$provider,'selection'=>bin2hex(random_bytes(32)),'expires'=>min($pending['expires'],time()+300),'pages'=>$pages,'reconnect'=>$pending['reconnect']??null],JSON_THROW_ON_ERROR)));
        }catch(Throwable){return $this->safeRedirect('Could not verify authorized Pages. Review provider configuration and permissions.',true);}
        return redirect()->route('dashboard.social-media.select-pages')->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    private function candidates(Request $request,bool $consume=false): array
    {
        try{
            $value=$consume?$request->session()->pull('social_media_candidates'):$request->session()->get('social_media_candidates');
            $data=json_decode(Crypt::decryptString((string)$value),true,512,JSON_THROW_ON_ERROR);
        }catch(Throwable){abort(409,'Page selection expired. Connect again.');}
        abort_unless($data['actor']===$request->user()->id && $data['expires']>=time(),409,'Page selection expired. Connect again.');
        if($consume)abort_unless(Cache::add('social-media:selection-used:'.hash('sha256',$data['selection']),true,now()->addMinutes(15)),409,'Page selection already used.');
        return $data;
    }
    public function select(Request $request)
    {
        $this->enabled();
        $data=$this->candidates($request);
        $pages=array_map(fn($p)=>['id'=>$p['id'],'name'=>$p['name']],$data['pages']);
        return response()->view('dashboard.social-media.select-pages',['pages'=>$pages,'provider'=>$data['provider']])->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');
    }
    public function save(Request $request,PageAuthorization $auth)
    {
        $this->enabled();
        $data=$this->candidates($request,true);
        $pattern=$data['provider']===SocialMediaPage::MEMBER_PROVIDER?'regex:/^[A-Za-z0-9_-]{1,128}$/D':'regex:/^[0-9]{1,30}$/D';
        $ids=$request->validate(['pages'=>'required|array|min:1|max:30','pages.*'=>['required','string','distinct:strict',$pattern]])['pages'];
        $selected=collect($data['pages'])->whereInStrict('id',$ids);
        if($selected->count()!==count($ids))throw ValidationException::withMessages(['pages'=>'Select authorized Pages only. Connect again.']);
        if(($data['facebook_manual']??null)==='user'){
            try{$selected=$selected->map(fn($row)=>$auth->verifyFacebookPageToken($row['token'],$row['id']));}
            catch(Throwable){return $this->safeRedirect('Facebook could not verify a selected Page token. Reconnect with a valid long-lived User Token. No connections were changed.',true);}
        }
        DB::transaction(function()use($selected,$data,$request){
            foreach($selected as $row){
                $identity=['provider'=>$data['provider'],'provider_page_id'=>$row['id']];
                // The unique index arbitrates simultaneous connections. Recheck the owner under lock.
                $existing=SocialMediaPage::firstOrCreate($identity,['connected_by'=>$request->user()->id,'name'=>$row['name']]);
                $locked=SocialMediaPage::lockForUpdate()->findOrFail($existing->id);
                abort_unless($locked->provider_page_id===$row['id'],409,'Destination identity mismatch.');
                abort_if($locked->provider===SocialMediaPage::MEMBER_PROVIDER&&(int)$locked->connected_by!==(int)$request->user()->id,403,'This personal profile belongs to another administrator.');
                if($data['reconnect']??null)abort_unless($locked->id===$data['reconnect']['id']&&$locked->provider_page_id===$data['reconnect']['remote'],409,'Reconnect identity mismatch.');
                $locked->update(['connected_by'=>$request->user()->id,'name'=>$row['name'],'access_token'=>$row['token'],'refresh_token'=>null,'expires_at'=>$row['expires'],'token_expiry_verified'=>$row['expiry_verified']??false,'verified_at'=>now(),'disconnected_at'=>null]);
                AuditEvent::record('social_media.page.connected',$request->user(),$request);
            }
        });
        return $this->safeRedirect('Selected destinations connected.');
    }
    public function disconnect(Request $request,SocialMediaPage $page)
    {
        abort_unless(config('social_media.enabled')===true,404);
        $request->validate(['password'=>'required|current_password']);
        DB::transaction(function()use($request,$page){
            $locked=SocialMediaPage::visibleTo($request->user()->id)->lockForUpdate()->findOrFail($page->id);
            $locked->update(['access_token'=>null,'refresh_token'=>null,'token_expiry_verified'=>false,'disconnected_at'=>now()]);
            AuditEvent::record('social_media.page.disconnected',$request->user(),$request);
        });
        return $this->safeRedirect('Destination disconnected locally. Revoke app access at the provider if desired.');
    }
}
