#!/usr/bin/env python3
"""Phase 4E.6C.2: prepare, separately authorize and roll back draft WRITE only."""
import base64, fcntl, hashlib, json, os, pathlib, re, runpy, secrets, stat, subprocess, sys, tempfile, time
DIR=pathlib.Path(__file__).resolve().parent
READ_OP=pathlib.Path("/root/bambodia-phase4e6-invoice-read-corrected.7LEvaXXL")
READ_PLAN=pathlib.Path("/root/bambodia-invoice-read-config.5qkda64n")
READ_AUTH=pathlib.Path("/root/bambodia-phase4e6-invoice-read-authorization.L3cHdHgo")
READ_FILE="bambodia-phase4e6-invoice-read-activation.py"
READ_PIN="f247c0c1a7e7e5087dd7f0bf03da5eded02c9093"
READ_PLAN_PIN="5ce41f4d5cba84b11d3e8a8bca515fc63ca3769fbb7dd28ea93ce22a62ce87d7"
READ_PREP_PIN="89c48c3248c717ed3f9aa5ec7a657240f0fe6314a73e457f9f5b3b84cf72b4ca"
READ_ACT_PIN="d781d6158de3e9e0818b8304a7c9a888aaca53b2a122ebf3f217dcc109f09806"
ROOT=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
FLAG=b"INVOICES_DRAFT_WRITES_ENABLED"
READ=b"INVOICES_ENABLED"
def need(ok,label):
    if not ok:raise RuntimeError(label)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def replace(s,old,new):
    need(s.count(old)==1,"EXACT_TRANSFORM_ANCHOR")
    return s.replace(old,new,1)
def candidate(raw):
    need(b"\0" not in raw and b"\r" not in raw and len(raw)<1048576,"ENV_FORMAT")
    def matches(key):
        return [l for l in raw.splitlines(keepends=True) if re.match(rb"^[ \t]*(?:export[ \t]+)?"+key+rb"[ \t]*=",l)]
    r=matches(READ)
    need(len(r)==1 and re.fullmatch(READ+rb"=true\n?",r[0]) is not None,"READ_BASELINE_FLAG")
    w=matches(FLAG)
    need(len(w)<=1,"DUPLICATE_WRITE_FLAG")
    if not w:return raw+(b"" if raw.endswith(b"\n") else b"\n")+FLAG+b"=true\n"
    need(re.fullmatch(FLAG+rb"=(?:false|0|\(false\))\n?",w[0]) is not None,"NONCANONICAL_WRITE_FLAG")
    return replace(raw,w[0],FLAG+b"=true"+(b"\n" if w[0].endswith(b"\n") else b""))
def cli_source(src,writes):
    anchor=b"    foreach(['INVOICES_ENABLED','INVOICES_DRAFT_WRITES_ENABLED'] as $key)\n        if(isset($raw[$key])&&!in_array(strtolower($raw[$key]),['false','(false)','0',''],true))exit(91);"
    replacement=b"    if(($raw['INVOICES_ENABLED']??null)!=='true')exit(91);\n"
    replacement+=(b"    if(($raw['INVOICES_DRAFT_WRITES_ENABLED']??null)!=='true')exit(91);" if writes else b"    if(isset($raw['INVOICES_DRAFT_WRITES_ENABLED'])&&!in_array(strtolower($raw['INVOICES_DRAFT_WRITES_ENABLED']),['false','(false)','0',''],true))exit(91);")
    src=replace(src,anchor,replacement)
    src=replace(src,b"$c->get('invoices.enabled',false)!==false",b"$c->get('invoices.enabled',false)!==true")
    if writes:src=replace(src,b"$c->get('invoices.draft_writes_enabled',false)!==false",b"$c->get('invoices.draft_writes_enabled',false)!==true")
    return src
def db_source(src,writes):
    anchor=b"    foreach(['INVOICES_ENABLED','INVOICES_DRAFT_WRITES_ENABLED'] as $flag)\n        must(!isset($env[$flag]) || in_array(strtolower($env[$flag]),['false','(false)','0',''],true),'FEATURE_FLAG');"
    replacement=b"    must(($env['INVOICES_ENABLED']??null)==='true','READ_FLAG');\n"
    replacement+=(b"    must(($env['INVOICES_DRAFT_WRITES_ENABLED']??null)==='true','WRITE_FLAG');" if writes else b"    must(!isset($env['INVOICES_DRAFT_WRITES_ENABLED']) || in_array(strtolower($env['INVOICES_DRAFT_WRITES_ENABLED']),['false','(false)','0',''],true),'WRITE_FLAG');")
    return replace(src,anchor,replacement)
def schema_source(src,empty):
    # After an authorized activation, rollback must never require an empty
    # invoice database, delete financial history, or run a down migration.
    if empty:return src
    src=replace(src,b"    foreach($expected as $t)$must((int)$pdo->query(\"SELECT COUNT(*) FROM \".$t)->fetchColumn()===0,'DISABLED_TABLE_NOT_EMPTY');\n",b"    foreach($expected as $t){$count=(int)$pdo->query(\"SELECT COUNT(*) FROM \".$t)->fetchColumn();echo strtoupper($t).\"_ROW_COUNT=\".$count.\"\\n\";}\n")
    return replace(src,b"DISABLED_INVOICE_TABLES_EMPTY=YES",b"INVOICE_SCHEMA_HISTORY_RETAINED=YES")
def swap(T,path,expected,replacement,meta):
    need(T["read"](path)==expected and T["metadata"](path)==meta,"CONFIGURATION_UNKNOWN_DRIFT")
    T["atomic"](path,replacement,meta)
    need(T["read"](path)==replacement and T["metadata"](path)==meta,"CONFIGURATION_REPLACEMENT")
def selftest():
    for old in (b"A=1\nINVOICES_ENABLED=true\n",b"INVOICES_ENABLED=true",b"INVOICES_ENABLED=true\nINVOICES_DRAFT_WRITES_ENABLED=false\n",b"INVOICES_DRAFT_WRITES_ENABLED=0\nINVOICES_ENABLED=true\n",b"INVOICES_ENABLED=true\nINVOICES_DRAFT_WRITES_ENABLED=(false)"):
        new=candidate(old)
        need(new!=old and READ+b"=true" in new and FLAG+b"=true" in new,"TRANSFORM_TEST")
    for bad in (b"A=1\n",b"INVOICES_ENABLED=false\n",b"INVOICES_ENABLED=true\nINVOICES_ENABLED=true\n",b"INVOICES_ENABLED=true\nINVOICES_DRAFT_WRITES_ENABLED=true\n",b"INVOICES_ENABLED=true\nexport INVOICES_DRAFT_WRITES_ENABLED=false\n",b"INVOICES_ENABLED=true\nINVOICES_DRAFT_WRITES_ENABLED=false\nINVOICES_DRAFT_WRITES_ENABLED=false\n",b'INVOICES_ENABLED=true\nINVOICES_DRAFT_WRITES_ENABLED="false"\n',b"INVOICES_ENABLED=true\r\n"):
        try:candidate(bad)
        except RuntimeError:continue
        raise RuntimeError("UNSAFE_TRANSFORM_ACCEPTED")
    op=DIR if (DIR/"bambodia-phase4e6-cli-expectation.php").is_file() else pathlib.Path("/root/bambodia-phase4e8-corrected.Wu9byPu4")
    pins={"bambodia-phase4e6-cli-expectation.php":"5c264692de6c782f05bf9ba4375e922df94b8e15","bambodia-phase4e6-release-db.php":"62b73ecd4efd337bbf5c5df9d87bf4de3b386d4d","bambodia-phase4e6-schema-post.php":"6af7dcd7ee86ff9388b8b563763296d4fc67bc92","bambodia-phase4e6-file-transaction.py":"e8567df76e07910ed25323f29d360d9a7ca617dd"}
    src={}
    for n,pin in pins.items():
        src[n]=(op/n).read_bytes();need(blob(src[n])==pin,"SELF_TEST_COMPANION_PIN")
    php="/www/server/php/85/bin/php" if op!=DIR else "php"
    for w in (False,True):
        for result in (cli_source(src["bambodia-phase4e6-cli-expectation.php"],w),db_source(src["bambodia-phase4e6-release-db.php"],w),schema_source(src["bambodia-phase4e6-schema-post.php"],w)):
            subprocess.run([php,"-l"],input=result,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,check=True)
    T=runpy.run_path(str(op/"bambodia-phase4e6-file-transaction.py"))
    with tempfile.TemporaryDirectory() as tmp:
        p=pathlib.Path(tmp)/"env";meta=[os.getuid(),os.getgid(),0o600]
        old=b"INVOICES_ENABLED=true\n";new=candidate(old)
        T["atomic"](p,old,meta);swap(T,p,old,new,meta);swap(T,p,new,old,meta)
        try:swap(T,p,new,old,meta)
        except RuntimeError:pass
        else:raise RuntimeError("UNKNOWN_DRIFT_TEST")
        need(p.read_bytes()==old,"ROLLBACK_BYTES_TEST")
    retained=schema_source(src["bambodia-phase4e6-schema-post.php"],False)
    need(b"DISABLED_TABLE_NOT_EMPTY" not in retained and b"INVOICE_SCHEMA_HISTORY_RETAINED=YES" in retained and b"SELECT COUNT(*)" in retained,"ROLLBACK_SCHEMA_TEST")
    print("INVOICE_WRITE_CONFIG_TRANSFORM_SELF_TEST=PASS\nWRITE_GATE_PHP_SYNTAX_AND_ROLLBACK_HISTORY_SELF_TEST=PASS")
def load():
    need(os.geteuid()==0,"ROOT_REQUIRED");os.umask(0o077)
    # Validate the root-owned predecessor before importing its code.
    for p in (DIR,READ_OP,READ_PLAN,READ_AUTH):
        need(p.resolve()==p and not p.is_symlink() and p.is_dir() and p.stat().st_uid==0 and stat.S_IMODE(p.stat().st_mode)==0o700,"PRIVATE_DIRECTORY")
    for p,pin,isblob in ((READ_OP/READ_FILE,READ_PIN,True),(READ_OP/"preparation.log",READ_PREP_PIN,False),(READ_PLAN/"plan.json",READ_PLAN_PIN,False),(READ_AUTH/"activation.log",READ_ACT_PIN,False)):
        st=p.stat();need(p.resolve()==p and not p.is_symlink() and stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600,"PRIVATE_PREDECESSOR_FILE")
        need((blob if isblob else sha)(p.read_bytes())==pin,"READ_ACCEPTANCE_PIN")
    R=runpy.run_path(str(READ_OP/READ_FILE));S,D=R["load"]()
    T=D["T"]
    for p in (READ_PLAN/"environment.before",READ_PLAN/"activation-started",READ_AUTH/"authorization.json"):
        R["private"](p,0o600)
    need(T["read"](READ_PLAN/"activation-started")==T["read"](READ_AUTH/"authorization.json"),"READ_AUTHORIZATION_EVIDENCE")
    a=json.loads(T["read"](READ_AUTH/"authorization.json"))
    need(a["scope"]=="INVOICE_READ_ONLY" and a["plan"]==str(READ_PLAN) and a["plan_sha256"]==READ_PLAN_PIN and a["commit"]=="02f95127a2eddda7b6c2d9fbca48246818f8cad8","READ_AUTHORIZATION_SCOPE")
    for marker in ("INVOICE_READ_ENABLED=YES","INVOICE_READ_CONFIGURATION=PASS","INVOICE_WRITE_DISABLED=YES"):
        need(marker in (READ_AUTH/"activation.log").read_text().splitlines(),"READ_ACTIVATION_EVIDENCE")
    prior,_,old=R["plan"](D,READ_PLAN)
    need(sha(old)==prior["after_sha256"],"READ_BASELINE_HASH")
    print("ACCEPTED_READ_ACTIVATION_EVIDENCE=PASS",flush=True)
    return R,S,D,prior,old
def semantic(R,old,new):
    code=r'''require '/www/wwwroot/bambodia-staging-qa/vendor/autoload.php';
try {
    $p=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $a=\Dotenv\Dotenv::parse(base64_decode($p[0],true));$b=\Dotenv\Dotenv::parse(base64_decode($p[1],true));
    if(($a['INVOICES_ENABLED']??null)!=='true'||($b['INVOICES_ENABLED']??null)!=='true'||
       !in_array(strtolower($a['INVOICES_DRAFT_WRITES_ENABLED']??''),['false','(false)','0',''],true)||
       ($b['INVOICES_DRAFT_WRITES_ENABLED']??null)!=='true')exit(2);
    unset($a['INVOICES_DRAFT_WRITES_ENABLED'],$b['INVOICES_DRAFT_WRITES_ENABLED']);ksort($a);ksort($b);
    if($a!==$b)exit(3);
    echo "DOTENV_ONLY_INVOICE_WRITE_FLAG_CHANGED=PASS\n";
}catch(Throwable $e){exit(4);}'''
    payload=json.dumps([base64.b64encode(x).decode() for x in (old,new)]).encode()
    out=subprocess.check_output([R["PHP"],"-d","display_errors=0","-d","log_errors=0","-r",code],input=payload,stderr=subprocess.DEVNULL)
    need(out==b"DOTENV_ONLY_INVOICE_WRITE_FLAG_CHANGED=PASS\n","DOTENV_SEMANTIC_DIFF")
    print(out.decode(),end="",flush=True)
def config(R,D,prior,writes):
    src=cli_source((R["OP"]/"bambodia-phase4e6-cli-expectation.php").read_bytes(),writes)
    got=json.loads(subprocess.check_output(["setpriv","--reuid=1000","--regid=1000","--clear-groups","--no-new-privs","env","-i","PATH=/usr/bin:/bin","HOME=/tmp",R["PHP"],"-d","display_errors=0","-d","log_errors=0"],input=src,cwd=ROOT,stderr=subprocess.DEVNULL))
    need(got==dict(prior["config"],invoices_enabled=True,invoice_writes=writes),"EFFECTIVE_CONFIG_DRIFT")
    nonce=secrets.token_hex(32)
    with R["probe_directory"]() as p:
        os.chown(p,0,1000);p.chmod(0o750)
        probe=p/"probe.php";control=p/"expectation.json"
        probe.write_bytes(R["diagnostic_probe"]((R["OP"]/"bambodia-phase4e6-fpm-release-probe.php").read_bytes()))
        control.write_text(json.dumps({"expires_at":int(time.time())+120,"nonce_sha256":sha(nonce.encode()),"controller_blob":D["PINS"][D["CONTROLLER"]][1],"expected":got}))
        for f in (probe,control):os.chown(f,0,1000);f.chmod(0o640)
        result=R["diagnostic_fcgi"](D,probe,nonce)
        need(result.get("pass") is True and len(result.get("checks",{}))==20 and all(v is True for v in result["checks"].values()),"FPM_EFFECTIVE_CONFIG")
    print("EFFECTIVE_FPM_CONFIGURATION=20/20\nINVOICE_READ_ENABLED=YES\nINVOICE_WRITE_ENABLED="+("YES" if writes else "NO"),flush=True)
def schema(R,D,writes,empty=True):
    with tempfile.TemporaryDirectory(prefix="invoice-write-schema-",dir="/root") as tmp:
        p=pathlib.Path(tmp)
        (p/"release-db.php").write_bytes(db_source((R["OP"]/"bambodia-phase4e6-release-db.php").read_bytes(),writes))
        (p/"bambodia-phase4e6-schema-post.php").write_bytes(schema_source((R["OP"]/"bambodia-phase4e6-schema-post.php").read_bytes(),empty))
        out=subprocess.check_output([R["PHP"],"-d","display_errors=0","-d","log_errors=0",str(p/"release-db.php"),"post"],env=D["ENV"],cwd=ROOT,stderr=subprocess.DEVNULL).decode()
    markers=("ADDITIVE_SCHEMA_TABLES=3/3","ADDITIVE_SCHEMA_FOREIGN_KEYS=7/7","ADDITIVE_SCHEMA_CHECKS=3/3","ADDITIVE_SCHEMA_INDEXES=PASS","TARGET_MIGRATION_HISTORY=PASS","READ_ONLY_TRANSACTION_ROLLED_BACK=YES","DISABLED_INVOICE_TABLES_EMPTY=YES" if empty else "INVOICE_SCHEMA_HISTORY_RETAINED=YES")
    need(all(out.splitlines().count(m)==1 for m in markers),"SCHEMA_EVIDENCE")
    print(out,end="",flush=True)
def common(R,S,D,prior,env):
    R["common"](S,D,prior["original"],env)
def prepare(R,S,D,prior,old):
    T=D["T"];new=candidate(old)
    common(R,S,D,prior,old);semantic(R,old,new);schema(R,D,False);config(R,D,prior,False)
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-invoice-write-config.",dir="/root"))
    print("PRIVATE_WRITE_CONFIGURATION_JOURNAL="+str(work),flush=True)
    T["atomic"](work/"environment.before",old,[0,0,0o600])
    state={"read_plan_sha256":READ_PLAN_PIN,"read_activation_sha256":READ_ACT_PIN,"before_sha256":sha(old),"after_sha256":sha(new),"prepared_at":int(time.time())}
    T["atomic"](work/"plan.json",(json.dumps(state,sort_keys=True)+"\n").encode(),[0,0,0o600])
    p=work/"rehearsal.env";meta=[0,0,0o600]
    try:
        T["atomic"](p,old,meta);swap(T,p,old,new,meta);swap(T,p,new,old,meta)
    finally:
        if p.exists():p.unlink();T["sync_dir"](work)
    common(R,S,D,prior,old)
    need(T["read"](work/"environment.before")==old,"BACKUP_BYTES")
    print("PRIVATE_WRITE_ENVIRONMENT_BACKUP=PASS\nEXACT_WRITE_CONFIG_APPLY_ROLLBACK_REHEARSAL=PASS\nPRODUCTION_ENVIRONMENT_UNCHANGED=YES\nPHASE4E6C2A_PREPARATION=PASS",flush=True)
def plan(R,D,old,work):
    need(re.fullmatch(r"/root/bambodia-invoice-write-config\.[A-Za-z0-9_]+",str(work)) is not None,"PLAN_PATH")
    R["private"](work,0o700,True)
    for p in (work/"environment.before",work/"plan.json"):R["private"](p,0o600)
    raw=D["T"]["read"](work/"plan.json");st=json.loads(raw);new=candidate(old)
    need(st["read_plan_sha256"]==READ_PLAN_PIN and st["read_activation_sha256"]==READ_ACT_PIN and st["before_sha256"]==sha(old) and st["after_sha256"]==sha(new) and D["T"]["read"](work/"environment.before")==old,"WRITE_PLAN_DRIFT")
    return st,new,sha(raw)
def approval(R,D,work,digest,path):
    R["private"](path,0o600);raw=path.read_bytes();a=json.loads(raw)
    need(a.get("scope")=="INVOICE_DRAFT_WRITE_ONLY" and a.get("plan")==str(work) and a.get("plan_sha256")==digest and a.get("coordinated") is True and a.get("recovery_retained") is True,"WRITE_AUTHORIZATION")
    need(type(a.get("expires_at")) is int and 0<a["expires_at"]-time.time()<=900,"WRITE_AUTHORIZATION_EXPIRY")
    c=a.get("commit","");need(re.fullmatch(r"[a-f0-9]{40}",c) is not None,"APPROVED_COMMIT")
    gh=D["gh"];repo=D["REPO"]
    need(gh("repos/"+repo+"/git/ref/heads/main")["object"]["sha"]==D["MAIN"],"MAIN_DRIFT")
    need(gh("repos/"+repo+"/git/ref/heads/"+D["BRANCH"])["object"]["sha"]==c,"BRANCH_DRIFT")
    need(gh("repos/"+repo+"/contents/support/operator/bambodia-phase4e6-invoice-write-activation.py?ref="+c)["sha"]==blob(pathlib.Path(__file__).read_bytes()),"WRITE_OPERATOR_PIN")
    for key,names,wf in (("financial_run",{"sqlite","mysql"},"Bambodia Native Invoice Foundation Acceptance"),("browser_run",{"browser ("+b+", "+d+")" for b in ("chromium","firefox","webkit") for d in ("desktop","tablet","mobile")},"Bambodia Native Invoice Browser Acceptance")):
        rid=str(int(a[key]));r=gh("repos/"+repo+"/actions/runs/"+rid)
        need(r["head_sha"]==c and r["name"]==wf and r["status"]=="completed" and r["conclusion"]=="success","CI_RUN")
        jobs=gh("repos/"+repo+"/actions/runs/"+rid+"/jobs?per_page=100")["jobs"]
        need(len(jobs)==len(names) and {j["name"] for j in jobs}==names and all(j["status"]=="completed" and j["conclusion"]=="success" for j in jobs),"CI_MATRIX")
    need(0<a["expires_at"]-time.time()<=900,"WRITE_AUTHORIZATION_EXPIRY")
    print("APPROVED_WRITE_ACTIVATION_CI=11/11",flush=True)
    return a,raw
def activate(R,S,D,prior,old,work,auth):
    T=D["T"];st,new,digest=plan(R,D,old,work);meta=prior["original"][".env"][1];env=ROOT/".env"
    need(not (work/"activation-started").exists() and not (work/"activation-started").is_symlink(),"ACTIVATION_ALREADY_STARTED")
    a,raw=approval(R,D,work,digest,auth);common(R,S,D,prior,old);semantic(R,old,new);schema(R,D,False);config(R,D,prior,False)
    D["typed"]("ENABLE INVOICE DRAFT WRITE "+st["after_sha256"][:12])
    st2,new2,digest2=plan(R,D,old,work)
    need(st2==st and new2==new and digest2==digest,"PLAN_CHANGED_AFTER_CONFIRMATION")
    a2,raw2=approval(R,D,work,digest,auth);need(raw2==raw,"AUTHORIZATION_CHANGED_AFTER_CONFIRMATION")
    common(R,S,D,prior,old);schema(R,D,False);config(R,D,prior,False)
    need(0<a2["expires_at"]-time.time()<=900,"WRITE_AUTHORIZATION_EXPIRY")
    T["atomic"](work/"activation-started",raw,[0,0,0o600])
    try:
        swap(T,env,old,new,meta);common(R,S,D,prior,new);config(R,D,prior,True);schema(R,D,True);common(R,S,D,prior,new)
    except BaseException:
        now=T["read"](env)
        need(now in (old,new) and T["metadata"](env)==meta,"ACTIVATION_UNKNOWN_ENV_DRIFT")
        if now==new:swap(T,env,new,old,meta)
        print("ORIGINAL_READ_ONLY_CONFIGURATION_RESTORED=YES",flush=True)
        common(R,S,D,prior,old);config(R,D,prior,False);schema(R,D,False,empty=False)
        print("AUTOMATIC_WRITE_CONFIGURATION_ROLLBACK=PASS",flush=True);raise
    print("INVOICE_DRAFT_WRITE_CONFIGURATION=PASS\nLIVE_45_TOOL_AND_NATIVE_WRITE_INTERFACE_ACCEPTANCE=REQUIRED",flush=True)
def rollback(R,S,D,prior,old,work):
    T=D["T"];st,new,digest=plan(R,D,old,work);meta=prior["original"][".env"][1];env=ROOT/".env"
    R["private"](work/"activation-started",0o600)
    a=json.loads(T["read"](work/"activation-started"));need(a.get("scope")=="INVOICE_DRAFT_WRITE_ONLY" and a.get("plan_sha256")==digest,"ROLLBACK_AUTHORIZATION_EVIDENCE")
    common(R,S,D,prior,new)
    D["typed"]("ROLLBACK INVOICE DRAFT WRITE "+st["after_sha256"][:12])
    common(R,S,D,prior,new);swap(T,env,new,old,meta)
    print("ORIGINAL_READ_ONLY_CONFIGURATION_RESTORED=YES",flush=True)
    common(R,S,D,prior,old);config(R,D,prior,False);schema(R,D,False,empty=False)
    print("INVOICE_WRITE_CONFIGURATION_ROLLBACK=PASS\nLIVE_42_TOOL_ACCEPTANCE=REQUIRED",flush=True)
def main():
    if sys.argv[1:]==["--self-test"]:selftest();return
    R,S,D,prior,old=load()
    lock=pathlib.Path("/var/backups/bambodia-phase4e6-release.lock");R["private"](lock,0o600)
    fd=os.open(lock,os.O_RDWR|os.O_NOFOLLOW)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        if sys.argv[1:]==["--prepare"]:prepare(R,S,D,prior,old)
        elif len(sys.argv)==4 and sys.argv[1]=="--activate":activate(R,S,D,prior,old,pathlib.Path(sys.argv[2]),pathlib.Path(sys.argv[3]))
        elif len(sys.argv)==3 and sys.argv[1]=="--rollback":rollback(R,S,D,prior,old,pathlib.Path(sys.argv[2]))
        else:raise RuntimeError("USAGE")
    finally:os.close(fd)
if __name__=="__main__":
    try:main()
    except BaseException as e:
        msg=str(e) if isinstance(e,RuntimeError) and re.fullmatch(r"[A-Za-z0-9_:/.=\-]+",str(e)) else "PRIVATE_ERROR"
        print("INVOICE_WRITE_ACTIVATION_BLOCKED="+msg,file=sys.stderr);sys.exit(1)
