<?php

$stage='START';$subject=null;$mode=getenv('PHASE7H_MODE');$writing=false;
$allowedMigrations=json_decode(getenv('PHASE7H_MIGRATIONS'),true,512,JSON_THROW_ON_ERROR);
if(!in_array($mode,['stage_d','stage_e'],true)||count($allowedMigrations)!==3)exit(70);
try{
    $stage='AUTOLOAD';
    $loader=require "vendor/autoload.php";
    if($loader->isClassMapAuthoritative()||!isset($loader->getPrefixesPsr4()['App\\']))exit(81);
    $stage='APPLICATION_CONSTRUCTION';
    $app=require "bootstrap/app.php";
    // Apply the read-only session option before providers boot or open PDO.
    // This alters this CLI process's in-memory configuration only.
    $stage='BOOTSTRAP_GUARD_REGISTRATION';
    $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function($app)use($writing){
        if($app->configurationIsCached())throw new \RuntimeException('Cached configuration requires reconciliation');
        $config=$app->make('config');
        $config->set(['cache.default'=>'array','session.driver'=>'array','logging.default'=>'stderr']);
        $connections=$config->get('database.connections',[]);
        if(($connections[$config->get('database.default')]['driver']??null)!=='mysql')throw new \RuntimeException('Expected MySQL');
        $attr=class_exists(\Pdo\Mysql::class)?\Pdo\Mysql::ATTR_INIT_COMMAND:constant('PDO::MYSQL_ATTR_INIT_COMMAND');
        $guard=function(array $connection)use($attr):array{
            $options=$connection['options']??[];
            if(!is_array($options)||isset($options[$attr])&&$options[$attr]!=='SET SESSION TRANSACTION READ ONLY')
                throw new \RuntimeException('Unexpected PDO initialization option');
            $connection['options']=array_replace($options,[$attr=>'SET SESSION TRANSACTION READ ONLY']);
            return $connection;
        };
        foreach($connections as $name=>$connection){
            if(($connection['driver']??null)!=='mysql')continue;
            $connection=$guard($connection);
            foreach(['read','write'] as $side)
                if(isset($connection[$side])&&is_array($connection[$side])&&array_key_exists('options',$connection[$side]))
                    $connection[$side]=$guard($connection[$side]);
            $config->set('database.connections.'.$name,$connection);
        }
    });
    $httpAttempts=0;
    $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\RegisterProviders::class,function()use(&$httpAttempts){
        // BEGIN_HTTP_GUARD
        \Illuminate\Support\Facades\Http::fake(function()use(&$httpAttempts){
            ++$httpAttempts;
            throw new \RuntimeException('Outbound HTTP disabled in inventory');
        });
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        // END_HTTP_GUARD
    });
    $stage='CONSOLE_BOOTSTRAP';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if(!$app->environment('production')||$app->configurationIsCached())exit(40);
    config(['cache.default'=>'array','session.driver'=>'array','logging.default'=>'stderr']);
    // Do not reset the HTTP fake or recorded history after provider boot.
    $stage='MYSQL_CONNECTION';
    $db=\Illuminate\Support\Facades\DB::connection();
    if($db->getDriverName()!=='mysql')exit(41);
    $stage='MYSQL_READ_ONLY_SESSION';
    $pdo=$db->getPdo();$reader=$db->getReadPdo();
    foreach($pdo===$reader?[$pdo]:[$pdo,$reader] as $conn){
        $conn->exec('SET SESSION TRANSACTION READ ONLY');
        if((int)$conn->query('SELECT @@session.transaction_read_only')->fetchColumn()!==1)exit(42);
    }
    $db->setReconnector(function(){throw new \RuntimeException('Reconnection disabled');});
    $stage='MCP_CONFIGURATION';
    if(config('mcp.production_enabled')!==true||config('mcp.production_writes_enabled')!==true||
       config('mcp_operational_read.enabled')!==true||
       \App\Support\Mcp\McpResource::issuer()!=='https://bambodia.com')exit(43);

    $stage='DEPLOYMENT_GATES';
    if(hash('sha256',$db->getDatabaseName())!==getenv('PHASE7H_DB_HASH'))exit(71);
    foreach(['registry','read','draft','preview','approval','schedule','change'] as $flag)
        if(config('mcp_social.'.$flag.'_enabled',false)!==(in_array($flag,['registry','read','draft','preview','approval','schedule'],true)||($mode==='stage_e'&&$flag==='change')))exit(72);
    if(config('social_media.enabled')!==true||config('social_media.live_publishing_enabled')!==true||config('social_media.scheduled_publishing_enabled')!==true||config('app.debug')!==false)exit(72);
    $stage='ROUTE_INVENTORY';
    $router=$app->make('router');$routes=[];
    foreach($router->getRoutes() as $route)
        if($route->uri()==='mcp'&&in_array('POST',$route->methods(),true))$routes[]=$route;
    if(count($routes)!==1||$routes[0]->getActionName()!==\App\Http\Controllers\Api\BambodiaMcpController::class.'@handle')exit(44);
    $route=$routes[0];
    // Laravel configures HTTP middleware aliases when the HTTP kernel is resolved.
    // Do this BEFORE gathering route middleware in a console-bootstrapped app.
    // Construct the kernel only; never handle an HTTP request.
    $stage='HTTP_KERNEL_CONSTRUCTION';
    $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
    $router=$app->make('router');
    $stage='ROUTE_MIDDLEWARE_RESOLUTION';
    $resolved=$router->gatherRouteMiddleware($route);
    $classes=[\App\Http\Controllers\Api\BambodiaMcpController::class,\App\Support\Mcp\McpAccessGrant::class,\App\Support\Mcp\McpResource::class];
    $stage='GLOBAL_MIDDLEWARE_INVENTORY';
    $global=method_exists($kernel,'getGlobalMiddleware')?$kernel->getGlobalMiddleware():[];
    $middlewareClasses=[];
    $diagnostic=function(string $reason,string $group,int $index,?string $name=null):never{
        // Never return middleware argument values or arbitrary source strings.
        $safe=$name!==null&&preg_match('/^[A-Za-z_][A-Za-z0-9_.\\\\-]{0,159}$/D',$name)?$name:'REDACTED';
        echo json_encode(['middleware_diagnostic'=>['reason'=>$reason,'group'=>$group,'index'=>$index,'name'=>$safe]],JSON_THROW_ON_ERROR);
        exit(45);
    };
    $stage='MIDDLEWARE_CLASS_VALIDATION';
    foreach(['route'=>$resolved,'global'=>$global] as $group=>$entries){
        foreach(array_values($entries) as $index=>$entry){
            if(!is_string($entry))$diagnostic('NON_STRING_ENTRY',$group,$index);
            $name=explode(':',$entry,2)[0];
            if(!class_exists($name))$diagnostic('UNRESOLVED_CLASS',$group,$index,$name);
            $middlewareClasses[]=$name;
            $classes[]=$name;
        }
    }
    $sources=[];$authCandidates=[];
    $stage='SOURCE_REFLECTION';
    foreach(array_unique($classes) as $class){
        $subject=$class;
        $file=(new \ReflectionClass($class))->getFileName();
        if(!$file||!str_starts_with($file,base_path().'/'))exit(46);
        $sources[$class]=['path'=>substr($file,strlen(base_path())+1),'sha256'=>hash_file('sha256',$file)];
        if(in_array($class,$middlewareClasses,true)){
            $source=file_get_contents($file);
            if($source===false)exit(46);
            $owner=str_contains($source,'bambodia_api_owner');
            $token=str_contains($source,'bambodia_api_token');
            $grant=str_contains($source,'McpAccessGrant');
            if($owner||$token||$grant)$authCandidates[$class]=['owner_attribute'=>$owner,'token_attribute'=>$token,'grant_reference'=>$grant];
        }
    }
    $subject=null;
    $stage='CONTROLLER_CONSTRUCTION';
    $c=app(\App\Http\Controllers\Api\BambodiaMcpController::class);
    $stage='LEGACY_51_DISCOVERY';
    $base=(new \ReflectionMethod($c,'definitions'))->invoke($c,true);
    // BEGIN_OPERATIONAL_DISCOVERY (exercised by the isolated operator regression)
    $extra=[];$eligibleCount=0;$bestCount=-1;$bestAdapterCounts=[];
    $stage='ELIGIBLE_ACTOR_QUERY';
    foreach(\App\Models\User::query()->where('role','super_admin')->where('account_status','active')->lazyById(100) as $actor){
        $eligibleCount++;
        $candidate=[];$adapterCounts=[];
        foreach([\App\Support\Mcp\OperationalReviewQueueTools::class,\App\Support\Mcp\OperationalSupportTools::class,
          \App\Support\Mcp\OperationalInvoicePdfStatusTools::class,\App\Support\Mcp\OperationalContractTools::class] as $adapter){
            $stage='OPERATIONAL_READ_DISCOVERY';$subject=$adapter;
            $part=$adapter::definitions($actor,true);
            $adapterCounts[]=count($part);
            $candidate=array_merge($candidate,$part);
        }
        if(count($candidate)>$bestCount){$bestCount=count($candidate);$bestAdapterCounts=$adapterCounts;}
        if(count($candidate)===6&&\App\Support\UserManagementAccess::allows($actor,'social_media_manager')){$extra=$candidate;break;}
    }
    if(count($base)!==51||count($extra)!==6){
        // Counts only; never expose actor identities or definition payloads.
        echo json_encode(['registry_count_diagnostic'=>[
            'base_count'=>count($base),'extra_count'=>count($extra),
            'eligible_actors_examined'=>$eligibleCount,'best_candidate_count'=>max(0,$bestCount),
            'adapter_counts'=>$bestAdapterCounts
        ]],JSON_THROW_ON_ERROR);
        exit(47);
    }
    // END_OPERATIONAL_DISCOVERY
    $subject=null;
    $stage='REGISTRY_AUTHORIZATION_METADATA';
    $defs=(new \ReflectionMethod($c,'authorizeDefinitions'))->invoke($c,array_merge($base,$extra));

    $stage='DEPLOYMENT_REGISTRY_RPC';
    // Local controller dispatch with real grant class, no OAuth token or HTTP.
    $rpc=function(string $method,array $params=[],bool $mayWrite=true)use($actor,$c){
        $request=\Illuminate\Http\Request::create('https://bambodia.com/mcp','POST',[],[],[],['CONTENT_TYPE'=>'application/json'],
            json_encode(['jsonrpc'=>'2.0','id'=>1,'method'=>$method,'params'=>$params],JSON_THROW_ON_ERROR));
        $request->attributes->set('bambodia_api_owner',$actor);
        $request->attributes->set('bambodia_api_token',new \App\Support\Mcp\McpAccessGrant($mayWrite));
        $response=$c->handle($request);
        if($response->getStatusCode()!==200||!$response->headers->hasCacheControlDirective('no-store'))exit(76);
        // BEGIN_RPC_WIRE_DECODER
        // Preserve JSON object/array distinctions, including empty inputSchema.properties.
        // Associative decoding silently transforms {} into [].
        $decoded=json_decode($response->getContent(),false,512,JSON_THROW_ON_ERROR);
        return $decoded->result??null;
        // END_RPC_WIRE_DECODER
    };
    $listed=$rpc('tools/list')->tools??null;
    $readNames=['bambodia_social_destinations_list','bambodia_social_posts_list','bambodia_social_post_get'];
    $expected=array_values(array_filter(\App\Support\Mcp\SocialMediaToolContracts::definitions(),fn($d)=>in_array($d['name'],$readNames,true)));
    if(array_column($expected,'name')!==$readNames)exit(76);
    foreach($expected as &$d){
        $d['securitySchemes']=[['type'=>'oauth2','scopes'=>['mcp:use']]];
        $d['_meta']=['securitySchemes'=>$d['securitySchemes']];
    }
    unset($d);
    $draftNames=['bambodia_social_draft_create','bambodia_social_draft_update'];
    $draftExpected=array_values(array_filter(\App\Support\Mcp\SocialMediaToolContracts::definitions(),fn($d)=>in_array($d['name'],$draftNames,true)));
    if(array_column($draftExpected,'name')!==$draftNames)exit(76);
    foreach($draftExpected as &$d){
        $d['securitySchemes']=[['type'=>'oauth2','scopes'=>['mcp:use','mcp.write']]];
        $d['_meta']=['securitySchemes'=>$d['securitySchemes']];
    }
    unset($d);
    $previewName='bambodia_social_schedule_preview';
    $previewExpected=array_values(array_filter(\App\Support\Mcp\SocialMediaToolContracts::definitions(),fn($d)=>$d['name']===$previewName));
    if(count($previewExpected)!==1)exit(76);
    $previewExpected[0]['securitySchemes']=[['type'=>'oauth2','scopes'=>['mcp:use']]];
    $previewExpected[0]['_meta']=['securitySchemes'=>$previewExpected[0]['securitySchemes']];
    $scheduleNames=['bambodia_social_schedule','bambodia_social_bulk_schedule'];
    $scheduleExpected=array_values(array_filter(\App\Support\Mcp\SocialMediaToolContracts::definitions(),fn($d)=>in_array($d['name'],$scheduleNames,true)));
    if(array_column($scheduleExpected,'name')!==$scheduleNames)exit(76);
    foreach($scheduleExpected as &$d){
        $d['securitySchemes']=[['type'=>'oauth2','scopes'=>['mcp:use','mcp.write']]];
        $d['_meta']=['securitySchemes'=>$d['securitySchemes']];
    }
    unset($d);
    $changeNames=['bambodia_social_reschedule','bambodia_social_cancel_schedule'];
    $changeExpected=array_values(array_filter(\App\Support\Mcp\SocialMediaToolContracts::definitions(),fn($d)=>in_array($d['name'],$changeNames,true)));
    if(array_column($changeExpected,'name')!==$changeNames)exit(76);
    foreach($changeExpected as &$d){
        $d['securitySchemes']=[['type'=>'oauth2','scopes'=>['mcp:use','mcp.write']]];
        $d['_meta']=['securitySchemes'=>$d['securitySchemes']];
    }
    unset($d);
    $count=$mode==='stage_e'?67:65;
    $readGrantList=$rpc('tools/list',[],false)->tools??null;
    if(!is_array($listed)||count($listed)!==$count||!is_array($readGrantList)||count($readGrantList)!==61)exit(76);
    $readAcceptance=['destinations'=>'NOT_RUN','posts'=>'NOT_RUN','post_get'=>'NOT_RUN'];
    {
        $stage='STAGE_B_PRESERVED_READ_CALLS';
        foreach(['destinations'=>'bambodia_social_destinations_list','posts'=>'bambodia_social_posts_list'] as $key=>$name){
            $result=$rpc('tools/call',['name'=>$name,'arguments'=>['limit'=>1,'page'=>1]],false);
            $data=$result->structuredContent??null;
            if(($result->isError??true)!==false||!is_object($data)||!is_array($data->items??null)||count($data->items)>1||($data->page??null)!==1)exit(82);
            $readAcceptance[$key]='PASS';
            if($key==='posts'){
                if(count($data->items)){
                    $postId=$data->items[0]->post_id??null;
                    if(!is_int($postId)||$postId<1)exit(82);
                    $detail=$rpc('tools/call',['name'=>'bambodia_social_post_get','arguments'=>['post_id'=>$postId]],false);
                    if(($detail->isError??true)!==false||($detail->structuredContent->post_id??null)!==$postId)exit(83);
                    $readAcceptance['post_get']='OWNED_RECORD_PASS';
                }else{
                    $detail=$rpc('tools/call',['name'=>'bambodia_social_post_get','arguments'=>['post_id'=>0]],false);
                    if(($detail->isError??false)!==true)exit(83);
                    $readAcceptance['post_get']='NO_OWNED_RECORD_VALIDATION_PASS';
                }
            }
        }
    }
    $stage='DRAFT_AUTHORIZATION_AND_VALIDATION_BOUNDARY';
    $draftAcceptance=['read_grant_denied'=>0,'write_grant_validates'=>0];
    foreach($draftNames as $name){
        // Unknown argument is rejected before a draft transaction, even for a
        // write-authorized caller. No valid mutation payload, no attachment I/O.
        $args=['phase7h3b_unsupported_probe'=>true];
        $blocked=$rpc('tools/call',['name'=>$name,'arguments'=>$args],false);
        if(($blocked->isError??false)!==true||!str_contains($blocked->content[0]->text??'','Social media tool is unavailable or not authorized'))exit(84);
        ++$draftAcceptance['read_grant_denied'];
        {
            $validates=$rpc('tools/call',['name'=>$name,'arguments'=>$args],true);
            if(($validates->isError??false)!==true||!str_contains($validates->content[0]->text??'','Unsupported arguments.'))exit(85);
            ++$draftAcceptance['write_grant_validates'];
        }
    }
    $stage='PREVIEW_READ_BOUNDARY';
    $previewAcceptance=['validation'=>0,'positive'=>'NOT_RUN_STAGE_B'];
    {
        foreach([false,true] as $mayWrite){
            $bad=$rpc('tools/call',['name'=>$previewName,'arguments'=>['phase7h3c_unsupported_probe'=>true]],$mayWrite);
            if(($bad->isError??false)!==true||!str_contains($bad->content[0]->text??'','Unsupported arguments.'))exit(86);
            ++$previewAcceptance['validation'];
        }
        // Use existing owned drafts only, never create a fixture in production.
        // A preview computes a proposed time but never schedules or approves.
        $previewAcceptance['positive']='NO_ELIGIBLE_DRAFT_IN_BOUNDED_SAMPLE';
        $due=now()->addDay()->setTimezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
        $posts=\App\Models\SocialMediaPost::query()->where('created_by',$actor->id)->where('status','draft')->whereDoesntHave('publications')->orderByDesc('id')->limit(10)->get();
        foreach($posts as $post){
            if(empty($post->page_ids))continue;
            // The controller returns a generic tool error for some rejected
            // native inputs. A rejected candidate does not count as a positive.
            $res=$rpc('tools/call',['name'=>$previewName,'arguments'=>['items'=>[['post_id'=>$post->id,'version'=>$post->version,'scheduled_at'=>$due]]]],false);
            if(($res->isError??true)!==false)continue;
            $data=$res->structuredContent??null;
            if(!is_object($data)||($data->approved??null)!==false||($data->scheduled??null)!==false||($data->requires_dashboard_confirmation??null)!==true||
               ($data->timezone??null)!=='Asia/Phnom_Penh'||($data->operation??null)!=='schedule'||!preg_match('/^[a-f0-9]{64}$/D',$data->preview_digest??'')||
               count($data->items??[])!==1||($data->items[0]->post_id??null)!==$post->id||($data->items[0]->version??null)!==$post->version||
               isset($data->approval_ref))exit(86);
            $previewAcceptance['positive']='OWNED_DRAFT_PREVIEW_PASS';break;
        }
    }
    $stage='APPROVAL_AUTHORIZATION_BOUNDARY';
    $approvalAcceptance=['anonymous_denied'=>false,'owner_gate'=>false,'no_session_denied'=>false,'confirmation_password_required'=>false];
    $controller=app(\App\Http\Controllers\Dashboard\McpSocialApprovalController::class);
    $authorized=new \ReflectionMethod($controller,'authorized');
    $request=\Illuminate\Http\Request::create('https://bambodia.com/dashboard/social-media/mcp-approval','GET');
    $request->setUserResolver(fn($guard=null)=>null);
    try{$authorized->invoke($controller,$request);exit(87);}
    catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){
        if($e->getStatusCode()!==403)exit(87);
        $approvalAcceptance['anonymous_denied']=true;
    }
    $request->setUserResolver(fn($guard=null)=>$actor);
    {
        if($authorized->invoke($controller,$request)->id!==$actor->id)exit(87);
        $approvalAcceptance['owner_gate']=true;
        $service=app(\App\Support\Mcp\SocialMediaScheduleApproval::class);
        try{$service->issue($request);exit(88);}
        catch(\Illuminate\Validation\ValidationException $e){
            if(!isset($e->errors()['access']))exit(88);
            $approvalAcceptance['no_session_denied']=true;
        }
        // In-memory web guard and array session only. No real password, no
        // approval reference, no DB transaction: missing required fields reject.
        $approval=\Illuminate\Http\Request::create('https://bambodia.com/dashboard/social-media/mcp-approval/approve','POST',[
            'items'=>[['post_id'=>1,'version'=>1,'scheduled_at'=>now()->addDay()->setTimezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')]],
            'preview_digest'=>str_repeat('0',64)]);
        $approval->setLaravelSession($app->make('session')->driver());
        \Illuminate\Support\Facades\Auth::guard('web')->setUser($actor);
        $approval->setUserResolver(fn($guard=null)=>$actor);
        try{$service->issue($approval);exit(88);}
        catch(\Illuminate\Validation\ValidationException $e){
            if(!isset($e->errors()['confirm'],$e->errors()['password']))exit(88);
            $approvalAcceptance['confirmation_password_required']=true;
        }
    }
    $stage='SCHEDULE_AUTHORIZATION_VALIDATION_BOUNDARY';
    // Deliberately invalid reference (not a 64-character lowercase hex token).
    // Never supply a valid approval reference; validation stops before DB transaction.
    $scheduleAcceptance=['read_grant_denied'=>0,'write_grant_unsupported_denied'=>0,'malformed_approval_denied'=>0,'missing_approval_denied'=>0];
    $future=now()->addDay()->setTimezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i');
    foreach($scheduleNames as $name){
        $bad=['phase7h3d_unsupported_probe'=>true];
        $deniedRead=$rpc('tools/call',['name'=>$name,'arguments'=>$bad],false);
        if(($deniedRead->isError??false)!==true||!str_contains($deniedRead->content[0]->text??'','Social media tool is unavailable or not authorized'))exit(89);
        ++$scheduleAcceptance['read_grant_denied'];
        $deniedBad=$rpc('tools/call',['name'=>$name,'arguments'=>$bad],true);
        if(($deniedBad->isError??false)!==true||!str_contains($deniedBad->content[0]->text??'','Unsupported arguments.'))exit(89);
        ++$scheduleAcceptance['write_grant_unsupported_denied'];
        // Synthetic positive IDs are syntax-only. Invalid/missing ref prevents any lookup.
        $one=['post_id'=>1,'version'=>1,'scheduled_at'=>$future];
        $args=$name===$scheduleNames[0]?$one:['items'=>[$one,array_replace($one,['post_id'=>2])]];
        $args['idempotency_key']='phase7h3d_invalid_ref_probe';
        foreach([false,true] as $missing){
            $v=$args;
            if(!$missing)$v['approval_ref']='INVALID_NOT_AN_APPROVAL';
            $result=$rpc('tools/call',['name'=>$name,'arguments'=>$v],true);
            $message=$result->content[0]->text??'';
            // Laravel validation uses translated attribute labels, e.g. approval ref.
            if(($result->isError??false)!==true||!is_string($message)||
               (!str_contains(strtolower($message),'approval ref')&&!str_contains(strtolower($message),'approval_ref')))exit(89);
            ++$scheduleAcceptance[$missing?'missing_approval_denied':'malformed_approval_denied'];
        }
    }
    $stage='CHANGE_AUTHORIZATION_VALIDATION_BOUNDARY';
    // No valid reference, no transaction, no mutation or provider call.
    $changeAcceptance=['read_grant_denied'=>0,'write_grant_unsupported_denied'=>0,'malformed_approval_denied'=>0,'missing_approval_denied'=>0,'cancel_time_denied'=>0,'preview_invalid_change_denied'=>0];
    foreach($changeNames as $name){
        $bad=['phase7h3e_unsupported_probe'=>true];
        $blocked=$rpc('tools/call',['name'=>$name,'arguments'=>$bad],false);
        if(($blocked->isError??false)!==true||!str_contains($blocked->content[0]->text??'','Social media tool is unavailable or not authorized'))exit(90);
        ++$changeAcceptance['read_grant_denied'];
        if($mode!=='stage_e')continue;
        $blocked=$rpc('tools/call',['name'=>$name,'arguments'=>$bad],true);
        if(($blocked->isError??false)!==true||!str_contains($blocked->content[0]->text??'','Unsupported arguments.'))exit(90);
        ++$changeAcceptance['write_grant_unsupported_denied'];
        $args=['post_id'=>1,'idempotency_key'=>'phase7h3e_invalid_ref_probe'];
        if($name===$changeNames[0])$args['scheduled_at']=$future;
        foreach([false,true] as $missing){
            $v=$args;
            if(!$missing)$v['approval_ref']='INVALID_NOT_AN_APPROVAL';
            $result=$rpc('tools/call',['name'=>$name,'arguments'=>$v],true);
            $msg=$result->content[0]->text??'';
            if(($result->isError??false)!==true||!is_string($msg)||
               (!str_contains(strtolower($msg),'approval ref')&&!str_contains(strtolower($msg),'approval_ref')))exit(90);
            ++$changeAcceptance[$missing?'missing_approval_denied':'malformed_approval_denied'];
        }
        if($name===$changeNames[1]){
            $result=$rpc('tools/call',['name'=>$name,'arguments'=>$args+['scheduled_at'=>$future]],true);
            if(($result->isError??false)!==true||!str_contains($result->content[0]->text??'','Unsupported arguments.'))exit(90);
            ++$changeAcceptance['cancel_time_denied'];
        }
    }
    // Verify the read-only change preview's new branch without supplying a
    // real post or valid change. normalize() rejects unknown field before lookup.
    if($mode==='stage_e'){
        foreach(['reschedule','cancel_schedule'] as $operation){
            $r=$rpc('tools/call',['name'=>$previewName,'arguments'=>['change'=>['operation'=>$operation,'phase7h3e_unsupported_probe'=>true]]],false);
            if(($r->isError??false)!==true||!str_contains($r->content[0]->text??'','Unsupported change arguments.'))exit(90);
            ++$changeAcceptance['preview_invalid_change_denied'];
        }
    }
    $stage='SOCIAL_ROUTE_CHECK';
    $nativeRoutes=[];$approvalRoutes=[];
    foreach($router->getRoutes() as $r){
        $n=$r->getName();
        if(!is_string($n)||!str_starts_with($n,'dashboard.social-media.'))continue;
        $item=[$r->methods(),$r->uri(),$r->getActionName(),$router->gatherRouteMiddleware($r)];
        if(str_starts_with($n,'dashboard.social-media.mcp.'))$approvalRoutes[$n]=$item;
        else $nativeRoutes[$n]=$item;
    }
    {
        if(count($approvalRoutes)!==3||!class_exists(\App\Http\Controllers\Dashboard\McpSocialApprovalController::class))exit(77);
        $denied=0;
        foreach(\App\Support\Mcp\SocialMediaToolContracts::definitions() as $definition){
            if(in_array($definition['name'],array_merge($readNames,$draftNames,[$previewName],$scheduleNames),true)||($mode==='stage_e'&&in_array($definition['name'],$changeNames,true)))continue;
            $out=$rpc('tools/call',['name'=>$definition['name'],'arguments'=>[]]);
            if(($out->isError??false)!==true||!str_contains($out->content[0]->text??'','Social media tool is unavailable or not authorized'))exit(78);
            ++$denied;
        }
        if($denied!==($mode==='stage_e'?0:2))exit(78);
    }
    $stage='DATABASE_SCHEMA_AND_GRANTS';
    $schema=$db->getSchemaBuilder();
    if(!$schema->hasTable('users')||!$schema->hasTable('migrations'))exit(79);
    $tables=[];
    foreach($allowedMigrations as $path=>$h){
        $migration=basename($path,'.php');$table=substr($migration,strpos($migration,'create_')+7);
        $exists=$schema->hasTable($table);
        $rows=$db->table('migrations')->where('migration',$migration)->count();
        $tables[$table]=['exists'=>$exists,'ledger_rows'=>$rows,'count'=>$exists?$db->table($table)->count():null,
           'ddl'=>$exists?(array)$db->selectOne('SHOW CREATE TABLE '.$table):null];
    }
    $ledger=$db->table('migrations')->orderBy('id')->get(['id','migration','batch'])->all();
    $usersDDL=(array)$db->selectOne('SHOW CREATE TABLE users');
    $migrationDDL=(array)$db->selectOne('SHOW CREATE TABLE migrations');
    $grants=array_map(fn($r)=>array_values((array)$r)[0],$db->select('SHOW GRANTS FOR CURRENT_USER'));
    $schemaName=$db->getDatabaseName();
    $stage='HTTP_SIDE_EFFECT_CHECK';
    // BEGIN_HTTP_CHECK
    // Do not depend on PHPUnit (a development-only package).
    if($httpAttempts!==0||\Illuminate\Support\Facades\Http::recorded()->isNotEmpty())exit(48);
    // END_HTTP_CHECK
    $stage='REPORT_SERIALIZATION';
    echo json_encode(['database_identity_sha256'=>hash('sha256',$db->getDatabaseName()),
       'mcp_route'=>['action'=>$route->getActionName(),'middleware'=>$route->gatherMiddleware()],
       'resolved_middleware'=>$resolved,'global_middleware_classes'=>array_values(array_unique(array_map(fn($m)=>explode(':',$m,2)[0],$global))),
       'auth_source_candidates'=>$authCandidates,'sources'=>$sources,'definitions'=>$defs,'listed'=>$listed,
       'native_routes'=>$nativeRoutes,'approval_routes'=>$approvalRoutes,'tables'=>$tables,'ledger'=>$ledger,
       'expected_stage_a'=>$expected,'expected_stage_b'=>$draftExpected,'expected_stage_c'=>$previewExpected,'expected_stage_d'=>$scheduleExpected,'expected_stage_e'=>$changeExpected,'change_acceptance'=>$changeAcceptance,'schedule_acceptance'=>$scheduleAcceptance,'draft_acceptance'=>$draftAcceptance,'preview_acceptance'=>$previewAcceptance,'approval_acceptance'=>$approvalAcceptance,'read_grant_list'=>$readGrantList,'read_acceptance'=>$readAcceptance,'disabled_denied'=>$denied,
       'users_ddl'=>$usersDDL,'migration_ddl'=>$migrationDDL,'grants'=>$grants,'schema_name'=>$schemaName],JSON_THROW_ON_ERROR);
}catch(\Throwable $e){
    // Never output exception messages, trace, arguments, request data or SQL.
    // Report only stage, exception class, vetted class subject and numeric line.
    $safeClass=function($value){
        return is_string($value)&&preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]{0,199}$/D',$value)?$value:'REDACTED';
    };
    echo json_encode(['exception_diagnostic'=>[
        'stage'=>$stage,'type'=>$safeClass(get_class($e)),
        'subject'=>$subject===null?'NONE':$safeClass($subject),
        'line'=>$e->getLine()
    ]],JSON_THROW_ON_ERROR);
    exit(49);
}
