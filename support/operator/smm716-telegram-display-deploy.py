#!/usr/bin/env python3
"""Deploy ten accepted Telegram display files without configuration or database writes."""
import fcntl,hashlib,json,os,pathlib,re,runpy,stat,subprocess,sys,tempfile,time
BASE="8d8f419d98ca4b7b86fe8fd70ec9949395c1a626"
CANDIDATE="fa5a1780a5f6970a5aba361e1ccda4e47ce22610"
ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
PREVIOUS_PIN="4995bbf58948777914518280f62435ff4274b5b8"
RECOVERY=pathlib.Path("/var/backups/bambodia-smm714-9o56g7lf")
FORMATTING_RECOVERY=pathlib.Path("/var/backups/bambodia-smm712-63ao27r4")
ATTACHMENT_RECOVERY=pathlib.Path("/var/backups/bambodia-smm710-afaxj2rq")
COMBINED_RECOVERY=pathlib.Path("/var/backups/bambodia-smm78-lv79m3e_")
ROWS=[
("app/Http/Controllers/Dashboard/SocialMediaPublicationController.php","d133716afdac8840dee2d8d3e33f79569fb055a5","62b4dcd802cbbee55c829191bba1e2f6db1044e5"),
("app/Http/Controllers/Dashboard/TelegramListingController.php","935318eccc2ed237641c8056161fd98ff32ce0a9","22ce07ecb00187bda62b53ab5190645112d9526d"),
("app/Support/SocialMedia/ProviderPublisher.php","4159e256e6c8f1ce952319559b5c0d23b7f91532","9aa18f0c55829a03ab2f4e118e30511c29ee7ac6"),
("app/Support/SocialMedia/PublicationBatch.php","4c4ed622b891b94823071de565460d6c3c1167b9","37a422258d50abb595ed71b417a25f863b62a7fd"),
("app/Support/SocialMedia/PublicationWorker.php","cda64256c7f00aba6dd055f489779b612b44276a","f40ef301180d6ea7f60eb77260c4a56390b7c0f4"),
("app/Support/SocialMedia/TelegramListingPublisher.php","f48dee560dd17964431604633d2eb6db2e860eee","7f9d4b08c17615c794496a93b83022e2dad0ba64"),
("public/js/social-media-composer.js","1a0f0eadeee9cde78171b30214d91ac8c6f9705d","807bdd279cea17e06d2ff882f9049eae89688886"),
("resources/views/dashboard/social-media/form.blade.php","968bb5c5392e7741f14d1e2526f977251219ab77","8882d2ed48e3f13ed2ad80b20840fb0f9633db7b"),
("resources/views/dashboard/social-media/preview.blade.php","f126e047dae44f1ecc4e518e5853b2cd2b983b8f","1c5a1528b3d2d28dd61127cc27c02c9aa2a4b422"),
("resources/views/dashboard/social-media/telegram-listing.blade.php","79d5daae23cb7677c857ee3e22dc397573f0a3a4","202b769b109051282b5c2f9e074b0bde9cda531a"),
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
    m["safe_dir"](ATTACHMENT_RECOVERY)
    need(stat.S_IMODE(ATTACHMENT_RECOVERY.stat().st_mode)==0o700,"ATTACHMENT_RECOVERY_PERMISSIONS")
    attachment=json.loads(read(ATTACHMENT_RECOVERY/"manifest.json"))
    need(attachment["candidate"]=="cc32d984abe8113236cffa0b1966907aa57c9423","ATTACHMENT_BASELINE")
    m["safe_dir"](FORMATTING_RECOVERY)
    need(stat.S_IMODE(FORMATTING_RECOVERY.stat().st_mode)==0o700,"FORMATTING_RECOVERY_PERMISSIONS")
    formatting=json.loads(read(FORMATTING_RECOVERY/"manifest.json"))
    need(formatting["candidate"]=="72390afb7d9401f571cfeaf946b8a075dc3c3989","FORMATTING_BASELINE")
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True and before["flags"][0] is True and before["flags"][2] is True,"PRODUCTION_STATE")
    need(before["preview"] is True and before["publish"] is True and before["token_configured"] is True and before["chat"]=="-1004331880380" and before["exists"] and before["unique"],"TELEGRAM_STATE")
    env=read(site/".env")
    def extra():return json.loads(m["php"](["-r",prev["EXTRA_STATE"]],"READ_ONLY_PUBLICATION_STATE",180))
    first=extra()
    need(first["composer"] is True and first["telegram_destinations"]>=1 and first["gd"] and first["short_links_ready"],"COMPOSER_BASELINE")
    need(first["busy"]==0 and first["direct"]==0,"ACTIVE_OR_IMMINENT_PUBLICATIONS")
    changed={p for p,_,_ in ROWS}
    protected_paths=(set(m["PROTECTED"])|{r["path"] for r in manifest["files"]}|{r["path"] for r in combined["files"]}|{r["path"] for r in attachment["files"]}|{r["path"] for r in formatting["files"]}|{"public/css/footer-two-tone-themes.css","public/js/social-media-short-links.js","resources/views/dashboard/social-media/short-links.blade.php","app/Http/Controllers/Dashboard/ShortLinkManagerController.php",m["MIG"]})-changed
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
    out("RUNTIME_BASELINE=PASS; CANDIDATE_FILES=10/10_PASS")
    out("ACTIVE_OR_IMMINENT_PUBLICATIONS=NONE")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm716-",dir="/var/backups"))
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
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":10,"migrations":0,"provider_requests":0},indent=2)+"\n")
        out("PRODUCTION_FILES=10/10_PASS")
        out("EXISTING_RECORDS_ROUTES_PENDING_APPROVALS_AND_FLAGS=PRESERVED")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE")
        out("SMM716_DEPLOYMENT=PASS")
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
    except Block as e:out("SMM716_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("SMM716_BLOCKED="+type(e).__name__);sys.exit(1)
