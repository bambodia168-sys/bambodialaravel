#!/usr/bin/env python3
"""Controlled release candidate. No implicit apply, activation, DB rollback or service restart."""
import argparse, fcntl, hashlib, json, os, pathlib, re, runpy, secrets, shutil, socket, stat, struct, subprocess, sys, tempfile, time
DIR=pathlib.Path(__file__).resolve().parent
T=runpy.run_path(str(DIR/"bambodia-phase4e6-file-transaction.py"))
LIVE=T["LIVE"]; STAGE=T["STAGE"]; PINS=T["PINS"]; MIGRATION=T["MIGRATION"]; need=T["need"]; sha=T["sha"]; blob=T["blob"]
PHP="/www/server/php/85/bin/php"; REPO="bambodia168-sys/bambodialaravel"
MAIN="c1db97f9798cdd0e9291fb943d5a1a697c2b9f48"
BRANCH="feature/mcp-phase4e2a-native-invoice-foundation-20261128"
OAUTH=pathlib.Path("/var/tmp/bambodia-phase4e5-review.h8f9V45B")
OAUTH_SHA="8e1321863391d2b442d812dc3784d1963aae53902d89b2dd997eed5239242e1d"
ACCEPTED_BACKUP=pathlib.Path("/var/backups/bambodia-phase4e6.kSyORVJn")
ACCEPTED_BACKUP_SHA="39eeea3b32eb734985db9f7a2af200e1c0a7b570ed03e1d3028ba933f0bbfc66"
CONTROLLER="app/Http/Controllers/Api/BambodiaMcpController.php"
ENV={"PATH":"/usr/bin:/bin","HOME":"/root"}
PROTECTED=(".env","storage/oauth-private.key","storage/oauth-public.key")
COMPANIONS=("bambodia-phase4e6-deploy.py","bambodia-phase4e6-file-transaction.py","bambodia-phase4e6-fpm-release-probe.php","bambodia-phase4e6-cli-expectation.php","bambodia-phase4e6-release-db.php","bambodia-phase4e6-schema-post.php","bambodia-phase4e6-schema-preflight.php","bambodia-phase4e6-deployment-rehearsal.sh","bambodia-phase4e6-migration-rehearsal.php")
def private(p,mode):
    need(p.resolve()==p and not p.is_symlink() and p.stat().st_uid==0 and stat.S_IMODE(p.stat().st_mode)==mode,"PRIVATE_PATH:"+str(p))
def run(args,**kwargs):
    return subprocess.run(args,check=True,**kwargs)
def php(name,*args):
    return subprocess.check_output([PHP,"-d","display_errors=0","-d","log_errors=0",str(DIR/name),*args],env=ENV,cwd=LIVE)
def protected():
    out={}
    for rel in PROTECTED:
        p=T["safe"](LIVE,rel);out[rel]=[sha(T["read"](p)),T["metadata"](p)]
    return out
def cache_gate():
    need(not (LIVE/"bootstrap/cache/config.php").exists() and not (LIVE/"bootstrap/cache/config.php").is_symlink(),"CONFIG_CACHE")
    need(not list((LIVE/"bootstrap/cache").glob("routes*.php")),"ROUTE_CACHE")
def verify_old_source(phase):
    T["check_manifest"](OAUTH,OAUTH/"manifest.sha256",OAUTH_SHA)
    for line in (OAUTH/"verified/live-source.sha256").read_text().splitlines():
        h,p=line.split("  ",1)
        if phase!="baseline" and p in PINS: continue
        need(sha(T["read"](T["safe"](LIVE,p)))==h,"OLD_SOURCE_DRIFT:"+p)
def backup_check(path,pin,fresh=False):
    private(path,0o700);need(not (path/"INCOMPLETE").exists(),"INCOMPLETE_BACKUP")
    for p in ("database.sql.gz.gpg","application.tar.gz.gpg","manifest.sha256"):
        f=path/p;private(f,0o600);need(f.is_file() and f.stat().st_size>0,"BACKUP_FILE")
        if fresh:need(0<=time.time()-f.stat().st_mtime<=7200,"BACKUP_STALE")
    need(T["check_manifest"](path,path/"manifest.sha256",pin)=={"database.sql.gz.gpg","application.tar.gz.gpg"},"BACKUP_INVENTORY")
def rec(kind,data):
    pad=(-len(data))%8
    return struct.pack("!BBHHBB",1,kind,1,len(data),pad,0)+data+b"\0"*pad
def pair(k,v):
    k=k.encode();v=v.encode()
    def length(n):return bytes([n]) if n<128 else struct.pack("!I",n|0x80000000)
    return length(len(k))+length(len(v))+k+v
def receive(s,n):
    data=b""
    while len(data)<n:
        x=s.recv(n-len(data));need(bool(x),"FCGI_TRUNCATED");data+=x
    return data
def fcgi(script,nonce):
    sock="/tmp/php-cgi-85.sock";st=os.stat(sock)
    need(stat.S_ISSOCK(st.st_mode) and st.st_uid==1000 and stat.S_IMODE(st.st_mode)==0o600,"FPM_SOCKET_IDENTITY")
    vhost=pathlib.Path("/www/server/panel/vhost/nginx/bambodia.com.conf")
    raw=vhost.read_text()
    need(re.search(r"(?m)^\s*root\s+/www/wwwroot/bambodia-staging-qa/public\s*;",raw) is not None,"VHOST_ROOT")
    need(re.search(r"(?m)^\s*include\s+[^;\n]*enable-php-85\.conf\s*;",raw) is not None,"VHOST_PHP_INCLUDE")
    params={"SCRIPT_FILENAME":str(script),"SCRIPT_NAME":"/private-release-probe.php","REQUEST_METHOD":"GET","REQUEST_URI":"/private-release-probe.php","QUERY_STRING":"","SERVER_PROTOCOL":"HTTP/1.1","GATEWAY_INTERFACE":"CGI/1.1","SERVER_NAME":"bambodia.com","HTTP_HOST":"bambodia.com","SERVER_PORT":"443","HTTPS":"on","REMOTE_ADDR":"127.0.0.1","SERVER_ADDR":"127.0.0.1","DOCUMENT_ROOT":str(LIVE/"public"),"REDIRECT_STATUS":"200","HTTP_X_BAMBODIA_QA_NONCE":nonce}
    stdout=b"";stderr=b""
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(15);s.connect(sock)
        s.sendall(rec(1,struct.pack("!HB5x",1,0))+rec(4,b"".join(pair(k,v) for k,v in params.items()))+rec(4,b"")+rec(5,b""))
        for _ in range(128):
            version,kind,rid,n,pad,reserved=struct.unpack("!BBHHBB",receive(s,8))
            need(version==1 and rid==1,"FCGI_RECORD")
            data=receive(s,n);receive(s,pad)
            if kind==6:stdout+=data
            elif kind==7:stderr+=data
            elif kind==3:
                need(len(data)==8 and struct.unpack("!IB3x",data)==(0,0),"FCGI_END");break
            need(len(stdout)+len(stderr)<65536,"FCGI_LIMIT")
        else:raise RuntimeError("FCGI_NO_END")
    need(not stderr,"FCGI_PRIVATE_ERROR")
    head,body=stdout.split(b"\r\n\r\n",1)
    need(b"Status: 409" not in head and b"Status: 404" not in head,"FCGI_STATUS")
    return json.loads(body)
def fpm():
    expected=json.loads(subprocess.check_output(["setpriv","--reuid=1000","--regid=1000","--clear-groups","--no-new-privs","env","-i","PATH=/usr/bin:/bin","HOME=/tmp",PHP,"-d","display_errors=0","-d","log_errors=0"],input=(DIR/"bambodia-phase4e6-cli-expectation.php").read_bytes(),cwd=LIVE))
    controller=blob(T["read"](LIVE/CONTROLLER));need(controller in PINS[CONTROLLER],"FPM_CONTROLLER_PIN")
    nonce=secrets.token_hex(32)
    with tempfile.TemporaryDirectory(prefix="bambodia-fpm-review.",dir="/var/tmp") as tmp:
        d=pathlib.Path(tmp);os.chown(d,0,1000);d.chmod(0o750)
        probe=d/"probe.php";control=d/"expectation.json"
        probe.write_bytes((DIR/"bambodia-phase4e6-fpm-release-probe.php").read_bytes())
        control.write_text(json.dumps({"expires_at":int(time.time())+120,"nonce_sha256":sha(nonce.encode()),"controller_blob":controller,"expected":expected}))
        for p in (probe,control):os.chown(p,0,1000);p.chmod(0o640)
        result=fcgi(probe,nonce)
        need(result.get("pass") is True and len(result.get("checks",{}))==20 and all(v is True for v in result["checks"].values()),"FPM_EFFECTIVE_CONFIG")
    print("EFFECTIVE_FPM_CONFIGURATION=20/20",flush=True)
    print("INVOICE_FLAGS_DISABLED=YES",flush=True)
    return expected
def gh(path):
    return json.loads(subprocess.check_output(["gh","api",path],stderr=subprocess.DEVNULL))
def check_ci(auth):
    commit=auth["commit"];need(re.fullmatch(r"[a-f0-9]{40}",commit),"APPROVED_COMMIT")
    need(gh("repos/"+REPO+"/git/ref/heads/main")["object"]["sha"]==MAIN,"MAIN_DRIFT")
    need(gh("repos/"+REPO+"/git/ref/heads/"+BRANCH)["object"]["sha"]==commit,"BRANCH_DRIFT")
    for name in COMPANIONS:
        file=DIR/name;private(file,0o600)
        remote=gh("repos/"+REPO+"/contents/support/operator/"+name+"?ref="+commit)
        need(remote["sha"]==blob(T["read"](file)),"UNAPPROVED_OPERATOR_BYTES:"+name)
    for key,names,workflow in (
      ("financial_run",{"sqlite","mysql"},"Bambodia Native Invoice Foundation Acceptance"),
      ("browser_run",{"browser ("+b+", "+d+")" for b in ("chromium","firefox","webkit") for d in ("desktop","tablet","mobile")},"Bambodia Native Invoice Browser Acceptance")):
        rid=int(auth[key]);need(rid>0,"CI_RUN_ID")
        runinfo=gh("repos/"+REPO+"/actions/runs/"+str(rid))
        need(runinfo["head_sha"]==commit and runinfo["name"]==workflow and runinfo["status"]=="completed" and runinfo["conclusion"]=="success","CI_WORKFLOW")
        jobs=gh("repos/"+REPO+"/actions/runs/"+str(rid)+"/jobs?per_page=100")["jobs"]
        need(len(jobs)==len(names) and {j["name"] for j in jobs}==names and all(j["conclusion"]=="success" for j in jobs),"CI_JOB_MATRIX")
    print("CURRENT_APPROVED_CI=11/11",flush=True)
def gate(auth_path):
    private(auth_path,0o600);a=json.loads(T["read"](auth_path))
    need(a.get("release_manifest")==T["STAGE_SHA"] and a.get("authorization")=="DISABLED_DEPLOYMENT_ONLY","RELEASE_AUTHORIZATION")
    need(type(a.get("expires_at")) is int and 0<a["expires_at"]-time.time()<=3600,"APPROVAL_EXPIRY")
    need(a.get("writers_drained") is True and a.get("requests_drained") is True and a.get("workers_coordinated") is True,"QUIET_WINDOW_ATTESTATION")
    need(a.get("off_server_verified") is True and a.get("fresh_restore_verified") is True,"RECOVERY_ATTESTATION")
    need(a.get("accepted_offsite_sha256")=="7434da6f58e7d285f38920718cfeeb7b4dc5198059e8e0fefdcf1411c09a9efd","ACCEPTED_OFFSITE_PIN")
    backup=pathlib.Path(a["fresh_backup"]);need(re.fullmatch(r"/var/backups/bambodia-phase4e6\.[A-Za-z0-9]+",str(backup)) and backup!=ACCEPTED_BACKUP,"FRESH_BACKUP_PATH")
    need(re.fullmatch(r"[a-f0-9]{64}",a["fresh_backup_manifest"]),"FRESH_BACKUP_PIN")
    backup_check(backup,a["fresh_backup_manifest"],True)
    evidence=pathlib.Path(a["restore_evidence"]);private(evidence,0o600)
    need(sha(T["read"](evidence))==a["restore_evidence_sha256"] and 0<=time.time()-evidence.stat().st_mtime<=7200,"FRESH_RESTORE_EVIDENCE")
    lines=set(evidence.read_text().splitlines())
    for line in ("BACKUP_DIRECTORY="+str(backup),"BACKUP_MANIFEST_SHA256="+a["fresh_backup_manifest"],"RESTORED_ROW_COUNTS=111/111","PRIVATE_DATABASE_RESTORATION=PASS","PRIVATE_RESTORE_RUNTIME_REMOVED=YES","PHASE4E6A7C_ISOLATED_RESTORE=PASS"):
        need(line in lines,"RESTORE_EVIDENCE_MARKER")
    rehearsal=pathlib.Path(a["host_rehearsal_evidence"]);private(rehearsal,0o600)
    need(sha(T["read"](rehearsal))==a["host_rehearsal_sha256"] and 0<=time.time()-rehearsal.stat().st_mtime<=604800,"HOST_REHEARSAL_EVIDENCE")
    lines=set(rehearsal.read_text().splitlines())
    for line in ("FILE_TRANSACTION_APPLIED=20/20","FILE_TRANSACTION_ROLLBACK=PASS","SENTINEL_FIXTURE=PASS","MIGRATION_REHEARSAL=PASS","EXACT_TARGET_MIGRATION=PASS","EXISTING_FIXTURE_ROW_DIGESTS_PRESERVED=PASS","DESTRUCTIVE_DOWN_REFUSED=PASS","PHASE4E6A8_HOST_DEPLOYMENT_REHEARSAL=PASS","ROLLBACK_REGISTRY=38 READ=25 WRITE=13","ISOLATED_RUNTIME_AND_EPHEMERAL_KEYS_REMOVED=YES"):
        need(line in lines,"HOST_REHEARSAL_MARKER")
    check_ci(a)
    return a
def baseline():
    T["stage_records"](STAGE);T["verify"](LIVE,PINS,"baseline");verify_old_source("baseline")
    backup_check(ACCEPTED_BACKUP,ACCEPTED_BACKUP_SHA)
    cache_gate();print(php("bambodia-phase4e6-schema-preflight.php").decode(),end="",flush=True)
    print(php("bambodia-phase4e6-release-db.php","privileges").decode(),end="",flush=True)
    return fpm()
def typed(value):
    with open("/dev/tty","w") as t: t.write("Type "+value+" to authorize this exact action: ");t.flush()
    with open("/dev/tty","r") as t: need(t.readline().rstrip("\n")==value,"INTERACTIVE_AUTHORIZATION")
def artisan(args,log):
    # No environment secrets inherited; never run application commands as root.
    with log.open("xb") as out:
        run(["setpriv","--reuid=1000","--regid=1000","--clear-groups","--no-new-privs","env","-i","PATH=/usr/bin:/bin","HOME=/tmp",PHP,"artisan",*args],cwd=LIVE,stdout=out,stderr=subprocess.STDOUT)
def deploy(auth):
    a=gate(auth);cfg=baseline();original=protected()
    typed("DEPLOY DISABLED "+T["STAGE_SHA"][:12])
    # Recheck after waiting for interactive approval.
    gate(auth);need(baseline()==cfg and protected()==original,"PREFLIGHT_DRIFT")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase4e6-deploy.",dir="/var/backups"))
    print("DEPLOYMENT_JOURNAL="+str(work),flush=True)
    (work/"authorization.json").write_bytes(T["read"](auth))
    (work/"protected.json").write_text(json.dumps(original))
    journal=work/"files"
    try:
        T["apply"](LIVE,STAGE,journal,PINS)
        need(protected()==original,"PROTECTED_FILE_DRIFT");cache_gate()
        # No migration has started; a failed code gate can revert exact known bytes.
        time.sleep(3);need(fpm()==cfg,"FPM_CONFIG_DRIFT")
    except BaseException:
        if (journal/"state.json").is_file():
            T["rollback"](LIVE,STAGE,journal,PINS)
            print("PRE_MIGRATION_CODE_ROLLBACK=PASS",flush=True)
        raise
    # After this durable marker, no automatic code or database rollback.
    T["atomic"](work/"MIGRATION_STARTED",b"exact additive migration only\n",[0,0,0o600])
    artisan(["migrate","--path="+MIGRATION,"--force","--no-interaction","--no-ansi"],work/"migration.log")
    print(php("bambodia-phase4e6-release-db.php","post").decode(),end="",flush=True)
    artisan(["view:clear","--no-interaction","--no-ansi"],work/"view-clear.log")
    need(protected()==original,"PROTECTED_FILE_DRIFT")
    T["verify"](LIVE,PINS,"candidate");verify_old_source("candidate");cache_gate()
    need(fpm()==cfg,"POST_DEPLOY_CONFIG_DRIFT")
    T["atomic"](work/"DISABLED_CODE_AND_SCHEMA_ACCEPTED",b"Live authenticated registry/health acceptance still required\n",[0,0,0o600])
    print("FEATURE_DISABLED_CODE_AND_SCHEMA=PASS\nLIVE_AUTHENTICATED_REGISTRY_ACCEPTANCE=REQUIRED\nDO_NOT_ACTIVATE_INVOICES=YES",flush=True)
def rollback(work):
    need(re.fullmatch(r"/var/backups/bambodia-phase4e6-deploy\.[A-Za-z0-9_]+",str(work)),"ROLLBACK_JOURNAL_PATH")
    private(work,0o700);T["stage_records"](STAGE);cache_gate()
    verify_old_source("candidate");cfg=fpm()
    original=json.loads(T["read"](work/"protected.json"))
    need(protected()==original,"PROTECTED_FILE_DRIFT")
    typed("ROLLBACK CODE ONLY DRAINED "+T["STAGE_SHA"][:12])
    need(fpm()==cfg and protected()==original,"ROLLBACK_PREFLIGHT_DRIFT")
    T["rollback"](LIVE,STAGE,work/"files",PINS)
    artisan(["view:clear","--no-interaction","--no-ansi"],work/("rollback-view-"+str(time.time_ns())+".log"))
    time.sleep(3);need(fpm()==cfg and protected()==original,"ROLLBACK_CONFIG_DRIFT")
    verify_old_source("baseline")
    print("CODE_ROLLBACK=PASS\nADDITIVE_SCHEMA_AND_HISTORY_RETAINED=YES\nDATABASE_RESTORE_OR_DOWN=NOT_PERFORMED\nLIVE_AUTHENTICATED_REGISTRY_ACCEPTANCE=REQUIRED",flush=True)
def main():
    os.umask(0o077);need(os.geteuid()==0,"ROOT_REQUIRED")
    need(DIR.resolve()==DIR and DIR.stat().st_uid==0 and stat.S_IMODE(DIR.stat().st_mode)==0o700,"OPERATOR_DIRECTORY")
    lock="/var/backups/bambodia-phase4e6-release.lock"
    fd=os.open(lock,os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600);fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
    try:
        if sys.argv[1:]==["--preflight"]:
            baseline();T["exercise"](STAGE,PINS)
            print("READ_ONLY_RELEASE_PREFLIGHT=PASS\nPRODUCTION_DEPLOYMENT=NOT_STARTED",flush=True)
        elif len(sys.argv)==3 and sys.argv[1]=="--apply":
            backup_fd=os.open("/var/backups/bambodia-phase4e6-backup.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
            try:
                fcntl.flock(backup_fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
                deploy(pathlib.Path(sys.argv[2]))
            finally:os.close(backup_fd)
        elif len(sys.argv)==3 and sys.argv[1]=="--rollback-code":
            rollback(pathlib.Path(sys.argv[2]))
        else:raise RuntimeError("USAGE")
    finally:os.close(fd)
if __name__=="__main__":
    try:main()
    except BaseException as e:
        # Do not emit SQL exceptions, passwords, raw process output or token values.
        message=str(e) if isinstance(e,RuntimeError) and re.fullmatch(r"[A-Za-z0-9_:/.\-]+",str(e)) else "PRIVATE_ERROR"
        print("RELEASE_BLOCKED="+message,file=sys.stderr)
        print("STOP_AND_INSPECT_JOURNAL_NO_AUTOMATIC_DATABASE_ROLLBACK",file=sys.stderr)
        sys.exit(1)
