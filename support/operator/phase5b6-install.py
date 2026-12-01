#!/usr/bin/env python3
"""Phase 5B.6. Prepare-only by default; future file installation requires explicit authorization.
No migration, env edits, service restart, maintenance-mode changes or rollback are implemented.
"""
import argparse,base64,fcntl,hashlib,json,os,pathlib,re,stat,subprocess,sys,tempfile
P=pathlib.Path
SITE=P("/www/wwwroot/bambodia-staging-qa")
REL=P("/var/tmp/bambodia-phase5b4-release.yb3g0spp")
REC=P("/var/backups/bambodia-phase5b4c-recovery.9z2swyqj")
SEAL="aee4bef97c06de9c665e641f98b4ed1a76178eaae67211d3c4f54138aaef645d"
RECSEAL="e1a96768a7e156d0ddeba5bdef834c48d4dd9240352f2771a0377a5d99221947"
HERE=P(__file__).resolve().parent
PHP="/www/server/php/85/bin/php"
MANIFEST_BLOB="39ef615fe75ea17b36e7de9ecc3599f7ace4f6b2"
GATES_BLOB="689c65c12e7816a42438729ce76b7efdc3260ac7"
DB_HELPER="5415eafd9d6200ae321e6cf69c2a344082b1eb75"
class Blocked(Exception):pass
def need(v,k):
    if not v:raise Blocked(k)
def out(k,v):print(k+"="+str(v),flush=True)
def raw(p):
    need(p.resolve()==p and p.is_file() and not p.is_symlink(),"UNSAFE_REGULAR_FILE")
    with os.fdopen(os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK),"rb") as f:
        need(stat.S_ISREG(os.fstat(f.fileno()).st_mode),"NOT_REGULAR")
        return f.read()
def digest(b):return hashlib.sha256(b).hexdigest()
def sha(p):return digest(raw(p))
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def privdir(p):
    need(p.resolve()==p and p.is_dir() and p.stat().st_uid==0 and stat.S_IMODE(p.stat().st_mode)==0o700,"UNSAFE_PRIVATE_DIRECTORY")
def seal(p,manifest,pin):
    privdir(p);need(re.fullmatch("[a-f0-9]{64}",pin) and sha(p/manifest)==pin,"SEAL_DRIFT")
    subprocess.run(["sha256sum","--strict","--check","--status",manifest],cwd=p,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
def fixed_file(p,pin):
    b=raw(p);need(blob(b)==pin,"SOURCE_BLOB_DRIFT");return b
def attributes_allowed(s,directory=False,protected=False):
    # I is the filesystem-maintained indexed-directory indicator. It is
    # not the lowercase immutable flag i and is not allowed on files.
    if re.fullmatch(r"[-A-Za-z]+",s) is None:return False
    if protected:return True  # capture only; these files are never installed
    return re.fullmatch(r"[-eI]+" if directory else r"[-e]+",s) is not None
def attrflags(p,directory=False,protected=False):
    proc=subprocess.run(["lsattr","-d","--",str(p)],stdout=subprocess.PIPE,stderr=subprocess.DEVNULL)
    parts=proc.stdout.decode("ascii",errors="replace").split()
    label=str(p.relative_to(SITE)) if p.is_relative_to(SITE) else "SYNTHETIC_OR_PRIVATE"
    if proc.returncode!=0 or not parts or re.fullmatch(r"[-A-Za-z]+",parts[0]) is None:
        out("FILESYSTEM_ATTRIBUTE_PATH",label)
        raise Blocked("FILESYSTEM_ATTRIBUTE_CAPTURE_FAILED")
    s=parts[0]
    if not attributes_allowed(s,directory,protected):
        out("FILESYSTEM_ATTRIBUTE_PATH",label)
        out("FILESYSTEM_ATTRIBUTE_FLAGS",s)
        out("FILESYSTEM_ATTRIBUTE_KIND","DIRECTORY" if directory else "FILE")
        raise Blocked("SPECIAL_FILESYSTEM_ATTRIBUTES_REVIEW_REQUIRED")
    return s
def metadata(p,directory=False,protected=False):
    need(p.resolve()==p and not p.is_symlink(),"UNSAFE_PATH")
    st=p.stat()
    need(stat.S_ISDIR(st.st_mode) if directory else stat.S_ISREG(st.st_mode) and st.st_nlink==1,"UNSAFE_FILE_TYPE_OR_LINK_COUNT")
    return {"uid":st.st_uid,"gid":st.st_gid,"mode":stat.S_IMODE(st.st_mode),"flags":attrflags(p,directory,protected),
        "xattrs":{k:base64.b64encode(os.getxattr(p,k,follow_symlinks=False)).decode() for k in sorted(os.listxattr(p,follow_symlinks=False))}}
def syncdir(p):
    fd=os.open(p,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    try:os.fsync(fd)
    finally:os.close(fd)
def write_private(p,data):
    with p.open("xb") as f:f.write(data);f.flush();os.fsync(f.fileno())
    syncdir(p.parent)
def safe_rel(s):
    p=P(s);need(not p.is_absolute() and ".." not in p.parts and p.as_posix()==s and p.suffix==".php" and p.parts[0] in ("app","config","database"),"UNSAFE_MANIFEST_PATH")
    return p
def load_manifest():
    seal(REL,"package.sha256",SEAL);seal(REC,"manifest.sha256",RECSEAL)
    m=json.loads(fixed_file(REL/"release-manifest.json",MANIFEST_BLOB))
    rows=m["files"]
    need(m["reference_root"]==str(SITE) and len(rows)==29 and len({r["path"] for r in rows})==29 and sum(r["before"]=="-" for r in rows)==23,"MANIFEST_SCOPE")
    gates=json.loads(fixed_file(HERE/"phase5b5b-gates.json",GATES_BLOB))
    need(len(gates["final_flags"])==14 and sum(gates["final_flags"].values())==5 and not gates["deploy_console_candidate"] and not gates["deploy_multilingual_renderer"],"GATE_PROFILE")
    return rows,gates
def config_pins():
    paths=[".env","routes/web.php","config/mcp.php","config/auth.php","config/database.php","public/index.php","routes/console.php","app/Http/Controllers/MarketplaceInvoiceController.php","storage/oauth-private.key","storage/oauth-public.key","bootstrap/cache/config.php"]
    result={}
    for s in paths:
        p=SITE/s;need(p.resolve()==p,"CONFIG_SYMLINK")
        if p.exists():result[s]={"sha256":sha(p),"metadata":metadata(p,protected=True)}
        else:
            need(s in ["storage/oauth-private.key","storage/oauth-public.key","bootstrap/cache/config.php"],"REQUIRED_CONFIGURATION_ABSENT")
            result[s]=None
    need(result["bootstrap/cache/config.php"] is None,"CONFIG_CACHE_REVIEW")
    return result
def build_plan(rows,gates,lint=True):
    need(SITE.is_dir() and SITE.resolve()==SITE,"SITE_PATH")
    parents={};newdirs={};files=[]
    for row in rows:
        rel=safe_rel(row["path"]);p=SITE/rel;src=REL/"candidate"/rel
        need(p.resolve()==p,"DESTINATION_SYMLINK")
        fixed_file(src,row["after"])
        if lint:subprocess.run([PHP,"-n","-l",str(src)],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        par=p.parent;missing=[]
        while not par.exists():
            need(not par.is_symlink() and par.is_relative_to(SITE),"NEW_DIRECTORY_PATH");missing.append(par);par=par.parent
        pm=metadata(par,True)
        parents[str(par.relative_to(SITE))]=pm
        # Refuse to guess inheritance of ACLs or special modes on new directories.
        if row["before"]=="-":
            need(not p.exists() and not p.is_symlink(),"ADDITION_EXISTS")
            need(pm["mode"]&0o7000==0 and not pm["xattrs"],"NEW_FILE_PARENT_METADATA_REVIEW")
            for d in reversed(missing):
                newdirs[str(d.relative_to(SITE))]={"uid":pm["uid"],"gid":pm["gid"],"mode":0o755}
            fm={"uid":pm["uid"],"gid":pm["gid"],"mode":0o644,"xattrs":{},"flags":"NEW_DEFAULT"}
        else:
            fixed_file(p,row["before"]);need(not missing,"REPLACEMENT_PARENT_MISSING")
            fm=metadata(p)
        files.append({"path":row["path"],"before":row["before"],"after":row["after"],"metadata":fm})
    return {"phase":"5B.6","release_seal":SEAL,"recovery_seal":RECSEAL,"files":files,"parents":parents,"newdirs":newdirs,"configuration":config_pins(),"final_flags":gates["final_flags"],"authorization":"PREPARE_ONLY"}
def atomic_file(dest,data,md,addition):
    fd,name=tempfile.mkstemp(prefix=".phase5b6-",suffix=".tmp",dir=dest.parent);tmp=P(name)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data);f.flush()
            os.fchown(f.fileno(),md["uid"],md["gid"]);os.fchmod(f.fileno(),md["mode"])
            # Remove inherited attributes only on the new temporary inode.
            for k in os.listxattr(tmp):
                if k not in md["xattrs"]:os.removexattr(tmp,k)
            for k,v in md["xattrs"].items():os.setxattr(tmp,k,base64.b64decode(v))
            os.fsync(f.fileno())
        got=metadata(tmp)
        need(all(got[k]==md[k] for k in ("uid","gid","mode","xattrs")),"TEMP_METADATA_MISMATCH")
        if not addition:need(got["flags"]==md["flags"],"TEMP_ATTRIBUTE_MISMATCH")
        if addition:
            os.link(tmp,dest,follow_symlinks=False);tmp.unlink()
        else:os.replace(tmp,dest)
        syncdir(dest.parent)
    finally:
        if tmp.exists():tmp.unlink()
def compare_archive(backup,key):
    a=subprocess.Popen(["openssl","enc","-d","-aes-256-cbc","-pbkdf2","-iter","200000","-pass","file:"+str(key),"-in",str(backup/"site-recovery.tar.enc")],stdout=subprocess.PIPE,stderr=subprocess.DEVNULL)
    try:
        b=subprocess.run(["tar","--compare","--acls","--xattrs","--numeric-owner","-C",str(SITE),"-f","-"],stdin=a.stdout,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        a.stdout.close();need(a.wait()==0 and b.returncode==0,"FRESH_ARCHIVE_SOURCE_DRIFT")
    finally:
        if a.poll() is None:a.terminate();a.wait()
def capture():
    helper=HERE/"phase5b4c-db.php";fixed_file(helper,DB_HELPER)
    p=subprocess.run([PHP,"-d","display_errors=0","-d","log_errors=0",str(helper),"--private-parent-pipe"],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    need(p.returncode==0,"DATABASE_CAPTURE_FAILED")
    return json.loads(p.stdout)
def install(args,rows,gates):
    need(args.confirm=="AUTHORIZED_49_TOOL_FILE_INSTALL_WRITE_QUIESCENT","EXPLICIT_INSTALL_CONFIRMATION_REQUIRED")
    need(args.plan_sha and args.backup and args.backup_seal and args.key_dir,"FRESH_BACKUP_AND_PLAN_REQUIRED")
    planfile=HERE/"installation-plan.json";need(sha(planfile)==args.plan_sha,"PLAN_SEAL_DRIFT")
    plan=json.loads(raw(planfile))
    need(plan==build_plan(rows,gates),"LIVE_BASELINE_OR_METADATA_DRIFT")
    backup=P(args.backup);keydir=P(args.key_dir)
    need(re.fullmatch(r"/var/backups/bambodia-phase5b5-window\.[a-z0-9_]{8}",str(backup)) and re.fullmatch(r"/var/backups/bambodia-phase5b5-key\.[a-z0-9_]{8}",str(keydir)),"FRESH_RECOVERY_PATH")
    seal(backup,"manifest.sha256",args.backup_seal);privdir(keydir)
    key=keydir/"recovery.pass";need(key.stat().st_uid==0 and stat.S_IMODE(key.stat().st_mode)==0o600 and re.fullmatch(rb"[0-9a-f]{64}\n",raw(key)),"KEY_FORMAT")
    summary=json.loads(raw(backup/"recovery-summary.json"))
    need(summary["release_seal"]==SEAL and summary["reference_root"]==str(SITE) and summary["fresh_release_window_backup_required"] is False and summary["before_critical_counts"]==summary["after_critical_counts"]==summary["restored_critical_counts"] and len(summary["before_critical_counts"])==9,"FRESH_RECOVERY_SUMMARY")
    # This is a fresh manifest age check, not proof that writers were stopped.
    import time
    need(0<=time.time()-(backup/"manifest.sha256").stat().st_mtime<=3600,"FRESH_RECOVERY_WINDOW_EXPIRED")
    compare_archive(backup,key)
    meta=capture()
    need(meta["counts"]==summary["before_critical_counts"] and meta["counts"]["marketplace_invoices"]==0 and meta["lifecycle_present"]==0 and meta["migration"]==0 and meta["binlog"]==0 and not meta["missing_privileges"],"DATABASE_BASELINE_DRIFT")
    need(isinstance(meta["flags"],dict) and all(v in ["false","(false)","0",""] for v in meta["flags"].values()),"NEW_FLAGS_NOT_OFF")
    need(plan==build_plan(rows,gates,lint=False),"FINAL_BASELINE_DRIFT")
    # Operator must have quiesced all site-specific traffic and background writes.
    # No shared service is stopped here; no automatic rollback after a partial write.
    journal=HERE/"installation-journal.jsonl"
    with journal.open("x",encoding="utf-8") as log:
        def record(kind,path):
            log.write(json.dumps({"event":kind,"path":path})+"\n");log.flush();os.fsync(log.fileno())
        record("START","")
        for s,md in sorted(plan["newdirs"].items(),key=lambda x:len(P(x[0]).parts)):
            p=SITE/s;need(p.resolve()==p and not p.exists(),"NEW_DIRECTORY_DRIFT")
            record("DIRECTORY_INTENT",s);p.mkdir(mode=md["mode"]);os.chown(p,md["uid"],md["gid"]);os.chmod(p,md["mode"]);syncdir(p.parent);record("DIRECTORY_DONE",s)
        # Controller last: its dependencies must already be installed.
        order=sorted(plan["files"],key=lambda r:r["path"]=="app/Http/Controllers/Api/BambodiaMcpController.php")
        for row in order:
            p=SITE/row["path"];data=fixed_file(REL/"candidate"/row["path"],row["after"])
            need(p.resolve()==p,"DESTINATION_DRIFT")
            addition=row["before"]=="-"
            if addition:need(not p.exists(),"ADDITION_DRIFT")
            else:
                fixed_file(p,row["before"]);need(metadata(p)==row["metadata"],"REPLACEMENT_METADATA_DRIFT")
            record("FILE_INTENT",row["path"]);atomic_file(p,data,row["metadata"],addition);fixed_file(p,row["after"]);record("FILE_DONE",row["path"])
        for row in plan["files"]:
            p=SITE/row["path"];fixed_file(p,row["after"])
            got=metadata(p);need(all(got[k]==row["metadata"][k] for k in ("uid","gid","mode","xattrs")),"POST_INSTALL_METADATA_DRIFT")
            subprocess.run([PHP,"-n","-l",str(p)],check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        need(config_pins()==plan["configuration"],"PROTECTED_CONFIGURATION_DRIFT")
        record("FILES_VERIFIED","")
    out("INSTALLED_FILES",29);out("NEW_FEATURE_FLAGS_CHANGED",0);out("MIGRATIONS_EXECUTED",0);out("SERVICES_RESTARTED",0)
    out("KEEP_SITE_QUIESCENT_UNTIL_MIGRATION_AND_RUNTIME_VALIDATION","YES")
    out("PHASE5B6_FILE_INSTALL","PASS")
def selftest():
    need(attributes_allowed("-----------I--e-------",directory=True),"SELFTEST_DIRECTORY_INDEX")
    need(not attributes_allowed("-----------I--e-------"),"SELFTEST_INDEX_FILE_REJECTION")
    for flag in ("i","a","S","D","j","P","F","x"):
        need(not attributes_allowed("---"+flag+"---e---",directory=True),"SELFTEST_SPECIAL_DIRECTORY_REJECTION")
        need(not attributes_allowed("---"+flag+"---e---"),"SELFTEST_SPECIAL_FILE_REJECTION")
    need(attributes_allowed("----i---------e-------",protected=True),"SELFTEST_PROTECTED_READONLY_CAPTURE")
    need(not attributes_allowed("----?-----",protected=True),"SELFTEST_INVALID_ATTRIBUTE")
    out("FILESYSTEM_ATTRIBUTE_POLICY_SELFTEST","PASS")
    with tempfile.TemporaryDirectory(prefix="bambodia-phase5b6-selftest.") as d:
        p=P(d).resolve()/"fixture.php"
        p.write_bytes(b"<?php echo 1;");p.chmod(0o640)
        os.setxattr(p,"user.phase5b6_test",b"preserved")
        md=metadata(p);atomic_file(p,b"<?php echo 2;",md,False)
        need(raw(p)==b"<?php echo 2;" and metadata(p)==md,"SELFTEST_REPLACE")
        q=p.parent/"new.php";new=dict(md,mode=0o644,xattrs={},flags="NEW_DEFAULT")
        atomic_file(q,b"<?php echo 3;",new,True)
        need(raw(q)==b"<?php echo 3;" and metadata(q)["mode"]==0o644,"SELFTEST_ADD")
        try:atomic_file(q,b"not allowed",new,True)
        except FileExistsError:pass
        else:raise Blocked("SELFTEST_OVERWRITE_GUARD")
        need(raw(q)==b"<?php echo 3;","SELFTEST_NO_OVERWRITE")
    out("SYNTHETIC_ATOMIC_FILE_INSTALL","PASS")
def main():
    ap=argparse.ArgumentParser()
    ap.add_argument("--mode",choices=["prepare","selftest","install"],default="prepare")
    ap.add_argument("--plan-sha");ap.add_argument("--backup");ap.add_argument("--backup-seal");ap.add_argument("--key-dir");ap.add_argument("--confirm")
    args=ap.parse_args();os.umask(0o077)
    if args.mode=="selftest":selftest();return
    need(os.geteuid()==0,"ROOT_REQUIRED");privdir(HERE)
    rows,gates=load_manifest()
    if args.mode=="prepare":
        plan=build_plan(rows,gates)
        write_private(HERE/"installation-plan.json",(json.dumps(plan,sort_keys=True,indent=2)+"\n").encode())
        envflags=plan["configuration"][".env"]["metadata"]["flags"]
        out("ENV_FILESYSTEM_ATTRIBUTES",envflags)
        out("ENV_ACTIVATION_ATTRIBUTE_REVIEW","NO_SPECIAL_FLAGS_DETECTED" if attributes_allowed(envflags) else "REQUIRED")
        out("PROTECTED_CONFIGURATION_ATTRIBUTES_CAPTURED","PASS")
        out("INSTALLATION_PLAN_SHA256",sha(HERE/"installation-plan.json"))
        out("CANDIDATE_PHP_LINT",29);out("REPLACEMENT_FILES",6);out("ADDITION_FILES",23);out("NEW_DIRECTORIES_PLANNED",len(plan["newdirs"]))
        out("INSTALLATION_PREPARATION","PASS");out("PRODUCTION_FILES_MODIFIED",0);out("PRODUCTION_DEPLOYMENT","NOT_AUTHORIZED")
    else:
        # Private operator lock; not a site maintenance lock or automatic quiescence.
        with (HERE/"install.lock").open("a") as lock:
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB);install(args,rows,gates)
if __name__=="__main__":
    try:main()
    except Blocked as e:out("PHASE5B6_BLOCKED",str(e));sys.exit(1)
    except Exception as e:out("PHASE5B6_BLOCKED","UNEXPECTED_"+type(e).__name__);sys.exit(1)
