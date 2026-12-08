#!/usr/bin/env python3
"""SMM.7.4: change only Telegram publishing flag; no provider requests."""
import fcntl, hashlib, json, os, pathlib, re, runpy, stat, subprocess, sys, tempfile, time
ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
RECOVERY=pathlib.Path("/var/backups/bambodia-smm72-ffqja03e")
CHAT="-1004331880380"
OFF=b"TELEGRAM_LISTINGS_PUBLISHING_ENABLED=false"
ON=b"TELEGRAM_LISTINGS_PUBLISHING_ENABLED=true"
class Block(Exception):pass
def need(ok,label):
    if not ok:raise Block(label)
def out(s):print(s,flush=True)
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def smoke(work,label):
    dest=work/(label+".html")
    p=subprocess.run(["/usr/bin/curl","--silent","--show-error","--max-time","30","--proto","=https","-H","Cache-Control: no-cache","--output",str(dest),"--write-out","%{http_code}","https://bambodia.com/?telegram_activation_check="+str(time.time_ns())],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=40)
    status=p.stdout.decode("ascii",errors="replace").strip()
    need(re.fullmatch(r"[0-9]{3}",status) is not None,"HTTP_STATUS_UNAVAILABLE")
    out(label+"_HTTP_STATUS="+status)
    need(p.returncode==0 and status=="200" and b"footer-two-tone-themes.css?v=4" in dest.read_bytes(),label+"_HTTP_SMOKE")
def main():
    os.umask(0o077)
    need(os.geteuid()==0 and len(sys.argv)==3 and sys.argv[2]=="--enable-telegram-only","AUTHORIZATION")
    source=pathlib.Path(sys.argv[1])
    need(blob(source.read_bytes())==ORIGINAL_PIN,"ORIGINAL_OPERATOR_PIN")
    m=runpy.run_path(str(source))
    site=m["SITE"];read=m["read"];meta=m["meta"];write=m["write"];sha=m["sha"]
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m["runtime"]()
    need(RECOVERY.resolve()==RECOVERY,"RECOVERY_PATH")
    m["safe_dir"](RECOVERY)
    need(stat.S_IMODE(RECOVERY.stat().st_mode)==0o700,"RECOVERY_PERMISSIONS")
    for name in ["manifest.json","env.original"]:
        need(stat.S_IMODE(meta(RECOVERY/name).st_mode)==0o600,"RECOVERY_FILE_PERMISSIONS")
    manifest=json.loads(read(RECOVERY/"manifest.json"))
    need(manifest["candidate"]==m["CANDIDATE"],"RECOVERY_CANDIDATE")
    rows=m["ROWS"];recorded={r["path"]:r for r in manifest["files"]}
    need(len(recorded)==len(manifest["files"])==7 and set(recorded)=={p for p,_,_ in rows},"RECOVERY_MANIFEST")
    def sources():
        for p,_,pin in rows:
            data=read(site/p);s=meta(site/p);r=recorded[p]
            need(blob(data)==pin and sha(data)==r["after"],"SOURCE_DRIFT="+p)
            need((s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))==(r["uid"],r["gid"],r["mode"]),"SOURCE_METADATA_DRIFT="+p)
    sources()
    env=site/".env";original=read(env);em=meta(env)
    need(not em.st_mode&0o007 and b"\0" not in original and b"\r" not in original,"ENV_PERMISSION_OR_FORMAT")
    base=read(RECOVERY/"env.original")
    need(sha(base)==manifest["env_before"],"ORIGINAL_ENV_PIN")
    need((em.st_uid,em.st_gid,stat.S_IMODE(em.st_mode))==(manifest["env_uid"],manifest["env_gid"],manifest["env_mode"]),"ENV_METADATA_DRIFT")
    need(original.startswith(base),"PREVIEW_ENV_BASELINE_DRIFT")
    suffix=original[len(base):]
    need(re.fullmatch(rb"\nTELEGRAM_LISTINGS_ENABLED=true\nTELEGRAM_LISTINGS_PUBLISHING_ENABLED=false\nTELEGRAM_LISTINGS_BOT_TOKEN=[0-9]{5,20}:[A-Za-z0-9_-]{20,150}\nTELEGRAM_LISTINGS_CHAT_ID=-1004331880380\n",suffix) is not None,"PREVIEW_ENV_SUFFIX_DRIFT")
    need(original.splitlines().count(OFF)==1 and ON not in original.splitlines(),"FLAG_CONTEXT")
    planned=base+suffix.replace(OFF,ON,1)
    need(planned!=original and planned.replace(ON,OFF,1)==original,"SINGLE_FLAG_DELTA")
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["db"]==manifest["db_fingerprint"] and before["mcp"] is True and before["flags"][0] is True,"PRODUCTION_STATE")
    need(before["preview"] is True and before["publish"] is False and before["token_configured"] is True and before["chat"]==CHAT,"PREVIEW_CONFIG")
    need(before["exists"] and before["unique"] and before["rows"]==0 and before["migrations"].count(m["MIG_NAME"])==1 and set(before["columns"])=={"id","listing_type","listing_public_id","chat_id","created_by","status","body","message_id","created_at","updated_at"},"ACCEPTED_SCHEMA")
    telegram=[json.loads(r) for r in before["routes"] if "TelegramListingController@" in json.loads(r)[3]]
    need(len(telegram)==28,"TELEGRAM_ROUTE_COUNT")
    for methods,uri,name,action,middleware in telegram:
        need(uri.endswith("social-media/listings/{type}/{publicId}/telegram") and all(x in middleware for x in ["auth","role:super_admin,admin","capability:social_media_manager","capability:social_media_publish"]),"TELEGRAM_ROUTE_GUARD")
    protected={p:read(site/p) for p in m["PROTECTED"]}
    m["unchanged"].__globals__["protected"]=protected
    out("ACCEPTED_INSTALLATION_FINGERPRINTS=7/7_PASS")
    out("ACTIVATION_BASELINE=PASS; SINGLE_FLAG_DELTA=PASS")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm74-",dir="/var/backups"))
    (work/"env.before").write_bytes(original)
    (work/"activation.json").write_text(json.dumps({"candidate":m["CANDIDATE"],"change":"TELEGRAM_LISTINGS_PUBLISHING_ENABLED=false -> true","env_before_sha256":sha(original),"env_after_sha256":sha(planned),"env_uid":em.st_uid,"env_gid":em.st_gid,"env_mode":stat.S_IMODE(em.st_mode),"db_fingerprint":before["db"]},indent=2)+"\n")
    out("RECOVERY="+str(work))
    smoke(work,"BASELINE")
    changed=False
    try:
        need(read(env)==original,"ENV_DRIFT")
        sources()
        current=m["state"]()
        need(current==before,"PRE_ACTIVATION_RUNTIME_DRIFT")
        m["unchanged"](before,current)
        changed=True
        write(env,planned,em)
        need(read(env)==planned,"ENV_WRITE")
        s=meta(env)
        need((s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))==(em.st_uid,em.st_gid,stat.S_IMODE(em.st_mode)),"ENV_METADATA")
        m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(env)],"ENV_RUNTIME_READ")
        after=m["state"]()
        m["unchanged"](before,after)
        expected=dict(before);expected["publish"]=True
        # An administrator may manually publish after enablement; the operator never publishes.
        need({k:v for k,v in after.items() if k!="rows"}=={k:v for k,v in expected.items() if k!="rows"},"UNEXPECTED_RUNTIME_DELTA")
        smoke(work,"ACTIVATED")
        sources()
        need(read(env)==planned,"FINAL_ENV_DRIFT")
        final=m["state"]()
        m["unchanged"](before,final)
        need({k:v for k,v in final.items() if k!="rows"}=={k:v for k,v in expected.items() if k!="rows"},"FINAL_RUNTIME_DELTA")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":m["CANDIDATE"],"telegram_publication_rows":final["rows"],"operator_provider_requests":0,"operator_migrations":0,"application_files_changed":0},indent=2)+"\n")
        out("TELEGRAM_PREVIEW=ENABLED; TELEGRAM_LIVE_PUBLISHING=ENABLED")
        out("EXISTING_FLAGS_ROUTES_SCHEMA_AND_PROTECTED_SOURCE=PRESERVED")
        out("APPLICATION_FILES_CHANGED=0; DATABASE_MIGRATIONS=0")
        out("TELEGRAM_PUBLICATION_ROWS="+str(final["rows"]))
        out("TELEGRAM_MESSAGES_SENT_BY_OPERATOR=NONE")
        out("SMM74_ACTIVATION=PASS")
    except BaseException:
        if changed:
            try:
                if read(env)==planned:
                    write(env,original,em)
                    out("TELEGRAM_PUBLISHING_FLAG_RESTORED")
                else:out("ENV_DRIFT_MANUAL_REVIEW")
            except BaseException:out("ENV_RECOVERY_FAILED_MANUAL_REVIEW")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM74_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("SMM74_BLOCKED="+type(e).__name__);sys.exit(1)
