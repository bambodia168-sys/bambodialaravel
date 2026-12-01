#!/usr/bin/env python3
"""Fresh deployment-window backup and isolated restore; no production writes or installation."""
import hashlib,json,os,pathlib,re,secrets,shutil,stat,subprocess,sys,tempfile
P=pathlib.Path
SITE=P("/www/wwwroot/bambodia-staging-qa")
PACKAGE=P("/var/tmp/bambodia-phase5b4-release.yb3g0spp")
SEAL="aee4bef97c06de9c665e641f98b4ed1a76178eaae67211d3c4f54138aaef645d"
PHP="/www/server/php/85/bin/php"
MYSQL="/www/server/mysql/bin/mysqldump"
HERE=P(__file__).resolve().parent
PREVIOUS=P("/var/backups/bambodia-phase5b4c-recovery.9z2swyqj")
ARCHIVE_PINS={"site-recovery.tar.enc":"bd7c3a098dd84b69a3f0730ef614fffd5921ccec4837a10e17e5b43ad4d1060c","database.sql.enc":"cb29f8fb3819c247517ab3bfa36ed3d4347ee6ab6bd0b4ce52885ddb1cf678d1"}
PREVIOUS_KEY=P("/var/backups/bambodia-phase5b4c-key.hp2wgf9m")
class Blocked(RuntimeError):pass
def need(v,k):
    if not v:raise Blocked(k)
def sha(p):
    h=hashlib.sha256()
    with p.open("rb") as f:
        for b in iter(lambda:f.read(1048576),b""):h.update(b)
    return h.hexdigest()
def blob(p):
    b=p.read_bytes();return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def regular(p):return p.is_file() and p.resolve()==p
def safe_dir(p):return p.is_dir() and p.resolve()==p
def cmd(args,**kw):return subprocess.run(args,check=True,**kw)
def capture():
    proc=subprocess.run([PHP,"-d","display_errors=0","-d","log_errors=0",str(HERE/"phase5b4c-db.php"),"--private-parent-pipe"],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    if proc.returncode:
        print("DB_CAPTURE_EXIT_CODE="+str(proc.returncode),flush=True)
        for line in proc.stderr.decode("ascii",errors="ignore").splitlines():
            if re.fullmatch(r"DB_CAPTURE_(?:STAGE=[A-Z_]+|SQLSTATE=[A-Z0-9]{5}|NATIVE_CODE=[0-9]{1,6})",line):
                print(line,flush=True)
        raise Blocked("DATABASE_METADATA_CAPTURE")
    try:data=json.loads(proc.stdout)
    except (ValueError,UnicodeError):raise Blocked("DATABASE_METADATA_RESPONSE_INVALID") from None
    need(isinstance(data,dict) and {"db","counts","tables","objects","schema","missing_privileges","flags","binlog","migration","lifecycle_present","user","password","host","port","socket"}<=data.keys(),"DATABASE_METADATA_RESPONSE_INCOMPLETE")
    # PHP encodes an empty array as [], not an object. Accept the historical
    # empty representation explicitly; reject every other non-map value.
    if data['flags']==[]:data['flags']={}
    need(isinstance(data['flags'],dict) and all(isinstance(k,str) and isinstance(v,str) for k,v in data['flags'].items()),'DATABASE_METADATA_FLAGS_INVALID')
    return data
def opt(s):
    need(isinstance(s,str) and not any(ord(c)<32 for c in s),"UNSUPPORTED_MYSQL_OPTION")
    return '"'+s.replace("\\","\\\\").replace('"','\\"')+'"'
def encode_args(key):
    return ["openssl","enc","-aes-256-cbc","-salt","-pbkdf2","-iter","200000","-pass","file:"+str(key)]
def classify(log,stage):
    data=log.read_bytes().lower()
    rules=[
        ("UNKNOWN_OPTION",rb"unknown (?:option|variable)|unrecognized option"),
        ("ACCESS_DENIED",rb"access denied|command denied|permission denied"),
        ("ROUTINE_PRIVILEGE",rb"show_routine|insufficient privileges.*routine|routine.*privilege"),
        ("CONNECTION",rb"can't connect|cannot connect|lost connection|connection refused"),
        ("AUTH_PLUGIN",rb"authentication plugin|plugin.*cannot be loaded"),
        ("LOCK",rb"lock tables|lock wait timeout"),
        ("TLS",rb"ssl connection error|certificate verify failed|tls error"),
        ("DISK_OR_IO",rb"no space left|disk full|write error|input/output error|broken pipe"),
        ("DEFINER",rb"definer"),
    ]
    found=[name for name,pattern in rules if re.search(pattern,data)]
    print(stage+"_ERROR_CLASS="+("_".join(found) if found else "UNCLASSIFIED"),flush=True)
    for code in sorted(set(re.findall(rb"(?:error\s+|got error:\s*|error:\s*)([0-9]{3,5})\b",data))):
        print(stage+"_NATIVE_ERROR="+code.decode("ascii"),flush=True)
    for flag in (b"no-login-paths",b"column-statistics",b"set-gtid-purged",b"no-tablespaces"):
        if "UNKNOWN_OPTION" in found and flag in data:
            print(stage+"_UNSUPPORTED_OPTION="+flag.decode("ascii"),flush=True)
def pipe_encrypt(args,key,dest,log,env):
    producer=log.with_name("dump-private.log")
    encrypt=log.with_name("encrypt-private.log")
    with producer.open("xb") as err,encrypt.open("xb") as encerr:
        a=subprocess.Popen(args,stdout=subprocess.PIPE,stderr=err,env=env)
        try:
            with dest.open("xb") as out:
                b=subprocess.run(encode_args(key),stdin=a.stdout,stdout=out,stderr=encerr)
            a.stdout.close()
            rc=a.wait()
            print("MYSQLDUMP_EXIT_CODE="+str(rc),flush=True)
            print("BACKUP_ENCRYPTION_EXIT_CODE="+str(b.returncode),flush=True)
            if rc:classify(producer,"MYSQLDUMP")
            if b.returncode:classify(encrypt,"BACKUP_ENCRYPTION")
            need(rc==0 and b.returncode==0 and dest.stat().st_size>0,"DATABASE_BACKUP_PIPELINE_FAILED")
        finally:
            if a.poll() is None:a.terminate();a.wait()
def verify_archive(archive,key,files,log):
    # Validate the exact member list, then compare archived bytes and metadata
    # against the current source tree without extracting into production.
    for mode in ("list","compare"):
        with log.open("ab") as err:
            a=subprocess.Popen(["openssl","enc","-d","-aes-256-cbc","-pbkdf2","-iter","200000","-pass","file:"+str(key),"-in",str(archive)],stdout=subprocess.PIPE,stderr=err)
            try:
                args=["tar","-tf","-"] if mode=="list" else ["tar","--compare","--acls","--xattrs","--numeric-owner","-C",str(SITE),"-f","-"]
                b=subprocess.run(args,stdin=a.stdout,stdout=subprocess.PIPE,stderr=err)
                a.stdout.close()
                need(a.wait()==0 and b.returncode==0,"PREVIOUS_FILE_ARCHIVE_"+mode.upper()+"_FAILED")
                if mode=="list":need(sorted(b.stdout.decode().splitlines())==sorted(files),"PREVIOUS_FILE_ARCHIVE_MEMBER_SET_DRIFT")
            finally:
                if a.poll() is None:a.terminate();a.wait()
def main():
    need(os.geteuid()==0 and sys.argv[1:]==["--release-window-backup"],"ROOT_AND_RELEASE_WINDOW_BACKUP_OPTION_REQUIRED")
    os.umask(0o077)
    need(safe_dir(SITE) and safe_dir(PACKAGE) and PACKAGE.stat().st_uid==0 and stat.S_IMODE(PACKAGE.stat().st_mode)==0o700,"UNSAFE_INPUT")
    need(regular(PACKAGE/"package.sha256") and sha(PACKAGE/"package.sha256")==SEAL,"RELEASE_SEAL_DRIFT")
    cmd(["sha256sum","--check","--strict","--status","package.sha256"],cwd=PACKAGE)
    m=json.loads((PACKAGE/"release-manifest.json").read_text())
    need(len(m["files"])==29,"RELEASE_COUNT")
    files=[]
    for r in m["files"]:
        rel=P(r["path"]);need(not rel.is_absolute() and ".." not in rel.parts,"PATH")
        p=SITE/rel
        need(regular(PACKAGE/"candidate"/rel) and blob(PACKAGE/"candidate"/rel)==r["after"],"CANDIDATE_DRIFT")
        if r["before"]=="-":need(not p.exists() and not p.is_symlink(),"UNEXPECTED_ADDITION")
        else:
            need(regular(p) and blob(p)==r["before"],"BASELINE_DRIFT")
            files.append(str(rel))
    print("SEALED_RELEASE_AND_BASELINE=PASS",flush=True)
    for rel in [".env","routes/web.php","config/mcp.php","config/auth.php","config/database.php","public/index.php","storage/oauth-private.key","storage/oauth-public.key","bootstrap/cache/config.php"]:
        p=SITE/rel
        if p.exists() or p.is_symlink():
            need(regular(p),"UNSAFE_CONFIG_OR_KEY")
            if rel not in files:files.append(rel)
        else:need(rel in ["storage/oauth-private.key","storage/oauth-public.key","bootstrap/cache/config.php"],"REQUIRED_CONFIGURATION_MISSING")
    root=SITE/"storage/app/private/invoice-pdfs"
    need(root.resolve()==root,"UNSAFE_PDF_ROOT")
    parent=root.parent
    while not parent.exists():parent=parent.parent
    need(safe_dir(parent) and parent.is_relative_to(SITE),"UNSAFE_STORAGE_PARENT")
    if root.exists():
        need(safe_dir(root) and not any(p.is_symlink() or not(p.is_file() or p.is_dir()) for p in root.rglob("*")),"UNSAFE_PDF_TREE")
        need(not any(p.is_file() for p in root.rglob("*")),"ORPHAN_PDF_REVIEW_REQUIRED")
        files.append(str(root.relative_to(SITE)))
    print("PRIVATE_PDF_PATH="+("PRESENT_EMPTY" if root.exists() else "ABSENT"),flush=True)
    print("PDF_EFFECTIVE_FPM_WRITE_PERMISSION=NOT_TESTED",flush=True)
    for binary in ["openssl","tar","unshare","setpriv","ip","getent",MYSQL]:
        need(shutil.which(binary) is not None,"MISSING_REQUIRED_TOOL")
    # Capture metadata before creating recovery or key directories.
    before=capture()
    need(before["counts"]["marketplace_invoices"]==0 and before["lifecycle_present"]==0 and before["migration"]==0,"INVOICE_BASELINE_DRIFT")
    need(before["binlog"]==0,"BINLOG_PREFLIGHT_DRIFT")
    need(all(t[1]!="BASE TABLE" or t[2]=="InnoDB" for t in before["tables"]),"NON_TRANSACTIONAL_TABLE_REVIEW_REQUIRED")
    need(all(v in ["false","(false)","0",""] for v in before["flags"].values()),"NEW_FEATURE_OR_APPROVAL_ALREADY_CONFIGURED")
    print("DATABASE_METADATA_CAPTURE=PASS",flush=True)
    need(safe_dir(PREVIOUS) and PREVIOUS.stat().st_uid==0 and stat.S_IMODE(PREVIOUS.stat().st_mode)==0o700,"UNSAFE_ACCEPTED_RECOVERY")
    need(regular(PREVIOUS/"manifest.sha256") and sha(PREVIOUS/"manifest.sha256")=="e1a96768a7e156d0ddeba5bdef834c48d4dd9240352f2771a0377a5d99221947","ACCEPTED_RECOVERY_SEAL_DRIFT")
    cmd(["sha256sum","--check","--strict","--status","manifest.sha256"],cwd=PREVIOUS)
    need(not root.exists(),"PDF_PATH_CHANGED_SINCE_ACCEPTED_BASELINE")
    need(not before["missing_privileges"],"MIGRATION_PRIVILEGES_NOT_CONFIRMED")
    backup=P(tempfile.mkdtemp(prefix="bambodia-phase5b5-window.",dir="/var/backups"))
    keydir=P(tempfile.mkdtemp(prefix="bambodia-phase5b5-key.",dir="/var/backups"))
    key=keydir/"recovery.pass";key.write_text(secrets.token_hex(32)+"\n")
    print("RECOVERY_PACKAGE="+str(backup),flush=True)
    print("RECOVERY_KEY_DIRECTORY="+str(keydir),flush=True)
    print("KEEP_KEY_PRIVATE_AND_SEPARATE=YES",flush=True)
    with tempfile.TemporaryDirectory(prefix="bambodia-phase5b4c-private.",dir="/var/tmp") as tmp:
        tmp=P(tmp);log=tmp/"private.log"
        need(before["counts"]["marketplace_invoices"]==0 and before["lifecycle_present"]==0 and before["migration"]==0,"INVOICE_BASELINE_DRIFT")
        need(before["binlog"]==0,"BINLOG_PREFLIGHT_DRIFT")
        need(all(t[1]!="BASE TABLE" or t[2]=="InnoDB" for t in before["tables"]),"NON_TRANSACTIONAL_TABLE_REVIEW_REQUIRED")
        need(all(v in ["false","(false)","0",""] for v in before["flags"].values()),"NEW_FEATURE_OR_APPROVAL_ALREADY_CONFIGURED")
        print("NEW_FEATURE_DOTENV_FLAGS_OFF=PASS",flush=True)
        print("DIRECT_MIGRATION_PRIVILEGES="+("PASS" if not before["missing_privileges"] else "REVIEW_REQUIRED"),flush=True)
        for p in before["missing_privileges"]:print("UNCONFIRMED_PRIVILEGE="+p,flush=True)
        optfile=tmp/"client.cnf"
        opts={"user":before["user"],"password":before["password"]}
        if before["socket"]:opts.update({"protocol":"SOCKET","socket":before["socket"]})
        else:opts.update({"host":before["host"],"port":before["port"]})
        optfile.write_text("[client]\n"+"".join(k+"="+opt(v)+"\n" for k,v in opts.items()))
        source_files=[SITE/p for p in files if (SITE/p).is_file()]
        source_pins={str(p):sha(p) for p in source_files}
        with log.open("ab") as err:
            tar=subprocess.Popen(["tar","--acls","--xattrs","--numeric-owner","-C",str(SITE),"-cf","-","--",*files],stdout=subprocess.PIPE,stderr=err)
            try:
                with (backup/"site-recovery.tar.enc").open("xb") as out:
                    enc=subprocess.run(encode_args(key),stdin=tar.stdout,stdout=out,stderr=err)
                tar.stdout.close()
                need(tar.wait()==0 and enc.returncode==0,"FRESH_FILE_BACKUP_FAILED")
            finally:
                if tar.poll() is None:tar.terminate();tar.wait()
        verify_archive(backup/"site-recovery.tar.enc",key,files,log)
        print("FRESH_ENCRYPTED_FILE_BACKUP=PASS",flush=True)
        # Prevent inherited client login paths and environment overrides.
        client_env={"PATH":"/usr/bin:/bin","HOME":str(tmp),"MYSQL_TEST_LOGIN_FILE":str(tmp/"absent-login.cnf"),"LC_ALL":"C"}
        help_result=subprocess.run([MYSQL,"--no-defaults","--help"],env=client_env,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
        need(help_result.returncode==0,"MYSQLDUMP_HELP_FAILED")
        help_text=help_result.stdout+help_result.stderr
        no_login=[ "--no-login-paths" ] if b"--no-login-paths" in help_text else []
        print("MYSQLDUMP_NO_LOGIN_PATHS_OPTION="+("SUPPORTED" if no_login else "UNAVAILABLE_ISOLATED_HOME"),flush=True)
        # Preserve snapshot, routines, events and triggers. Never silently drop
        # required schema objects or escalate credentials to fix a dump error.
        pipe_encrypt([MYSQL,"--defaults-file="+str(optfile),*no_login,"--single-transaction","--quick","--skip-lock-tables","--no-tablespaces","--set-gtid-purged=OFF","--column-statistics=0","--routines","--events","--triggers","--hex-blob",before["db"]],key,backup/"database.sql.enc",log,client_env)
        optfile.unlink()
        print("ENCRYPTED_DATABASE_BACKUP=PASS",flush=True)
        after=capture()
        need(all(regular(P(p)) and sha(P(p))==h for p,h in source_pins.items()),"RECOVERY_SOURCE_CHANGED_DURING_BACKUP")
        need(before["tables"]==after["tables"] and before["objects"]==after["objects"] and before["schema"]==after["schema"],"SOURCE_SCHEMA_CHANGED_DURING_BACKUP")
        need(before["counts"]==after["counts"],"CRITICAL_COUNTS_CHANGED_DURING_WINDOW_BACKUP")
        need(after["counts"]["marketplace_invoices"]==0 and after["lifecycle_present"]==0 and after["migration"]==0,"INVOICE_BASELINE_CHANGED")
        # Restore same schema name on a separate network-isolated MySQL instance.
        uid=next((i for i in range(62000,63000) if subprocess.run(["getent","passwd",str(i)],stdout=subprocess.DEVNULL).returncode!=0 and subprocess.run(["getent","group",str(i)],stdout=subprocess.DEVNULL).returncode!=0),None)
        need(uid is not None,"NO_UNUSED_UID")
        run=P(tempfile.mkdtemp(prefix="bambodia-phase5b4c-restore.",dir="/var/tmp"))
        try:
            need(re.fullmatch(r"/var/tmp/bambodia-phase5b4c-restore\.[a-z0-9_]{8}",str(run)) is not None,"RESTORE_RUNTIME_NAME_FORMAT")
            need(isinstance(before["schema"],list) and len(before["schema"])==2 and all(isinstance(v,str) and re.fullmatch(r"[A-Za-z0-9_]+",v) for v in before["schema"]),"RESTORE_SCHEMA_ARGUMENT_FORMAT")
            need(isinstance(before["db"],str) and re.fullmatch(r"[A-Za-z0-9_-]+",before["db"]),"RESTORE_DATABASE_ARGUMENT_FORMAT")
            run.chmod(0o711);data=run/"mysql";data.mkdir(mode=0o700);os.chown(data,uid,uid)
            print("RESTORE_ENTRY_ARGUMENT_PREFLIGHT=PASS",flush=True)
            sql=["SELECT 'TABLE',TABLE_NAME,TABLE_TYPE,COALESCE(ENGINE,'') FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME;"]
            for k,t,col,n in [("TRIGGER","TRIGGERS","TRIGGER_SCHEMA","TRIGGER_NAME"),("ROUTINE","ROUTINES","ROUTINE_SCHEMA","ROUTINE_NAME"),("EVENT","EVENTS","EVENT_SCHEMA","EVENT_NAME")]:
                sql.append("SELECT '"+k+"',"+n+" FROM information_schema."+t+" WHERE "+col+"=DATABASE() ORDER BY "+n+";")
            for t in before["counts"]:
                need(re.fullmatch("[A-Za-z0-9_]+",t),"INVALID_TABLE");sql.append("SELECT 'COUNT','"+t+"',COUNT(*) FROM "+t+";")
            (run/"verify.sql").write_text("\n".join(sql)+"\n")
            print("ISOLATED_DATABASE_RESTORE=START",flush=True)
            with log.open("ab") as err:
                restore_result=subprocess.run(["unshare","--mount","--net","--pid","--fork","--kill-child","--mount-proc","bash",str(HERE/"phase5b4c-restore-private.sh"),str(run),str(uid),str(backup/"database.sql.enc"),str(key),before["db"],*before["schema"]],stdout=err,stderr=err)
            print("PRIVATE_RESTORE_EXIT_CODE="+str(restore_result.returncode),flush=True)
            for line in log.read_bytes().decode("ascii",errors="ignore").splitlines():
                if re.fullmatch(r"PRIVATE_RESTORE_(?:STAGE=[A-Z_]+|STAGE_EXIT=[0-9]+|NAMESPACE_GUARD=PASS|ENTRY_VALIDATION=PASS|SERVER_READY=PASS|IMPORT=PASS)",line):
                    print(line,flush=True)
            if restore_result.returncode:classify(log,"PRIVATE_RESTORE")
            need(restore_result.returncode==0,"PRIVATE_RESTORE_FAILED")
            lines=[x.split("\t") for x in (run/"restored.tsv").read_text().splitlines()]
            need(sorted(x[1:] for x in lines if x[0]=="TABLE")==sorted(before["tables"]),"RESTORED_TABLE_SET_MISMATCH")
            for k,v in before["objects"].items():need(sorted(x[1] for x in lines if x[0]==k)==sorted(v),"RESTORED_OBJECT_SET_MISMATCH")
            restored={x[1]:int(x[2]) for x in lines if x[0]=="COUNT"}
            need(restored.keys()==before["counts"].keys(),"RESTORED_COUNT_SET")
            need(restored==before["counts"]==after["counts"],"FRESH_RESTORE_CRITICAL_COUNTS_MISMATCH")
            print("FRESH_RESTORE_CRITICAL_COUNTS="+str(len(restored))+"/"+str(len(restored)),flush=True)
            print("RESTORE_TABLES="+str(len(before["tables"])),flush=True)
            print("RESTORE_SCHEMA_OBJECTS=PASS",flush=True)
            print("RESTORE_CRITICAL_TABLE_COUNTS_CAPTURED="+str(len(restored)),flush=True)
            print("ISOLATED_DATABASE_RESTORE=PASS",flush=True)
        finally:
            shutil.rmtree(run)
        print("ISOLATED_RESTORE_RUNTIME_REMOVED=YES",flush=True)
        summary={"release_seal":SEAL,"reference_root":str(SITE),"scope":"targeted files/config/keys and invoice PDF storage; full configured schema logical dump",
          "archive_files":files,"direct_missing_privileges":before["missing_privileges"],"restored_table_count":len(before["tables"]),
          "before_critical_counts":before["counts"],"after_critical_counts":after["counts"],"restored_critical_counts":restored,"critical_count_total":len(restored),"fresh_release_window_backup_required":False,"prior_recovery_reference":str(PREVIOUS),"billing_identity":"OWNER_APPROVED",
          "numbering":"ZERO_CURRENT_INVOICES_EXTERNAL_HISTORY_REVIEW_REQUIRED","fpm_parity":"NOT_VERIFIED","deployment":"NOT_AUTHORIZED"}
        (backup/"recovery-summary.json").write_text(json.dumps(summary,indent=2)+"\n")
        (backup/"manifest.sha256").write_text("".join(sha(p)+"  "+p.name+"\n" for p in sorted(backup.iterdir())))
        cmd(["sha256sum","--check","--strict","--status","manifest.sha256"],cwd=backup)
        print("RECOVERY_MANIFEST_SHA256="+sha(backup/"manifest.sha256"),flush=True)
    print("PHASE5B5_FRESH_WINDOW_BACKUP=PASS")
    print("NO_INSTALL_OR_MIGRATION_PERFORMED=YES")
    print("PRODUCTION_DATABASE_WRITES=0")
    print("PRODUCTION_FILES_MODIFIED=0")
    print("PRODUCTION_DEPLOYMENT=NOT_AUTHORIZED")
if __name__=="__main__":
    try:main()
    except Blocked as e:
        print("PHASE5B4C_BLOCKED="+str(e),file=sys.stderr)
        sys.exit(1)
    except Exception as exc:
        # Never expose exception messages, SQL, paths from subprocess output,
        # local variables, or the captured credential-bearing JSON.
        kind=type(exc).__name__
        if re.fullmatch(r"[A-Za-z_][A-Za-z0-9_]{0,63}",kind):
            print("RECOVERY_ERROR_TYPE="+kind,file=sys.stderr)
        tb=exc.__traceback__
        while tb:
            if tb.tb_frame.f_code.co_filename==__file__:
                print("RECOVERY_ERROR_LINE="+str(tb.tb_lineno),file=sys.stderr)
            tb=tb.tb_next
        if isinstance(exc,subprocess.CalledProcessError):
            print("RECOVERY_SUBPROCESS_EXIT_CODE="+str(exc.returncode),file=sys.stderr)
        print("PHASE5B4C_BLOCKED=SUBPROCESS_OR_RUNTIME_ERROR",file=sys.stderr)
        sys.exit(1)
