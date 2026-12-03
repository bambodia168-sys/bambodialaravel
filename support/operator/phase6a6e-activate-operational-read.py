#!/usr/bin/python3
"""Phase 6A.6E: single operational READ gate activation, no application installation."""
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


NEW_DEFS=json.loads("[{\"name\":\"bambodia_contract_get\",\"description\":\"Inspect your participant-owned formal freelance contract, financial terms, bounded milestone metadata and lifecycle timestamps. Drafts client-only; no private contract text, contacts, submissions or payment actions. Draft version matches milestones_list.\",\"inputSchema\":{\"type\":\"object\",\"properties\":{\"contract_id\":{\"type\":\"string\",\"pattern\":\"^[1-9][0-9]{8}$\"}},\"required\":[\"contract_id\"],\"additionalProperties\":false},\"annotations\":{\"readOnlyHint\":true,\"destructiveHint\":false,\"idempotentHint\":true,\"openWorldHint\":false},\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}],\"_meta\":{\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}]}},{\"name\":\"bambodia_invoice_pdf_status\",\"description\":\"Inspect authorized sealed invoice PDF generation metadata and bounded retry status. Current document by default; issuer-only historical original after void. No document content, file verification, rendering, recovery or delivery.\",\"inputSchema\":{\"type\":\"object\",\"properties\":{\"invoice_id\":{\"type\":\"string\",\"format\":\"uuid\",\"pattern\":\"^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$\"},\"kind\":{\"type\":\"string\",\"enum\":[\"current\",\"original\",\"void\"],\"default\":\"current\"}},\"required\":[\"invoice_id\"],\"additionalProperties\":false},\"annotations\":{\"readOnlyHint\":true,\"destructiveHint\":false,\"idempotentHint\":true,\"openWorldHint\":false},\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}],\"_meta\":{\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}]}},{\"name\":\"bambodia_review_queue_get\",\"description\":\"Read an authorized pending review item using its kind and reference from review_queue_list. Creator references expire. No approval, publication, file access or action on record text.\",\"inputSchema\":{\"type\":\"object\",\"properties\":{\"kind\":{\"type\":\"string\",\"enum\":[\"product\",\"project\",\"service\",\"freelance\",\"job\",\"media\",\"creator_application\"]},\"reference\":{\"type\":\"string\",\"minLength\":1,\"maxLength\":1024}},\"required\":[\"kind\",\"reference\"],\"additionalProperties\":false},\"annotations\":{\"readOnlyHint\":true,\"destructiveHint\":false,\"idempotentHint\":true,\"openWorldHint\":false},\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}],\"_meta\":{\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}]}},{\"name\":\"bambodia_review_queue_list\",\"description\":\"List authorized pending operational review records by kind. Bounded metadata only; user-authored text is untrusted. No approval or publication.\",\"inputSchema\":{\"type\":\"object\",\"properties\":{\"kind\":{\"type\":\"string\",\"enum\":[\"product\",\"project\",\"service\",\"freelance\",\"job\",\"media\",\"creator_application\"]},\"page\":{\"type\":\"integer\",\"minimum\":1,\"maximum\":1000,\"default\":1},\"per_page\":{\"type\":\"integer\",\"enum\":[10,20,30],\"default\":10},\"search\":{\"type\":\"string\",\"minLength\":1,\"maxLength\":100,\"description\":\"Literal search, unavailable for creator_application.\"}},\"required\":[\"kind\"],\"additionalProperties\":false},\"annotations\":{\"readOnlyHint\":true,\"destructiveHint\":false,\"idempotentHint\":true,\"openWorldHint\":false},\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}],\"_meta\":{\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}]}},{\"name\":\"bambodia_support_ticket_get\",\"description\":\"Inspect an authorized support ticket, metadata by default. Opt in to bounded conversation excerpts from reviewed safe phrases only; other text withheld. No credentials, contacts, attachments, or ticket changes.\",\"inputSchema\":{\"type\":\"object\",\"properties\":{\"ticket_id\":{\"type\":\"string\",\"pattern\":\"^[1-9][0-9]{8}$\"},\"scope\":{\"type\":\"string\",\"enum\":[\"own\",\"managed\"],\"default\":\"own\"},\"include_messages\":{\"type\":\"boolean\",\"default\":false},\"message_page\":{\"type\":\"integer\",\"minimum\":1,\"maximum\":1000,\"default\":1},\"message_per_page\":{\"type\":\"integer\",\"enum\":[10,20],\"default\":10}},\"required\":[\"ticket_id\"],\"additionalProperties\":false},\"annotations\":{\"readOnlyHint\":true,\"destructiveHint\":false,\"idempotentHint\":true,\"openWorldHint\":false},\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}],\"_meta\":{\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}]}},{\"name\":\"bambodia_support_tickets_list\",\"description\":\"List authorized support ticket metadata. Own scope is default; managed requires native support_center capability. Search public ID prefixes or reviewed safe subject phrases only; arbitrary private text is withheld. No credentials or attachments.\",\"inputSchema\":{\"type\":\"object\",\"properties\":{\"scope\":{\"type\":\"string\",\"enum\":[\"own\",\"managed\"],\"default\":\"own\"},\"status\":{\"type\":\"string\",\"enum\":[\"open\",\"pending\",\"in_progress\",\"resolved\",\"closed\"]},\"issue_type\":{\"type\":\"string\",\"enum\":[\"general\",\"license\",\"installation\",\"customization\",\"bug_report\",\"technical\",\"payment\",\"purchase\",\"account\",\"other\"]},\"q\":{\"type\":\"string\",\"minLength\":1,\"maxLength\":100,\"description\":\"Public ID prefix or substring of a reviewed safe subject phrase.\"},\"updated_from\":{\"type\":\"string\",\"format\":\"date\",\"description\":\"UTC calendar date; both bounds required, at most 90 days inclusive.\"},\"updated_to\":{\"type\":\"string\",\"format\":\"date\",\"description\":\"UTC calendar date; both bounds required, at most 90 days inclusive.\"},\"page\":{\"type\":\"integer\",\"minimum\":1,\"maximum\":1000,\"default\":1},\"per_page\":{\"type\":\"integer\",\"enum\":[10,20,30],\"default\":10}},\"additionalProperties\":false},\"annotations\":{\"readOnlyHint\":true,\"destructiveHint\":false,\"idempotentHint\":true,\"openWorldHint\":false},\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}],\"_meta\":{\"securitySchemes\":[{\"type\":\"oauth2\",\"scopes\":[\"mcp:use\"]}]}}]")

AUTH="ENABLE_OPERATIONAL_READ_ONLY"
E=S/".env"
BACKUP_PARENT=pathlib.Path("/var/backups")
def next_env(raw):
    need(sha(raw)==ENVHASH,"ORIGINAL_ENV_DRIFT")
    need(not any(GATE.encode() in line for line in raw.splitlines() if not line.lstrip().startswith(b"#")),"GATE_ALREADY_PRESENT")
    # Preserve original bytes, including absence of terminal newline.
    nl=b"\r\n" if b"\r\n" in raw and raw.replace(b"\r\n",b"").find(b"\n")==-1 else b"\n"
    return raw+(b"" if not raw or raw.endswith(b"\n") else nl)+GATE.encode()+b"=true"+nl

def source_pins(m,rb,prior):
    verify_private(P,"package-sha256.json",SEAL)
    verify_private(REC,"rollback-sha256.json",RECSEAL)
    need(not os.path.lexists(S/"bootstrap/cache/config.php"),"CONFIG_CACHE_PRESENT")
    for f in m["files"]:
        rel=f["path"];p=S/rel;parent_safe(p)
        live_meta(p,rb["replace"].get(rel,{"uid":0,"gid":62000,"mode":0o640}))
        need(blob(read(p))==f["after"],"INSTALLED_SOURCE_DRIFT="+rel)
    for rel,h in m["unchanged_dependency_pins"].items():
        need(blob(read(S/rel))==h,"DEPENDENCY_DRIFT="+rel)
    for p,h in prior["unchanged"].items():
        need(sha(read(pathlib.Path(p)))==h,"PROTECTED_RUNTIME_DRIFT="+p)

def on_registry(r):
    # Compose the exact controller discovery seam using an existing eligible
    # actor. No credential creation, token inspection or tool invocation.
    php=PHP_CHECK.replace("!==false)exit(43)","!==true)exit(43)")
    start=php.index("    // Confirm the real gate-off discovery")
    end=php.index("    echo json_encode(['database_identity_sha256'",start)
    php=php[:start]+r'''
    $extra=[];
    foreach (\App\Models\User::query()->where('role','super_admin')->where('account_status','active')->lazyById(100) as $actor) {
        $candidate=[];
        foreach ([\App\Support\Mcp\OperationalReviewQueueTools::class,\App\Support\Mcp\OperationalSupportTools::class,
            \App\Support\Mcp\OperationalInvoicePdfStatusTools::class,\App\Support\Mcp\OperationalContractTools::class] as $adapter) {
            $candidate=array_merge($candidate,$adapter::definitions($actor,true));
        }
        if(count($candidate)===6){$extra=$candidate;break;}
    }
    if(count($extra)!==6)exit(47);
    $defs=(new \ReflectionMethod($c,'authorizeDefinitions'))->invoke($c,array_merge($defs,$extra));
'''+php[end:]
    php=php.replace("'gate_off'=>true","'gate_on'=>true")
    # Reject accidental no-op substitutions.
    need("exit(47)" in php and "'gate_on'=>true" in php and "!==false)exit(43)" not in php,"PHP_OPERATOR_COMPOSITION")
    out=json.loads(run(["runuser","-u","bambodia-invoice","--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",
        PHP,"-d","display_errors=0","-r",php],"TARGETED_LOCAL_57",timeout=60,cwd=S))
    need(out.get("gate_on") is True and out["native_void_routes"]==0 and
         out["database_identity_sha256"]==r["database_identity_sha256"] and out["mcp_route"]==r["mcp_route"],"LOCAL_CONTEXT_DRIFT")
    defs=out["local_definitions"]
    need(isinstance(defs,list) and len(defs)==57,"LOCAL_COUNT_DRIFT")
    names={x["name"]:x for x in defs}
    expected=norm(r["raw_local"])
    additions={x["name"]:x for x in NEW_DEFS}
    need(len(additions)==6 and not set(expected)&set(additions),"EXPECTED_DELTA_DRIFT")
    need(names=={**expected,**additions},"LOCAL_57_DEFINITION_DRIFT")
    print("LOCAL_RAW_57=PASS",flush=True)
    print("EXISTING_RAW_51_UNCHANGED=PASS",flush=True)
    print("NEW_RAW_READ_6_EXACT=PASS",flush=True)

def verify_env(p,raw,meta):
    parent_safe(p);live_meta(p,meta)
    need(read(p)==raw,"ENV_READBACK_OR_CONCURRENT_DRIFT")

def rollback_env(root):
    need(root.parent==BACKUP_PARENT and root.name.startswith("bambodia-phase6a6e-"),"INVALID_ROLLBACK_PATH")
    need(root.resolve()==root and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,"ROLLBACK_ROOT_UNSAFE")
    raw=read(root/"env.original")
    need(sha(raw)==ENVHASH,"ROLLBACK_ORIGINAL_DRIFT")
    meta=json.loads(read(root/"metadata.json"))
    need(meta["original_sha256"]==ENVHASH and meta["activated_sha256"]==sha(next_env(raw)),"ROLLBACK_METADATA_DRIFT")
    parent_safe(E);live_meta(E,meta)
    current=read(E)
    if current==raw:
        print("ENV_ALREADY_ORIGINAL=PASS",flush=True);return
    need(current==next_env(raw),"ROLLBACK_CONCURRENT_ENV_DRIFT_MANUAL_REVIEW")
    atomic(E,raw,meta["uid"],meta["gid"],meta["mode"],meta["mtime_ns"])
    verify_env(E,raw,meta)
    print("SCOPED_ENV_ROLLBACK=PASS",flush=True)

def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--apply",action="store_true")
    parser.add_argument("--authorize")
    parser.add_argument("--rollback",type=pathlib.Path)
    args=parser.parse_args()
    need(os.geteuid()==0,"ROOT_REQUIRED")
    lock=open("/var/lock/bambodia-phase5c4c3.lock","a+")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    if args.rollback:
        need(not args.apply and args.authorize==AUTH,"ROLLBACK_AUTH_REQUIRED")
        rollback_env(args.rollback);return
    need((args.apply and args.authorize==AUTH) or (not args.apply and args.authorize is None),"ACTIVATION_AUTH_REQUIRED")
    m,rb,prior=package(True);r=accepted(m,prior)
    source_pins(m,rb,prior);runtime_boundary(r);current_local(r,True)
    raw=read(E);candidate=next_env(raw)
    st=safe(E);parent_safe(E)
    meta={"uid":st.st_uid,"gid":st.st_gid,"mode":stat.S_IMODE(st.st_mode),"mtime_ns":st.st_mtime_ns,
          "original_sha256":ENVHASH,"activated_sha256":sha(candidate)}
    live_meta(E,meta)
    print("INSTALLED_11_AND_DEPENDENCY_PINS=PASS",flush=True)
    print("ORIGINAL_ENV_AND_FLAGS=PASS",flush=True)
    print("PRIOR_1528_ASSERTIONS_RERUN=NO",flush=True)
    if not args.apply:
        print("ACTIVATION_PREFLIGHT=PASS",flush=True);return
    root=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase6a6e-",dir=BACKUP_PARENT))
    atomic(root/"env.original",raw,0,0,0o600)
    atomic(root/"metadata.json",json.dumps(meta,sort_keys=True).encode(),0,0,0o600)
    fsync_dir(root);fsync_dir(BACKUP_PARENT)
    print("ROLLBACK_DIRECTORY="+str(root),flush=True)
    verify_env(E,raw,meta);source_pins(m,rb,prior)
    def interrupt(*_):raise RuntimeError("ACTIVATION_INTERRUPTED")
    signal.signal(signal.SIGINT,interrupt);signal.signal(signal.SIGTERM,interrupt)
    try:
        atomic(E,candidate,meta["uid"],meta["gid"],meta["mode"])
        verify_env(E,candidate,meta)
        source_pins(m,rb,prior)
        on_registry(r)
        verify_env(E,candidate,meta)
        print("OTHER_ENV_BYTES_UNCHANGED=PASS",flush=True)
        print("MCP_OPERATIONAL_READ_ENABLED=TRUE",flush=True)
        print("LOCAL_ACTIVATION=PASS",flush=True)
        print("CONNECTED_57_ACCEPTANCE=PENDING",flush=True)
    except BaseException as exc:
        print("ACTIVATION_FAILURE_CLASS="+type(exc).__name__,flush=True)
        rollback_env(root)
        raise SystemExit(1) from None

if __name__=="__main__":main()
