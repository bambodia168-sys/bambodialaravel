#!/usr/bin/python3
"""Phase 5C.5C: shared void gate, with explicit native route acceptance; no invoice mutations."""
import os, sys, pathlib, hashlib, json, stat, subprocess, re, time, tempfile, fcntl, signal
os.umask(0o077)
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
ENV=S/".env"
PHP="/www/server/php/85/bin/php"
UNITS=pathlib.Path("/etc/systemd/system")
RENDER="bambodia-invoice-renderer.service"
WORKER="bambodia-invoice-worker.service"
TIMER="bambodia-invoice-worker.timer"
FPM="bambodia-php-fpm.service"
GATEWAY="bambodia-http-gateway.service"
DROP=UNITS/(RENDER+".d")
CONF=DROP/"10-restart-policy.conf"
DROP_BYTES=b"[Service]\nRestart=on-failure\nRestartSec=5s\n"
ENTRY=pathlib.Path("/opt/bambodia-invoice-renderer/production-worker.php")
OLD_HASH="dae18f7b154d03ec45ceebddc4fb352733936cd50dea398293130a8f11a83c77"
PREV=pathlib.Path("/var/backups/bambodia-phase5c5b-id6ixlaf")
PREV_SEAL="227625758eb96958ad56ed73571debd013772c0457ed925d3061b5a5c689950a"
GATES=("INVOICES_VOID_ENABLED",)
class Block(Exception): pass
def gate(ok,code):
    if not ok:raise Block(code)
def emit(s): print(s,flush=True)
def sha(data):return hashlib.sha256(data).hexdigest()
def blob(p):
    data=p.read_bytes()
    return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def noentry(p):return not p.exists() and not p.is_symlink()
def checked_file(p):
    st=p.lstat()
    gate(p.resolve()==p and stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"UNSAFE_PROTECTED_FILE")
    return st
def atomic(p,data,uid,gid,mode):
    fd,tmp=tempfile.mkstemp(prefix=".phase5c5c-",dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data);os.fchown(f.fileno(),uid,gid);os.fchmod(f.fileno(),mode);f.flush();os.fsync(f.fileno())
        os.replace(tmp,p)
        d=os.open(p.parent,os.O_DIRECTORY)
        try:os.fsync(d)
        finally:os.close(d)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def location(exc):
    tb=exc.__traceback__
    while tb:
        emit("EXCEPTION_LOCATION="+tb.tb_frame.f_code.co_name+":"+str(tb.tb_lineno));tb=tb.tb_next
def label(exc):return str(exc) if isinstance(exc,Block) else type(exc).__name__
gate(os.geteuid()==0 and sys.argv[1:] in (["--apply"],["--apply","--accept-native-void"]),"EXPLICIT_APPLY_REQUIRED")
ACCEPT_NATIVE=sys.argv[1:]==["--apply","--accept-native-void"]
lock=open("/var/lock/bambodia-phase5c4c3.lock","a+")
fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
REC=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase5c5c-",dir="/var/backups"))
LOG=REC/"operator.log"
emit("RECOVERY_DIRECTORY="+str(REC))
def run(args,code,timeout=60,ok=(0,),cwd=None):
    try:r=subprocess.run([str(x) for x in args],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout,cwd=cwd)
    except (OSError,subprocess.TimeoutExpired):raise Block(code) from None
    with LOG.open("ab") as f:
        f.write(("\n["+code+"] rc="+str(r.returncode)+"\n").encode());f.write(r.stdout);f.write(r.stderr)
    gate(r.returncode in ok,code)
    return r.stdout
def sc(*args,code="SYSTEMD_OPERATION",timeout=60,ok=(0,)):
    return run(["systemctl",*args],code,timeout,ok)
def prop(unit,key):
    return sc("show",unit,"-p",key,"--value",code="SYSTEMD_PROPERTY_"+key).decode().strip()
def status(unit,key):return prop(unit,key)
def enabled(unit):return prop(unit,"UnitFileState")
def active(unit):return prop(unit,"ActiveState")
def record(value):
    (REC/"state").write_text(value+"\n");emit(value)
def verify_seal(root,name,digest):
    gate(root.resolve()==root and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,"PRIVATE_RECOVERY_ROOT")
    gate(sha((root/name).read_bytes())==digest,"RECOVERY_SEAL_DRIFT")
    m=json.loads((root/name).read_text())
    for rel,h in m.items():
        p=root/pathlib.PurePosixPath(rel)
        gate(p.parent==root and p.resolve()==p and p.is_file() and sha(p.read_bytes())==h,"SEALED_RECOVERY_FILE_DRIFT")
def as_app(args,code,timeout=60):
    return run(["runuser","-u","bambodia-invoice","--",*args],code,timeout,cwd=S)
def health():
    codes=[]
    for path in ("/","/.well-known/oauth-authorization-server","/.well-known/oauth-protected-resource"):
        codes.append(run(["curl","--noproxy","*","-ksS","--connect-timeout","5","--max-time","25","--resolve","bambodia.com:443:127.0.0.1","-o","/dev/null","-w","%{http_code}","https://bambodia.com"+path],"ORIGIN_HTTP",30).decode())
    gate(codes==["200"]*3,"ORIGIN_HTTP_STATUS")
    emit("ORIGIN_HTTP="+",".join(codes))
def no_cache():
    gate(noentry(S/"bootstrap/cache/config.php"),"CONFIG_CACHE_PRESENT_REVIEW_REQUIRED")
def app_report(on):
    no_cache()
    php=r'''
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($app->configurationIsCached() || !$app->environment('production'))exit(40);
$c=config("invoice_lifecycle");
$yes=["issuance_enabled","billing_identity_approved","numbering_reconciled","mcp_read_enabled","mcp_write_enabled","pdf_enabled","pdf_multilingual_enabled","pdf_worker_enabled"];
$no=["native_issuance_enabled","pdf_recovery_enabled","delivery_worker_enabled","delivery_enabled"];
foreach($yes as $k)if(($c[$k]??null)!==true)exit(41);
foreach($no as $k)if(($c[$k]??null)!==false)exit(42);
foreach(["commerce.enabled","invoices.enabled","mcp.production_writes_enabled"] as $key)if(config($key)!==true)exit(43);
if(PHP_INT_SIZE<8)exit(44);
$db=\Illuminate\Support\Facades\DB::connection();
if($db->getDriverName()!=="mysql" || $db->selectOne("SELECT DATABASE() AS db")->db!==$db->getDatabaseName())exit(45);
$counts=[];
foreach(["marketplace_invoices","marketplace_invoice_snapshots","marketplace_invoice_number_reservations","marketplace_invoice_documents","marketplace_invoice_voids","marketplace_invoice_outbox","mcp_invoice_operations"] as $table)$counts[$table]=$db->table($table)->count();
$read=\App\Support\Mcp\InvoiceLifecycleTools::definitions(false);
$write=\App\Support\Mcp\InvoiceLifecycleTools::definitions(true);
$routes=$app->make("router")->getRoutes();
if(!$routes->getByName("studio.invoices.index") || !$routes->getByName("account.invoices.index"))exit(46);
$native=[];
foreach($routes as $route){
    $uri=$route->uri();$name=$route->getName()??"";$action=$route->getActionName();
    $identity=strtolower($uri." ".$name." ".$action);
    if((str_contains($identity,"invoice")&&str_contains($identity,"void")) || preg_match('/@(voidReview|voidInvoice)$/D',$action)){
        $native[]=["name"=>$name,"uri"=>$uri,"methods"=>$route->methods(),"action"=>$action,"middleware"=>$route->gatherMiddleware()];
    }
}
usort($native,fn($a,$b)=>strcmp($a["name"],$b["name"]));
echo json_encode(["db"=>hash("sha256",$db->getDatabaseName()),"gate"=>$c["void_enabled"]??null,"service_gate"=>\App\Support\Invoices\InvoiceVoidService::enabled(),"counts"=>$counts,"read"=>$read,"write"=>$write,"native_routes"=>$native],JSON_THROW_ON_ERROR),"\n";
'''
    data=json.loads(as_app([PHP,"-r",php],"EFFECTIVE_VOID_AND_ADAPTER_DEFINITIONS"))
    gate(data["gate"] is on and data["service_gate"] is on,"EFFECTIVE_VOID_GATE")
    gate(len(data["counts"])==7 and all(type(v) is int and v==0 for v in data["counts"].values()),"NONEMPTY_INVOICE_OR_LEDGER_REVIEW_REQUIRED")
    read=data["read"];write=data["write"]
    names=["bambodia_invoice_issue_preview","bambodia_invoice_document_get"]
    gate([x["name"] for x in read]==names and write[:2]==read,"LIFECYCLE_READ_DEFINITION_DRIFT")
    gate([x["name"] for x in write]==names+["bambodia_invoice_issue"]+(["bambodia_invoice_void"] if on else []),"UNEXPECTED_LIFECYCLE_DEFINITION")
    if on:
        void=write[3]
        schema={"type":"object","properties":{
            "invoice_id":{"type":"string","format":"uuid","pattern":"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$"},
            "expected_version":{"type":"string","pattern":"^[a-f0-9]{64}$"},
            "request_id":{"type":"string","format":"uuid","pattern":"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$"},
            "confirm":{"type":"boolean","const":True},
            "reason":{"type":"string","minLength":1,"maxLength":180}},
            "required":["invoice_id","expected_version","request_id","confirm","reason"],"additionalProperties":False}
        gate(void["inputSchema"]==schema and void["annotations"]=={"readOnlyHint":False,"destructiveHint":True,"idempotentHint":True,"openWorldHint":False},"VOID_SCHEMA_OR_ANNOTATIONS")
        emit("VOID_REASON_CONFIRM_VERSION_UUID_SCHEMA=PASS")
    emit("INVOICE_AND_LEDGER_TABLES_EMPTY=7/7")
    emit("PDF_GATES=3/3_ON")
    emit("NATIVE_ISSUANCE_RECOVERY_DELIVERY_GATES=OFF")
    emit("LOCAL_LIFECYCLE_WRITE_TOOLS="+("2" if on else "1"))
    return data
def native_review(data):
    # Never call a native POST route or create a record for this check.
    routes=data["native_routes"]
    gate(isinstance(routes,list),"NATIVE_ROUTE_INVENTORY_SHAPE")
    if not routes:
        emit("NATIVE_VOID_ROUTES=0")
        emit("NATIVE_VOID_ROUTE_EXPOSURE=NOT_REGISTERED")
        return
    expected={
        "studio.invoices.void-review":("studio/invoices/{invoice}/void-review","voidReview","throttle:10,1"),
        "studio.invoices.void":("studio/invoices/{invoice}/void","voidInvoice","throttle:5,1")}
    gate(len(routes)==2 and {r["name"] for r in routes}==set(expected),"UNREVIEWED_NATIVE_VOID_ROUTES")
    controller=S/"app/Http/Controllers/MarketplaceInvoiceController.php"
    checked_file(controller)
    gate(blob(controller)=="2e3f66f784d61748aa56557d78746d9bfef81982","NATIVE_VOID_CONTROLLER_REVIEW_REQUIRED")
    for r in routes:
        uri,method,throttle=expected[r["name"]]
        gate(r["uri"]==uri and r["methods"]==["POST"] and r["action"]==r"App\Http\Controllers\MarketplaceInvoiceController@"+method,"NATIVE_VOID_ROUTE_DRIFT")
        middleware=r["middleware"]
        gate(isinstance(middleware,list) and set(("web","auth","role:freelancer,super_admin",throttle))<=set(middleware),"NATIVE_VOID_MIDDLEWARE_REVIEW")
    emit("NATIVE_VOID_ROUTES=2")
    emit("NATIVE_VOID_ROUTE_EXPOSURE=SHARED_GATE_ENABLES_STUDIO_REVIEW_AND_VOID")
    gate(ACCEPT_NATIVE,"EXPLICIT_NATIVE_VOID_ACCEPTANCE_REQUIRED")
    emit("NATIVE_VOID_EXPOSURE_ACCEPTED=YES")
def worker_check(on):
    out=as_app([PHP,str(ENTRY),"--check"],"WORKER_CHECK")
    for marker in (b"WORKER_COMPOSITION=PASS",b"OUTBOX_NOT_PROCESSED=YES",b"PDF_ENABLED="+(b"YES" if on else b"NO"),b"WORKER_GATE="+(b"YES" if on else b"NO")):
        gate(marker in out.splitlines(),"WORKER_COMPOSITION_OR_GATE")
    emit("WORKER_COMPOSITION=PASS")
def renderer_ready():
    sock=pathlib.Path("/run/bambodia-invoice-renderer/ipc/render.sock")
    for _ in range(100):
        if sock.is_socket() and active(RENDER)=="active":break
        time.sleep(.1)
    gate(active(RENDER)=="active" and sock.is_socket(),"RENDERER_NOT_READY")
    for p,uid,gid,mode in [(sock.parent.parent,0,62000,0o710),(sock.parent,65532,62000,0o710),(sock,65532,62000,0o660)]:
        st=p.lstat();gate(p.resolve()==p and [st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode)]==[uid,gid,mode],"RENDERER_PATH_BOUNDARY")
    raw=run(["docker","inspect","bambodia-invoice-renderer"],"RENDERER_CONTAINER_INSPECT",20)
    d=json.loads(raw);gate(len(d)==1,"RENDERER_CONTAINER_COUNT")
    c=d[0];h=c["HostConfig"]
    gate(c["State"]["Running"] and c["Image"]=="sha256:d8f831bceca144aa68c299353d6f3966f5df975bed4b050c36f2d235f4bf4cc9" and c["Config"]["User"]=="65532:62000" and h["NetworkMode"]=="none" and h["ReadonlyRootfs"] is True and h["Privileged"] is False and h["CapDrop"]==["ALL"],"RENDERER_CONTAINER_BOUNDARY")
    probe="import socket; s=socket.socket(socket.AF_UNIX,socket.SOCK_STREAM); s.settimeout(3); s.connect('/run/bambodia-invoice-renderer/ipc/render.sock'); s.shutdown(socket.SHUT_WR); data=b''\nwhile len(data)<5:\n b=s.recv(5-len(data)); assert b; data+=b\nassert data==b'\\x01\\x00\\x00\\x00\\x00'; s.close()"
    as_app(["python3","-I","-c",probe],"AUTHORIZED_RENDERER_HANDSHAKE",10)
    emit("RENDERER_RUNTIME_AND_HANDSHAKE=PASS")
def candidate_env(old):
    # The pinned accepted environment may omit disabled-by-default flags.
    # Change only simple existing assignments or append explicitly absent
    # keys. The installed Dotenv parser independently verifies semantics.
    result=old
    for key in GATES:
        k=key.encode()
        assignment=rb"(?m)^[ \t]*(?:export[ \t]+)?"+k+rb"[ \t]*="
        matches=list(re.finditer(assignment,old))
        gate(len(matches)<=1,"VOID_ENV_FLAG_DUPLICATE_"+key)
        if not matches:
            newline=b"\r\n" if b"\r\n" in old and b"\n" not in old.replace(b"\r\n",b"") else b"\n"
            result+=(b"" if not result or result.endswith(b"\n") else newline)+k+b"=true"+newline
            emit("VOID_ENV_FLAG_ADDED="+key)
            continue
        pat=rb"(?mi)^([ \t]*(?:export[ \t]+)?"+re.escape(k)+rb"[ \t]*=[ \t]*)(?:false|\(false\)|\"(?:false|\(false\))\"|'(?:false|\(false\))')([ \t]*(?:#[^\r\n]*)?\r?)$"
        result,n=re.subn(pat,lambda m:m.group(1)+b"true"+m.group(2),result)
        gate(n==1,"VOID_ENV_FLAG_SHAPE_"+key)
        emit("VOID_ENV_FLAG_REPLACED="+key)
    return result
def verify_candidate_env(old,new):
    # Send both private byte strings via stdin, not command arguments,
    # environment variables, temporary public files or terminal output.
    # Compare the complete parsed map, not just the selected flag.
    php=r'''
require "vendor/autoload.php";
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $old=\Dotenv\Dotenv::parse($input["old"]);
    $new=\Dotenv\Dotenv::parse($input["new"]);
    foreach(["INVOICES_VOID_ENABLED"] as $key){
        if(array_key_exists($key,$old) && !in_array(strtolower((string)$old[$key]),["false","(false)"],true))exit(51);
        if(!array_key_exists($key,$new) || strtolower((string)$new[$key])!=="true")exit(52);
        unset($old[$key],$new[$key]);
    }
    ksort($old);ksort($new);
    if($old!==$new)exit(53);
    echo "DOTENV_ONLY_APPROVED_KEYS_CHANGED\n";
}catch(\Throwable $e){exit(54);}
'''
    payload=json.dumps({"old":old.decode("utf-8"),"new":new.decode("utf-8")}).encode()
    try:
        r=subprocess.run(["runuser","-u","bambodia-invoice","--",PHP,"-r",php],input=payload,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30,cwd=S)
    except (OSError,subprocess.TimeoutExpired):raise Block("DOTENV_SEMANTIC_CHECK_FAILED") from None
    # Do not save raw parser errors: they can contain a secret assignment.
    gate(r.returncode==0 and r.stdout.strip()==b"DOTENV_ONLY_APPROVED_KEYS_CHANGED","DOTENV_SEMANTIC_CHECK_"+str(r.returncode))
    emit("DOTENV_ONLY_APPROVED_KEYS_CHANGED=PASS")

def services():
    for u in (RENDER,TIMER,FPM,GATEWAY):
        gate(active(u)=="active" and enabled(u)=="enabled","REQUIRED_RUNTIME_SERVICE_STATE")
    gate(prop(RENDER,"Restart")=="on-failure" and prop(RENDER,"RestartUSec")=="5s","RENDERER_RESTART_POLICY")
    gate(CONF.read_bytes()==DROP_BYTES and prop(RENDER,"DropInPaths")==str(CONF),"RENDERER_DROPIN_DRIFT")
    gate(active(WORKER)!="failed","PDF_WORKER_FAILED")
    worker_check(True)
    emit("PERSISTENT_PDF_RUNTIME=PASS")
env_changed=False
def signal_block(*_):raise Block("OPERATOR_INTERRUPTED")
signal.signal(signal.SIGTERM,signal_block);signal.signal(signal.SIGINT,signal_block)
try:
    verify_seal(PREV,"rollback-sha256.json",PREV_SEAL)
    gate((PREV/"state").read_text().strip()=="PHASE5C5B_LOCAL_ISSUANCE_ACTIVATION=PASS","ISSUANCE_ACCEPTANCE_STATE")
    prior=json.loads((PREV/"activation-state.json").read_text())
    gate(prior["candidate_sha256"]==OLD_HASH,"ACCEPTED_ENVIRONMENT_HASH")
    emit("ACCEPTED_ISSUANCE_ACTIVATION_AND_RECOVERY=PASS")
    pins={
        S/"app/Http/Controllers/Api/BambodiaMcpController.php":"99b3d158d9686ae22dc836c907a63e87ae4f2530",
        S/"app/Support/Mcp/InvoiceLifecycleTools.php":"48709f9e0c25cac320f264344c539e35bc064bd2",
        S/"app/Support/Invoices/InvoiceLifecycleService.php":"cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96",
        S/"app/Support/Invoices/InvoiceNumberAllocator.php":"d9a3e504ad376b051453938cb124ca4c69da4d8f",
        S/"app/Support/Invoices/InvoiceSourceState.php":"9497145a212181a4df8dd60939e8fb58ed0a7289",
        S/"app/Support/Invoices/InvoiceVoidService.php":"c6832a16e630a4c6b4fcd4e41567955b3115cf7c",
        S/"app/Support/Invoices/IssuedInvoiceDocumentReader.php":"87c40423651383004773946a5ef04aac0b438ca5",
        S/"app/Support/Invoices/InvoicePdfStorage.php":"8d5ea133e51fcfedac9d55434c0e5076305e42cc",
        S/"app/Policies/MarketplaceInvoicePolicy.php":"c1b79b339e4556e8721e748ebfc90335f66ebb1f",
        S/"app/Models/AuditEvent.php":"3eef90aaa2799efffc52557af2dcb2aac662dd85",
        S/"config/invoice_lifecycle.php":"4ec7e3abf85bf458378d2dbb63e3abd592a7a72d",
        S/"app/Support/Invoices/InvoicePdfService.php":"34ced056f8389e41eb4b997dd635ed9b74320903",
        S/"app/Support/Invoices/MultilingualInvoicePdfRenderer.php":"b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc",
        S/"app/Support/Invoices/InvoicePdfSocketClient.php":"03b52818d35c5d88e3377d1744b57ba9c58878b8",
        ENTRY:"62e50203da2f30aa8887aa676b6e9dda8d23fd4d",
        UNITS/RENDER:"5a6e225bf883c5e823b3735bf345e6b38bb88a5a",
        UNITS/WORKER:"562c62bd5b9807161833485746263cb7cb7c46bb",
        UNITS/TIMER:"72f3e1bb910bcee058efb0951de6ba4871cf9e89"}
    for p,h in pins.items():
        checked_file(p)
        gate(blob(p)==h,"ACCEPTED_SOURCE_DRIFT_"+p.name)
    emit("ACCEPTED_VOID_ISSUANCE_AND_PDF_SOURCE_PINS=PASS")
    meta=checked_file(ENV)
    gate([meta.st_uid,meta.st_gid,stat.S_IMODE(meta.st_mode)]==[0,62000,0o640] and not os.listxattr(ENV,follow_symlinks=False),"ENVIRONMENT_METADATA_DRIFT")
    old=ENV.read_bytes();gate(sha(old)==OLD_HASH,"ENVIRONMENT_BASELINE_DRIFT")
    before=app_report(False)
    gate(before["db"]==prior["database_identity_sha256"] and before["read"]==prior["read"],"ACCEPTED_DATABASE_OR_READ_DEFINITION_DRIFT")
    native_review(before)
    new=candidate_env(old);verify_candidate_env(old,new)
    services();renderer_ready();health()
    unchanged_paths=(S/"routes/web.php",S/"app/Http/Controllers/MarketplaceInvoiceController.php",UNITS/GATEWAY,UNITS/FPM,CONF,pathlib.Path("/etc/bambodia/php-fpm.conf"),pathlib.Path("/etc/bambodia/http-gateway.conf"),pathlib.Path("/www/server/nginx/conf/enable-php-bambodia-85.conf"),pathlib.Path("/www/server/panel/vhost/nginx/bambodia.com.conf"),pathlib.Path("/www/server/php/85/etc/php-fpm.conf"),pathlib.Path("/www/server/nginx/conf/enable-php-85.conf"))
    unchanged={str(p):sha(p.read_bytes()) for p in unchanged_paths}
    # Seal the exact preactivation environment and read-only baseline only.
    # Never roll back database rows, nor stop the active PDF worker.
    for name,data in {"env.original":old,"activation-state.json":json.dumps({"env_sha256":OLD_HASH,"candidate_sha256":sha(new),"env_meta":[0,62000,0o640],"database_identity_sha256":before["db"],"counts":before["counts"],"read":before["read"],"write":before["write"],"native_routes":before["native_routes"],"native_exposure_accepted":ACCEPT_NATIVE,"unchanged":unchanged},sort_keys=True).encode()}.items():
        (REC/name).write_bytes(data)
    seal={n:sha((REC/n).read_bytes()) for n in ("env.original","activation-state.json")}
    (REC/"rollback-sha256.json").write_text(json.dumps(seal,indent=2)+"\n")
    digest=sha((REC/"rollback-sha256.json").read_bytes())
    verify_seal(REC,"rollback-sha256.json",digest)
    emit("ROLLBACK_SHA256="+digest)
    record("VOID_ACTIVATION_PREFLIGHT=PASS")
    gate(ENV.read_bytes()==old and all(sha(pathlib.Path(p).read_bytes())==h for p,h in unchanged.items()),"PREACTIVATION_ENV_OR_ROUTE_DRIFT")
    env_changed=True
    atomic(ENV,new,0,62000,0o640)
    gate(ENV.read_bytes()==new,"ENVIRONMENT_READBACK")
    after=app_report(True)
    gate(after["db"]==before["db"] and after["read"]==before["read"] and after["write"][:3]==before["write"] and after["native_routes"]==before["native_routes"],"DATABASE_ROUTE_OR_PREVIOUS_DEFINITION_DRIFT")
    emit("EXISTING_ISSUANCE_AND_READ_DEFINITIONS_UNCHANGED=PASS")
    services();health()
    gate(all(blob(p)==h for p,h in pins.items()),"PROTECTED_SOURCE_DRIFT")
    gate(all(sha(pathlib.Path(p).read_bytes())==h for p,h in unchanged.items()),"WEB_OR_SERVICE_CONFIGURATION_DRIFT")
    gate(ENV.read_bytes()==new,"FINAL_ENVIRONMENT_DRIFT")
    emit("PROTECTED_RUNTIME_AND_WEB_CONFIGURATION_UNCHANGED=YES")
    record("PHASE5C5C_LOCAL_VOID_ACTIVATION=PASS")
    emit("ENVIRONMENT_SHA256="+sha(new))
    emit("VOID_GATE_CHANGED=1")
    emit("DATABASE_MIGRATIONS=0")
    emit("INVOICE_WRITE_CALLS_IN_OPERATOR=0")
    emit("POST_ACTIVATION_CONNECTED_51_TOOL_VERIFICATION=REQUIRED")
except BaseException as exc:
    emit("ACTIVATION_BLOCKER="+label(exc));location(exc)
    if not env_changed:
        emit("PRODUCTION_ACTIVATION_CHANGES=0");sys.exit(1)
    try:
        verify_seal(REC,"rollback-sha256.json",digest)
        gate(ENV.read_bytes() in (old,new),"ROLLBACK_ENVIRONMENT_CONCURRENT_CHANGE")
        if ENV.read_bytes()==new:atomic(ENV,old,0,62000,0o640)
        gate(sha(ENV.read_bytes())==OLD_HASH,"ROLLBACK_ENVIRONMENT_DRIFT")
        # Disable future void actions while preserving issuance and PDF runtime.
        # Never reverse legitimate concurrent invoice operations or delete data.
        services();health()
        restored=app_report(False)
        gate(restored["db"]==before["db"] and restored["read"]==before["read"] and restored["write"]==before["write"] and restored["native_routes"]==before["native_routes"],"ROLLBACK_GATE_CONTEXT")
        record("ROLLBACK=PASS")
    except BaseException as rollback_exc:
        emit("ROLLBACK=MANUAL_REVIEW_REQUIRED");emit("ROLLBACK_BLOCKER="+label(rollback_exc));location(rollback_exc)
    sys.exit(1)
