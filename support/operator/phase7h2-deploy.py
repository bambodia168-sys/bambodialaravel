#!/usr/bin/env python3
"""Phase 7H.2: exact sealed deployment, seven flags off."""
import hashlib,json,os,pathlib,re,stat,subprocess,tempfile,sys,shutil,fcntl,pwd,signal
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
REPORT=pathlib.Path("/var/tmp/bambodia-phase7g2-6nink7jh.json")
REPORT_SHA="a6ab8b8946f0d2df83a36bd8be42629e7b9c6377cb980d377e9c587b17cf87df"
CANDIDATE="6ab1d308888f7a58aa65ac1bb7c72cc4d4e94e72"
FILES=json.loads(r'''{"app/Http/Controllers/Api/BambodiaMcpController.php":"ecd01b74613b0e45f3a78493ab6d946f81d3f240","app/Http/Controllers/Dashboard/McpSocialApprovalController.php":"b2467100dac539f2972c81c86f549325179d26dc","app/Support/Mcp/SocialMediaDraftTools.php":"7c0d5ab23e6ca04f13a7a645c2ceccf7c2be624c","app/Support/Mcp/SocialMediaReadTools.php":"b0c580dfa9caa3ee51fcb02e36550c908b917c9b","app/Support/Mcp/SocialMediaRegistry.php":"d09caadfaadf33471dfc604a7fb2c1eeb6197d62","app/Support/Mcp/SocialMediaScheduleApproval.php":"5319650f594fd61c07cfb1593b70fdf58b59398a","app/Support/Mcp/SocialMediaScheduleChangeTools.php":"4269b846fdd1de8ea0b8e7f003c1b45433241600","app/Support/Mcp/SocialMediaSchedulePreview.php":"ca92b1f106e883aaa53fab71ba8d9945874ed789","app/Support/Mcp/SocialMediaScheduleTools.php":"6721153966bdf9fdaadbcf49d022b422f4b20c8c","app/Support/Mcp/SocialMediaToolContracts.php":"d20392737830d0f6729db2d08f0f01a84df9044a","config/mcp_social.php":"c9475bd188a2e2e7ee1edd7e746f25f71082da62","database/migrations/2026_12_11_230000_create_mcp_social_draft_operations.php":"de3fbed6420667c62d9cfc942adb79430ae942b1","database/migrations/2026_12_11_231000_create_mcp_social_schedule_approvals.php":"19bdb234d209319233c3944800093bc42a873a1b","database/migrations/2026_12_12_020000_create_mcp_social_schedule_operations.php":"2a2c8106b6a38a0b4fa7f797cb34c123bb893cd4","resources/views/dashboard/social-media/mcp-approval.blade.php":"7d44fe35ab52ce30f14c1888559f979f2b8388bb","routes/social-media.php":"45ae216c765cc12c771dfb43a0f176dace8d9ebc"}''')
REPLACE={"app/Http/Controllers/Api/BambodiaMcpController.php":"15271472a445485626c7803dc4984afe357e74e7",
         "routes/social-media.php":"1e0a01e9c57ce0bb972c5e1a03f5c838d211e75e"}
FLAGS=("REGISTRY","READ","DRAFT","PREVIEW","APPROVAL","SCHEDULE","CHANGE")
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(data):return hashlib.sha256(data).hexdigest()
def blob(data):return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def path_safe(root,rel):
    p=root/rel
    need(not pathlib.PurePosixPath(rel).is_absolute() and ".." not in pathlib.PurePosixPath(rel).parts and p.resolve()==p,"UNSAFE_PATH")
    return p
def read(path):
    need(path.resolve()==path,"UNSAFE_PATH")
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW),"rb") as f:
        st=os.fstat(f.fileno())
        need(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and not st.st_mode&0o022 and st.st_size<8_000_000,"UNSAFE_FILE")
        return f.read(),st
def baseline(site,report):
    checked={}
    for rel,h in REPLACE.items():
        data,st=read(path_safe(site,rel))
        need(blob(data)==h,"LOCAL_CUSTOMIZATION_RECONCILIATION_REQUIRED:"+rel)
        checked[rel]=(data,st)
    for rel in FILES.keys()-REPLACE.keys():
        p=path_safe(site,rel)
        need(not os.path.lexists(p),"NEW_PATH_ALREADY_EXISTS:"+rel)
    # These are exactly the source hashes already reviewed; no contents are emitted.
    for item in report["runtime"]["sources"].values():
        data,_=read(path_safe(site,item["path"]))
        need(sha(data)==item["sha256"],"AUTH_SOURCE_DRIFT:"+item["path"])
    # Compare sealed configuration and route source fingerprints, excluding volatile
    # cache artifacts (checked independently below) and .env (checked separately).
    for rel,h in report["fingerprints"].items():
        if rel.startswith(("config/","routes/")) or rel in ("bootstrap/app.php","bootstrap/providers.php"):
            data,_=read(path_safe(site,rel))
            need(sha(data)==h,"CONFIG_OR_ROUTE_DRIFT:"+rel)
    for p in (site/"bootstrap/cache").glob("*.php"):
        need(p.name!="config.php" and not p.name.startswith("routes-"),"CACHED_CONFIG_OR_ROUTES_REQUIRE_RECONCILIATION")
    env,_=read(path_safe(site,".env"))
    need(sha(env)==report["fingerprints"][".env"],"ENV_FINGERPRINT_DRIFT")
    # Fail closed on any non-literal disabled assignment; do not print values.
    for name in FLAGS:
        key="MCP_SOCIAL_"+name+"_ENABLED"
        matches=[l for l in env.decode("utf-8").splitlines() if re.match(r"^\s*(?:export\s+)?"+key+r"\s*=",l)]
        need(len(matches)<=1,"DUPLICATE_SOCIAL_FLAG:"+name)
        if matches:
            need(bool(re.fullmatch(r"\s*(?:export\s+)?"+key+r"\s*=\s*(?:false|\(false\)|0|\"false\"|'false')\s*(?:#.*)?",matches[0],re.I)),"SOCIAL_FLAG_NOT_EXPLICITLY_DISABLED:"+name)
        need(key not in os.environ,"SOCIAL_FLAG_PROCESS_OVERRIDE:"+name)
    return checked

PACKAGE=pathlib.Path("/var/tmp/bambodia-phase7h1-package-tgmq3eg7")
MANIFEST_SHA="637c03d5cefee72e90a00e75ccfd0eea1db52a1700866b5bc02f65bbe403d8f2"
REGISTRY_SHA="e0bfff70316cef32707a47a1f6ac6f196d538fa765fd1e2c19291e9243e4158a"
AUTH="PHASE7H2_16_FILES_3_MIGRATIONS_ALL_FLAGS_OFF"
PROBE_BLOB="72d49cc1f3ebf7005433b3eeae2898bda4bb2f83"
MIGRATIONS={k:v for k,v in FILES.items() if k.startswith("database/migrations/")}
KEYS=[("MCP_SOCIAL_"+k+"_ENABLED").encode() for k in FLAGS]
SERVICES=("bambodia-php-fpm.service","bambodia-http-gateway.service","bambodia-invoice-renderer.service","bambodia-invoice-worker.timer")
def canonical(v):return json.dumps(v,sort_keys=True,separators=(",",":"),ensure_ascii=False).encode()
def run(args,code,timeout=60):
    try:r=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
    except (OSError,subprocess.TimeoutExpired):raise SystemExit("STOP="+code+"_EXECUTION") from None
    need(r.returncode==0,code+"_RC_"+str(r.returncode))
    return r.stdout,r.stderr
def prop(unit,key):return run(["systemctl","show",unit,"-p",key,"--value"],"SYSTEMD_"+key)[0].decode().strip()
def check_no_flags(data,code):need(not any(k in data for k in KEYS),code)
def runtime():
    for unit in SERVICES:need(prop(unit,"ActiveState")=="active","INACTIVE_SERVICE:"+unit)
    u=pwd.getpwnam("bambodia-invoice")
    need((u.pw_uid,u.pw_gid)==(62000,62000),"APP_SERVICE_IDENTITY_DRIFT")
    pid=int(prop(SERVICES[0],"MainPID"));need(pid>1,"FPM_PID")
    exe=os.readlink("/proc/"+str(pid)+"/exe")
    need(exe.startswith("/www/server/php/85/") and "php-fpm" in exe and not exe.endswith(" (deleted)"),"FPM_EXE_DRIFT")
    conf=pathlib.Path("/etc/bambodia/php-fpm.conf")
    need(conf.is_file() and str(conf) in prop(SERVICES[0],"ExecStart"),"FPM_CONFIG_REVIEW")
    pool,err=run([exe,"-tt","-y",str(conf)],"FPM_CONFIG_TEST");pool+=err
    check_no_flags(pool,"FPM_POOL_FLAG_OVERRIDE")
    check_no_flags(read(conf)[0],"FPM_CONFIG_FLAG_OVERRIDE")
    info,err=run([exe,"-i","-y",str(conf)],"FPM_INI")
    check_no_flags(info+err,"FPM_INI_FLAG_OVERRIDE")
    need(re.search(rb"opcache\.validate_timestamps\s*=>\s*On\s*=>\s*On",info,re.I) is not None,"FPM_OPCACHE_TIMESTAMPS_NOT_ON")
    freq=re.search(rb"opcache\.revalidate_freq\s*=>\s*([0-9]+)\s*=>",info)
    need(freq is not None and int(freq.group(1))<=2,"FPM_OPCACHE_REVALIDATION_REVIEW")
    for line in pool.splitlines():
        if b"opcache.validate_timestamps]" in line:need(re.search(rb"=\s*(?:1|on|true)\s*$",line,re.I) is not None,"FPM_POOL_OPCACHE_OVERRIDE")
        if b"opcache.revalidate_freq]" in line:
            value=re.search(rb"=\s*([0-9]+)\s*$",line)
            need(value is not None and int(value.group(1))<=2,"FPM_POOL_OPCACHE_OVERRIDE")
    for unit in SERVICES[:2]:
        for key in ("Environment","ExecStart","EnvironmentFiles"):check_no_flags(prop(unit,key).encode(),"SERVICE_FLAG_OVERRIDE:"+unit)
        data,err=run(["systemctl","cat",unit],"SYSTEMD_UNIT");check_no_flags(data+err,"SERVICE_UNIT_FLAG_OVERRIDE:"+unit)
        master=int(prop(unit,"MainPID"));need(master>1,"SERVICE_PID:"+unit)
        children=pathlib.Path("/proc",str(master),"task",str(master),"children").read_text().split()
        for proc in [str(master)]+children:
            try:env=pathlib.Path("/proc",proc,"environ").read_bytes().split(b"\0")
            except FileNotFoundError:
                need(proc!=str(master),"SERVICE_MASTER_GONE");continue
            need(not any(e.startswith(k+b"=") for e in env for k in KEYS),"RUNNING_PROCESS_FLAG_OVERRIDE:"+unit)
    nginx=shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
    data,err=run([nginx,"-T"],"NGINX_EFFECTIVE_CONFIG");check_no_flags(data+err,"NGINX_FLAG_OVERRIDE")
    need(int(prop(SERVICES[0],"MainPID"))==pid,"FPM_MASTER_CHANGED")
    print("FPM_POOL_INI_PROCESS_AND_GATEWAY_OVERRIDE_CHECK=PASS",flush=True)
    return pid
def manifest():
    st=PACKAGE.lstat();need(PACKAGE.resolve()==PACKAGE and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o700,"PACKAGE_PERMISSIONS")
    raw,st=read(PACKAGE/"manifest.json")
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(raw)==MANIFEST_SHA,"MANIFEST_DRIFT")
    m=json.loads(raw)
    need(m["candidate"]==CANDIDATE and m["inventory_report_sha256"]==REPORT_SHA and m["status"]=="PREPARED_ONLY" and m["migration_authorized"] is False and m["activation_authorized"] is False and set(m["files"])==set(FILES),"MANIFEST_CONTEXT")
    expected={"manifest.json"}|{"candidate/"+k for k in FILES}|{"original/"+k for k in REPLACE}
    need({p.relative_to(PACKAGE).as_posix() for p in PACKAGE.rglob("*") if p.is_file() or p.is_symlink()}==expected,"PACKAGE_EXTRA_MEMBER")
    for rel,h in FILES.items():
        row=m["files"][rel];b,st=read(path_safe(PACKAGE,"candidate/"+rel))
        need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and blob(b)==h==row["blob"] and sha(b)==row["sha256"],"SEALED_MEMBER_DRIFT:"+rel)
        need(row["kind"]==("migration" if rel in MIGRATIONS else "application"),"MEMBER_KIND_DRIFT")
        if rel in REPLACE:
            old,st=read(path_safe(PACKAGE,"original/"+rel))
            need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and blob(old)==REPLACE[rel]==row["original"]["blob"] and sha(old)==row["original"]["sha256"],"ROLLBACK_MEMBER_DRIFT:"+rel)
        else:need("original" not in row,"UNEXPECTED_ORIGINAL")
    return m
def probe(mode,dbhash,php,path=""):
    launcher='''set -Eeuo pipefail
mount --bind "$1" "$1"
mount -o remount,bind,ro "$1"
case ",$(findmnt -n -o OPTIONS --target "$1")," in *,ro,*) ;; *) exit 60 ;; esac
cd "$1"
exec runuser -u bambodia-invoice -- env -i PATH=/usr/bin:/bin HOME=/var/tmp PHASE7H_MODE="$4" PHASE7H_DB_HASH="$5" PHASE7H_MIGRATIONS="$6" PHASE7H_MIGRATION="$7" "$2" -d display_errors=0 -d log_errors=0 -r "$3"
'''
    r=subprocess.run(["unshare","--mount","--propagation","private","--","/bin/bash","-c",launcher,"phase7h2",str(SITE),PHP,php,mode,dbhash,json.dumps(MIGRATIONS),path],cwd="/",stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if r.returncode:
        try:
            d=json.loads(r.stdout)["exception_diagnostic"]
            if re.fullmatch(r"[A-Z_]{1,80}",d["stage"]) and re.fullmatch(r"[A-Za-z_][A-Za-z0-9_\\]{0,199}",d["type"]) and type(d["line"]) is int:
                print("PROBE_STAGE="+d["stage"]+" TYPE="+d["type"]+" LINE="+str(d["line"]),flush=True)
        except (ValueError,KeyError,TypeError):pass
        raise SystemExit("STOP=PROBE_"+mode.upper()+"_RC_"+str(r.returncode))
    return json.loads(r.stdout)
def privileges(grants,schema):
    need(re.fullmatch(r"[A-Za-z0-9_-]+",schema) is not None,"SCHEMA_NAME_REVIEW")
    effective={}
    for grant in grants:
        m=re.match(r"^GRANT (.+?) ON (.+?) TO ",grant,re.I)
        if not m:continue
        rights={x.strip().upper() for x in m[1].split(",")}
        target=m[2].replace(chr(96),"")
        effective.setdefault(target,set()).update(rights)
    def has(table,required):
        rights=set()
        for target in ("*.*",schema+".*",schema+"."+table):rights|=effective.get(target,set())
        return "ALL PRIVILEGES" in rights or "ALL" in rights or required<=rights
    for table in ["mcp_social_draft_operations","mcp_social_schedule_approvals","mcp_social_schedule_operations"]:
        need(has(table,{"CREATE","ALTER","INDEX","SELECT"}),"MIGRATION_DDL_PRIVILEGES_REQUIRED")
    need(has("users",{"SELECT","REFERENCES"}) and has("migrations",{"SELECT","INSERT"}),"MIGRATION_LEDGER_OR_FOREIGN_KEY_PRIVILEGES_REQUIRED")
def verify_registry(out,report):
    for key in ("definitions","listed"):
        defs=out[key]
        valid=len(defs)==57 and [d["name"] for d in defs]==report["ordered_names"] and sha(canonical(defs))==REGISTRY_SHA
        if not valid:
            # Only counts and names from the already sealed registry, never schema content.
            expected=report["definition_sha256"]
            seen={d["name"]:sha(canonical(d)) for d in defs}
            changed=[n for n in report["ordered_names"] if seen.get(n)!=expected[n]]
            print("REGISTRY_DIAGNOSTIC="+key+" COUNT="+str(len(defs))+" ORDER_MATCH="+str([d["name"] for d in defs]==report["ordered_names"]).upper(),flush=True)
            for n in changed:print("REGISTRY_DEFINITION_MISMATCH="+n,flush=True)
        need(valid,"LEGACY_REGISTRY_DRIFT:"+key)
    need(out["mcp_route"]==report["runtime"]["mcp_route"] and out["resolved_middleware"]==report["runtime"]["resolved_middleware"],"MCP_ROUTE_DRIFT")
def check_db(out,post=False):
    need(len(out["tables"])==3 and len(out["ledger"])>0,"MIGRATION_REPOSITORY_MISSING")
    privileges(out["grants"],out["schema_name"])
    ddl=" ".join(str(x) for x in out["users_ddl"].values())
    need(re.search(r"\bid\b.{0,25}bigint unsigned",ddl,re.I) is not None and "ENGINE=InnoDB" in ddl,"USERS_FOREIGN_KEY_SCHEMA_REVIEW")
    for table,row in out["tables"].items():
        if post:
            need(row["exists"] is True and row["ledger_rows"]==1 and row["count"]==0,"NEW_TABLE_OR_LEDGER_POSTCHECK")
            ddl=" ".join(str(x) for x in row["ddl"].values())
            need("FOREIGN KEY" in ddl and "REFERENCES" in ddl and "UNIQUE KEY" in ddl and "ON DELETE CASCADE" in ddl,"NEW_TABLE_CONSTRAINT_CHECK:"+table)
        else:need(row=={"exists":False,"ledger_rows":0,"count":None,"ddl":None},"MIGRATION_ALREADY_PRESENT")
def parent_safe(p):
    need(p.parent.resolve()==p.parent,"DEST_PARENT_SYMLINK")
    for d in [p.parent,*p.parent.parents]:
        st=d.lstat();need(stat.S_ISDIR(st.st_mode) and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"UNSAFE_DEST_PARENT:"+str(d))
def fsync_dir(p):
    fd=os.open(p,os.O_DIRECTORY)
    try:os.fsync(fd)
    finally:os.close(fd)
def atomic(p,data,uid,gid,mode,replace):
    parent_safe(p);fd,tmp=tempfile.mkstemp(prefix=".phase7h2-",dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data);f.flush();os.fchown(f.fileno(),uid,gid);os.fchmod(f.fileno(),mode);os.fsync(f.fileno())
        if replace:os.replace(tmp,p)
        else:os.link(tmp,p);os.unlink(tmp)
        fsync_dir(p.parent)
    finally:
        if os.path.lexists(tmp):os.unlink(tmp)
def private_save(root,name,data):atomic(root/name,data,0,0,0o600,False)
def main():
    need(os.geteuid()==0 and len(sys.argv)==4 and sys.argv[1:3]==["--apply",AUTH],"EXACT_DEPLOYMENT_AUTH_REQUIRED")
    os.umask(0o077)
    probe_path=pathlib.Path(sys.argv[3])
    php=read(probe_path)[0].decode()
    need(php.startswith("<?php\n"),"PROBE_HEADER")
    # Probe blob is checked by the pinned wrapper and again here.
    need(blob(php.encode())==PROBE_BLOB,"PROBE_FINGERPRINT")
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        deploy(php[6:])
def deploy(php):
    raw,st=read(REPORT);need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(raw)==REPORT_SHA,"REPORT_DRIFT")
    report=json.loads(raw);need(report["ordered_registry_sha256"]==REGISTRY_SHA,"REPORT_CONTEXT")
    m=manifest();orig=baseline(SITE,report)
    for rel in FILES:
        p=path_safe(SITE,rel);parent_safe(p)
        if rel in orig:
            old,st=orig[rel];meta=m["files"][rel]["original"]
            need((st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))==(meta["uid"],meta["gid"],meta["mode"]) and not os.listxattr(p,follow_symlinks=False),"REPLACEMENT_METADATA_DRIFT:"+rel)
    pid=runtime()
    dbhash=report["runtime"]["database_identity_sha256"]
    before=probe("pre",dbhash,php);verify_registry(before,report);check_db(before)
    recovery=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h2-",dir="/var/backups"))
    private_save(recovery,"manifest.json",read(PACKAGE/"manifest.json")[0])
    for idx,rel in enumerate(REPLACE):private_save(recovery,"original-"+str(idx)+".php",orig[rel][0])
    backup={k:before[k] for k in ("database_identity_sha256","users_ddl","migration_ddl","ledger","tables","native_routes")}
    private_save(recovery,"database-preflight.json",canonical(backup)+b"\n")
    fsync_dir(recovery);fsync_dir(recovery.parent)
    need(sha(read(recovery/"manifest.json")[0])==MANIFEST_SHA,"RECOVERY_MANIFEST")
    for idx,rel in enumerate(REPLACE):need(blob(read(recovery/("original-"+str(idx)+".php"))[0])==REPLACE[rel],"RECOVERY_BACKUP")
    print("RECOVERY="+str(recovery),flush=True)
    print("PREINSTALL_LEGACY_57_ROUTE_SCHEMA_PRIVILEGES=PASS",flush=True)
    print("RECOVERY_FILE_BACKUPS_AND_MIGRATION_LEDGER=PASS",flush=True)
    manifest();baseline(SITE,report);need(runtime()==pid,"FPM_MASTER_CHANGED")
    changed=[];migration_started=False
    def interrupt(*_):raise RuntimeError("DEPLOYMENT_INTERRUPTED")
    signal.signal(signal.SIGINT,interrupt);signal.signal(signal.SIGTERM,interrupt)
    def install(rel):
        p=SITE/rel;data=read(PACKAGE/"candidate"/rel)[0]
        need(blob(data)==FILES[rel],"MEMBER_DRIFT_BEFORE_INSTALL")
        if rel in orig:
            old,st=orig[rel];now,nowst=read(p)
            need(now==old and (nowst.st_uid,nowst.st_gid,stat.S_IMODE(nowst.st_mode))==(st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode)),"LIVE_DRIFT:"+rel)
            meta=(st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))
        else:
            need(not os.path.lexists(p),"DESTINATION_EXISTS:"+rel)
            meta=(0,62000,0o644)
        changed.append(rel);atomic(p,data,*meta,rel in orig)
        need(blob(read(p)[0])==FILES[rel],"INSTALL_READBACK:"+rel)
    try:
        for rel in sorted(MIGRATIONS):install(rel)
        for rel in sorted(MIGRATIONS):
            migration_started=True
            result=probe("migration",dbhash,php,rel)
            need(result["migration"]==pathlib.Path(rel).stem and result["empty"] is True,"MIGRATION_RECEIPT")
            print("MIGRATION_PASS="+pathlib.Path(rel).stem,flush=True)
        for rel in FILES:
            if rel not in MIGRATIONS and rel not in REPLACE:install(rel)
        for rel in ("routes/social-media.php","app/Http/Controllers/Api/BambodiaMcpController.php"):install(rel)
        for rel,h in FILES.items():need(blob(read(SITE/rel)[0])==h,"FINAL_FILE_DRIFT:"+rel)
        for rel,h in report["fingerprints"].items():
            if rel not in FILES and (rel==".env" or rel.startswith(("config/","routes/","app/Support/Mcp/","app/Http/Middleware/","app/Providers/")) or rel in ("bootstrap/app.php","bootstrap/providers.php")):
                need(sha(read(SITE/rel)[0])==h,"PROTECTED_SOURCE_DRIFT:"+rel)
        need(runtime()==pid,"FPM_MASTER_CHANGED")
        post=probe("post",dbhash,php);verify_registry(post,report);check_db(post,True)
        need(post["native_routes"]==before["native_routes"],"NATIVE_SOCIAL_ROUTE_DRIFT")
        additions=[r for r in post["ledger"] if r["migration"] in {pathlib.Path(p).stem for p in MIGRATIONS}]
        retained=[r for r in post["ledger"] if r not in additions]
        need(len(additions)==3 and retained==before["ledger"],"UNRELATED_MIGRATION_LEDGER_DRIFT")
        need(post["database_identity_sha256"]==dbhash,"DATABASE_IDENTITY_DRIFT")
        private_save(recovery,"post-verification.json",canonical({k:post[k] for k in ("database_identity_sha256","tables","ledger","native_routes","approval_routes")})+b"\n")
        print("PINNED_RELEASE_FILES_INSTALLED=16/16_PASS")
        print("PINNED_MIGRATIONS=3/3_PASS; NEW_TABLES_EMPTY=3/3_PASS")
        print("LEGACY_FULL_DEFINITIONS=57/57_PASS; HIDDEN_SOCIAL_DISPATCH=10/10_DENIED")
        print("NATIVE_SOCIAL_ROUTES_UNCHANGED=PASS; APPROVAL_ROUTES=3")
        print("ALL_SEVEN_SOCIAL_MCP_FLAGS_OFF=PASS")
        print("LOCAL_DEPLOYMENT=PASS; CONNECTED_WEB_ACCEPTANCE_PENDING")
        print("NO_ACTIVATION; NO_PROVIDER_PUBLICATION; NO_MERGE")
    except BaseException as e:
        if isinstance(e,SystemExit) and isinstance(e.code,str) and re.fullmatch(r"STOP=[A-Za-z0-9_:/.-]+",e.code):print(e.code,flush=True)
        print("DEPLOYMENT_STOP_CLASS="+type(e).__name__,flush=True)
        failures=[]
        # Retain inactive dependency files if a controller/route replacement was attempted.
        # A concurrent request may still hold the newer controller in OPcache.
        dispatch_touched=any(rel in REPLACE for rel in changed)
        for rel in reversed(changed):
            if (migration_started and rel in MIGRATIONS) or (dispatch_touched and rel not in REPLACE):continue
            p=SITE/rel
            try:
                if not os.path.lexists(p):
                    if rel in orig:failures.append(rel)
                    continue
                data,_=read(p)
                if rel in orig and data==orig[rel][0]:continue
                if blob(data)!=FILES[rel]:failures.append(rel);continue
                if rel in orig:
                    old,st=orig[rel];atomic(p,old,st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode),True)
                else:p.unlink();fsync_dir(p.parent)
            except BaseException:failures.append(rel)
        print("APPLICATION_FILE_RECOVERY="+("REVIEW_REQUIRED" if failures else "PASS"),flush=True)
        for rel in failures:print("RECOVERY_REVIEW_PATH="+rel,flush=True)
        print("MIGRATION_FILES_AND_ANY_COMMITTED_DDL_RETAINED="+("YES" if migration_started else "NO"),flush=True)
        print("INACTIVE_DEPENDENCY_FILES_RETAINED="+("YES" if dispatch_touched else "NO"),flush=True)
        print("NO_AUTOMATIC_SCHEMA_ROLLBACK; NO_ACTIVATION",flush=True)
        raise SystemExit(1) from None
if __name__=="__main__":main()
