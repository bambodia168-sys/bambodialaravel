#!/usr/bin/env python3
"""Deploy seven accepted listing formatting and media status files without configuration or database writes."""
import fcntl,hashlib,json,os,pathlib,re,runpy,stat,subprocess,sys,tempfile,time
BASE="cc32d984abe8113236cffa0b1966907aa57c9423"
CANDIDATE="72390afb7d9401f571cfeaf946b8a075dc3c3989"
ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
PREVIOUS_PIN="4995bbf58948777914518280f62435ff4274b5b8"
RECOVERY=pathlib.Path("/var/backups/bambodia-smm710-afaxj2rq")
COMBINED_RECOVERY=pathlib.Path("/var/backups/bambodia-smm78-lv79m3e_")
ROWS=[
("app/Support/SocialMedia/ListingPostText.php",None,"768479711b0c13fcf8d3dee6a2af81a5b74bdff9"),
("app/Support/SocialMedia/TelegramListingMedia.php","cc2910a9605e740ef327853321ab01e6a9388ed5","ce4b5567afc958f2d9fca297a4e6ec80b3056865"),
("app/Support/SocialMedia/ListingContent.php","1adc9cc20d2812d615e1f8a739145505ba337c52","cc8dd3792383f7b5793081b53b6480e5e995e36f"),
("resources/views/dashboard/social-media/listing-media.blade.php","ddf02b48aa96a296ce669f8562307ca8fecdc99a","ac55a1f2d8c8ee34d6c64f665fa65655f3cef443"),
("resources/views/dashboard/social-media/attachment-sidebar.blade.php","723a296cdfd10cb4efca7d4fc9ac7b8d97bddf7a","30c7109e4861b15fe33f9c695e15ab3f7e0310ad"),
("public/js/social-media-composer.js","ca80bda578813c9b5e168dcd73ecce133a68884a","fa4f737c419f14dfd7b12e25992730a7301242e7"),
("resources/views/dashboard/social-media/form.blade.php","cfc733d8a757fedeafe33aa25e392b22f057aa96","f5e85367df1f1a4fa1504c2cb4586742d0d24d8e"),
]
class Block(Exception):pass
def need(ok,label):
    if not ok:raise Block(label)
def out(s):print(s,flush=True)
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def main():
    os.umask(0o077)
    need(os.geteuid()==0 and len(sys.argv)==4 and sys.argv[3]=="--deploy-only","AUTHORIZATION")
    original=pathlib.Path(sys.argv[1]);previous=pathlib.Path(sys.argv[2])
    need(blob(original.read_bytes())==ORIGINAL_PIN and blob(previous.read_bytes())==PREVIOUS_PIN,"SUPPORT_OPERATOR_PINS")
    m=runpy.run_path(str(original));prev=runpy.run_path(str(previous))
    site=m["SITE"];read=m["read"];write=m["write"];meta=m["meta"];sha=m["sha"]
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m["runtime"].__globals__["KEYS"]=m["KEYS"]+("TELEGRAM_COMPOSER_ENABLED",)
    m["runtime"]()
    m["safe_dir"](RECOVERY)
    need(stat.S_IMODE(RECOVERY.stat().st_mode)==0o700,"RECOVERY_PERMISSIONS")
    accepted=json.loads(read(RECOVERY/"accepted.json"))
    manifest=json.loads(read(RECOVERY/"manifest.json"))
    need(accepted["status"]=="PASS" and accepted["candidate"]==BASE and manifest["candidate"]==BASE,"ACCEPTED_BASELINE")
    m["safe_dir"](COMBINED_RECOVERY)
    need(stat.S_IMODE(COMBINED_RECOVERY.stat().st_mode)==0o700,"COMBINED_RECOVERY_PERMISSIONS")
    combined=json.loads(read(COMBINED_RECOVERY/"manifest.json"))
    need(combined["candidate"]=="f28542e5135d91a778a131e478f5891c6da5e6cd","COMBINED_BASELINE")
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True and before["flags"][0] is True and before["flags"][2] is True,"PRODUCTION_STATE")
    need(before["preview"] is True and before["publish"] is True and before["token_configured"] is True and before["chat"]=="-1004331880380" and before["exists"] and before["unique"],"TELEGRAM_STATE")
    env=read(site/".env")
    def extra():return json.loads(m["php"](["-r",prev["EXTRA_STATE"]],"READ_ONLY_PUBLICATION_STATE",180))
    first=extra()
    need(first["composer"] is True and first["telegram_destinations"]>=1 and first["gd"] and first["short_links_ready"],"COMPOSER_BASELINE")
    need(first["busy"]==0 and first["direct"]==0,"ACTIVE_OR_IMMINENT_PUBLICATIONS")
    changed={p for p,_,_ in ROWS}
    protected_paths=(set(m["PROTECTED"])|{r["path"] for r in manifest["files"]}|{r["path"] for r in combined["files"]}|{"public/css/footer-two-tone-themes.css","public/js/social-media-short-links.js","resources/views/dashboard/social-media/short-links.blade.php","app/Http/Controllers/Dashboard/ShortLinkManagerController.php",m["MIG"]})-changed
    protected={p:read(site/p) for p in sorted(protected_paths)}
    stage={};old={};metadata={}
    for p,base,pin in ROWS:
        need(re.fullmatch(r"[a-f0-9]{40}",pin) is not None and (base is None or re.fullmatch(r"[a-f0-9]{40}",base) is not None),"MANIFEST_PIN_FORMAT="+p)
        dest=site/p;m["safe_dir"](dest.parent)
        if base:
            old[p]=read(dest);metadata[p]=meta(dest)
            need(blob(old[p])==base,"BASELINE_MISMATCH="+p+" LIVE="+blob(old[p]))
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+p);old[p]=None;metadata[p]=None
        staged=original.parent/"blobs"/pin
        need(staged.is_file() and not staged.is_symlink(),"STAGED_BLOB_MISSING="+p)
        with staged.open("rb") as f:data=f.read(4*1024*1024+1)
        need(len(data)<=4*1024*1024 and blob(data)==pin,"CANDIDATE_PIN="+p)
        stage[p]=data
    out("RUNTIME_BASELINE=PASS; CANDIDATE_FILES=7/7_PASS")
    out("ACTIVE_OR_IMMINENT_PUBLICATIONS=NONE")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm712-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    for p,_,_ in ROWS:
        f=work/"candidate"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(stage[p])
        if p.endswith(".php") and not p.endswith(".blade.php"):m["command"]([m["PHP"],"-n","-l",str(f)],"PHP_LINT="+p)
        if old[p] is not None:
            f=work/"original"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(old[p])
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"baseline":BASE,"env_sha256":sha(env),"files":[{"path":p,"before":sha(old[p]) if old[p] is not None else None,"after":sha(stage[p]),"uid":metadata[p].st_uid if metadata[p] else 0,"gid":metadata[p].st_gid if metadata[p] else 0,"mode":stat.S_IMODE(metadata[p].st_mode) if metadata[p] else 0o644} for p,_,_ in ROWS]},indent=2)+"\n")
    def smoke(label):
        prev["smoke"](label)
    def preserve():
        need(read(site/".env")==env,"ENV_DRIFT")
        need(all(read(site/p)==v for p,v in protected.items()),"PROTECTED_SOURCE_DRIFT")
        need(m["state"]()==before and extra()==first,"EXISTING_RUNTIME_OR_RECORD_DRIFT")
    smoke("BASELINE");preserve()
    for p,_,_ in ROWS:need(read(site/p)==old[p] if old[p] is not None else not os.path.lexists(site/p),"SOURCE_DRIFT="+p)
    installed=[]
    try:
        for p,_,_ in ROWS:
            installed.append(p);write(site/p,stage[p],metadata[p])
            m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(site/p)],"RUNTIME_READ="+p)
        m["php"](["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        preserve()
        smoke("UPGRADED");preserve()
        need(all(blob(read(site/p))==pin for p,_,pin in ROWS),"FINAL_FINGERPRINT")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":7,"migrations":0,"provider_requests":0},indent=2)+"\n")
        out("PRODUCTION_FILES=7/7_PASS")
        out("EXISTING_RECORDS_ROUTES_PENDING_APPROVALS_AND_FLAGS=PRESERVED")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE")
        out("SMM712_DEPLOYMENT=PASS")
    except BaseException:
        try:safe=extra()==first and read(site/".env")==env
        except BaseException:safe=False
        if safe:
            for p in reversed(installed):
                try:
                    dest=site/p
                    if not os.path.lexists(dest):continue
                    if read(dest)!=stage[p]:
                        if read(dest)!=old[p]:out("SOURCE_DRIFT_MANUAL_REVIEW="+p)
                        continue
                    if old[p] is None:dest.unlink();m["syncdir"](dest.parent)
                    else:write(dest,old[p],metadata[p])
                except BaseException:out("SOURCE_RECOVERY_FAILED="+p)
            try:m["php"](["artisan","view:clear","--no-interaction"],"ROLLBACK_VIEW_CLEAR")
            except BaseException:out("VIEW_RECOVERY_FAILED")
            out("SOURCE_RECOVERY_ATTEMPTED")
        else:out("SOURCE_RETAINED_FOR_REVIEW; NO_RECORD_ROLLBACK")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM712_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("SMM712_BLOCKED="+type(e).__name__);sys.exit(1)
