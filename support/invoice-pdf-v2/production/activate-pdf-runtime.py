#!/usr/bin/python3
"""Phase 5C.5A: controlled PDF-only activation; no invoice lifecycle writes."""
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
OLD_HASH="aa9364d6cf131fa115354965d5a16eef7f3f20f9938dc05f02c1a8b27d5d63a1"
PREV=pathlib.Path("/var/backups/bambodia-phase5c4c3-139nf21o")
PREV_SEAL="0c17b9298c4d807d47e5cb8fb5bf5b45f0ada849dfed1b5d947789536ccb6156"
GATES=("INVOICES_PDF_ENABLED","INVOICES_PDF_MULTILINGUAL_ENABLED","INVOICES_PDF_WORKER_ENABLED")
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
    fd,tmp=tempfile.mkstemp(prefix=".phase5c5a-",dir=p.parent)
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
gate(os.geteuid()==0 and sys.argv[1:]==["--apply"],"EXPLICIT_APPLY_REQUIRED")
lock=open("/var/lock/bambodia-phase5c4c3.lock","a+")
fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
REC=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase5c5a-",dir="/var/backups"))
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
$yes=["issuance_enabled","billing_identity_approved","numbering_reconciled","mcp_read_enabled"];
$no=["native_issuance_enabled","void_enabled","pdf_recovery_enabled","delivery_worker_enabled","delivery_enabled","mcp_write_enabled"];
foreach($yes as $k)if(($c[$k]??null)!==true)exit(41);
foreach($no as $k)if(($c[$k]??null)!==false)exit(42);
if(config('commerce.enabled')!==true || config('invoices.enabled')!==true)exit(43);
$flags=[];
foreach(["pdf_enabled","pdf_multilingual_enabled","pdf_worker_enabled"] as $k)$flags[$k]=$c[$k]??null;
$db=\Illuminate\Support\Facades\DB::connection();
if($db->getDriverName()!=="mysql" || $db->selectOne("SELECT DATABASE() AS db")->db!==$db->getDatabaseName())exit(44);
$counts=[];
foreach(["marketplace_invoices","marketplace_invoice_snapshots","marketplace_invoice_number_reservations","marketplace_invoice_documents","marketplace_invoice_voids","marketplace_invoice_outbox"] as $table)$counts[$table]=$db->table($table)->count();
echo json_encode(["db"=>hash("sha256",$db->getDatabaseName()),"flags"=>$flags,"counts"=>$counts],JSON_THROW_ON_ERROR),"\n";
'''
    data=json.loads(as_app([PHP,"-r",php],"EFFECTIVE_GATE_AND_COUNTS"))
    gate(all(v is on for v in data["flags"].values()) and len(data["flags"])==3,"EFFECTIVE_PDF_GATE_MISMATCH")
    gate(len(data["counts"])==6 and all(type(v) is int and v>=0 for v in data["counts"].values()),"INVOICE_COUNT_SHAPE")
    # All six tables were empty at intermediate acceptance. Do not activate
    # a worker with any pre-existing records, drafts, documents or intents.
    gate(all(v==0 for v in data["counts"].values()),"EXISTING_INVOICE_DATA_REVIEW_REQUIRED")
    emit("INVOICE_TABLES_EMPTY=6/6")
    emit("PROHIBITED_LIFECYCLE_GATES=OFF")
    emit("EFFECTIVE_PDF_GATES="+("3/3_ON" if on else "3/3_OFF"))
    return data["db"]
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
def journal_rows(*args):
    # Current boot, dedicated unit only; raw output stays in the private log.
    out=run(["journalctl","-b","-u",WORKER,"--no-pager","-o","json",*args],"WORKER_JOURNAL",20)
    return [json.loads(line) for line in out.splitlines() if line.strip()]
def worker_outcomes(rows):
    boot=pathlib.Path("/proc/sys/kernel/random/boot_id").read_text().strip().replace("-","")
    outcomes={}
    for row in rows:
        msg=row.get("MESSAGE")
        if not isinstance(msg,str) or not msg.startswith("WORKER_RESULT="):continue
        gate(row.get("_SYSTEMD_UNIT")==WORKER and row.get("_TRANSPORT")=="stdout" and row.get("_BOOT_ID")==boot,"WORKER_JOURNAL_PROVENANCE")
        inv=row.get("_SYSTEMD_INVOCATION_ID","")
        stamp=row.get("__MONOTONIC_TIMESTAMP","")
        gate(isinstance(inv,str) and re.fullmatch(r"[0-9a-f]{32}",inv) and isinstance(stamp,str) and stamp.isdigit() and int(stamp)>0,"WORKER_JOURNAL_INVOCATION")
        gate(inv not in outcomes,"WORKER_DUPLICATE_OUTCOME")
        outcomes[inv]=(msg,int(stamp))
    return outcomes
def journal_checkpoint():
    rows=journal_rows("-n","50")
    gate(bool(rows),"WORKER_JOURNAL_EMPTY")
    cursor=rows[-1].get("__CURSOR","")
    gate(isinstance(cursor,str) and 0<len(cursor)<2048 and "\n" not in cursor and "\0" not in cursor,"WORKER_JOURNAL_CURSOR")
    return cursor
def wait_idle_evidence(cursor,timeout,exact_one):
    deadline=time.monotonic()+timeout
    while time.monotonic()<deadline:
        outcomes=worker_outcomes(journal_rows("--after-cursor="+cursor))
        gate(all(msg=="WORKER_RESULT=idle" for msg,_ in outcomes.values()),"UNEXPECTED_WORKER_OUTCOME")
        if outcomes and active(WORKER)=="inactive":
            gate(not exact_one or len(outcomes)==1,"MANUAL_WORKER_INVOCATION_COUNT")
            gate(prop(WORKER,"Result")=="success" and prop(WORKER,"ExecMainStatus")=="0","IDLE_WORKER_EXIT")
            return outcomes
        if active(WORKER)=="failed":raise Block("WORKER_EXECUTION_FAILED")
        time.sleep(.5)
    raise Block("WORKER_IDLE_JOURNAL_NOT_ESTABLISHED")
def timer_bus_property(key):
    return run(["busctl","--system","get-property","org.freedesktop.systemd1",
        "/org/freedesktop/systemd1/unit/bambodia_2dinvoice_2dworker_2etimer",
        "org.freedesktop.systemd1.Timer",key],"TIMER_DBUS_"+key,10).decode().strip()
def timer_trigger_us():
    raw=timer_bus_property("LastTriggerUSecMonotonic")
    match=re.fullmatch(r"t ([0-9]+)",raw)
    gate(match is not None,"TIMER_DBUS_TIMESTAMP_TYPE")
    value=int(match.group(1))
    gate(0<=value<=time.monotonic_ns()//1000,"TIMER_DBUS_TIMESTAMP_RANGE")
    return value
def timer_preflight():
    gate(timer_bus_property("Unit")=='s "'+WORKER+'"',"TIMER_TARGET_UNIT")
    prior=timer_trigger_us()
    emit("TIMER_DBUS_INTERFACE=PASS")
    return prior
def wait_timer_idle(cursor,manual_ids,baseline,started_us):
    deadline=time.monotonic()+55
    while time.monotonic()<deadline:
        trigger=timer_trigger_us()
        outcomes=worker_outcomes(journal_rows("--after-cursor="+cursor))
        gate(not (manual_ids & set(outcomes)),"TIMER_WORKER_INVOCATION_NOT_NEW")
        gate(all(msg=="WORKER_RESULT=idle" for msg,_ in outcomes.values()),"UNEXPECTED_TIMER_WORKER_OUTCOME")
        if active(WORKER)=="failed":raise Block("TIMER_WORKER_EXECUTION_FAILED")
        if trigger>baseline and trigger>=started_us and any(stamp>=trigger for _,stamp in outcomes.values()) and active(WORKER)=="inactive":
            gate(prop(WORKER,"Result")=="success" and prop(WORKER,"ExecMainStatus")=="0","TIMER_WORKER_EXIT")
            emit("TIMER_DBUS_TRIGGER_ADVANCED=YES")
            emit("TIMER_WORKER_JOURNAL_INVOCATION=PASS")
            return
        time.sleep(.5)
    emit("TIMER_TRIGGER_ADVANCED="+str(trigger>baseline))
    emit("TIMER_TRIGGER_AFTER_ENABLE_BOUNDARY="+str(trigger>=started_us))
    emit("TIMER_FRESH_IDLE_INVOCATIONS="+str(len(outcomes)))
    raise Block("TIMER_TRIGGER_AND_IDLE_EVIDENCE_NOT_ESTABLISHED")
def idle_worker():
    gate(active(TIMER)=="inactive" and enabled(TIMER)=="disabled" and active(WORKER)=="inactive","MANUAL_WORKER_BASELINE")
    cursor=journal_checkpoint()
    sc("start",WORKER,code="IDLE_WORKER_START",timeout=160)
    outcomes=wait_idle_evidence(cursor,15,True)
    emit("WORKER_RESULT=idle")
    emit("MANUAL_WORKER_JOURNAL_INVOCATION=PASS")
    return set(outcomes)
def candidate_env(old):
    # The pinned accepted environment may omit disabled-by-default flags.
    # Change only simple existing assignments or append explicitly absent
    # keys. The installed Dotenv parser independently verifies semantics.
    result=old
    for key in GATES:
        k=key.encode()
        assignment=rb"(?m)^[ \t]*(?:export[ \t]+)?"+k+rb"[ \t]*="
        matches=list(re.finditer(assignment,old))
        gate(len(matches)<=1,"PDF_ENV_FLAG_DUPLICATE_"+key)
        if not matches:
            newline=b"\r\n" if b"\r\n" in old and b"\n" not in old.replace(b"\r\n",b"") else b"\n"
            result+=(b"" if not result or result.endswith(b"\n") else newline)+k+b"=true"+newline
            emit("PDF_ENV_FLAG_ADDED="+key)
            continue
        pat=rb"(?mi)^([ \t]*(?:export[ \t]+)?"+re.escape(k)+rb"[ \t]*=[ \t]*)(?:false|\(false\)|\"(?:false|\(false\))\"|'(?:false|\(false\))')([ \t]*(?:#[^\r\n]*)?\r?)$"
        result,n=re.subn(pat,lambda m:m.group(1)+b"true"+m.group(2),result)
        gate(n==1,"PDF_ENV_FLAG_SHAPE_"+key)
        emit("PDF_ENV_FLAG_REPLACED="+key)
    return result
def verify_candidate_env(old,new):
    # Send both private byte strings via stdin, not command arguments,
    # environment variables, temporary public files or terminal output.
    # Compare the complete parsed map, not just the three selected flags.
    php=r'''
require "vendor/autoload.php";
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $old=\Dotenv\Dotenv::parse($input["old"]);
    $new=\Dotenv\Dotenv::parse($input["new"]);
    foreach(["INVOICES_PDF_ENABLED","INVOICES_PDF_MULTILINGUAL_ENABLED","INVOICES_PDF_WORKER_ENABLED"] as $key){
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

env_changed=False;drop_created=False;dir_created=False;renderer_enable_attempted=False;renderer_restart_attempted=False;timer_attempted=False
def signal_block(*_):raise Block("OPERATOR_INTERRUPTED")
signal.signal(signal.SIGTERM,signal_block);signal.signal(signal.SIGINT,signal_block)
try:
    verify_seal(PREV,"rollback-quiescent-sha256.json",PREV_SEAL)
    gate((PREV/"state").read_text().strip()=="PHASE5C4C3_INSTALLATION=PASS","INSTALLATION_STATE")
    emit("ACCEPTED_INSTALLATION_AND_RECOVERY=PASS")
    last=pathlib.Path("/var/backups/bambodia-phase5c5a-rcu0e2jk")
    verify_seal(last,"rollback-sha256.json","ed18593f458b3a425da6d7e5ebe777ef4f1398bbcd68d40c3f5a415ce2cd8f5a")
    gate((last/"state").read_text().strip()=="ROLLBACK=PASS","PREVIOUS_ACTIVATION_ROLLBACK_STATE")
    last_timer=pathlib.Path("/var/backups/bambodia-phase5c5a-4hmwhyc_")
    verify_seal(last_timer,"rollback-sha256.json","ed18593f458b3a425da6d7e5ebe777ef4f1398bbcd68d40c3f5a415ce2cd8f5a")
    gate((last_timer/"state").read_text().strip()=="ROLLBACK=PASS","PREVIOUS_TIMER_ROLLBACK_STATE")
    emit("PREVIOUS_ACTIVATION_ROLLBACK=VERIFIED")
    pins={
        UNITS/RENDER:"5a6e225bf883c5e823b3735bf345e6b38bb88a5a",
        UNITS/WORKER:"562c62bd5b9807161833485746263cb7cb7c46bb",
        UNITS/TIMER:"72f3e1bb910bcee058efb0951de6ba4871cf9e89",
        UNITS/FPM:"c2e41fa2b1045d3ec73f3f161e47e30ea7e2ceb5",
        ENTRY:"62e50203da2f30aa8887aa676b6e9dda8d23fd4d",
        S/"config/invoice_lifecycle.php":"4ec7e3abf85bf458378d2dbb63e3abd592a7a72d",
        S/"app/Policies/MarketplaceInvoicePolicy.php":"c1b79b339e4556e8721e748ebfc90335f66ebb1f",
        S/"app/Models/MarketplaceInvoiceOutbox.php":"30b8c67fd7271ebc76cbb9881a3587202bdc0e0e",
        S/"app/Support/Invoices/InvoicePdfService.php":"34ced056f8389e41eb4b997dd635ed9b74320903",
        S/"app/Support/Invoices/InvoicePdfStorage.php":"8d5ea133e51fcfedac9d55434c0e5076305e42cc",
        S/"app/Support/Invoices/InvoicePdfSocketClient.php":"03b52818d35c5d88e3377d1744b57ba9c58878b8",
        S/"app/Support/Invoices/MultilingualInvoicePdfRenderer.php":"b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc",
        S/"app/Support/Mcp/InvoiceLifecycleTools.php":"48709f9e0c25cac320f264344c539e35bc064bd2",
        pathlib.Path("/opt/bambodia-invoice-renderer/socket-broker.py"):"55dfa0c515e69c01375f926f9de8dfa952cc040d",
        pathlib.Path("/opt/bambodia-invoice-renderer/runtime-directory.sh"):"477974cc0f9e10a7e46c883f7e8b93769ce3c5be"}
    for p,h in pins.items():checked_file(p);gate(blob(p)==h,"ACCEPTED_RUNTIME_FILE_DRIFT")
    gate(noentry(DROP),"RENDERER_DROPIN_EXISTS")
    for unit in (RENDER,WORKER,TIMER,FPM,GATEWAY):
        gate(prop(unit,"FragmentPath")==str(UNITS/unit) and prop(unit,"DropInPaths")=="" and prop(unit,"NeedDaemonReload")=="no","UNIT_EFFECTIVE_CONFIGURATION_DRIFT")
    gate(active(RENDER)=="active" and enabled(RENDER)=="disabled" and prop(RENDER,"Restart")=="no","RENDERER_BASELINE_STATE")
    gate(active(WORKER)=="inactive" and active(TIMER)=="inactive" and enabled(TIMER)=="disabled","WORKER_TIMER_BASELINE_STATE")
    for u in (FPM,GATEWAY):gate(active(u)=="active" and enabled(u)=="enabled","DEDICATED_SITE_SERVICE_NOT_READY")
    unchanged_paths=(UNITS/GATEWAY,pathlib.Path("/etc/bambodia/php-fpm.conf"),pathlib.Path("/etc/bambodia/http-gateway.conf"),pathlib.Path("/www/server/nginx/conf/enable-php-bambodia-85.conf"),pathlib.Path("/www/server/panel/vhost/nginx/bambodia.com.conf"),pathlib.Path("/www/server/php/85/etc/php-fpm.conf"),pathlib.Path("/www/server/nginx/conf/enable-php-85.conf"))
    unchanged={p:sha(p.read_bytes()) for p in unchanged_paths}
    meta=checked_file(ENV);gate([meta.st_uid,meta.st_gid,stat.S_IMODE(meta.st_mode)]==[0,62000,0o640] and not os.listxattr(ENV,follow_symlinks=False),"ENVIRONMENT_METADATA_DRIFT")
    old=ENV.read_bytes();gate(sha(old)==OLD_HASH,"ENVIRONMENT_BASELINE_DRIFT")
    db=app_report(False)
    new=candidate_env(old)
    verify_candidate_env(old,new)
    renderer_ready();worker_check(False);health()
    prior=worker_outcomes(journal_rows("-n","50"))
    gate(bool(prior),"PREVIOUS_WORKER_JOURNAL_EVIDENCE_MISSING")
    gate(all(msg in ("WORKER_RESULT=idle","WORKER_RESULT=disabled") for msg,_ in prior.values()),"PREVIOUS_WORKER_OUTCOME_REVIEW")
    journal_checkpoint()
    emit("WORKER_JOURNAL_EVIDENCE_PREFLIGHT=PASS")
    timer_preflight()
    # Fresh recovery is limited to files/state changed by this activation;
    # no stale database restoration, no site ownership changes.
    for name,data in {"env.original":old,"renderer-unit.original":(UNITS/RENDER).read_bytes(),"activation-state.json":json.dumps({"env_sha256":OLD_HASH,"candidate_sha256":sha(new),"env_meta":[0,62000,0o640],"renderer_active":True,"renderer_enabled":False,"restart":"no","timer_active":False,"timer_enabled":False,"dropin_absent":True,"database_identity_sha256":db}).encode()}.items():
        (REC/name).write_bytes(data)
    seal={n:sha((REC/n).read_bytes()) for n in ("env.original","renderer-unit.original","activation-state.json")}
    (REC/"rollback-sha256.json").write_text(json.dumps(seal,indent=2)+"\n")
    digest=sha((REC/"rollback-sha256.json").read_bytes())
    verify_seal(REC,"rollback-sha256.json",digest)
    emit("ROLLBACK_SHA256="+digest)
    record("PDF_RUNTIME_PREFLIGHT=PASS")
    DROP.mkdir(mode=0o755);dir_created=True;os.chmod(DROP,0o755)
    drop_created=True
    atomic(CONF,DROP_BYTES,0,0,0o644)
    sc("daemon-reload",code="RENDERER_DAEMON_RELOAD")
    gate(prop(RENDER,"Restart")=="on-failure" and prop(RENDER,"RestartUSec")=="5s" and prop(RENDER,"DropInPaths")==str(CONF),"RENDERER_RESTART_POLICY")
    renderer_enable_attempted=True
    sc("enable",RENDER,code="RENDERER_BOOT_ENABLE")
    gate(enabled(RENDER)=="enabled","RENDERER_BOOT_STATE")
    renderer_restart_attempted=True
    sc("restart",RENDER,code="CONTROLLED_RENDERER_RESTART",timeout=75)
    renderer_ready();worker_check(False)
    record("RENDERER_BOOT_AND_RESTART_POLICY=PASS")
    gate(app_report(False)==db and ENV.read_bytes()==old,"PREACTIVATION_CONTEXT_DRIFT")
    env_changed=True
    atomic(ENV,new,0,62000,0o640)
    gate(ENV.read_bytes()==new,"ENVIRONMENT_READBACK")
    gate(app_report(True)==db,"DATABASE_CONTEXT_DRIFT")
    worker_check(True)
    health()
    manual_ids=idle_worker()
    gate(app_report(True)==db,"POST_IDLE_DATABASE_CONTEXT_DRIFT")
    record("PDF_GATES_AND_IDLE_WORKER=PASS")
    timer_cursor=journal_checkpoint()
    baseline=timer_preflight()
    started_us=time.monotonic_ns()//1000
    timer_attempted=True
    sc("enable","--now",TIMER,code="WORKER_TIMER_ENABLE",timeout=60)
    gate(enabled(TIMER)=="enabled" and active(TIMER)=="active","WORKER_TIMER_STATE")
    wait_timer_idle(timer_cursor,manual_ids,baseline,started_us)
    gate(app_report(True)==db and ENV.read_bytes()==new,"FINAL_GATE_CONTEXT_DRIFT")
    for p,h in pins.items():gate(blob(p)==h,"PROTECTED_RUNTIME_FILE_DRIFT")
    gate(all(sha(p.read_bytes())==h for p,h in unchanged.items()),"SITE_CONFIGURATION_DRIFT")
    emit("DEDICATED_AND_SHARED_WEB_CONFIGURATION_UNCHANGED=YES")
    gate(active(RENDER)=="active" and enabled(RENDER)=="enabled" and active(TIMER)=="active" and enabled(TIMER)=="enabled","FINAL_SERVICE_STATE")
    health()
    record("PHASE5C5A_PDF_RUNTIME_ACTIVATION=PASS")
    emit("ENVIRONMENT_SHA256="+sha(new))
    emit("TIMER_TRIGGERED_WORKER=idle")
    emit("PDF_GATES_CHANGED=3")
    emit("LIFECYCLE_WRITE_VOID_RECOVERY_DELIVERY=OFF")
    emit("DATABASE_MIGRATIONS=0")
    emit("REAL_INVOICE_OPERATIONS=0")
    emit("POST_ACTIVATION_CONNECTED_49_TOOL_VERIFICATION=REQUIRED")
except BaseException as exc:
    emit("ACTIVATION_BLOCKER="+label(exc));location(exc)
    if not any((env_changed,drop_created,dir_created,renderer_enable_attempted,renderer_restart_attempted,timer_attempted)):
        emit("PRODUCTION_ACTIVATION_CHANGES=0")
        sys.exit(1)
    try:
        verify_seal(REC,"rollback-sha256.json",digest)
        if timer_attempted:
            sc("disable","--now",TIMER,code="ROLLBACK_TIMER_DISABLE")
        gate(active(TIMER)=="inactive" and enabled(TIMER)=="disabled","ROLLBACK_TIMER_STATE")
        # Let a running worker finish; do not kill an in-flight transaction.
        for _ in range(160):
            if active(WORKER) in ("inactive","failed"):break
            time.sleep(1)
        gate(active(WORKER) in ("inactive","failed"),"ROLLBACK_WORKER_STILL_RUNNING")
        if env_changed:
            gate(ENV.read_bytes() in (old,new),"ROLLBACK_ENVIRONMENT_CONCURRENT_CHANGE")
            if ENV.read_bytes()==new:atomic(ENV,old,0,62000,0o640)
        gate(sha(ENV.read_bytes())==OLD_HASH,"ROLLBACK_ENVIRONMENT_DRIFT")
        if renderer_enable_attempted:sc("disable",RENDER,code="ROLLBACK_RENDERER_BOOT")
        if drop_created and not noentry(CONF):
            gate(not CONF.is_symlink() and CONF.read_bytes()==DROP_BYTES,"ROLLBACK_DROPIN_DRIFT")
            CONF.unlink()
        if dir_created:DROP.rmdir()
        sc("daemon-reload",code="ROLLBACK_DAEMON_RELOAD")
        if active(RENDER)!="active":
            sc("start",RENDER,code="ROLLBACK_RENDERER_START",timeout=75)
        renderer_ready();worker_check(False)
        gate(enabled(RENDER)=="disabled" and prop(RENDER,"Restart")=="no","ROLLBACK_RENDERER_POLICY")
        gate(app_report(False)==db,"ROLLBACK_GATE_CONTEXT")
        health()
        record("ROLLBACK=PASS")
    except BaseException as rollback_exc:
        emit("ROLLBACK=MANUAL_REVIEW_REQUIRED");emit("ROLLBACK_BLOCKER="+label(rollback_exc));location(rollback_exc)
    sys.exit(1)
