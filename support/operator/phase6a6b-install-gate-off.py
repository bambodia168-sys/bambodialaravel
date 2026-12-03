#!/usr/bin/python3
"""Phase 6A.6B: verify only by default; explicit gate-OFF installation only."""
import argparse,fcntl,hashlib,json,os,pathlib,pwd,re,signal,stat,subprocess,tempfile,time
os.umask(0o077)
P=pathlib.Path("/var/tmp/bambodia-phase6a6-preparation-01jll16o")
SEAL="f9af23e48a111dce493b1fa9f83dca83eccd0befbca4f635f6dbe12fded9abe8"
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
REC=pathlib.Path("/var/backups/bambodia-phase5c5c-767kzbyo")
RECSEAL="65d4e3e48b9d7c6379803025389832f089d9b76bf2f98fa84b8f28ede6f7cca4"
ENVHASH="c5228ddf4ad1e07ddf05e4403975b0e5c7372c4ac8a431181ce02f9c27f516bf"
READINESS=pathlib.Path("/var/tmp/bambodia-phase6a6a-readiness-osx985d2.json")
READINESS_SHA="f42ec1117a95b0d3a5f8fed53a5a5958bf289b51f29a7ce846b93192890a93fa"
CP="app/Http/Controllers/Api/BambodiaMcpController.php"
PP="app/Support/Mcp/ProjectReadTools.php"
GATE="MCP_OPERATIONAL_READ_ENABLED"
EXPECTED=["bambodia_accounts_summary","bambodia_analytics","bambodia_categories","bambodia_content_metadata","bambodia_content_summary","bambodia_contract_milestone_create","bambodia_contract_milestone_delete","bambodia_contract_milestone_update","bambodia_contracts_list","bambodia_create_draft","bambodia_delete_draft","bambodia_draft_duplicate","bambodia_draft_media","bambodia_draft_preview","bambodia_draft_validate","bambodia_email_delivery_summary","bambodia_get","bambodia_invoice_document_get","bambodia_invoice_draft_create","bambodia_invoice_draft_discard","bambodia_invoice_draft_update","bambodia_invoice_get","bambodia_invoice_issue","bambodia_invoice_issue_preview","bambodia_invoice_source_preview","bambodia_invoice_void","bambodia_invoices_list","bambodia_invoices_summary","bambodia_license_get","bambodia_licenses_list","bambodia_list","bambodia_manage_site","bambodia_media_metadata","bambodia_media_search","bambodia_milestones_list","bambodia_notifications_summary","bambodia_order_get","bambodia_orders_list","bambodia_orders_summary","bambodia_overview","bambodia_receipt_get","bambodia_review_queue","bambodia_support_summary","bambodia_tracking_comment_create","bambodia_tracking_get","bambodia_tracking_list","bambodia_tracking_task_create","bambodia_tracking_task_update","bambodia_transactions_summary","bambodia_update_draft","bambodia_update_own_profile"]
WRITES=["bambodia_content_metadata","bambodia_contract_milestone_create","bambodia_contract_milestone_delete","bambodia_contract_milestone_update","bambodia_create_draft","bambodia_delete_draft","bambodia_draft_duplicate","bambodia_draft_media","bambodia_invoice_draft_create","bambodia_invoice_draft_discard","bambodia_invoice_draft_update","bambodia_invoice_issue","bambodia_invoice_void","bambodia_manage_site","bambodia_media_metadata","bambodia_tracking_comment_create","bambodia_tracking_task_create","bambodia_tracking_task_update","bambodia_update_draft","bambodia_update_own_profile"]
PHP_CHECK="\ntry {\n    require \"vendor/autoload.php\";\n    $app=require \"bootstrap/app.php\";\n    $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\n    if(!$app->environment('production') || $app->configurationIsCached())exit(40);\n    // Use only disposable in-memory request bookkeeping. Real DB session\n    // is explicitly READ ONLY; no OAuth grant/token creation or refresh.\n    config(['cache.default'=>'array','session.driver'=>'array','logging.default'=>'stderr']);\n    $db=\\Illuminate\\Support\\Facades\\DB::connection();\n    if($db->getDriverName()!=='mysql'||PHP_INT_SIZE<8)exit(41);\n    $pdo=$db->getPdo();$read=$db->getReadPdo();\n    foreach($pdo===$read?[$pdo]:[$pdo,$read] as $conn)$conn->exec('SET SESSION TRANSACTION READ ONLY');\n    if($db->selectOne('SELECT DATABASE() AS db')->db!==$db->getDatabaseName())exit(42);\n    $yes=['mcp.production_enabled','mcp.production_writes_enabled','commerce.enabled','invoices.enabled','invoices.draft_writes_enabled','mcp_contract_drafts.milestone_writes_enabled'];\n    foreach(['issuance_enabled','billing_identity_approved','numbering_reconciled','mcp_read_enabled','mcp_write_enabled','pdf_enabled','pdf_multilingual_enabled','pdf_worker_enabled','void_enabled'] as $k)$yes[]='invoice_lifecycle.'.$k;\n    $no=['invoice_lifecycle.native_issuance_enabled','invoice_lifecycle.pdf_recovery_enabled','invoice_lifecycle.delivery_worker_enabled','invoice_lifecycle.delivery_enabled'];\n    foreach($yes as $k)if(config($k)!==true){echo json_encode(['block'=>'FLAG_EXPECTED_ON:'.$k]);exit;}\n    foreach($no as $k)if(config($k)!==false){echo json_encode(['block'=>'FLAG_EXPECTED_OFF:'.$k]);exit;}\n    if(config('mcp_operational_read.enabled',false)!==false)exit(43);\n    if(\\App\\Support\\Mcp\\McpResource::issuer()!=='https://bambodia.com')exit(44);\n    $routes=$app->make('router')->getRoutes();$native=[];$mcp=[];\n    foreach($routes as $r){$identity=strtolower($r->uri().' '.($r->getName()??'').' '.$r->getActionName());\n        if((str_contains($identity,'invoice')&&str_contains($identity,'void'))||preg_match('/@(voidReview|voidInvoice)$/D',$r->getActionName()))$native[]=$r->uri();\n        if($r->uri()==='mcp'&&in_array('POST',$r->methods(),true))$mcp[]=['action'=>$r->getActionName(),'middleware'=>$r->gatherMiddleware()];\n    }\n    if(count($native)!==0||count($mcp)!==1||$mcp[0]['action']!==\\App\\Http\\Controllers\\Api\\BambodiaMcpController::class.'@handle')exit(45);\n    $c=app(\\App\\Http\\Controllers\\Api\\BambodiaMcpController::class);\n    $defs=(new \\ReflectionMethod($c,'definitions'))->invoke($c,true);\n    $defs=(new \\ReflectionMethod($c,'authorizeDefinitions'))->invoke($c,$defs);\n\n    // Confirm the real gate-off discovery composition after the source install.\n    // No real actor query is necessary when the independent gate is false.\n    if(config('mcp_operational_read.enabled',false)!==false)exit(43);\n    if(is_file('config/mcp_operational_read.php')){\n        $actor=new \\App\\Models\\User();\n        foreach([\\App\\Support\\Mcp\\OperationalReviewQueueTools::class,\\App\\Support\\Mcp\\OperationalSupportTools::class,\n            \\App\\Support\\Mcp\\OperationalInvoicePdfStatusTools::class,\\App\\Support\\Mcp\\OperationalContractTools::class] as $adapter){\n            if($adapter::definitions($actor,true)!==[])exit(46);\n        }\n    }\n    echo json_encode(['database_identity_sha256'=>hash('sha256',$db->getDatabaseName()),'mcp_route'=>$mcp[0],\n        'native_void_routes'=>count($native),'local_definitions'=>$defs,'gate_off'=>true],JSON_THROW_ON_ERROR);\n}catch(\\Throwable $e){exit(49);}\n"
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
def norm(defs):
    need(isinstance(defs,list) and len(defs)==51 and all(isinstance(x,dict) and isinstance(x.get("name"),str) for x in defs),"RAW_REGISTRY_COUNT_OR_SHAPE")
    result={x["name"]:x for x in defs};need(sorted(result)==EXPECTED,"RAW_REGISTRY_NAME_DRIFT")
    for n,x in result.items():
        scopes=["mcp:use","mcp.write"] if n in WRITES else ["mcp:use"]
        need(x.get("securitySchemes")==[{"type":"oauth2","scopes":scopes}] and x.get("_meta",{}).get("securitySchemes")==x["securitySchemes"],"RAW_SECURITY_DRIFT="+n)
    return result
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

def accepted(m,prior):
    st=safe(READINESS)
    need(stat.S_IMODE(st.st_mode)==0o600 and sha(read(READINESS))==READINESS_SHA,"PINNED_READINESS_RECORD_DRIFT")
    r=json.loads(read(READINESS))
    need(r["package"]==str(P) and r["seal"]==SEAL and r["candidate"]==m["candidate"] and
         r["decision"]=="AUTHENTICATED_BASELINE_PENDING" and r["authenticated"]=="NOT_PROVIDED" and
         r["authenticated_raw"] is None and r["deployment_authorized"] is False and
         r["database_identity_sha256"]==prior["database_identity_sha256"],"READINESS_CONTEXT_DRIFT")
    norm(r["raw_local"])
    need(r["infrastructure"]["origin_discovery"] is True and r["infrastructure"]["observed_workers"]==4 and
         r["infrastructure"]["opcache"]=={"opcache.enable":"On","opcache.revalidate_freq":"2","opcache.validate_timestamps":"On"},"ACCEPTED_RUNTIME_CONTEXT_DRIFT")
    return r

def runtime_boundary(r):
    # Fresh minimal guards, not a repeat of the accepted Nginx/schema/INI sweep.
    for unit in ("bambodia-php-fpm.service","bambodia-http-gateway.service","bambodia-invoice-renderer.service","bambodia-invoice-worker.timer"):
        need(prop(unit,"ActiveState")=="active","INACTIVE_SERVICE="+unit)
    u=pwd.getpwnam("bambodia-invoice");need((u.pw_uid,u.pw_gid)==(62000,62000),"APP_IDENTITY_DRIFT")
    pid=int(prop("bambodia-php-fpm.service","MainPID"))
    need(pid==r["infrastructure"]["fpm_pid"] and pid>1,"FPM_MASTER_CHANGED_REVIEW_REQUIRED")
    exe=os.readlink("/proc/"+str(pid)+"/exe")
    need(exe.startswith("/www/server/php/85/") and "php-fpm" in exe and not exe.endswith(" (deleted)"),"FPM_EXECUTABLE_DRIFT")
    conf=read(pathlib.Path("/etc/bambodia/php-fpm.conf"))
    # Never print process environment or dotenv values. Reject an ambiguous
    # gate assignment/override, even if it might have been harmless.
    for proc in [str(pid)]+pathlib.Path("/proc",str(pid),"task",str(pid),"children").read_text().split():
        try: env=pathlib.Path("/proc",proc,"environ").read_bytes().split(b"\0")
        except FileNotFoundError:
            need(proc!=str(pid),"FPM_MASTER_GONE");continue
        need(not any(e.startswith(GATE.encode()+b"=") for e in env),"FPM_GATE_OVERRIDE_REVIEW_REQUIRED")
    need(GATE.encode() not in conf,"FPM_GATE_OVERRIDE_REVIEW_REQUIRED")
    need(not any(GATE.encode() in line and not line.lstrip().startswith(b"#") for line in read(S/".env").splitlines()),"DOTENV_GATE_MUST_REMAIN_ABSENT")
    print("MINIMAL_RUNTIME_AND_GATE_OFF_GUARDS=PASS",flush=True)

def current_local(r,installed):
    report=json.loads(run(["runuser","-u","bambodia-invoice","--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",
        PHP,"-d","display_errors=0","-r",PHP_CHECK],"TARGETED_LOCAL_REGISTRY",timeout=60,cwd=S))
    need(report["gate_off"] is True and report["native_void_routes"]==0 and
         report["database_identity_sha256"]==r["database_identity_sha256"] and report["mcp_route"]==r["mcp_route"] and
         norm(report["local_definitions"])==norm(r["raw_local"]),"LOCAL_REGISTRY_ROUTE_OR_FLAG_DRIFT")
    print(("POSTINSTALL" if installed else "PREINSTALL")+"_RAW_LOCAL_51_UNCHANGED=PASS",flush=True)

def parent_safe(p):
    # No user-writable/symlink parent; preserve the existing app boundary.
    need(p.parent.resolve()==p.parent,"DESTINATION_PARENT_SYMLINK")
    for d in [p.parent,*p.parent.parents]:
        st=d.lstat()
        need(stat.S_ISDIR(st.st_mode) and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"UNSAFE_DESTINATION_ANCESTOR="+str(d))

def live_meta(p,meta):
    st=safe(p)
    need((st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))==(meta["uid"],meta["gid"],meta["mode"]) and
         not os.listxattr(p,follow_symlinks=False),"LIVE_METADATA_DRIFT="+str(p))

def fsync_dir(p):
    d=os.open(p,os.O_DIRECTORY)
    try:os.fsync(d)
    finally:os.close(d)

def verify_gate_and_files(m,rb):
    for f in m["files"]:
        p=S/f["path"];parent_safe(p)
        meta=rb["replace"].get(f["path"])
        if meta: live_meta(p,meta)
        else:need(not os.path.lexists(p),"ADDITION_ALREADY_EXISTS="+f["path"])
    need(sha(read(S/".env"))==ENVHASH,"ENVIRONMENT_DRIFT")

def rollback(changed,rb,controller_attempted):
    # Restore original controller first, then original helper. If controller
    # publication may have happened, retain exact additive files until an
    # authorized in-flight/OPcache safety review rather than deleting classes
    # that requests may still reference. Gate remains absent/off.
    print("INSTALL_FAILED_SCOPED_ROLLBACK_REQUIRED",flush=True)
    need(sha(read(S/".env"))==ENVHASH,"ROLLBACK_ENV_DRIFT_MANUAL_REVIEW")
    verify_private(P,"package-sha256.json",SEAL)
    for f in reversed(changed):
        rel=f["path"];p=S/rel;parent_safe(p)
        if not os.path.lexists(p):
            need(not f["before"],"ROLLBACK_MISSING_ORIGINAL="+rel);continue
        current=blob(read(p))
        if f["before"] and current==f["before"]:continue
        need(current==f["after"],"ROLLBACK_CONCURRENT_DRIFT="+rel)
        if f["before"]:
            meta=rb["replace"][rel];live_meta(p,meta)
            atomic(p,read(P/"rollback"/rel),meta["uid"],meta["gid"],meta["mode"],meta["mtime_ns"])
            need(blob(read(p))==f["before"],"ROLLBACK_READBACK="+rel)
        elif not controller_attempted:
            live_meta(p,{"uid":0,"gid":62000,"mode":0o640});p.unlink();fsync_dir(p.parent)
    if controller_attempted:
        print("ORIGINAL_SOURCE_RESTORED=PASS",flush=True)
        print("ADDITIVE_FILE_CLEANUP=DEFERRED_IN_FLIGHT_SAFETY_REVIEW",flush=True)
    else:
        package(False)
        print("SCOPED_SOURCE_ROLLBACK=PASS",flush=True)
    print("ACTIVATION_AUTHORIZED=NO",flush=True)

def install(m,rb,r):
    # Reuse accepted package. No new backup package, no OAuth prompt.
    current_local(r,False);package(False);runtime_boundary(r)
    ordered=sorted(m["files"],key=lambda f:2 if f["path"]==CP else 1 if f["path"]==PP else 0)
    need(len(ordered)==11 and ordered[-2]["path"]==PP and ordered[-1]["path"]==CP,"INSTALL_ORDER_DRIFT")
    changed=[];controller_attempted=False
    def interrupt(*_):raise RuntimeError("INSTALL_INTERRUPTED")
    signal.signal(signal.SIGTERM,interrupt);signal.signal(signal.SIGINT,interrupt)
    try:
        for f in ordered:
            rel=f["path"];p=S/rel;parent_safe(p)
            need(sha(read(S/".env"))==ENVHASH and not os.path.lexists(S/"bootstrap/cache/config.php"),"GATE_CONTEXT_DRIFT")
            need(blob(read(p))==f["before"] if f["before"] else not os.path.lexists(p),"CONCURRENT_SOURCE_DRIFT="+rel)
            meta=rb["replace"].get(rel,{"uid":0,"gid":62000,"mode":0o640})
            if f["before"]:live_meta(p,meta)
            raw=read(P/"candidate"/rel);need(blob(raw)==f["after"],"STAGED_SOURCE_DRIFT="+rel)
            changed.append(f)
            if rel==CP:controller_attempted=True
            atomic(p,raw,meta["uid"],meta["gid"],meta["mode"])
            live_meta(p,meta);need(blob(read(p))==f["after"],"INSTALL_READBACK="+rel)
        package(True);runtime_boundary(r);current_local(r,True)
        # Allow the accepted two-second revalidation interval to elapse.
        # This is not evidence of actual live authenticated code execution.
        time.sleep(3)
        for endpoint in ("/.well-known/oauth-authorization-server","/.well-known/oauth-protected-resource"):
            raw=run(["curl","-q","--noproxy","*","-kfSs","--max-time","20","--resolve","bambodia.com:443:127.0.0.1","https://bambodia.com"+endpoint],"ORIGIN_DISCOVERY")
            data=json.loads(raw)
            need(data.get("issuer")=="https://bambodia.com" if endpoint.endswith("authorization-server") else data.get("resource")=="https://bambodia.com/mcp","ORIGIN_DISCOVERY_DRIFT")
        package(True)
        print("GATE_OFF_INSTALL_11=PASS",flush=True)
        print("OPERATIONAL_READ_GATE=OFF",flush=True)
        print("AUTHENTICATED_RAW_51=REQUIRED_BEFORE_ACTIVATION",flush=True)
        print("POSTINSTALL_CONNECTED_51_RECHECK=REQUIRED",flush=True)
        print("ACTIVATION_AUTHORIZED=NO",flush=True)
    except BaseException as e:
        # Report a fixed classification, not raw PHP/DB exception contents.
        print("INSTALL_FAILURE_CLASS="+type(e).__name__,flush=True)
        rollback(changed,rb,controller_attempted)
        raise SystemExit(1)

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--apply",action="store_true")
    parser.add_argument("--authorize-install")
    args=parser.parse_args()
    need(os.geteuid()==0,"ROOT_REQUIRED")
    need((args.apply and args.authorize_install=="INSTALL_11_FILES_GATE_OFF_ONLY") or
         (not args.apply and args.authorize_install is None),"EXPLICIT_INSTALL_AUTHORIZATION_REQUIRED")
    lock=open("/var/lock/bambodia-phase5c4c3.lock","a+")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m,rb,prior=package(False);r=accepted(m,prior)
    verify_gate_and_files(m,rb);runtime_boundary(r)
    print("PINNED_READINESS_AND_EXISTING_PACKAGE=PASS",flush=True)
    print("APPROVED_SPLIT_EVIDENCE_GATE_OFF_ONLY=PASS",flush=True)
    if args.apply:install(m,rb,r)
    else:
        print("INSTALLATION_PREFLIGHT=PASS",flush=True)
        print("PRODUCTION_APPLICATION_CHANGES=0",flush=True)
        print("PRODUCTION_DATABASE_CONNECTIONS=0",flush=True)
        print("INSTALLATION_EXECUTED=NO",flush=True)
    print("PRIOR_1528_ASSERTIONS_RERUN=NO",flush=True)
    print("PRODUCTION_SETTINGS_CHANGES=0",flush=True)
    print("AUTHENTICATED_RAW_51=REQUIRED_BEFORE_ACTIVATION",flush=True)
    print("ACTIVATION_AUTHORIZED=NO",flush=True)
if __name__=="__main__":main()
