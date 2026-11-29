#!/usr/bin/env python3
"""Strict old-source reconciliation and read-only recovery of an interrupted final check."""
import fcntl, hashlib, json, os, pathlib, re, runpy, stat, sys, tempfile
PARENT="6f8bbc79b031c7a910ea49d61cf76ffda84bf659"
OPERATOR=pathlib.Path("/root/bambodia-phase4e8-corrected.Wu9byPu4")
AUTH_DIR=pathlib.Path("/root/bambodia-phase4e6-final-authorization.CN2yWvc5")
JOURNAL=pathlib.Path("/var/backups/bambodia-phase4e6-deploy.hzuejyrb")
RECOVERY=pathlib.Path("/root/bambodia-phase4e8-fresh-recovery.kWEPAH3a")
BACKUP=pathlib.Path("/var/backups/bambodia-phase4e6.hZYZBKWt")
BACKUP_HASH="2837f69b19d4712536487311d925877e03d29436f989efffa7b60100a252c655"
RESTORE_HASH="069a7f95e32e0168ad2f501c4e7d17fdf5856c96ff99172432b91e7cd1d35635"
HOST_HASH="95e0b96492fa31bf1329d0d1711fb881a8f446f67202d3f09e3d3a1682bae22d"
PREFLIGHT_HASH="32e278637fb30b6b76a5cab354286618ada5255b26ce36b5431cb23b0087054e"
OFFSITE_HASH="bf3fc94120b156e36e35e8eb6b7df96ee887364ec395c6b7151bb1c72a158dae"
OPERATOR_PINS={
 "bambodia-phase4e6-deploy.py":"a8c0ebe9abdb0e3217bec48fade165002466fd6f",
 "bambodia-phase4e6-file-transaction.py":"e8567df76e07910ed25323f29d360d9a7ca617dd",
 "bambodia-phase4e6-fpm-release-probe.php":"7b97df033908e5e9cc5a8bd6cf7e921db30ed4f8",
 "bambodia-phase4e6-cli-expectation.php":"5c264692de6c782f05bf9ba4375e922df94b8e15",
 "bambodia-phase4e6-release-db.php":"62b73ecd4efd337bbf5c5df9d87bf4de3b386d4d",
 "bambodia-phase4e6-schema-post.php":"6af7dcd7ee86ff9388b8b563763296d4fc67bc92",
 "bambodia-phase4e6-schema-preflight.php":"413bd3bba5409795dd7e581d9ac8e63baf4eddfc",
 "bambodia-phase4e6-deployment-rehearsal.sh":"fcf609aee8569273bca25319f998ea113d92e774",
 "bambodia-phase4e6-migration-rehearsal.php":"8ab0d6fb972684a2ce0e2691143b11145c5cf9de",
}
def need(ok,label):
    if not ok: raise RuntimeError(label)
def sha(b): return hashlib.sha256(b).hexdigest()
def blob(b): return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def private(p,mode,directory=False):
    need(p.resolve()==p and not p.is_symlink(),"PRIVATE_PATH:"+str(p))
    s=p.stat()
    need(s.st_uid==0 and stat.S_IMODE(s.st_mode)==mode,"PRIVATE_MODE:"+str(p))
    need(stat.S_ISDIR(s.st_mode) if directory else stat.S_ISREG(s.st_mode) and s.st_nlink==1,"PRIVATE_TYPE:"+str(p))
def normalize(raw):
    # Only the leading ./ emitted by find is accepted; no traversal, internal
    # aliases, absolute paths, repeated separators or ambiguous duplicate keys.
    p=raw[2:] if raw.startswith("./") else raw
    need(bool(p) and all(x not in ("",".","..") for x in p.split("/")) and not any(ord(c)<32 or ord(c)==127 for c in p) and "\\" not in p,"UNSAFE_MANIFEST_PATH")
    return p
def read_at(root,rel):
    p=root
    for part in normalize(rel).split("/"):
        p=p/part
        need(not p.is_symlink(),"SOURCE_SYMLINK:"+rel)
    need(p.is_file() and p.stat().st_nlink==1,"SOURCE_FILE:"+rel)
    return p.read_bytes()
def verify_source(root,manifest,stage,pins,phase):
    need(phase in ("baseline","candidate"),"SOURCE_PHASE")
    need(root.resolve()==root and stage.resolve()==stage,"SOURCE_ROOT")
    seen=set();overlap=0;prefixed=0;unchanged=0
    for line in manifest.decode().splitlines():
        m=re.fullmatch(r"([0-9a-f]{64})  (.+)",line)
        need(m is not None,"OLD_MANIFEST_FORMAT")
        h,raw=m.groups();p=normalize(raw)
        need(p not in seen,"DUPLICATE_NORMALIZED_PATH:"+p)
        seen.add(p);prefixed+=int(raw.startswith("./"))
        live=read_at(root,p)
        if p in pins:
            before,after=pins[p]
            need(before is not None,"ADDITION_IN_BASELINE_MANIFEST:"+p)
            base=read_at(stage,"baseline/"+p)
            need(blob(base)==before and sha(base)==h,"OLD_BASELINE_PIN:"+p)
            if phase=="candidate":
                candidate=read_at(stage,"candidate/"+p)
                need(blob(candidate)==after and live==candidate,"CANDIDATE_SOURCE_DRIFT:"+p)
            else:
                need(live==base,"OLD_SOURCE_DRIFT:"+p)
            overlap+=1
        else:
            need(sha(live)==h,"OLD_SOURCE_DRIFT:"+p)
            unchanged+=1
    need(bool(seen),"EMPTY_OLD_MANIFEST")
    return {"entries":len(seen),"overlap":overlap,"prefixed":prefixed,"unchanged":unchanged}
def selftest():
    with tempfile.TemporaryDirectory() as d:
        root=pathlib.Path(d)/"root";stage=pathlib.Path(d)/"stage"
        root.mkdir()
        for folder in ("baseline","candidate"):(stage/folder).mkdir(parents=True)
        old=b"old";new=b"new";other=b"preserve"
        (root/"changed").write_bytes(old);(root/"other").write_bytes(other)
        (stage/"baseline/changed").write_bytes(old);(stage/"candidate/changed").write_bytes(new)
        pins={"changed":[blob(old),blob(new)]}
        manifest=(sha(old)+"  ./changed\n"+sha(other)+"  ./other\n").encode()
        need(verify_source(root,manifest,stage,pins,"baseline")=={"entries":2,"overlap":1,"prefixed":2,"unchanged":1},"TEST_BASELINE")
        (root/"changed").write_bytes(new)
        need(verify_source(root,manifest,stage,pins,"candidate")["overlap"]==1,"TEST_CANDIDATE")
        def reject(data,phase="candidate"):
            try:verify_source(root,data,stage,pins,phase)
            except RuntimeError:return
            raise RuntimeError("UNSAFE_TEST_ACCEPTED")
        reject(manifest+(sha(old)+"  changed\n").encode())
        reject((sha(old)+"  ../changed\n").encode())
        reject((sha(old)+"  /changed\n").encode())
        reject((sha(old)+"  ././changed\n").encode())
        reject(manifest,"baseline")
        (root/"other").write_bytes(b"drift");reject(manifest);(root/"other").write_bytes(other)
        (root/"changed").write_bytes(b"drift");reject(manifest);(root/"changed").write_bytes(new)
        (stage/"baseline/changed").write_bytes(b"drift");reject(manifest);(stage/"baseline/changed").write_bytes(old)
        (root/"changed").write_bytes(old)
        need(verify_source(root,manifest,stage,pins,"baseline")["overlap"]==1,"TEST_ROLLBACK")
    print("NORMALIZED_SOURCE_INTEGRITY_SELF_TEST=PASS")
def recovery():
    os.umask(0o077);need(os.geteuid()==0,"ROOT_REQUIRED")
    for p in (OPERATOR,AUTH_DIR,JOURNAL,RECOVERY,BACKUP):private(p,0o700,True)
    for name,pin in OPERATOR_PINS.items():
        p=OPERATOR/name;private(p,0o600);need(blob(p.read_bytes())==pin,"OPERATOR_PIN:"+name)
    print("ORIGINAL_OPERATOR_PACKAGE=9/9",flush=True)
    D=runpy.run_path(str(OPERATOR/"bambodia-phase4e6-deploy.py"))
    T=D["T"];live=D["LIVE"];stage=D["STAGE"];pins=D["PINS"]
    lock=pathlib.Path("/var/backups/bambodia-phase4e6-release.lock")
    private(lock,0o600)
    fd=os.open(lock,os.O_RDWR|os.O_NOFOLLOW)
    try:
        fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB)
        for p,digest in ((OPERATOR/"host-rehearsal.log",HOST_HASH),(OPERATOR/"preflight.log",PREFLIGHT_HASH),(RECOVERY/"fresh-restore.log",RESTORE_HASH)):
            private(p,0o600);need(sha(p.read_bytes())==digest,"EVIDENCE_PIN:"+p.name)
        D["backup_check"](BACKUP,BACKUP_HASH)
        print("ACCEPTED_RECOVERY_AND_HOST_EVIDENCE=PASS",flush=True)
        for p in (AUTH_DIR/"authorization.json",AUTH_DIR/"deployment.log",JOURNAL/"authorization.json",JOURNAL/"protected.json",JOURNAL/"MIGRATION_STARTED",JOURNAL/"migration.log",JOURNAL/"view-clear.log"):
            private(p,0o600)
        need((AUTH_DIR/"authorization.json").read_bytes()==(JOURNAL/"authorization.json").read_bytes(),"AUTHORIZATION_COPY")
        a=json.loads((JOURNAL/"authorization.json").read_bytes())
        expected={"authorization":"DISABLED_DEPLOYMENT_ONLY","commit":PARENT,"release_manifest":T["STAGE_SHA"],"financial_run":46207609051,"browser_run":46207609081,"fresh_backup":str(BACKUP),"fresh_backup_manifest":BACKUP_HASH,"restore_evidence":str(RECOVERY/"fresh-restore.log"),"restore_evidence_sha256":RESTORE_HASH,"host_rehearsal_evidence":str(OPERATOR/"host-rehearsal.log"),"host_rehearsal_sha256":HOST_HASH,"fresh_offsite_sha256":OFFSITE_HASH,"accepted_offsite_sha256":"7434da6f58e7d285f38920718cfeeb7b4dc5198059e8e0fefdcf1411c09a9efd"}
        need(all(a.get(k)==v for k,v in expected.items()) and all(a.get(k) is True for k in ("writers_drained","requests_drained","workers_coordinated","off_server_verified","fresh_restore_verified")),"ORIGINAL_AUTHORIZATION_SCOPE")
        need((JOURNAL/"MIGRATION_STARTED").read_bytes()==b"exact additive migration only\n","MIGRATION_START_MARKER")
        need(not (JOURNAL/"DISABLED_CODE_AND_SCHEMA_ACCEPTED").exists() and not (JOURNAL/"DISABLED_CODE_AND_SCHEMA_ACCEPTED").is_symlink(),"UNEXPECTED_FINAL_MARKER")
        original_log=(AUTH_DIR/"deployment.log").read_text()
        for line in ("RELEASE_BLOCKED=OLD_SOURCE_DRIFT:./app/Http/Controllers/Api/BambodiaMcpController.php","ADDITIVE_SCHEMA_TABLES=3/3","TARGET_MIGRATION_HISTORY=PASS","DISABLED_INVOICE_TABLES_EMPTY=YES","DEPLOYMENT_JOURNAL="+str(JOURNAL)):
            need(original_log.splitlines().count(line)==1,"ORIGINAL_DEPLOYMENT_EVIDENCE")
        print("ORIGINAL_DEPLOYMENT_JOURNAL=VERIFIED",flush=True)
        T["stage_records"](stage);T["verify"](live,pins,"candidate")
        record=T["load_journal"](live,JOURNAL/"files",pins)
        need(record["phase"]=="code_installed","JOURNAL_PHASE")
        for p in pins:
            need(T["metadata"](T["safe"](live,p))==record["files"][p],"LIVE_METADATA_DRIFT:"+p)
        print("INSTALLED_RELEASE_FILES=20/20",flush=True)
        print("INSTALLED_RELEASE_METADATA=20/20",flush=True)
        T["check_manifest"](D["OAUTH"],D["OAUTH"]/"manifest.sha256",D["OAUTH_SHA"])
        result=verify_source(live,(D["OAUTH"]/"verified/live-source.sha256").read_bytes(),stage,pins,"candidate")
        need(result["overlap"]>0 and result["prefixed"]>0,"EXPECTED_PREFIX_OVERLAP")
        print("OLD_SOURCE_ENTRIES_VERIFIED="+str(result["entries"]),flush=True)
        print("OLD_SOURCE_RELEASE_OVERLAPS_VERIFIED="+str(result["overlap"]),flush=True)
        print("OLD_SOURCE_UNCHANGED_ENTRIES_VERIFIED="+str(result["unchanged"]),flush=True)
        print("NORMALIZED_SOURCE_INTEGRITY=PASS",flush=True)
        original=json.loads((JOURNAL/"protected.json").read_bytes())
        need(D["protected"]()==original,"PROTECTED_FILE_DRIFT")
        D["cache_gate"]()
        post=D["php"]("bambodia-phase4e6-release-db.php","post").decode()
        for line in ("ADDITIVE_SCHEMA_TABLES=3/3","ADDITIVE_SCHEMA_FOREIGN_KEYS=7/7","ADDITIVE_SCHEMA_CHECKS=3/3","ADDITIVE_SCHEMA_INDEXES=PASS","TARGET_MIGRATION_HISTORY=PASS","DISABLED_INVOICE_TABLES_EMPTY=YES","READ_ONLY_TRANSACTION_ROLLED_BACK=YES"):
            need(post.splitlines().count(line)==1,"POST_SCHEMA_EVIDENCE:"+line)
        print(post,end="",flush=True)
        D["fpm"]()
        need(D["protected"]()==original,"PROTECTED_FILE_DRIFT")
        T["verify"](live,pins,"candidate");D["cache_gate"]()
        need(verify_source(live,(D["OAUTH"]/"verified/live-source.sha256").read_bytes(),stage,pins,"candidate")==result,"FINAL_SOURCE_DRIFT")
        print("PROTECTED_CONFIGURATION_AND_OAUTH_KEYS=UNCHANGED",flush=True)
        print("ORIGINAL_DEPLOYMENT_LOG_SHA256="+sha((AUTH_DIR/"deployment.log").read_bytes()),flush=True)
        print("MIGRATION_LOG_SHA256="+sha((JOURNAL/"migration.log").read_bytes()),flush=True)
        print("RECOVERY_PRODUCTION_FILES_MODIFIED=0\nRECOVERY_PRODUCTION_DATABASE_MUTATIONS=0\nRECOVERY_MIGRATIONS_EXECUTED=0\nRECOVERY_SERVICES_RESTARTED=0",flush=True)
        print("FEATURE_DISABLED_CODE_AND_SCHEMA_RECOVERY=PASS\nLIVE_AUTHENTICATED_REGISTRY_ACCEPTANCE=REQUIRED\nDO_NOT_ACTIVATE_INVOICES=YES",flush=True)
    finally:os.close(fd)
if __name__=="__main__":
    try:
        if sys.argv[1:]==["--self-test"]:selftest()
        elif sys.argv[1:]==["--verify-deployed"]:recovery()
        else:raise RuntimeError("USAGE")
    except BaseException as e:
        msg=str(e) if isinstance(e,RuntimeError) and re.fullmatch(r"[A-Za-z0-9_:/.\-=]+",str(e)) else "PRIVATE_ERROR"
        print("POST_DEPLOYMENT_RECOVERY_BLOCKED="+msg,file=sys.stderr)
        sys.exit(1)
