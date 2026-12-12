<?php
declare(strict_types=1);
// This harness creates no real application session, no real OAuth token and no live DB connection.
$stage='SETUP';
try {
    [$script,$site,$fixture,$mode]=$argv;
    if(!in_array($mode,['production-source','ci-fixture'],true)||!is_dir($fixture))throw new RuntimeException('fixture');
    if($mode==='production-source'&&($site!=='/www/wwwroot/bambodia-staging-qa'||getenv('PHASE7G_ISOLATED')!=='1'))throw new RuntimeException('guard');
    require $site.'/vendor/autoload.php';
    if($mode==='ci-fixture'){
        require $fixture.'/auth-fixtures.php';
    }
    // Load only the candidate files selected by the operator; no production controller replacement.
    foreach(['SocialMediaToolContracts','SocialMediaReadTools','SocialMediaDraftTools','SocialMediaScheduleTools','SocialMediaScheduleChangeTools','SocialMediaRegistry'] as $file)
        require $fixture.'/app/Support/Mcp/'.$file.'.php';
    require $fixture.'/app/Http/Controllers/Api/BambodiaMcpController.php';
    $actualSource=$mode==='production-source'?$site.'/app/Http/Middleware/AuthenticateMcpToken.php':$fixture.'/auth-fixtures.php';
    $resourceSource=$mode==='production-source'?$site.'/app/Support/Mcp/McpResource.php':$fixture.'/auth-fixtures.php';
    $need=function(bool $ok,string $name){if(!$ok)throw new RuntimeException($name);};
    $need(preg_match('/Auth::guard\(\s*[\'"]([A-Za-z0-9_.-]+)[\'"]\s*\)->user\(\)/',file_get_contents($actualSource),$m)===1,'guard name');
    $guardName=$m[1];
    $need(preg_match('/function issuer\(\): string\s*\{\s*return rtrim\(\(string\)\s*config\([\'"]([A-Za-z0-9_.-]+)[\'"]\)/',file_get_contents($resourceSource),$m)===1,'issuer config key');
    $issuerKey=$m[1];
    $stage='ISOLATED_CONTAINER';
    $app=new \Illuminate\Foundation\Application($fixture);
    $app->instance('env','testing');
    $app->instance('config',new \Illuminate\Config\Repository([
        'app'=>['env'=>'testing','url'=>'https://bambodia.com','locale'=>'en','fallback_locale'=>'en','timezone'=>'UTC','debug'=>false],
        'database'=>['default'=>'fixture','connections'=>['fixture'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]],
        'auth'=>['defaults'=>['guard'=>$guardName,'passwords'=>'users'],'guards'=>[$guardName=>['driver'=>'passport','provider'=>'users']],'providers'=>['users'=>['driver'=>'eloquent','model'=>\App\Models\User::class]]],
        'passport'=>['connection'=>null],
        'hashing'=>['driver'=>'bcrypt','bcrypt'=>['rounds'=>4]],
        'cache'=>['default'=>'array','stores'=>['array'=>['driver'=>'array']]],
        'session'=>['driver'=>'array'],
        'mcp'=>['production_enabled'=>true,'production_writes_enabled'=>true],
        'mcp_social'=>require $fixture.'/config/mcp_social.php',
        'social_media'=>['enabled'=>true,'live_publishing_enabled'=>true,'scheduled_publishing_enabled'=>true],
        'commerce'=>['enabled'=>true],
        'invoices'=>['enabled'=>true,'draft_writes_enabled'=>true],
        'mcp_contract_drafts'=>['milestone_writes_enabled'=>true],
        'mcp_operational_read'=>['enabled'=>true],
        'invoice_lifecycle'=>array_fill_keys(['issuance_enabled','billing_identity_approved','numbering_reconciled','mcp_read_enabled','mcp_write_enabled','pdf_enabled','pdf_multilingual_enabled','pdf_worker_enabled','void_enabled'],true),
    ]));
    \Illuminate\Support\Facades\Facade::setFacadeApplication($app);
    config([$issuerKey=>'https://bambodia.com']);
    $app->instance('request',\Illuminate\Http\Request::create('https://bambodia.com/mcp','POST'));
    $app->instance('url',new \Illuminate\Routing\UrlGenerator(new \Illuminate\Routing\RouteCollection,$app['request']));
    $views=new \Illuminate\View\Factory(new \Illuminate\View\Engines\EngineResolver,new \Illuminate\View\FileViewFinder(new \Illuminate\Filesystem\Filesystem,[]),$app['events']);
    $app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class,new \Illuminate\Routing\ResponseFactory($views,new \Illuminate\Routing\Redirector($app['url'])));
    // Passport's negative cases may report an exception; retain no raw exception text.
    $app->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class,new class($mode) {
        public function __construct(private string $mode){}
        public function report(\Throwable $e):void {if($this->mode==='ci-fixture')fwrite(STDERR,'CI_PASSPORT_REJECTION='.get_class($e).' '.$e->getMessage()."\n");}
    });
    foreach([\Illuminate\Database\DatabaseServiceProvider::class,\Illuminate\Hashing\HashServiceProvider::class,
        \Illuminate\Translation\TranslationServiceProvider::class,\Illuminate\Validation\ValidationServiceProvider::class] as $provider)$app->register($provider);
    $app->boot();
    $db=$app['db']->connection();
    $need($db->getDriverName()==='sqlite'&&$db->getDatabaseName()===':memory:','fixture DB');
    $need(config('database.default')==='fixture'&&count(config('database.connections'))===1,'fixture isolation');
    \Illuminate\Support\Facades\Http::fake(function(){throw new RuntimeException('HTTP forbidden');});
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    $stage='FIXTURE_SCHEMA';
    $db->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT NOT NULL, account_status TEXT NOT NULL)');
    $db->statement('CREATE TABLE oauth_clients (id TEXT PRIMARY KEY, name TEXT, provider TEXT, revoked INTEGER, grant_types TEXT, redirect_uris TEXT)');
    $db->statement('CREATE TABLE oauth_access_tokens (id TEXT PRIMARY KEY, user_id INTEGER, client_id TEXT, scopes TEXT, revoked INTEGER, expires_at TEXT)');
    $db->statement('CREATE TABLE social_media_posts (id INTEGER PRIMARY KEY, created_by INTEGER, status TEXT)');
    $db->table('users')->insert(['id'=>1,'role'=>'super_admin','account_status'=>'active']);
    $clientId='phase7g-fixture-client';$tokenId=hash('sha256','phase7g-fixture-id');
    $db->table('oauth_clients')->insert(['id'=>$clientId,'name'=>'Fixture','provider'=>'users','revoked'=>0,'grant_types'=>'["authorization_code"]','redirect_uris'=>'[]']);
    $db->table('oauth_access_tokens')->insert(['id'=>$tokenId,'user_id'=>1,'client_id'=>$clientId,'scopes'=>'["mcp:use","mcp.write"]','revoked'=>0,'expires_at'=>gmdate('Y-m-d H:i:s',time()+3600)]);
    $stage='EPHEMERAL_KEYS';
    $generate=function(){
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        if(!$key||!openssl_pkey_export($key,$private))throw new RuntimeException('fixture key');
        $details=openssl_pkey_get_details($key);
        return [$private,$details['key']];
    };
    [$private,$public]=$generate();[$otherPrivate,$unused]=$generate();
    \Laravel\Passport\Passport::tokensCan(['mcp:use'=>'Fixture read','mcp.write'=>'Fixture write']);
    $encrypter=new \Illuminate\Encryption\Encrypter(random_bytes(32),'AES-256-CBC');
    $baseClaims=['iss'=>'https://bambodia.com','aud'=>[$clientId,'https://bambodia.com/mcp'],'jti'=>$tokenId,'sub'=>'1',
       'iat'=>time()-60,'nbf'=>time()-60,'exp'=>time()+1800,'scopes'=>['mcp:use']];
    $token=fn(array $changes=[],bool $badKey=false)=>\Firebase\JWT\JWT::encode(array_replace($baseClaims,$changes),$badKey?$otherPrivate:$private,'RS256');
    $middleware=new \App\Http\Middleware\AuthenticateMcpToken;
    $count=0;
    $case=function(string $label,?string $bearer,int $status,?bool $write=null,?callable $next=null)use(&$stage,&$count,$app,$db,$public,$encrypter,$middleware,$guardName,$need){
        $stage=$label;
        $request=\Illuminate\Http\Request::create('https://bambodia.com/mcp','POST',[],[],[],[
            'HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json',...($bearer!==null?['HTTP_AUTHORIZATION'=>'Bearer '.$bearer]:[])
        ]);
        $app->instance('request',$request);
        // A fresh real Passport guard, real resource server and real repositories per request.
        // The facade locator is the only fixture seam; token validation is not mocked.
        if(class_exists(\Illuminate\Support\Once::class))\Illuminate\Support\Once::instance()->flush();
        $repo=$app->make(\Laravel\Passport\Bridge\AccessTokenRepository::class);
        $server=new \League\OAuth2\Server\ResourceServer($repo,new \League\OAuth2\Server\CryptKey($public,null,false));
        $provider=new \Laravel\Passport\PassportUserProvider(new \Illuminate\Auth\EloquentUserProvider(new \Illuminate\Hashing\BcryptHasher,\App\Models\User::class),'users');
        $guard=new \Laravel\Passport\Guards\TokenGuard($server,$provider,new \Laravel\Passport\ClientRepository,$encrypter,$request);
        \Illuminate\Support\Facades\Auth::swap(new class($guard,$guardName) {
            public function __construct(private $guard,private string $name){}
            public function guard($name=null){if($name!==$this->name)throw new RuntimeException('guard name');return $this->guard;}
        });
        if($label==='VALID_BASELINE' && $GLOBALS['mode']==='ci-fixture'){
            $psr=$server->validateAuthenticatedRequest((new \Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory)->createRequest($request));
            $client=(new \Laravel\Passport\ClientRepository)->findActive($psr->getAttribute('oauth_client_id'));
            $user=$provider->retrieveById($psr->getAttribute('oauth_user_id'));
            $verified=$guard->user();
            fwrite(STDERR,json_encode(['fixture_client'=>!!$client,'fixture_provider_user'=>!!$user,'fixture_guard_user'=>!!$verified,
                'scope'=>$verified?->tokenCan('mcp:use'),'token_class'=>$verified?->token() ? get_class($verified->token()) : null],JSON_THROW_ON_ERROR)."\n");
        }
        $called=false;
        $response=$middleware->handle($request,function($r)use(&$called,$write,$next,$need){
            $called=true;
            $owner=$r->attributes->get('bambodia_api_owner');
            $grant=$r->attributes->get('bambodia_api_token');
            $need($owner instanceof \App\Models\User&&(int)$owner->id===1,'authenticated fixture owner');
            $need($grant instanceof \App\Support\Mcp\McpAccessGrant,'real grant class');
            $need($grant->allows('mcp.read')===true&&$grant->allows('mcp.write')===$write,'scope binding');
            $need($grant->allows('unknown')===false,'unknown scope');
            return $next?$next($r,$owner,$grant):new \Illuminate\Http\JsonResponse(['ok'=>true]);
        });
        $need($response->getStatusCode()===$status,'HTTP status expected='.$status.' actual='.$response->getStatusCode());
        $need($called===($status===200),'continuation');
        if($status!==200)$need($response->headers->hasCacheControlDirective('no-store'),'no store');
        if($status===401||$status===403)$need($response->headers->has('WWW-Authenticate'),'challenge');
        $count++;
    };
    $case('VALID_BASELINE',$token(),200,false);
    $case('MISSING_BEARER',null,401);
    $case('MALFORMED_BEARER','not-a-fixture-jwt',401);
    $case('INVALID_SIGNATURE',$token([],true),401);
    $case('EXPIRED_TOKEN',$token(['exp'=>time()-10]),401);
    $case('FUTURE_TOKEN',$token(['nbf'=>time()+300]),401);
    $case('MISSING_USE_SCOPE',$token(['scopes'=>['mcp.write']]),401);
    $case('WRONG_ISSUER',$token(['iss'=>'https://fixture.invalid']),401);
    $case('WRONG_RESOURCE',$token(['aud'=>[$clientId,'https://fixture.invalid/mcp']]),401);
    $case('MISSING_RESOURCE_AUDIENCE',$token(['aud'=>[$clientId]]),401);
    $case('WRONG_CLIENT',$token(['aud'=>['unknown-fixture-client','https://bambodia.com/mcp']]),401);
    $case('UNKNOWN_TOKEN_ID',$token(['jti'=>hash('sha256','unknown-fixture')]),401);
    $db->table('oauth_access_tokens')->where('id',$tokenId)->update(['revoked'=>1]);
    $case('REVOKED_TOKEN',$token(),401);
    $db->table('oauth_access_tokens')->where('id',$tokenId)->update(['revoked'=>0]);
    $db->table('oauth_clients')->where('id',$clientId)->update(['revoked'=>1]);
    $case('REVOKED_CLIENT',$token(),401);
    $db->table('oauth_clients')->where('id',$clientId)->update(['revoked'=>0]);
    $db->table('users')->where('id',1)->update(['role'=>'customer']);
    $case('NON_ADMIN',$token(),403);
    $db->table('users')->where('id',1)->update(['role'=>'super_admin','account_status'=>'suspended']);
    $case('SUSPENDED_ADMIN',$token(),403);
    $db->table('users')->where('id',1)->update(['account_status'=>'active']);
    config(['mcp.production_enabled'=>false]);
    $case('GLOBAL_DISABLED',$token(),503);
    config(['mcp.production_enabled'=>true]);
    $registry=new \App\Support\Mcp\SocialMediaRegistry;
    $names=array_column(\App\Support\Mcp\SocialMediaToolContracts::definitions(),'name');
    $case('DEFAULT_OFF',$token(['scopes'=>['mcp:use','mcp.write']]),200,true,function($r,$owner,$grant)use($registry,$need){
        $need($registry->definitions($owner,$grant->allows('mcp.read'),$grant->allows('mcp.write'))===[],'default off');
        return new \Illuminate\Http\JsonResponse(['ok'=>true]);
    });
    foreach(['registry','read','draft','preview','approval','schedule','change'] as $flag)config(['mcp_social.'.$flag.'_enabled'=>true]);
    $case('READ_ONLY_FOUR',$token(),200,false,function($r,$owner,$grant)use($registry,$need,$app){
        $defs=$registry->definitions($owner,true,$grant->allows('mcp.write'));
        $need(array_column($defs,'name')===[...\App\Support\Mcp\SocialMediaToolContracts::READ,...\App\Support\Mcp\SocialMediaToolContracts::PREVIEW],'read discovery');
        // Real candidate controller: denied mutation must never reach an operation.
        foreach(\App\Support\Mcp\SocialMediaToolContracts::WRITE as $name){
            $rpc=\Illuminate\Http\Request::create('https://bambodia.com/mcp','POST',[],[],[],['CONTENT_TYPE'=>'application/json'],json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>$name,'arguments'=>[]]],JSON_THROW_ON_ERROR));
            $rpc->attributes->add($r->attributes->all());
            $res=$app->make(\App\Http\Controllers\Api\BambodiaMcpController::class)->handle($rpc);
            $body=json_decode($res->getContent(),true,512,JSON_THROW_ON_ERROR)['result'];
            $need(($body['isError']??false)===true&&str_contains($body['content'][0]['text'],'Social media tool is unavailable or not authorized'),'write denied');
        }
        return new \Illuminate\Http\JsonResponse(['ok'=>true]);
    });
    $case('WRITE_GRANT_TEN',$token(['scopes'=>['mcp:use','mcp.write']]),200,true,function($r,$owner,$grant)use($registry,$names,$need){
        $defs=$registry->definitions($owner,true,$grant->allows('mcp.write'));
        $need(array_column($defs,'name')===$names&&count($defs)===10,'write discovery');
        return new \Illuminate\Http\JsonResponse(['ok'=>true]);
    });
    $case('GLOBAL_WRITE_OFF',$token(['scopes'=>['mcp:use','mcp.write']]),200,true,function($r,$owner,$grant)use($registry,$need){
        config(['mcp.production_writes_enabled'=>false]);
        $need(count($registry->definitions($owner,true,true))===4,'global write gate');
        config(['mcp.production_writes_enabled'=>true]);
        return new \Illuminate\Http\JsonResponse(['ok'=>true]);
    });
    $case('STALE_ACTOR',$token(['scopes'=>['mcp:use','mcp.write']]),200,true,function($r,$owner,$grant)use($registry,$need,$db){
        $db->table('users')->where('id',1)->update(['role'=>'customer']);
        $need($registry->definitions($owner,true,true)===[],'fresh role required');
        $db->table('users')->where('id',1)->update(['role'=>'super_admin']);
        return new \Illuminate\Http\JsonResponse(['ok'=>true]);
    });
    $stage='RESOURCE_MATCHING';
    $need(\App\Support\Mcp\McpResource::matches('https://bambodia.com/mcp'),'resource matches');
    foreach([null,'','http://bambodia.com/mcp','https://bambodia.com/other','https://fixture.invalid/mcp','https://bambodia.com/mcp?x=1','https://bambodia.com/mcp#x','https://user@bambodia.com/mcp','https://bambodia.com:444/mcp'] as $bad)
        $need(!\App\Support\Mcp\McpResource::matches($bad),'resource rejects mismatch');
    $count++;
    $stage='FINAL_ISOLATION';
    $need($db->table('social_media_posts')->count()===0,'no posts');
    $need(\Illuminate\Support\Facades\Http::recorded()->isEmpty(),'no HTTP');
    echo "AUTHORIZATION_FIXTURE_CASES=".$count."/23_PASS\n";
    echo "PASSPORT_SIGNATURE_EXPIRY_REVOCATION=PASS\n";
    echo "SCOPE_AND_REGISTRY_GATES=PASS\n";
    echo "FIXTURE_DB_AND_NO_HTTP=PASS\n";
}catch(\Throwable $e){
    // Stage is fixed by harness; exception text might include a synthetic bearer or SQL.
    if(($mode??null)==='ci-fixture')fwrite(STDERR,"CI_SYNTHETIC_DIAGNOSTIC=".basename($e->getFile()).":".$e->getLine()." ".$e->getMessage()."\n");
    fwrite(STDERR,"FIXTURE_STAGE=".$stage." TYPE=".get_class($e)." LINE=".$e->getLine()."\n");exit(1);
}
