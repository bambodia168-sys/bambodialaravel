#!/usr/bin/python3
"""Readiness and separately authorized gate-OFF installation; no activation."""
import argparse,fcntl,getpass,hashlib,json,os,pathlib,pwd,re,signal,stat,subprocess,tempfile
os.umask(0o077)
P=pathlib.Path("/var/tmp/bambodia-phase6a6-preparation-01jll16o")
SEAL="f9af23e48a111dce493b1fa9f83dca83eccd0befbca4f635f6dbe12fded9abe8"
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
REC=pathlib.Path("/var/backups/bambodia-phase5c5c-767kzbyo")
RECSEAL="65d4e3e48b9d7c6379803025389832f089d9b76bf2f98fa84b8f28ede6f7cca4"
ENVHASH="c5228ddf4ad1e07ddf05e4403975b0e5c7372c4ac8a431181ce02f9c27f516bf"
SCHEMA={"users":"id role account_status","marketplace_listings":"id public_id type status title description created_at updated_at","marketplace_jobs":"id public_id status title description created_at updated_at","media_assets":"id public_id original_name review_status mime_type bytes width height alt_text rights_basis created_at updated_at","creator_applications":"id status specialization experience created_at updated_at","support_tickets":"id public_id user_id subject status issue_type context_type assigned_to created_at updated_at deleted_at","support_messages":"id support_ticket_id user_id body created_at","freelance_contracts":"id public_id client_id freelancer_id job_proposal_id status currency agreed_budget title scope terms terms_sha256 created_at updated_at offered_at accepted_at completed_at cancelled_at freelancer_completed_at","contract_milestones":"id freelance_contract_id sequence title description amount due_on status accepted_at updated_at","marketplace_invoices":"id public_id marketplace_order_id issuer_id recipient_id status invoice_number issued_at voided_at","marketplace_orders":"id seller_id buyer_id public_reference","marketplace_invoice_number_reservations":"id marketplace_invoice_id invoice_number","marketplace_invoice_snapshots":"id marketplace_invoice_id issuer_id recipient_id schema_version payload payload_sha256","marketplace_invoice_voids":"id marketplace_invoice_id actor_id voided_at","marketplace_invoice_outbox":"id marketplace_invoice_id kind state attempts available_at completed_at last_error_code","marketplace_invoice_documents":"id marketplace_invoice_id kind template_version byte_size content_sha256 generated_at"}
INDEXES={"marketplace_listings":["public_id"],"marketplace_jobs":["public_id"],"media_assets":["public_id"],"support_tickets":["public_id","user_id"],"support_messages":["support_ticket_id"],"freelance_contracts":["public_id","client_id","freelancer_id"],"contract_milestones":["freelance_contract_id"],"marketplace_invoices":["public_id","marketplace_order_id"],"marketplace_invoice_number_reservations":["marketplace_invoice_id"],"marketplace_invoice_snapshots":["marketplace_invoice_id"],"marketplace_invoice_voids":["marketplace_invoice_id"],"marketplace_invoice_outbox":["marketplace_invoice_id"],"marketplace_invoice_documents":["marketplace_invoice_id"]}
EXPECTED=["bambodia_accounts_summary","bambodia_analytics","bambodia_categories","bambodia_content_metadata","bambodia_content_summary","bambodia_contract_milestone_create","bambodia_contract_milestone_delete","bambodia_contract_milestone_update","bambodia_contracts_list","bambodia_create_draft","bambodia_delete_draft","bambodia_draft_duplicate","bambodia_draft_media","bambodia_draft_preview","bambodia_draft_validate","bambodia_email_delivery_summary","bambodia_get","bambodia_invoice_document_get","bambodia_invoice_draft_create","bambodia_invoice_draft_discard","bambodia_invoice_draft_update","bambodia_invoice_get","bambodia_invoice_issue","bambodia_invoice_issue_preview","bambodia_invoice_source_preview","bambodia_invoice_void","bambodia_invoices_list","bambodia_invoices_summary","bambodia_license_get","bambodia_licenses_list","bambodia_list","bambodia_manage_site","bambodia_media_metadata","bambodia_media_search","bambodia_milestones_list","bambodia_notifications_summary","bambodia_order_get","bambodia_orders_list","bambodia_orders_summary","bambodia_overview","bambodia_receipt_get","bambodia_review_queue","bambodia_support_summary","bambodia_tracking_comment_create","bambodia_tracking_get","bambodia_tracking_list","bambodia_tracking_task_create","bambodia_tracking_task_update","bambodia_transactions_summary","bambodia_update_draft","bambodia_update_own_profile"]
WRITES=["bambodia_content_metadata","bambodia_contract_milestone_create","bambodia_contract_milestone_delete","bambodia_contract_milestone_update","bambodia_create_draft","bambodia_delete_draft","bambodia_draft_duplicate","bambodia_draft_media","bambodia_invoice_draft_create","bambodia_invoice_draft_discard","bambodia_invoice_draft_update","bambodia_invoice_issue","bambodia_invoice_void","bambodia_manage_site","bambodia_media_metadata","bambodia_tracking_comment_create","bambodia_tracking_task_create","bambodia_tracking_task_update","bambodia_update_draft","bambodia_update_own_profile"]
PHP_CHECK="\ntry {\n    require \"vendor/autoload.php\";\n    $app=require \"bootstrap/app.php\";\n    $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\n    if(!$app->environment('production') || $app->configurationIsCached())exit(40);\n    $in=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);\n    // Use only disposable in-memory request bookkeeping. Real DB session\n    // is explicitly READ ONLY; no OAuth grant/token creation or refresh.\n    config(['cache.default'=>'array','session.driver'=>'array','logging.default'=>'stderr']);\n    $db=\\Illuminate\\Support\\Facades\\DB::connection();\n    if($db->getDriverName()!=='mysql'||PHP_INT_SIZE<8)exit(41);\n    $pdo=$db->getPdo();$read=$db->getReadPdo();\n    foreach($pdo===$read?[$pdo]:[$pdo,$read] as $conn)$conn->exec('SET SESSION TRANSACTION READ ONLY');\n    if($db->selectOne('SELECT DATABASE() AS db')->db!==$db->getDatabaseName())exit(42);\n    $yes=['mcp.production_enabled','mcp.production_writes_enabled','commerce.enabled','invoices.enabled','invoices.draft_writes_enabled','mcp_contract_drafts.milestone_writes_enabled'];\n    foreach(['issuance_enabled','billing_identity_approved','numbering_reconciled','mcp_read_enabled','mcp_write_enabled','pdf_enabled','pdf_multilingual_enabled','pdf_worker_enabled','void_enabled'] as $k)$yes[]='invoice_lifecycle.'.$k;\n    $no=['invoice_lifecycle.native_issuance_enabled','invoice_lifecycle.pdf_recovery_enabled','invoice_lifecycle.delivery_worker_enabled','invoice_lifecycle.delivery_enabled'];\n    foreach($yes as $k)if(config($k)!==true){echo json_encode(['block'=>'FLAG_EXPECTED_ON:'.$k]);exit;}\n    foreach($no as $k)if(config($k)!==false){echo json_encode(['block'=>'FLAG_EXPECTED_OFF:'.$k]);exit;}\n    if(config('mcp_operational_read.enabled',false)!==false)exit(43);\n    if(\\App\\Support\\Mcp\\McpResource::issuer()!=='https://bambodia.com')exit(44);\n    $cols=$db->select('SELECT TABLE_NAME AS t,COLUMN_NAME AS c,DATA_TYPE AS dt,NUMERIC_SCALE AS ns FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()');\n    $index=$db->select('SELECT TABLE_NAME AS t,INDEX_NAME AS i,COLUMN_NAME AS c,SEQ_IN_INDEX AS s,NON_UNIQUE AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX');\n    $map=[];$first=[];$unique=[];\n    foreach($cols as $c)$map[$c->t][$c->c]=[$c->dt,$c->ns];\n    foreach($index as $i){if((int)$i->s===1)$first[$i->t][$i->c]=true;$unique[$i->t][$i->i][]=[(string)$i->c,(int)$i->n];}\n    $missing=[];$missingIndexes=[];\n    foreach($in['schema'] as $table=>$columns)foreach(explode(' ',$columns) as $c)if(!isset($map[$table][$c]))$missing[]=$table.'.'.$c;\n    foreach($in['indexes'] as $table=>$columns)foreach($columns as $c)if(!isset($first[$table][$c]))$missingIndexes[]=$table.'.'.$c;\n    $uniqueMissing=[];\n    foreach(['marketplace_listings','marketplace_jobs','media_assets','support_tickets','freelance_contracts','marketplace_invoices'] as $t){\n        $ok=false;foreach($unique[$t]??[] as $i)if($i===[['public_id',0]])$ok=true;\n        if(!$ok)$uniqueMissing[]=$t.'.public_id';\n    }\n    foreach([['freelance_contracts','agreed_budget'],['contract_milestones','amount']] as [$t,$c])if(($map[$t][$c][0]??null)!=='decimal'||(int)($map[$t][$c][1]??-1)!==2)$missing[]=$t.'.'.$c.':decimal_scale_2';\n    $routes=$app->make('router')->getRoutes();$native=[];$mcp=[];\n    foreach($routes as $r){$identity=strtolower($r->uri().' '.($r->getName()??'').' '.$r->getActionName());\n        if((str_contains($identity,'invoice')&&str_contains($identity,'void'))||preg_match('/@(voidReview|voidInvoice)$/D',$r->getActionName()))$native[]=$r->uri();\n        if($r->uri()==='mcp'&&in_array('POST',$r->methods(),true))$mcp[]=['action'=>$r->getActionName(),'middleware'=>$r->gatherMiddleware()];\n    }\n    if(count($native)!==0||count($mcp)!==1||$mcp[0]['action']!==\\App\\Http\\Controllers\\Api\\BambodiaMcpController::class.'@handle')exit(45);\n    $c=app(\\App\\Http\\Controllers\\Api\\BambodiaMcpController::class);\n    $defs=(new \\ReflectionMethod($c,'definitions'))->invoke($c,true);\n    $defs=(new \\ReflectionMethod($c,'authorizeDefinitions'))->invoke($c,$defs);\n    $raw=null;$auth='NOT_PROVIDED';\n    if(is_string($in['bearer'])&&$in['bearer']!==''){\n        $req=\\Illuminate\\Http\\Request::create('https://bambodia.com/mcp','POST',[],[],[],[\n            'HTTP_AUTHORIZATION'=>'Bearer '.$in['bearer'],'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json',\n            'REMOTE_ADDR'=>'127.0.0.1','HTTPS'=>'on','HTTP_HOST'=>'bambodia.com'],json_encode(['jsonrpc'=>'2.0','id'=>'phase6a6a','method'=>'tools/list','params'=>(object)[]],JSON_THROW_ON_ERROR));\n        $res=$app->make(\\Illuminate\\Contracts\\Http\\Kernel::class)->handle($req);\n        $body=json_decode($res->getContent(),true);\n        if($res->getStatusCode()===200&&($body['id']??null)==='phase6a6a'&&is_array($body['result']['tools']??null)){\n            $raw=$body['result']['tools'];$auth='PASS';\n        }else{$auth='REJECTED_OR_READ_ONLY_BLOCKED';}\n    }\n    echo json_encode(['database_identity_sha256'=>hash('sha256',$db->getDatabaseName()),'missing_columns'=>$missing,'missing_leading_indexes'=>$missingIndexes,'missing_unique_public_ids'=>$uniqueMissing,'native_void_routes'=>count($native),'mcp_route'=>$mcp[0],'flags'=>'PASS','local_definitions'=>$defs,'authenticated_definitions'=>$raw,'authenticated'=>$auth],JSON_THROW_ON_ERROR);\n}catch(\\Throwable $e){exit(49);}\n"

def need(ok,code):
    if not ok: raise SystemExit(code)
def sha(raw):return hashlib.sha256(raw).hexdigest()
def blob(raw):return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def safe(p):
    st=p.lstat()
    need(p.resolve()==p and stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"UNSAFE_FILE="+str(p))
    return st
def read(p):
    safe(p);return p.read_bytes()
def run(args,code,inp=None,timeout=40,cwd=None):
    try:
        r=subprocess.run(args,input=inp,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout,cwd=cwd)
    except (OSError,subprocess.TimeoutExpired):raise SystemExit(code) from None
    need(r.returncode==0,code+"_RC="+str(r.returncode))
    return r.stdout
def prop(unit,key):return run(["systemctl","show",unit,"-p",key,"--value"],"SYSTEMD_"+key).decode().strip()
def verify_private(root,filename,digest):
    need(root.resolve()==root and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,"PRIVATE_ROOT_DRIFT")
    seal=read(root/filename);need(sha(seal)==digest,"PACKAGE_SEAL_DRIFT")
    entries=json.loads(seal)
    for rel,h in entries.items():
        q=pathlib.PurePosixPath(rel)
        need(not q.is_absolute() and ".." not in q.parts and sha(read(root/rel))==h,"SEALED_MEMBER_DRIFT="+rel)
    return entries
def package(installed=False):
    entries=verify_private(P,"package-sha256.json",SEAL)
    m=json.loads(read(P/"release-manifest.json"));rb=json.loads(read(P/"rollback-plan.json"))
    need(m["candidate"]=="2803b8c2f565bef8898fd5eccb69a564eb2ca766" and m["reference_root"]==str(S) and m["counts"]=={"replace":2,"add":9,"total":11},"PACKAGE_MANIFEST_DRIFT")
    expected={"release-manifest.json","rollback-plan.json"}|{"candidate/"+f["path"] for f in m["files"]}|{"rollback/"+f["path"] for f in m["files"] if f["before"]}
    need(set(entries)==expected,"PACKAGE_MEMBER_SET_DRIFT")
    need({q.relative_to(P).as_posix() for q in P.rglob("*") if q.is_file() or q.is_symlink()}==expected|{"package-sha256.json"},"UNEXPECTED_PACKAGE_MEMBER")
    need(sha(read(S/".env"))==ENVHASH and not os.path.lexists(S/"bootstrap/cache/config.php"),"ENV_OR_CACHE_DRIFT")
    for rel,h in m["unchanged_dependency_pins"].items():need(blob(read(S/rel))==h,"DEPENDENCY_DRIFT="+rel)
    for f in m["files"]:
        rel=f["path"];p=S/rel
        need(p.parent.resolve()==p.parent and p.parent.is_dir(),"DESTINATION_PARENT_DRIFT="+rel)
        need(blob(read(P/"candidate"/rel))==f["after"],"CANDIDATE_DRIFT="+rel)
        if f["before"]:
            need(blob(read(P/"rollback"/rel))==f["before"],"ROLLBACK_SOURCE_DRIFT="+rel)
            st=safe(p);meta=rb["replace"][rel]
            need((st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))==(meta["uid"],meta["gid"],meta["mode"]) and not os.listxattr(p,follow_symlinks=False),"DESTINATION_METADATA_DRIFT="+rel)
            need(blob(read(p))==(f["after"] if installed else f["before"]),"LIVE_SOURCE_DRIFT="+rel)
        else:
            need(blob(read(p))==f["after"] if installed else not os.path.lexists(p),"NEW_PATH_DRIFT="+rel)
    verify_private(REC,"rollback-sha256.json",RECSEAL)
    prior=json.loads(read(REC/"activation-state.json"))
    need(prior["candidate_sha256"]==ENVHASH,"ACCEPTED_ENV_HISTORY_DRIFT")
    for p,h in prior["unchanged"].items():need(sha(read(pathlib.Path(p)))==h,"PROTECTED_RUNTIME_DRIFT="+p)
    return m,rb,prior
def infrastructure():
    fpm="bambodia-php-fpm.service";gw="bambodia-http-gateway.service"
    for u in (fpm,gw,"bambodia-invoice-renderer.service","bambodia-invoice-worker.timer"):
        need(prop(u,"ActiveState")=="active","INACTIVE_SERVICE="+u)
    user=pwd.getpwnam("bambodia-invoice");need((user.pw_uid,user.pw_gid)==(62000,62000),"APP_IDENTITY_DRIFT")
    pid=int(prop(fpm,"MainPID"));need(pid>1,"FPM_MASTER_MISSING")
    exe=os.readlink("/proc/"+str(pid)+"/exe")
    need(exe.startswith("/www/server/php/85/") and "php-fpm" in exe and not exe.endswith(" (deleted)"),"FPM_EXECUTABLE_DRIFT")
    cmd=pathlib.Path("/proc",str(pid),"cmdline").read_bytes().replace(b"\0",b" ")
    need(b"/etc/bambodia/php-fpm.conf" in cmd,"FPM_MASTER_CONFIG_NOT_CONFIRMED")
    children=pathlib.Path("/proc",str(pid),"task",str(pid),"children").read_text().split()
    identities=[]
    for child in children:
        try:
            status=pathlib.Path("/proc",child,"status").read_text()
            uid=re.search(r"(?m)^Uid:\s+(\d+)\s+(\d+)",status)
            gid=re.search(r"(?m)^Gid:\s+(\d+)\s+(\d+)",status)
            if uid and gid:identities.append((int(uid[2]),int(gid[2])))
        except FileNotFoundError:pass
    need(not identities or all(x==(62000,62000) for x in identities),"FPM_WORKER_IDENTITY_DRIFT")
    nginx=run(["/www/server/nginx/sbin/nginx","-T"],"NGINX_CONFIG_TEST").decode(errors="replace")
    vhost="/www/server/panel/vhost/nginx/bambodia.com.conf"
    need(("# configuration file "+vhost+":") in nginx and re.search(r"server_name\s+[^;]*\bbambodia\.com\b",nginx),"NGINX_VHOST_NOT_CONFIRMED")
    # No arbitrary phpinfo endpoint. Review current FPM config/INI (not a
    # direct inspection of shared OPcache memory in running FPM workers).
    conf=read(pathlib.Path("/etc/bambodia/php-fpm.conf")).decode(errors="replace")
    need(re.search(r"(?m)^\s*user\s*=\s*bambodia-invoice\s*(?:;.*)?$",conf) and re.search(r"(?m)^\s*group\s*=\s*bambodia-invoice\s*(?:;.*)?$",conf),"FPM_POOL_CONFIG_REVIEW_REQUIRED")
    need(not re.search(r"(?m)^\s*include\s*=",conf),"FPM_INCLUDE_REVIEW_REQUIRED")
    ini=run([exe,"-i"],"FPM_INI_REPORT",timeout=40).decode(errors="replace")
    values={}
    for key in ("opcache.enable","opcache.validate_timestamps","opcache.revalidate_freq"):
        mm=re.search(r"(?m)^"+re.escape(key)+r"\s*=>\s*([^=\r\n]+?)\s*=>",ini)
        val=mm[1].strip() if mm else None
        over=re.findall(r"(?m)^\s*php_(?:admin_)?(?:value|flag)\["+re.escape(key)+r"\]\s*=\s*([^;\r\n]+)",conf)
        need(len(over)<=1,"OPCACHE_POOL_OVERRIDE_AMBIGUOUS")
        if over:val=over[0].strip()
        values[key]=val
    off=("0","off","false","no");on=("1","on","true","yes")
    enabled=str(values["opcache.enable"]).lower();validate=str(values["opcache.validate_timestamps"]).lower()
    need(enabled in off+on and (enabled in off or validate in on),"OPCACHE_RELOAD_REVIEW_REQUIRED")
    if enabled in on:need(str(values["opcache.revalidate_freq"]).isdigit(),"OPCACHE_REVALIDATE_FREQ_UNKNOWN")
    # Origin TLS probe intentionally bypasses certificate validation only for
    # loopback routing. Public HTTPS certificate check is separate.
    for path in ("/.well-known/oauth-authorization-server","/.well-known/oauth-protected-resource"):
        raw=run(["curl","-q","--noproxy","*","-kfSs","--max-time","20","--resolve","bambodia.com:443:127.0.0.1","https://bambodia.com"+path],"ORIGIN_DISCOVERY")
        body=json.loads(raw)
        if path.endswith("authorization-server"):need(body.get("issuer")=="https://bambodia.com","ORIGIN_ISSUER_DRIFT")
        else:need(body.get("resource")=="https://bambodia.com/mcp","ORIGIN_RESOURCE_DRIFT")
    print("NGINX_CONFIG_AND_ORIGIN_DISCOVERY=PASS",flush=True)
    print("DEDICATED_FPM_CONFIG_AND_IDENTITY=PASS",flush=True)
    print("FPM_OBSERVED_WORKERS="+str(len(identities)),flush=True)
    print("OPCACHE_CONFIG="+json.dumps(values,sort_keys=True),flush=True)
    return {"opcache":values,"observed_workers":len(identities),"fpm_pid":pid,"origin_discovery":True}
def norm(defs):
    need(isinstance(defs,list) and len(defs)==51 and all(isinstance(x,dict) and isinstance(x.get("name"),str) for x in defs),"RAW_REGISTRY_COUNT_OR_SHAPE")
    result={x["name"]:x for x in defs};need(sorted(result)==EXPECTED,"RAW_REGISTRY_NAME_DRIFT")
    for n,x in result.items():
        scopes=["mcp:use","mcp.write"] if n in WRITES else ["mcp:use"]
        need(x.get("securitySchemes")==[{"type":"oauth2","scopes":scopes}] and x.get("_meta",{}).get("securitySchemes")==x["securitySchemes"],"RAW_SECURITY_DRIFT="+n)
    return result
def app_report(bearer,prior):
    payload=json.dumps({"schema":SCHEMA,"indexes":INDEXES,"bearer":bearer}).encode()
    raw=run(["runuser","-u","bambodia-invoice","--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",PHP,"-d","display_errors=0","-r",PHP_CHECK],"READ_ONLY_APP_REPORT",inp=payload,timeout=60,cwd=S)
    data=json.loads(raw)
    need("block" not in data,data.get("block","EFFECTIVE_FLAGS_DRIFT"))
    need(data["database_identity_sha256"]==prior["database_identity_sha256"],"DATABASE_IDENTITY_DRIFT")
    for field in ("missing_columns","missing_leading_indexes","missing_unique_public_ids"):
        if data[field]:print(field.upper()+"="+",".join(data[field]),flush=True)
    need(not any(data[x] for x in ("missing_columns","missing_leading_indexes","missing_unique_public_ids")),"SCHEMA_OR_INDEX_REVIEW_REQUIRED")
    local=norm(data["local_definitions"])
    print("REQUIRED_SCHEMA_AND_INDEXES=PASS",flush=True)
    print("EFFECTIVE_EXISTING_FLAGS_AND_NATIVE_VOID_ROUTES=PASS",flush=True)
    print("RAW_LOCAL_51_DEFINITIONS=PASS",flush=True)
    if data["authenticated"]=="PASS":
        need(norm(data["authenticated_definitions"])==local,"AUTHENTICATED_RAW_DEFINITION_DRIFT")
        print("AUTHENTICATED_RAW_51_IN_PROCESS_READ_ONLY=PASS",flush=True)
    else:print("AUTHENTICATED_RAW_51="+data["authenticated"],flush=True)
    return data
def atomic(p,data,uid,gid,mode,mtime=None):
    fd,tmp=tempfile.mkstemp(prefix=".phase6a6-",dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data);os.fchown(f.fileno(),uid,gid);os.fchmod(f.fileno(),mode)
            if mtime is not None:os.utime(f.fileno(),ns=(mtime,mtime))
            f.flush();os.fsync(f.fileno())
        os.replace(tmp,p)
        d=os.open(p.parent,os.O_DIRECTORY)
        try:os.fsync(d)
        finally:os.close(d)
    finally:
        if os.path.lexists(tmp):os.unlink(tmp)
def capture(m,infra,data):
    record={"package":str(P),"seal":SEAL,"candidate":m["candidate"],"infrastructure":infra,"raw_local":data["local_definitions"],"authenticated_raw":data["authenticated_definitions"],"authenticated":data["authenticated"],"mcp_route":data["mcp_route"],"database_identity_sha256":data["database_identity_sha256"],"decision":"READY_FOR_EXPLICIT_GATE_OFF_INSTALL_REVIEW" if data["authenticated"]=="PASS" else "AUTHENTICATED_BASELINE_PENDING","deployment_authorized":False}
    fd,path=tempfile.mkstemp(prefix="bambodia-phase6a6a-readiness-",suffix=".json",dir="/var/tmp")
    with os.fdopen(fd,"wb") as f:f.write((json.dumps(record,indent=2,sort_keys=True)+"\n").encode())
    print("READINESS_RECORD="+path,flush=True);print("READINESS_RECORD_SHA256="+sha(read(pathlib.Path(path))),flush=True)
    print("READINESS_DECISION="+record["decision"],flush=True)
def install(args,m,rb,prior,infra,data):
    need(args.authorize_install=="INSTALL_11_FILES_GATE_OFF_ONLY" and args.readiness and args.readiness_sha256,"EXPLICIT_INSTALL_AUTHORIZATION_REQUIRED")
    p=pathlib.Path(args.readiness)
    need(p.parent==pathlib.Path("/var/tmp") and p.name.startswith("bambodia-phase6a6a-readiness-") and sha(read(p))==args.readiness_sha256,"READINESS_RECORD_DRIFT")
    r=json.loads(read(p))
    need(r["decision"]=="READY_FOR_EXPLICIT_GATE_OFF_INSTALL_REVIEW" and r["seal"]==SEAL and r["candidate"]==m["candidate"] and data["authenticated"]=="PASS","READINESS_NOT_ACCEPTED")
    need(norm(r["authenticated_raw"])==norm(data["authenticated_definitions"]) and r["mcp_route"]==data["mcp_route"] and r["database_identity_sha256"]==data["database_identity_sha256"],"PREINSTALL_RUNTIME_DRIFT")
    cp="app/Http/Controllers/Api/BambodiaMcpController.php"
    ordered=sorted(m["files"],key=lambda f: 2 if f["path"]==cp else 1 if f["before"] else 0)
    changed=[]
    def interrupt(*_):raise RuntimeError("INSTALL_INTERRUPTED")
    signal.signal(signal.SIGTERM,interrupt);signal.signal(signal.SIGINT,interrupt)
    try:
        for f in ordered:
            rel=f["path"];p=S/rel;raw=read(P/"candidate"/rel)
            need(sha(read(S/".env"))==ENVHASH,"ENV_CHANGED_DURING_INSTALL")
            need(blob(read(p))==f["before"] if f["before"] else not os.path.lexists(p),"CONCURRENT_SOURCE_DRIFT="+rel)
            meta=rb["replace"].get(rel,{"uid":0,"gid":62000,"mode":0o640})
            changed.append(f)
            atomic(p,raw,meta["uid"],meta["gid"],meta["mode"])
        package(True)
        after=app_report(args.bearer,prior)
        need(after["authenticated"]=="PASS" and norm(after["authenticated_definitions"])==norm(data["authenticated_definitions"]) and after["mcp_route"]==data["mcp_route"],"POSTINSTALL_REGISTRY_OR_ROUTE_DRIFT")
        print("GATE_OFF_INSTALL_11=PASS")
        print("ACTIVATION_AUTHORIZED=NO")
    except BaseException as e:
        # Restore controller first, then shared helper, then additions. Never
        # overwrite unrelated drift, change env, or restore real records.
        print("INSTALL_FAILED_SCOPED_ROLLBACK_REQUIRED",flush=True)
        need(sha(read(S/".env"))==ENVHASH,"ROLLBACK_ENV_DRIFT_MANUAL_REVIEW")
        for f in reversed(changed):
            rel=f["path"];p=S/rel
            if not os.path.lexists(p):
                need(not f["before"],"ROLLBACK_MISSING_ORIGINAL_MANUAL_REVIEW="+rel);continue
            current=blob(read(p))
            if f["before"] and current==f["before"]:continue
            need(current==f["after"],"ROLLBACK_CONCURRENT_DRIFT_MANUAL_REVIEW="+rel)
            if f["before"]:
                meta=rb["replace"][rel]
                atomic(p,read(P/"rollback"/rel),meta["uid"],meta["gid"],meta["mode"],meta["mtime_ns"])
            else:p.unlink()
        package(False)
        print("SCOPED_SOURCE_ROLLBACK=PASS; EFFECTIVE_FPM_PARITY_RECHECK_REQUIRED")
        raise SystemExit(1)
def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--install",action="store_true")
    parser.add_argument("--authorize-install")
    parser.add_argument("--readiness")
    parser.add_argument("--readiness-sha256")
    args=parser.parse_args()
    need(os.geteuid()==0,"ROOT_REQUIRED")
    if args.install:need(args.authorize_install=="INSTALL_11_FILES_GATE_OFF_ONLY" and args.readiness and args.readiness_sha256,"EXPLICIT_INSTALL_AUTHORIZATION_REQUIRED")
    else:need(not (args.authorize_install or args.readiness or args.readiness_sha256),"READINESS_ONLY_ARGUMENTS")
    lock=open("/var/lock/bambodia-phase5c4c3.lock","a+")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m,rb,prior=package()
    print("SEALED_PACKAGE_AND_LIVE_SOURCE_RECHECK=PASS",flush=True)
    infra=infrastructure()
    args.bearer=getpass.getpass("Existing OAuth access token (hidden; Enter to skip): ").strip()
    data=app_report(args.bearer,prior)
    if args.install:install(args,m,rb,prior,infra,data)
    else:
        package()
        capture(m,infra,data)
        print("PRIOR_1528_ASSERTIONS_RERUN=NO")
        print("PRODUCTION_APPLICATION_CHANGES=0")
        print("PRODUCTION_SETTINGS_CHANGES=0")
        print("PRODUCTION_DATABASE_WRITES_BY_PREFLIGHT=0_INTENDED_READ_ONLY_SESSION")
        print("DEPLOYMENT_AUTHORIZED=NO")
if __name__=="__main__":main()
