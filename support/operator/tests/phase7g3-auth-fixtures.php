<?php
// CI-only stand-ins to exercise the harness itself, not evidence about live source bytes.
namespace App\Models {
    class User extends \Illuminate\Foundation\Auth\User implements \Laravel\Passport\Contracts\OAuthenticatable {
        use \Laravel\Passport\HasApiTokens;
    }
}
namespace App\Support\Mcp {
    final class McpAccessGrant {
        public function __construct(private readonly bool $mayWrite){}
        public function allows(string $scope):bool{return $scope==='mcp.read'||($scope==='mcp.write'&&$this->mayWrite);}
    }
    final class McpResource {
        public static function issuer(): string { return rtrim((string) config('app.url'),'/'); }
        public static function uri():string{return self::issuer().'/mcp';}
        public static function matches(mixed $supplied):bool{
            if(!is_string($supplied)||$supplied==='')return false;
            $r=parse_url($supplied);$e=parse_url(self::uri());
            if(!is_array($r)||!is_array($e)||isset($r['user'])||isset($r['pass'])||isset($r['query'])||isset($r['fragment']))return false;
            return strtolower($r['scheme']??'')===strtolower($e['scheme']??'')&&strtolower($r['host']??'')===strtolower($e['host']??'')&&($r['path']??'')===($e['path']??'')&&($r['port']??443)===($e['port']??443);
        }
        public static function hasAudience(string $bearer,string $tokenId,string $clientId):bool{
            $parts=explode('.',$bearer);if(count($parts)!==3)return false;
            $claims=json_decode(base64_decode(strtr($parts[1],'-_','+/',),true),true);
            return is_array($claims)&&is_array($claims['aud']??null)&&count($claims['aud'])===2&&hash_equals($tokenId,$claims['jti']??'')&&hash_equals(self::issuer(),$claims['iss']??'')&&hash_equals($clientId,$claims['aud'][0]??'')&&hash_equals(self::uri(),$claims['aud'][1]??'');
        }
    }
}
namespace App\Http\Middleware {
    use \Illuminate\Support\Facades\Auth;
    use \App\Models\User;
    use \App\Support\Mcp\{McpAccessGrant,McpResource};
    final class AuthenticateMcpToken {
        public function handle(\Illuminate\Http\Request $request,\Closure $next):\Symfony\Component\HttpFoundation\Response {
            if(!config('mcp.production_enabled')||McpResource::issuer()!=='https://bambodia.com')return response()->json([],503)->header('Cache-Control','no-store');
            $secret=$request->bearerToken()??'';
            $reject=fn($status)=>response()->json([],$status)->header('Cache-Control','no-store')->header('WWW-Authenticate','Bearer');
            if($secret==='')return $reject(401);
            $owner=Auth::guard('api')->user();
            if(!$owner instanceof User||!$owner->tokenCan('mcp:use'))return $reject(401);
            $verified=$owner->token();
            if(!$verified instanceof \Laravel\Passport\AccessToken||!McpResource::hasAudience($secret,(string)($verified->oauth_access_token_id??''),(string)($verified->oauth_client_id??'')))return $reject(401);
            if($owner->role!=='super_admin'||$owner->account_status!=='active')return $reject(403);
            $request->attributes->set('bambodia_api_owner',$owner);
            $request->attributes->set('bambodia_api_token',new McpAccessGrant($owner->tokenCan('mcp.write')));
            return $next($request);
        }
    }
}
