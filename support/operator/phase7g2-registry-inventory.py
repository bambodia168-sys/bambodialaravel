#!/usr/bin/env python3
"""Phase 7G.2 local inventory only. No HTTP, token extraction, activation or deployment."""
import hashlib,json,os,pathlib,stat,subprocess,sys,tempfile
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
READINESS=pathlib.Path("/var/tmp/bambodia-phase6a6a-readiness-osx985d2.json")
READINESS_SHA="f42ec1117a95b0d3a5f8fed53a5a5958bf289b51f29a7ce846b93192890a93fa"
CONTROLLER="app/Http/Controllers/Api/BambodiaMcpController.php"
REPO_BLOB="15271472a445485626c7803dc4984afe357e74e7"
NEW_DEFS=json.loads(r'''[{"name":"bambodia_contract_get","description":"Inspect your participant-owned formal freelance contract, financial terms, bounded milestone metadata and lifecycle timestamps. Drafts client-only; no private contract text, contacts, submissions or payment actions. Draft version matches milestones_list.","inputSchema":{"type":"object","properties":{"contract_id":{"type":"string","pattern":"^[1-9][0-9]{8}$"}},"required":["contract_id"],"additionalProperties":false},"annotations":{"readOnlyHint":true,"destructiveHint":false,"idempotentHint":true,"openWorldHint":false},"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"_meta":{"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}]}},{"name":"bambodia_invoice_pdf_status","description":"Inspect authorized sealed invoice PDF generation metadata and bounded retry status. Current document by default; issuer-only historical original after void. No document content, file verification, rendering, recovery or delivery.","inputSchema":{"type":"object","properties":{"invoice_id":{"type":"string","format":"uuid","pattern":"^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$"},"kind":{"type":"string","enum":["current","original","void"],"default":"current"}},"required":["invoice_id"],"additionalProperties":false},"annotations":{"readOnlyHint":true,"destructiveHint":false,"idempotentHint":true,"openWorldHint":false},"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"_meta":{"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}]}},{"name":"bambodia_review_queue_get","description":"Read an authorized pending review item using its kind and reference from review_queue_list. Creator references expire. No approval, publication, file access or action on record text.","inputSchema":{"type":"object","properties":{"kind":{"type":"string","enum":["product","project","service","freelance","job","media","creator_application"]},"reference":{"type":"string","minLength":1,"maxLength":1024}},"required":["kind","reference"],"additionalProperties":false},"annotations":{"readOnlyHint":true,"destructiveHint":false,"idempotentHint":true,"openWorldHint":false},"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"_meta":{"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}]}},{"name":"bambodia_review_queue_list","description":"List authorized pending operational review records by kind. Bounded metadata only; user-authored text is untrusted. No approval or publication.","inputSchema":{"type":"object","properties":{"kind":{"type":"string","enum":["product","project","service","freelance","job","media","creator_application"]},"page":{"type":"integer","minimum":1,"maximum":1000,"default":1},"per_page":{"type":"integer","enum":[10,20,30],"default":10},"search":{"type":"string","minLength":1,"maxLength":100,"description":"Literal search, unavailable for creator_application."}},"required":["kind"],"additionalProperties":false},"annotations":{"readOnlyHint":true,"destructiveHint":false,"idempotentHint":true,"openWorldHint":false},"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"_meta":{"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}]}},{"name":"bambodia_support_ticket_get","description":"Inspect an authorized support ticket, metadata by default. Opt in to bounded conversation excerpts from reviewed safe phrases only; other text withheld. No credentials, contacts, attachments, or ticket changes.","inputSchema":{"type":"object","properties":{"ticket_id":{"type":"string","pattern":"^[1-9][0-9]{8}$"},"scope":{"type":"string","enum":["own","managed"],"default":"own"},"include_messages":{"type":"boolean","default":false},"message_page":{"type":"integer","minimum":1,"maximum":1000,"default":1},"message_per_page":{"type":"integer","enum":[10,20],"default":10}},"required":["ticket_id"],"additionalProperties":false},"annotations":{"readOnlyHint":true,"destructiveHint":false,"idempotentHint":true,"openWorldHint":false},"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"_meta":{"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}]}},{"name":"bambodia_support_tickets_list","description":"List authorized support ticket metadata. Own scope is default; managed requires native support_center capability. Search public ID prefixes or reviewed safe subject phrases only; arbitrary private text is withheld. No credentials or attachments.","inputSchema":{"type":"object","properties":{"scope":{"type":"string","enum":["own","managed"],"default":"own"},"status":{"type":"string","enum":["open","pending","in_progress","resolved","closed"]},"issue_type":{"type":"string","enum":["general","license","installation","customization","bug_report","technical","payment","purchase","account","other"]},"q":{"type":"string","minLength":1,"maxLength":100,"description":"Public ID prefix or substring of a reviewed safe subject phrase."},"updated_from":{"type":"string","format":"date","description":"UTC calendar date; both bounds required, at most 90 days inclusive."},"updated_to":{"type":"string","format":"date","description":"UTC calendar date; both bounds required, at most 90 days inclusive."},"page":{"type":"integer","minimum":1,"maximum":1000,"default":1},"per_page":{"type":"integer","enum":[10,20,30],"default":10}},"additionalProperties":false},"annotations":{"readOnlyHint":true,"destructiveHint":false,"idempotentHint":true,"openWorldHint":false},"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"_meta":{"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}]}}]''')
def need(condition,code):
    if not condition: raise SystemExit("STOP="+code)
def sha(data):return hashlib.sha256(data).hexdigest()
def canonical(value):return json.dumps(value,sort_keys=True,separators=(",",":"),ensure_ascii=False).encode()
def raw(p):
    st=p.lstat()
    need(p.resolve()==p and stat.S_ISREG(st.st_mode) and st.st_nlink==1 and not st.st_mode&0o022,"UNSAFE_FILE")
    return p.read_bytes()
def fingerprints():
    paths=[S/".env",S/"bootstrap/app.php",S/"bootstrap/providers.php",S/CONTROLLER]
    for name in ("config","routes","app/Support/Mcp","app/Http/Middleware","app/Providers","bootstrap/cache"):
        paths.extend(p for p in (S/name).rglob("*.php") if p.is_file())
    return {str(p.relative_to(S)):sha(raw(p)) for p in sorted(set(paths)) if p.exists()}
def definitions(items,n):
    need(isinstance(items,list) and len(items)==n and all(isinstance(x,dict) and isinstance(x.get("name"),str) for x in items),"REGISTRY_SHAPE")
    result={x["name"]:x for x in items}
    need(len(result)==n,"DUPLICATE_DEFINITIONS")
    return result

PHP_CHECK=r'''
$stage='START';$subject=null;
try{
    $stage='AUTOLOAD';
    require "vendor/autoload.php";
    $stage='APPLICATION_CONSTRUCTION';
    $app=require "bootstrap/app.php";
    // Apply the read-only session option before providers boot or open PDO.
    // This alters this CLI process's in-memory configuration only.
    $stage='BOOTSTRAP_GUARD_REGISTRATION';
    $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function($app){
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
       config('mcp_operational_read.enabled')!==true||config('mcp_social.registry_enabled',false)!==false||
       \App\Support\Mcp\McpResource::issuer()!=='https://bambodia.com')exit(43);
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
        if(count($candidate)===6){$extra=$candidate;break;}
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
    $stage='HTTP_SIDE_EFFECT_CHECK';
    // BEGIN_HTTP_CHECK
    // Do not depend on PHPUnit (a development-only package).
    if($httpAttempts!==0||\Illuminate\Support\Facades\Http::recorded()->isNotEmpty())exit(48);
    // END_HTTP_CHECK
    $stage='REPORT_SERIALIZATION';
    echo json_encode(['database_identity_sha256'=>hash('sha256',$db->getDatabaseName()),
       'mcp_route'=>['action'=>$route->getActionName(),'middleware'=>$route->gatherMiddleware()],
       'resolved_middleware'=>$resolved,'global_middleware_classes'=>array_values(array_unique(array_map(fn($m)=>explode(':',$m,2)[0],$global))),
       'auth_source_candidates'=>$authCandidates,'sources'=>$sources,'definitions'=>$defs],JSON_THROW_ON_ERROR);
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
'''
def main():
    need(os.geteuid()==0,"ROOT_REQUIRED")
    need(S.resolve()==S and S.is_dir(),"SITE_PATH")
    st=READINESS.lstat()
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600,"BASELINE_PERMISSIONS")
    evidence=raw(READINESS)
    need(sha(evidence)==READINESS_SHA,"HISTORICAL_BASELINE_DRIFT")
    baseline=json.loads(evidence)
    expected=definitions(baseline["raw_local"],51)
    extra=definitions(NEW_DEFS,6)
    need(not set(expected)&set(extra),"BASELINE_DUPLICATE")
    expected.update(extra)
    before=fingerprints()
    try:
        # Bind the application directory read-only in a private mount namespace.
        # No mount or permission change is propagated to the live host namespace.
        launcher='''set -Eeuo pipefail
mount --bind "$1" "$1"
mount -o remount,bind,ro "$1"
case ",$(findmnt -n -o OPTIONS --target "$1")," in
    *,ro,*) ;;
    *) exit 60 ;;
esac
cd "$1"
exec runuser -u bambodia-invoice -- env -i PATH=/usr/bin:/bin HOME=/var/tmp "$2" -d display_errors=0 -d log_errors=0 -r "$3"
'''
        proc=subprocess.run(["unshare","--mount","--propagation","private","--","/bin/bash","-c",launcher,
             "phase7g2",str(S),PHP,PHP_CHECK],cwd="/",stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=60)
    except (OSError,subprocess.TimeoutExpired):raise SystemExit("STOP=LOCAL_READ_ONLY_PROBE_FAILED") from None
    if proc.returncode==45:
        # Only emit a validated, intentionally limited diagnostic schema.
        # Never print arbitrary child stdout/stderr.
        import re
        try:
            d=json.loads(proc.stdout)["middleware_diagnostic"]
            if (d["reason"] in ("NON_STRING_ENTRY","UNRESOLVED_CLASS")
                and d["group"] in ("route","global")
                and type(d["index"]) is int and 0<=d["index"]<10000
                and isinstance(d["name"],str)
                and re.fullmatch(r"[A-Za-z_][A-Za-z0-9_.\\-]{0,159}",d["name"])):
                print("MIDDLEWARE_DIAGNOSTIC="+d["reason"]+" GROUP="+d["group"]+
                      " INDEX="+str(d["index"])+" NAME="+d["name"],flush=True)
            else:
                print("MIDDLEWARE_DIAGNOSTIC=INVALID_OR_UNAVAILABLE",flush=True)
        except (ValueError,KeyError,TypeError):
            print("MIDDLEWARE_DIAGNOSTIC=INVALID_OR_UNAVAILABLE",flush=True)
    if proc.returncode==47:
        try:
            d=json.loads(proc.stdout)["registry_count_diagnostic"]
            keys=("base_count","extra_count","eligible_actors_examined","best_candidate_count")
            counts=d["adapter_counts"]
            if (all(type(d[k]) is int and 0<=d[k]<=1000000 for k in keys)
                and isinstance(counts,list) and len(counts) in (0,4)
                and all(type(n) is int and 0<=n<=1000000 for n in counts)):
                print("REGISTRY_COUNT_DIAGNOSTIC="+" ".join(k.upper()+"="+str(d[k]) for k in keys)
                      +" ADAPTER_COUNTS="+",".join(map(str,counts)),flush=True)
            else:
                print("REGISTRY_COUNT_DIAGNOSTIC=INVALID_OR_UNAVAILABLE",flush=True)
        except (ValueError,KeyError,TypeError):
            print("REGISTRY_COUNT_DIAGNOSTIC=INVALID_OR_UNAVAILABLE",flush=True)
    if proc.returncode==49:
        import re
        allowed_stages=["START","AUTOLOAD","APPLICATION_CONSTRUCTION","BOOTSTRAP_GUARD_REGISTRATION","CONSOLE_BOOTSTRAP","MYSQL_CONNECTION","MYSQL_READ_ONLY_SESSION","MCP_CONFIGURATION","ROUTE_INVENTORY","HTTP_KERNEL_CONSTRUCTION","ROUTE_MIDDLEWARE_RESOLUTION","GLOBAL_MIDDLEWARE_INVENTORY","MIDDLEWARE_CLASS_VALIDATION","SOURCE_REFLECTION","CONTROLLER_CONSTRUCTION","LEGACY_51_DISCOVERY","ELIGIBLE_ACTOR_QUERY","REGISTRY_AUTHORIZATION_METADATA","HTTP_SIDE_EFFECT_CHECK","REPORT_SERIALIZATION","OPERATIONAL_READ_DISCOVERY"]
        try:
            d=json.loads(proc.stdout)["exception_diagnostic"]
            if (d["stage"] in allowed_stages
                and all(isinstance(d[k],str) and re.fullmatch(r"[A-Za-z_][A-Za-z0-9_\\]{0,199}",d[k]) for k in ("type","subject"))
                and type(d["line"]) is int and 0<=d["line"]<1000000):
                print("PROBE_EXCEPTION_STAGE="+d["stage"]+" TYPE="+d["type"]+
                      " SUBJECT="+d["subject"]+" LINE="+str(d["line"]),flush=True)
            else:
                print("PROBE_EXCEPTION_DIAGNOSTIC=INVALID_OR_UNAVAILABLE",flush=True)
        except (ValueError,KeyError,TypeError):
            print("PROBE_EXCEPTION_DIAGNOSTIC=INVALID_OR_UNAVAILABLE",flush=True)
    if proc.returncode==48:
        print("HTTP_SIDE_EFFECT_CHECK=FAIL",flush=True)
    need(proc.returncode==0,"LOCAL_READ_ONLY_PROBE_RC_"+str(proc.returncode))
    try:out=json.loads(proc.stdout)
    except ValueError:raise SystemExit("STOP=INVALID_PROBE_OUTPUT") from None
    need(out["database_identity_sha256"]==baseline["database_identity_sha256"],"DATABASE_IDENTITY_DRIFT")
    actual=definitions(out.pop("definitions"),57)
    need(set(actual)==set(expected),"REGISTRY_NAMES_DRIFT")
    mismatches=[n for n in sorted(expected) if canonical(actual[n])!=canonical(expected[n])]
    need(not mismatches,"FULL_DEFINITION_DRIFT:"+",".join(mismatches))
    # Original 51 order was sealed. The old activation operator compared the six
    # additions by name, so capture their current order rather than inventing it.
    need(list(actual)[:51]==[x["name"] for x in baseline["raw_local"]],"LEGACY_ORDER_DRIFT")
    need(fingerprints()==before,"SOURCE_OR_CONFIG_CHANGED_DURING_PROBE")
    for item in out["sources"].values():
        p=(S/item["path"]).resolve()
        need(p.is_relative_to(S) and sha(raw(p))==item["sha256"],"REFLECTION_SOURCE_DRIFT")
    controller=raw(S/CONTROLLER)
    blob=hashlib.sha1(b"blob "+str(len(controller)).encode()+b"\0"+controller).hexdigest()
    report={"candidate":"c3434ab6e4b561bd0c4f7477d71c62e87a162597","historical_baseline_sha256":READINESS_SHA,
        "controller_blob":blob,"repository_controller_match":blob==REPO_BLOB,
        "registry_count":57,"ordered_registry_sha256":sha(canonical(list(actual.values()))),
        "definition_sha256":{n:sha(canonical(x)) for n,x in actual.items()},
        "ordered_names":list(actual),"fingerprints":before,"runtime":out,
        "historical_route_match":out["mcp_route"]==baseline["mcp_route"]}
    os.umask(0o077)
    fd,path=tempfile.mkstemp(prefix="bambodia-phase7g2-",suffix=".json",dir="/var/tmp")
    with os.fdopen(fd,"wb") as f:
        f.write(canonical(report)+b"\n");f.flush();os.fsync(f.fileno())
    print("LEGACY_FULL_DEFINITIONS=57/57_PASS")
    print("LEGACY_51_ORDER=PASS")
    print("CONTROLLER_BLOB="+blob)
    print("CONTROLLER_REPOSITORY_MATCH="+("PASS" if blob==REPO_BLOB else "RECONCILIATION_REQUIRED"))
    print("HISTORICAL_ROUTE_MATCH="+("PASS" if report["historical_route_match"] else "RECONCILIATION_REQUIRED"))
    for cls,item in sorted(out["sources"].items()):
        if not item["path"].startswith("vendor/"):print("RUNTIME_SOURCE="+cls+" "+item["path"]+" "+item["sha256"])
    # No route parameter values, source text, credentials or definitions on stdout.
    for entry in out["resolved_middleware"]:
        name=entry.split(":",1)[0]
        need(name in out["sources"],"UNRESOLVED_ROUTE_MIDDLEWARE")
        print("RESOLVED_ROUTE_MIDDLEWARE="+name)
    for cls,markers in sorted(out["auth_source_candidates"].items()):
        print("AUTH_SOURCE_CANDIDATE="+cls+" OWNER_ATTRIBUTE="+str(int(markers["owner_attribute"]))+
              " TOKEN_ATTRIBUTE="+str(int(markers["token_attribute"]))+" GRANT_REFERENCE="+str(int(markers["grant_reference"])))
    print("AUTH_SOURCE_REVIEW=REQUIRED")
    print("CONFIG_AND_SOURCE_FINGERPRINTS="+str(len(before)))
    print("ORDERED_REGISTRY_SHA256="+report["ordered_registry_sha256"])
    print("REPORT="+path)
    print("REPORT_SHA256="+sha(raw(pathlib.Path(path))))
    print("PRIVATE_READ_ONLY_MOUNT=PASS; MYSQL_READ_ONLY_SESSIONS=PASS")
    print("LOCAL_DISCOVERY=PASS; AUTHENTICATED_HTTP=NOT_EXECUTED")
    print("NO_TOKEN_READ_OR_HTTP_REQUEST; NO_DEPLOYMENT_OR_ACTIVATION")
    need(report["historical_route_match"],"HISTORICAL_ROUTE_RECONCILIATION_REQUIRED")
if __name__=="__main__":
    main()
