#!/usr/bin/env python3
"""Phase 4E.6C.1 prepare/read-only activation/known-byte rollback. Never migrates."""
import base64, contextlib, fcntl, hashlib, inspect, json, os, pathlib, re, runpy, secrets, shutil, stat, subprocess, sys, tempfile, time
ROOT=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
OP=pathlib.Path("/root/bambodia-phase4e8-corrected.Wu9byPu4")
REC=pathlib.Path("/root/bambodia-phase4e6-post-deployment.NRqOaWkN")
JOURNAL=pathlib.Path("/var/backups/bambodia-phase4e6-deploy.hzuejyrb")
REC_PIN="368ecd4e39d2141dd0e2eba8a34475f4e0bf3c96"
EVIDENCE_PIN="c307acc0e27883d83981885d2a69b5785f0eb6a19e0b6029bf44e1f5cc96bc8d"
DIR=pathlib.Path(__file__).resolve().parent
PHP="/www/server/php/85/bin/php"
FLAG=b"INVOICES_ENABLED"
WRITE=b"INVOICES_DRAFT_WRITES_ENABLED"
def need(ok,label):
    if not ok: raise RuntimeError(label)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def private(p,mode,directory=False):
    need(p.resolve()==p and not p.is_symlink(),"PRIVATE_PATH")
    st=p.stat()
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==mode,"PRIVATE_MODE")
    need(stat.S_ISDIR(st.st_mode) if directory else stat.S_ISREG(st.st_mode) and st.st_nlink==1,"PRIVATE_TYPE")
def replace_once(s,old,new):
    need(s.count(old)==1,"PINNED_TRANSFORM_ANCHOR")
    return s.replace(old,new,1)
def candidate(raw):
    need(b"\0" not in raw and b"\r" not in raw and len(raw)<1048576,"ENV_FORMAT")
    # Match only complete canonical assignments; reject ambiguous mentions,
    # including quoted/indirect values, export syntax and duplicate keys.
    for key in (FLAG,WRITE):
        matches=[line for line in raw.splitlines(keepends=True) if re.match(rb"^[ \t]*(?:export[ \t]+)?"+key+rb"[ \t]*=",line)]
        need(len(matches)<=1,"DUPLICATE_INVOICE_FLAG")
        if matches:
            need(re.fullmatch(key+rb"=(?:false|0|\(false\))\n?",matches[0]) is not None,"NONCANONICAL_INVOICE_FLAG")
        if key==FLAG:
            if matches:
                line=matches[0];raw=replace_once(raw,line,key+b"=true"+(b"\n" if line.endswith(b"\n") else b""))
            else:
                raw+=(b"" if not raw or raw.endswith(b"\n") else b"\n")+key+b"=true\n"
    return raw
def selftest():
    for old in (b"A=1\n",b"A=1",b"INVOICES_ENABLED=false\nA=1\n",b"INVOICES_ENABLED=0",b"INVOICES_ENABLED=(false)\nINVOICES_DRAFT_WRITES_ENABLED=false\n"):
        new=candidate(old);need(new!=old and b"INVOICES_ENABLED=true" in new,"TEST_TRANSFORM")
        with tempfile.TemporaryDirectory() as d:
            p=pathlib.Path(d)/"env";p.write_bytes(old);p.chmod(0o600)
            def swap(expected,replacement):
                need(p.read_bytes()==expected,"TEST_UNKNOWN_DRIFT")
                tmp=p.with_name("replacement");tmp.write_bytes(replacement);tmp.chmod(0o600);os.replace(tmp,p)
            swap(old,new);need(p.read_bytes()==new,"TEST_APPLY")
            swap(new,old);need(p.read_bytes()==old and stat.S_IMODE(p.stat().st_mode)==0o600,"TEST_ROLLBACK")
    for bad in (b"INVOICES_ENABLED=true\n",b"INVOICES_ENABLED=false\nINVOICES_ENABLED=false\n",b"export INVOICES_ENABLED=false\n",b'INVOICES_ENABLED="false"\n',b"INVOICES_DRAFT_WRITES_ENABLED=true\n",b"A=1\r\n"):
        try:candidate(bad)
        except RuntimeError:continue
        raise RuntimeError("UNSAFE_ENV_ACCEPTED")
    print("INVOICE_READ_CONFIG_TRANSFORM_SELF_TEST=PASS")
    probe_selftest()
def semantic(old,new):
    code=r'''require '/www/wwwroot/bambodia-staging-qa/vendor/autoload.php';
try {
    $p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $a=\Dotenv\Dotenv::parse(base64_decode($p[0],true));
    $b=\Dotenv\Dotenv::parse(base64_decode($p[1],true));
    $false=fn($v)=>in_array(strtolower((string)$v),['false','(false)','0',''],true);
    if(!$false($a['INVOICES_ENABLED']??'') || !$false($a['INVOICES_DRAFT_WRITES_ENABLED']??'') ||
       ($b['INVOICES_ENABLED']??null)!=='true' || !$false($b['INVOICES_DRAFT_WRITES_ENABLED']??''))exit(2);
    unset($a['INVOICES_ENABLED'],$b['INVOICES_ENABLED']);ksort($a);ksort($b);
    if($a!==$b)exit(3);
    echo "DOTENV_ONLY_INVOICE_READ_FLAG_CHANGED=PASS\n";
}catch(Throwable $e){exit(4);}'''
    payload=json.dumps([base64.b64encode(x).decode() for x in (old,new)]).encode()
    out=subprocess.check_output([PHP,"-d","display_errors=0","-d","log_errors=0","-r",code],input=payload,stderr=subprocess.DEVNULL)
    need(out==b"DOTENV_ONLY_INVOICE_READ_FLAG_CHANGED=PASS\n","DOTENV_SEMANTIC_DIFF")
    print(out.decode(),end="",flush=True)
def load():
    need(os.geteuid()==0,"ROOT_REQUIRED");os.umask(0o077)
    for p in (DIR,OP,REC,JOURNAL):private(p,0o700,True)
    src=REC/"bambodia-phase4e6-source-recovery.py";private(src,0o600)
    need(blob(src.read_bytes())==REC_PIN,"SOURCE_RECOVERY_PIN")
    log=REC/"post-deployment-verification.log";private(log,0o600)
    need(sha(log.read_bytes())==EVIDENCE_PIN,"RECOVERY_EVIDENCE_PIN")
    need("FEATURE_DISABLED_CODE_AND_SCHEMA_RECOVERY=PASS" in log.read_text().splitlines(),"RECOVERY_EVIDENCE")
    S=runpy.run_path(str(src))
    for n,pin in S["OPERATOR_PINS"].items():
        p=OP/n;private(p,0o600);need(blob(p.read_bytes())==pin,"OPERATOR_PIN:"+n)
    private(JOURNAL/"protected.json",0o600)
    D=runpy.run_path(str(OP/"bambodia-phase4e6-deploy.py"))
    return S,D
def common(S,D,original,expected_env):
    T=D["T"];stage=D["STAGE"];pins=D["PINS"]
    T["stage_records"](stage);T["verify"](ROOT,pins,"candidate")
    j=T["load_journal"](ROOT,JOURNAL/"files",pins)
    need(j["phase"]=="code_installed","RELEASE_JOURNAL")
    for p in pins:need(T["metadata"](T["safe"](ROOT,p))==j["files"][p],"RELEASE_METADATA")
    T["check_manifest"](D["OAUTH"],D["OAUTH"]/"manifest.sha256",D["OAUTH_SHA"])
    S["verify_source"](ROOT,(D["OAUTH"]/"verified/live-source.sha256").read_bytes(),stage,pins,"candidate")
    p=D["protected"]()
    need(all(p[k]==original[k] for k in p if k!=".env"),"OAUTH_KEY_DRIFT")
    need(p[".env"]==[sha(expected_env),original[".env"][1]],"ENV_DRIFT")
    D["cache_gate"]()
def cli(D,enabled):
    src=(OP/"bambodia-phase4e6-cli-expectation.php").read_bytes()
    if enabled:
        src=replace_once(src,b"    foreach(['INVOICES_ENABLED','INVOICES_DRAFT_WRITES_ENABLED'] as $key)\n",b"    if(($raw['INVOICES_ENABLED']??null)!=='true')exit(91);\n    foreach(['INVOICES_DRAFT_WRITES_ENABLED'] as $key)\n")
        src=replace_once(src,b"$c->get('invoices.enabled',false)!==false",b"$c->get('invoices.enabled',false)!==true")
    return json.loads(subprocess.check_output(["setpriv","--reuid=1000","--regid=1000","--clear-groups","--no-new-privs","env","-i","PATH=/usr/bin:/bin","HOME=/tmp",PHP,"-d","display_errors=0","-d","log_errors=0"],input=src,cwd=ROOT,stderr=subprocess.DEVNULL))
@contextlib.contextmanager
def probe_directory(parent=pathlib.Path("/var/tmp")):
    # The original PHP identity gate accepts only an alphanumeric suffix.
    # Python tempfile's random alphabet also contains "_". Reserve the
    # hex-named directory atomically; never reuse an existing directory.
    for _ in range(16):
        p=parent/("bambodia-fpm-review."+secrets.token_hex(16))
        try:p.mkdir(mode=0o700)
        except FileExistsError:continue
        break
    else:raise RuntimeError("FPM_PROBE_DIRECTORY_COLLISION")
    try:
        need(re.fullmatch(r"bambodia-fpm-review\.[A-Za-z0-9]+",p.name) is not None,"FPM_PROBE_DIRECTORY_NAME")
        yield p
    finally:
        shutil.rmtree(p)
def diagnostic_probe(src):
    # Only replace empty diagnostic payloads; all rejection conditions,
    # response statuses and authorization/permission checks remain identical.
    for status,labels in (
        (404,("private_probe_identity_gate","private_probe_nonce_gate")),
        (409,("application_root_gate","controller_file_gate","controller_read_gate","expected_configuration_shape_gate"))):
        anchor=("report([],"+str(status)+");").encode()
        need(src.count(anchor)==len(labels),"PROBE_DIAGNOSTIC_ANCHOR_"+str(status))
        for label in labels:
            src=src.replace(anchor,("report(['"+label+"'=>false],"+str(status)+");").encode(),1)
    return src
DIAGNOSTIC_LABELS={"private_probe_identity_gate","private_probe_nonce_gate","application_root_gate","controller_file_gate","controller_read_gate","expected_configuration_shape_gate","safe_probe_completed","sapi","controller_fingerprint","root","opcache_refresh_safe","app_env","debug","mcp_enabled","mcp_writes","commerce_enabled","invoices_enabled","invoice_writes","config_cached","mail_driver","queue_driver","disk","db_identity_sha256","db_url_absent","app_key_present","php_version_id","worker_uid"}
def diagnostic_fields(head,body):
    status=re.search(rb"(?mi)^Status:\s*(\d{3})\b",head)
    code=status.group(1).decode() if status else "200"
    messages=["FCGI_HTTP_STATUS="+code]
    try:result=json.loads(body)
    except (ValueError,UnicodeError):return messages+["FPM_PROBE_JSON=NO"]
    if not isinstance(result,dict) or result.get("probe")!="bambodia-fpm-config-v1":return messages+["FPM_PROBE_IDENTITY=INVALID"]
    checks=result.get("checks")
    if not isinstance(checks,dict):return messages+["FPM_CHECK_RESPONSE=INVALID"]
    return messages+["FPM_CHECKS_RETURNED="+str(len(checks))]+["FPM_CHECK_FAILED="+k for k in sorted(DIAGNOSTIC_LABELS) if checks.get(k) is False]
def diagnostic_fcgi(D,probe,nonce):
    # The pinned transport still rejects HTTP 404/409 and non-success
    # probe responses. Instrument immediately before the original status gate.
    source=inspect.getsource(D["fcgi"])
    anchor='    need(b"Status: 409" not in head and b"Status: 404" not in head,"FCGI_STATUS")'
    source=replace_once(source,anchor,"    _diagnostic(head,body)\n"+anchor)
    ns=dict(D)
    ns["_diagnostic"]=lambda h,b:[print(m,flush=True) for m in diagnostic_fields(h,b)]
    exec(compile(source,"<pinned-fcgi-diagnostic>","exec"),ns)
    return ns["fcgi"](probe,nonce)
def probe_selftest():
    with tempfile.TemporaryDirectory() as tmp:
        parent=pathlib.Path(tmp)
        for _ in range(16):
            with probe_directory(parent) as p:
                need(p.is_dir() and stat.S_IMODE(p.stat().st_mode)==0o700,"PROBE_TEST_DIRECTORY")
                need(re.fullmatch(r"bambodia-fpm-review\.[0-9a-f]{32}",p.name) is not None,"PROBE_TEST_NAME")
                (p/"fixture").write_bytes(b"fixture")
            need(not p.exists(),"PROBE_TEST_CLEANUP")
    p=DIR/"bambodia-phase4e6-fpm-release-probe.php"
    if not p.is_file():p=OP/p.name
    src=p.read_bytes()
    need(blob(src)=="7b97df033908e5e9cc5a8bd6cf7e921db30ed4f8","PROBE_TEST_PIN")
    changed=diagnostic_probe(src)
    for label in ("private_probe_identity_gate","private_probe_nonce_gate","application_root_gate","controller_file_gate","controller_read_gate","expected_configuration_shape_gate"):
        need(changed.count(("'"+label+"'=>false").encode())==1,"PROBE_TEST_LABEL")
    need(changed.count(b"report([],404);")==0 and changed.count(b"report([],409);")==0,"PROBE_TEST_ANCHORS")
    test=diagnostic_fields(b"Status: 409 Conflict",b'{"probe":"bambodia-fpm-config-v1","checks":{"controller_fingerprint":false,"secret":false},"pass":false}')
    need(test==["FCGI_HTTP_STATUS=409","FPM_CHECKS_RETURNED=2","FPM_CHECK_FAILED=controller_fingerprint"],"PROBE_TEST_REDACTION")
    print("FPM_PROBE_ALPHANUMERIC_PATH_AND_DIAGNOSTICS_SELF_TEST=PASS")
def config_check(D,enabled,expected=None):
    got=cli(D,enabled)
    need(got["invoices_enabled"] is enabled and got["invoice_writes"] is False,"EFFECTIVE_FLAGS")
    if expected is not None:
        target=dict(expected,invoices_enabled=enabled)
        need(got==target,"EFFECTIVE_CONFIG_DRIFT")
    nonce=secrets.token_hex(32)
    with probe_directory() as p:
        os.chown(p,0,1000);p.chmod(0o750)
        print("FPM_PROBE_DIRECTORY_NAME=PASS",flush=True)
        probe=p/"probe.php";control=p/"expectation.json"
        probe.write_bytes(diagnostic_probe((OP/"bambodia-phase4e6-fpm-release-probe.php").read_bytes()))
        control.write_text(json.dumps({"expires_at":int(time.time())+120,"nonce_sha256":sha(nonce.encode()),"controller_blob":D["PINS"][D["CONTROLLER"]][1],"expected":got}))
        for f in (probe,control):os.chown(f,0,1000);f.chmod(0o640)
        result=diagnostic_fcgi(D,probe,nonce)
        need(result.get("pass") is True and len(result.get("checks",{}))==20 and all(v is True for v in result["checks"].values()),"FPM_EFFECTIVE_CONFIG")
    print("EFFECTIVE_FPM_CONFIGURATION=20/20",flush=True)
    print("INVOICE_READ_ENABLED="+("YES" if enabled else "NO"),flush=True)
    print("INVOICE_WRITE_DISABLED=YES",flush=True)
    return got
def schema(D,enabled):
    if not enabled:out=D["php"]("bambodia-phase4e6-release-db.php","post").decode()
    else:
        src=(OP/"bambodia-phase4e6-release-db.php").read_bytes()
        src=replace_once(src,b"    foreach(['INVOICES_ENABLED','INVOICES_DRAFT_WRITES_ENABLED'] as $flag)\n",b"    must(($env['INVOICES_ENABLED']??null)==='true','READ_FLAG');\n    foreach(['INVOICES_DRAFT_WRITES_ENABLED'] as $flag)\n")
        with tempfile.TemporaryDirectory(prefix="invoice-read-schema-",dir="/root") as tmp:
            p=pathlib.Path(tmp)
            (p/"release-db.php").write_bytes(src)
            (p/"bambodia-phase4e6-schema-post.php").write_bytes((OP/"bambodia-phase4e6-schema-post.php").read_bytes())
            out=subprocess.check_output([PHP,"-d","display_errors=0","-d","log_errors=0",str(p/"release-db.php"),"post"],env=D["ENV"],cwd=ROOT,stderr=subprocess.DEVNULL).decode()
    for m in ("ADDITIVE_SCHEMA_TABLES=3/3","ADDITIVE_SCHEMA_FOREIGN_KEYS=7/7","ADDITIVE_SCHEMA_CHECKS=3/3","ADDITIVE_SCHEMA_INDEXES=PASS","TARGET_MIGRATION_HISTORY=PASS","DISABLED_INVOICE_TABLES_EMPTY=YES","READ_ONLY_TRANSACTION_ROLLED_BACK=YES"):
        need(out.splitlines().count(m)==1,"SCHEMA_EVIDENCE")
    print(out,end="",flush=True)
def prepare(S,D):
    T=D["T"];original=json.loads(T["read"](JOURNAL/"protected.json"))
    old=T["read"](ROOT/".env");need(sha(old)==original[".env"][0],"ACCEPTED_ENVIRONMENT_DRIFT");new=candidate(old)
    common(S,D,original,old);semantic(old,new);schema(D,False);cfg=config_check(D,False)
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-invoice-read-config.",dir="/root"))
    print("PRIVATE_CONFIGURATION_JOURNAL="+str(work),flush=True)
    # Exact secret-bearing backup; root-only, never exported or printed.
    T["atomic"](work/"environment.before",old,[0,0,0o600])
    state={"original":original,"before_sha256":sha(old),"after_sha256":sha(new),"config":cfg,"prepared_at":int(time.time())}
    T["atomic"](work/"plan.json",(json.dumps(state,sort_keys=True)+"\n").encode(),[0,0,0o600])
    rehearsal=work/"rehearsal.env"
    try:
        T["atomic"](rehearsal,old,[0,0,0o600])
        need(T["read"](rehearsal)==old,"REHEARSAL_BASELINE")
        T["atomic"](rehearsal,new,[0,0,0o600])
        need(T["read"](rehearsal)==new,"REHEARSAL_APPLY")
        T["atomic"](rehearsal,old,[0,0,0o600])
        need(T["read"](rehearsal)==old and T["metadata"](rehearsal)==[0,0,0o600],"REHEARSAL_ROLLBACK")
    finally:
        if rehearsal.exists():rehearsal.unlink();T["sync_dir"](work)
    common(S,D,original,old)
    print("PRIVATE_ENVIRONMENT_BACKUP=PASS\nEXACT_CONFIG_APPLY_ROLLBACK_REHEARSAL=PASS\nPRODUCTION_ENVIRONMENT_UNCHANGED=YES\nPHASE4E6C1_PREPARATION=PASS",flush=True)
def plan(D,work):
    T=D["T"]
    need(re.fullmatch(r"/root/bambodia-invoice-read-config\.[A-Za-z0-9_]+",str(work)) is not None,"PLAN_PATH")
    private(work,0o700,True)
    for p in (work/"environment.before",work/"plan.json"):private(p,0o600)
    st=json.loads(T["read"](work/"plan.json"));old=T["read"](work/"environment.before");new=candidate(old)
    need(sha(old)==st["before_sha256"] and sha(new)==st["after_sha256"],"PLAN_HASH")
    need(st["original"]==json.loads(T["read"](JOURNAL/"protected.json")) and sha(old)==st["original"][".env"][0],"PLAN_ORIGINAL")
    semantic(old,new)
    return st,old,new
def approval(D,work,path):
    private(path,0o600);a=json.loads(path.read_bytes())
    need(a.get("scope")=="INVOICE_READ_ONLY" and a.get("plan")==str(work) and a.get("plan_sha256")==sha((work/"plan.json").read_bytes()) and a.get("coordinated") is True,"ACTIVATION_AUTHORIZATION")
    need(type(a.get("expires_at")) is int and 0<a["expires_at"]-time.time()<=900,"ACTIVATION_EXPIRY")
    c=a["commit"];need(re.fullmatch(r"[a-f0-9]{40}",c) is not None,"APPROVED_COMMIT")
    gh=D["gh"];repo=D["REPO"]
    need(gh("repos/"+repo+"/git/ref/heads/main")["object"]["sha"]==D["MAIN"],"MAIN_DRIFT")
    need(gh("repos/"+repo+"/git/ref/heads/"+D["BRANCH"])["object"]["sha"]==c,"BRANCH_DRIFT")
    need(gh("repos/"+repo+"/contents/support/operator/bambodia-phase4e6-invoice-read-activation.py?ref="+c)["sha"]==blob(pathlib.Path(__file__).read_bytes()),"ACTIVATION_OPERATOR_PIN")
    for key,names,wf in (("financial_run",{"sqlite","mysql"},"Bambodia Native Invoice Foundation Acceptance"),("browser_run",{"browser ("+b+", "+d+")" for b in ("chromium","firefox","webkit") for d in ("desktop","tablet","mobile")},"Bambodia Native Invoice Browser Acceptance")):
        rid=str(int(a[key]));r=gh("repos/"+repo+"/actions/runs/"+rid)
        need(r["head_sha"]==c and r["name"]==wf and r["status"]=="completed" and r["conclusion"]=="success","CI_RUN")
        jobs=gh("repos/"+repo+"/actions/runs/"+rid+"/jobs?per_page=100")["jobs"]
        need(len(jobs)==len(names) and {j["name"] for j in jobs}==names and all(j["conclusion"]=="success" for j in jobs),"CI_MATRIX")
    print("APPROVED_ACTIVATION_CI=11/11",flush=True)
def switch(S,D,work,auth=None):
    T=D["T"];st,old,new=plan(D,work)
    original=st["original"];meta=original[".env"][1];env=ROOT/".env"
    if auth is None:
        # Restoration must remain available when the enabled FPM/schema check fails.
        # Exact bytes, metadata, protected keys and source still must match.
        common(S,D,original,new)
        D["typed"]("ROLLBACK INVOICE READ "+st["after_sha256"][:12])
        common(S,D,original,new)
        T["atomic"](env,old,meta)
        print("ORIGINAL_ENVIRONMENT_BYTES_RESTORED=YES",flush=True)
        common(S,D,original,old);config_check(D,False,st["config"]);schema(D,False)
        print("INVOICE_READ_CONFIGURATION_ROLLBACK=PASS\nLIVE_38_TOOL_ACCEPTANCE=REQUIRED",flush=True);return
    approval(D,work,auth);common(S,D,original,old);schema(D,False);config_check(D,False,st["config"])
    D["typed"]("ENABLE INVOICE READ "+st["after_sha256"][:12])
    approval(D,work,auth);common(S,D,original,old);schema(D,False);config_check(D,False,st["config"])
    T["atomic"](work/"activation-started",auth.read_bytes(),[0,0,0o600])
    try:
        T["atomic"](env,new,meta)
        common(S,D,original,new);config_check(D,True,st["config"]);schema(D,True)
        common(S,D,original,new)
    except BaseException:
        # Never overwrite unknown bytes or changed metadata.
        now=T["read"](env)
        need(now in (old,new) and T["metadata"](env)==meta,"ACTIVATION_UNKNOWN_ENV_DRIFT")
        if now==new:T["atomic"](env,old,meta)
        common(S,D,original,old);config_check(D,False,st["config"]);schema(D,False)
        print("AUTOMATIC_CONFIG_ROLLBACK=PASS",flush=True);raise
    print("INVOICE_READ_CONFIGURATION=PASS\nLIVE_42_TOOL_AND_NATIVE_INTERFACE_ACCEPTANCE=REQUIRED\nINVOICE_WRITE_DISABLED=YES",flush=True)
def main():
    if sys.argv[1:]==["--self-test"]:selftest();return
    S,D=load()
    lock=pathlib.Path("/var/backups/bambodia-phase4e6-release.lock");private(lock,0o600)
    fd=os.open(lock,os.O_RDWR|os.O_NOFOLLOW)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        if sys.argv[1:]==["--prepare"]:prepare(S,D)
        elif len(sys.argv)==4 and sys.argv[1]=="--activate":switch(S,D,pathlib.Path(sys.argv[2]),pathlib.Path(sys.argv[3]))
        elif len(sys.argv)==3 and sys.argv[1]=="--rollback":switch(S,D,pathlib.Path(sys.argv[2]))
        else:raise RuntimeError("USAGE")
    finally:os.close(fd)
if __name__=="__main__":
    try:main()
    except BaseException as e:
        msg=str(e) if isinstance(e,RuntimeError) and re.fullmatch(r"[A-Za-z0-9_:/.\-=]+",str(e)) else "PRIVATE_ERROR"
        print("INVOICE_READ_ACTIVATION_BLOCKED="+msg,file=sys.stderr);sys.exit(1)
