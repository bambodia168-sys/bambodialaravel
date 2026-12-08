#!/usr/bin/env python3
"""Recover only Telegram preview configuration after accepted SMM.7.2 migration."""
import fcntl, getpass, hashlib, json, os, pathlib, re, runpy, stat, subprocess, sys, tempfile, time, urllib.error, urllib.request

ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
RECOVERY=pathlib.Path("/var/backups/bambodia-smm72-ffqja03e")
CHAT="-1004331880380"
def blob(b): return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def out(s): print(s,flush=True)
class Block(Exception): pass
def need(ok,label):
    if not ok: raise Block(label)

def public_smoke(label,work):
    # curl is the existing footer deployment's HTTP smoke client.
    # Record status, not response body or provider secrets.
    url="https://bambodia.com/?telegram_smoke="+str(time.time_ns())
    dest=work/(label+".html")
    result=subprocess.run(["/usr/bin/curl","--silent","--show-error","--max-time","30",
        "--proto","=https","-H","Cache-Control: no-cache","--output",str(dest),
        "--write-out","%{http_code}",url],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=40)
    status=result.stdout.decode("ascii",errors="replace").strip()
    need(re.fullmatch(r"[0-9]{3}",status) is not None,"HTTP_STATUS_UNAVAILABLE")
    out(label+"_HTTP_STATUS="+status)
    need(result.returncode==0 and status=="200",label+"_HTTP_SMOKE_FAILED")
    need(b"footer-two-tone-themes.css?v=4" in dest.read_bytes(),label+"_PUBLIC_LAYOUT_MARKER_MISSING")
    out(label+"_HTTP_SMOKE=PASS")

def main():
    os.umask(0o077)
    need(os.geteuid()==0 and len(sys.argv)==3 and sys.argv[2]=="--recover-preview-only","AUTHORIZATION")
    source=pathlib.Path(sys.argv[1])
    need(blob(source.read_bytes())==ORIGINAL_PIN,"ORIGINAL_OPERATOR_PIN")
    m=runpy.run_path(str(source))
    site=m["SITE"];read=m["read"];sha=m["sha"];write=m["write"];meta=m["meta"]
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m["runtime"]()
    need(RECOVERY.resolve()==RECOVERY,"RECOVERY_PATH")
    m["safe_dir"](RECOVERY)
    need(stat.S_IMODE(RECOVERY.stat().st_mode)==0o700,"RECOVERY_PERMISSIONS")
    for name in ["manifest.json","env.original"]:
        s=meta(RECOVERY/name)
        need(stat.S_IMODE(s.st_mode)==0o600,"RECOVERY_FILE_PERMISSIONS")
    manifest=json.loads(read(RECOVERY/"manifest.json"))
    need(manifest["candidate"]==m["CANDIDATE"],"RECOVERY_CANDIDATE")
    rows=m["ROWS"]; recorded={r["path"]:r for r in manifest["files"]}
    need(len(manifest["files"])==len(recorded)==7 and set(recorded)=={p for p,_,_ in rows},"RECOVERY_MANIFEST")
    for p,_,pin in rows:
        data=read(site/p);s=meta(site/p);r=recorded[p]
        need(blob(data)==pin and sha(data)==r["after"],"INSTALLED_FILE_DRIFT="+p)
        need((s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))==(r["uid"],r["gid"],r["mode"]),"INSTALLED_METADATA_DRIFT="+p)
    env=site/".env";original=read(env);em=meta(env)
    need(original==read(RECOVERY/"env.original") and sha(original)==manifest["env_before"],"ENV_NOT_RESTORED_OR_DRIFTED")
    need((em.st_uid,em.st_gid,stat.S_IMODE(em.st_mode))==(manifest["env_uid"],manifest["env_gid"],manifest["env_mode"]) and not em.st_mode&0o007,"ENV_METADATA_DRIFT")
    need(not any(re.search(rb"(?m)^\s*(?:export\s+)?"+k.encode()+rb"\s*=",original) for k in m["KEYS"]),"TELEGRAM_ENV_PRESENT")
    before=m["state"]()
    need(before["db"]==manifest["db_fingerprint"] and before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True and before["flags"][0] is True,"PRODUCTION_STATE")
    need(before["exists"] and before["unique"] and before["rows"]==0 and before["migrations"].count(m["MIG_NAME"])==1 and set(before["columns"])=={"id","listing_type","listing_public_id","chat_id","created_by","status","body","message_id","created_at","updated_at"},"RETAINED_SCHEMA")
    need(before["preview"] is False and before["publish"] is False,"TELEGRAM_FLAGS_NOT_OFF")
    routes=[json.loads(r) for r in before["routes"]]
    telegram=[r for r in routes if "TelegramListingController@" in r[3]]
    need(len(telegram)==28,"TELEGRAM_ROUTE_COUNT")
    for methods,uri,name,action,middleware in telegram:
        need(uri.endswith("social-media/listings/{type}/{publicId}/telegram") and all(x in middleware for x in ["auth","role:super_admin,admin","capability:social_media_manager","capability:social_media_publish"]),"TELEGRAM_ROUTE_GUARDS")
    need({"dashboard.social-media.listings.telegram.preview","dashboard.social-media.listings.telegram.publish"}<={r[2] for r in telegram},"CANONICAL_ROUTES")
    protected={p:read(site/p) for p in m["PROTECTED"]}
    m["unchanged"].__globals__["protected"]=protected
    out("RETAINED_FILES=7/7_PASS")
    out("RETAINED_MIGRATION=1/1_PASS; DUPLICATE_INDEX=PASS; PUBLICATION_ROWS=0")
    out("RECOVERED_ORIGINAL_ENV=PASS; TELEGRAM_ROUTES=28")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm72a-",dir="/var/backups"))
    out("RECOVERY_REPORT="+str(work))
    # Diagnose the original HTTP client while preview is still disabled.
    try:
        with urllib.request.urlopen("https://bambodia.com/",timeout=15) as response:
            out("PYTHON_HTTP_STATUS="+str(response.status))
    except urllib.error.HTTPError as e:out("PYTHON_HTTP_STATUS="+str(e.code))
    except Exception:out("PYTHON_HTTP_STATUS=CONNECTION_FAILED")
    public_smoke("BASELINE",work)
    need(sys.stdin.isatty() or os.path.exists("/dev/tty"),"TERMINAL_REQUIRED")
    token=getpass.getpass("Enter the previously verified NEW @BambodiaListingBot token (hidden): ").strip()
    need(re.fullmatch(r"[0-9]{5,20}:[A-Za-z0-9_-]{20,150}",token) is not None,"BOT_TOKEN_FORMAT")
    planned=original+("\nTELEGRAM_LISTINGS_ENABLED=true\nTELEGRAM_LISTINGS_PUBLISHING_ENABLED=false\nTELEGRAM_LISTINGS_BOT_TOKEN="+token+"\nTELEGRAM_LISTINGS_CHAT_ID="+CHAT+"\n").encode()
    del token
    changed=False
    try:
        need(read(env)==original,"ENV_DRIFT")
        need(all(blob(read(site/p))==pin for p,_,pin in rows),"SOURCE_DRIFT")
        m["unchanged"](before,m["state"]())
        changed=True
        write(env,planned,em)
        m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(env)],"ENV_RUNTIME_READ")
        after=m["state"]()
        m["unchanged"](before,after)
        for key in ["routes","migrations","exists","columns","unique","rows"]:
            need(before[key]==after[key],"RUNTIME_DRIFT="+key)
        need(after["preview"] is True and after["publish"] is False and after["token_configured"] is True and after["chat"]==CHAT,"PREVIEW_CONFIG")
        public_smoke("PREVIEW",work)
        need(read(env)==planned and all(blob(read(site/p))==pin for p,_,pin in rows),"FINAL_FINGERPRINT")
        out("PRODUCTION_FILES_RETAINED=7/7_PASS")
        out("EXISTING_ROUTES_AND_FLAGS_PRESERVED=PASS")
        out("TELEGRAM_PREVIEW=ENABLED; TELEGRAM_LIVE_PUBLISHING=DISABLED")
        out("DATABASE_MIGRATIONS_THIS_RUN=NONE; TELEGRAM_MESSAGES_SENT_BY_OPERATOR=NONE")
        out("SMM72A_RECOVERY=PASS")
        out("SMM72_INSTALLATION=PASS")
    except BaseException:
        if changed:
            try:
                if read(env)==planned:
                    write(env,original,em)
                    out("TELEGRAM_ENV_RESTORED")
                else:out("ENV_DRIFT_MANUAL_REVIEW")
            except BaseException:out("ENV_RECOVERY_FAILED_MANUAL_REVIEW")
        out("ADDITIVE_SCHEMA_AND_SOURCE_RETAINED; NO_DROP_OR_REINSTALL")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM72A_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("SMM72A_BLOCKED="+type(e).__name__);sys.exit(1)
