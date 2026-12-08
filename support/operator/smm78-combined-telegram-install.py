#!/usr/bin/env python3
"""Install the accepted 21-file Telegram upgrade; no migration or provider request."""
import fcntl,hashlib,json,os,pathlib,re,runpy,stat,subprocess,sys,tempfile,time,urllib.request

CANDIDATE="f28542e5135d91a778a131e478f5891c6da5e6cd"
ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
ACTIVATION=pathlib.Path("/var/backups/bambodia-smm74-nojkdizj")
FLAG=b"TELEGRAM_COMPOSER_ENABLED"
# Install dependencies before consumers, routes last.
ROWS=[
("app/Support/SocialMedia/TelegramListingMedia.php",None,"cc2910a9605e740ef327853321ab01e6a9388ed5"),
("app/Http/Controllers/Dashboard/TelegramComposerController.php",None,"5e50b3db627320d93ebeb5ed24f1a2afdf239a15"),
("resources/views/dashboard/social-media/listing-media.blade.php",None,"ddf02b48aa96a296ce669f8562307ca8fecdc99a"),
("config/telegram_listings.php","cc54fe08f5f96b8fe05557bf7ad15814eb2f2f41","68cee867a0907934101a25d9812321f6dc89d597"),
("app/Support/SocialMedia/TelegramListingPublisher.php","472c2b3a7dd7ceb4cee3af40fd92fa940af59e2c","RESOLVE_PINNED_COMMIT"),
("app/Models/SocialMediaPage.php","8f03f1b88273b25fa10994e1a8f1b317b4a5893a","7b8b5f44416558dc2ebe851c23e2372a42956869"),
("app/Support/SocialMedia/ListingContent.php","6ee8fbc6f99bf7ee67c974f469d5ebc46f18e9f0","d2cf237beefe5858a32383eac558f9655ac400fd"),
("app/Support/SocialMedia/PublicationBatch.php","e466bc3a5c754e16aa47990988fb2766ebb7af1c","4c4ed622b891b94823071de565460d6c3c1167b9"),
("app/Support/SocialMedia/ProviderPublisher.php","f870eb8d8ff53caeb3712242b9e159cc00f535f4","4159e256e6c8f1ce952319559b5c0d23b7f91532"),
("app/Support/SocialMedia/PublicationWorker.php","f94c709b3488aaafd8ecd0279d926484aa82784c","cda64256c7f00aba6dd055f489779b612b44276a"),
("app/Http/Controllers/Dashboard/SocialMediaPublicationController.php","3cd22b19329b80ae472fed7994b93c55c4ce9147","d133716afdac8840dee2d8d3e33f79569fb055a5"),
("app/Http/Controllers/Dashboard/TelegramListingController.php","0dc874f418e28a408c023f3df2c3d39c15740e8c","b578d973a2acb1e0c146a0534c2f79f7ec6b158f"),
("resources/views/components/social-provider-icon.blade.php","6afb79d8fcafb2d8d2e07b5fc555ecf9ffe14e17","5ece44fa0a301ad0c43afab87171dddf23a1b491"),
("resources/views/dashboard/social-media/styles.blade.php","6893d5b5667e9c0bd805de07704837a78dc9c948","b58365b604d9fc19d80b5df7795819ae50c3028b"),
("resources/views/dashboard/social-media/listings.blade.php","f5f7ab6af61588db50b52ffc2f3ef5754d428471","8b17136fb85d24fb35b331717e28d57af323b9de"),
("resources/views/dashboard/social-media/telegram-listing.blade.php","b60590e7d1b3f84b0f194fad52c4a8f1fdb52ad6","c7db8174f4c8842f45e6c050c8fc3ef21980d31b"),
("resources/views/dashboard/social-media/compose.blade.php","3316cfe9b46f9c1b56cab15fe7a39ed1b2b5f599","486f2b74c1905db3f6eed8432958c053e1fc9a04"),
("resources/views/dashboard/social-media/form.blade.php","d309b85391fac3c326f305b3a52db5aeab2d495b","169be37c8615293d0688f7b46eaaa724f8f89e92"),
("resources/views/dashboard/social-media/pages.blade.php","e8fd7db7f8ba81fcd6bc0d8a660aed58f110a216","3e203b75fa2e0be7fde5746309d12ac2ed3e2165"),
("resources/views/dashboard/social-media/preview.blade.php","59f0cd2729cf8bfd60b2369023fc82dea1844ea7","f126e047dae44f1ecc4e518e5853b2cd2b983b8f"),
("routes/social-media.php","0781bf7995c281dd156561e77f970499f2b2982c","1e0a01e9c57ce0bb972c5e1a03f5c838d211e75e"),
]
EXTRA_STATE=r"""
require 'vendor/autoload.php';
$a=require 'bootstrap/app.php';
$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$hashes=[];
foreach(['social_media_pages','social_media_posts','social_media_attachments','social_media_publications','telegram_listing_publications','short_links'] as $table){
    $h=hash_init('sha256');
    foreach($db::table($table)->orderBy('id')->cursor() as $row)hash_update($h,json_encode($row,JSON_THROW_ON_ERROR)."\n");
    $hashes[$table]=hash_final($h);
}
$busy=$db::table('social_media_publications')->where(function($q){$q->whereIn('status',['publishing','processing'])->orWhere(function($q){$q->where('status','scheduled')->where('scheduled_at','<=',now()->addMinutes(3));});})->count();
$direct=$db::table('telegram_listing_publications')->where('status','sending')->count();
$batch=app(\App\Support\SocialMedia\PublicationBatch::class);
$pending=[];
foreach(\App\Models\SocialMediaPost::whereHas('publications',fn($q)=>$q->whereIn('status',['scheduled','processing','publishing']))->orderBy('id')->cursor() as $post)$pending[$post->id]=$batch->fingerprint($post);
$hash=hash('sha256',json_encode($pending,JSON_THROW_ON_ERROR));
echo json_encode(['records'=>$hashes,'busy'=>$busy,'direct'=>$direct,'pending_approvals'=>$hash,'composer'=>config('telegram_listings.composer_enabled',false),'gd'=>function_exists('imagecreatefromstring')&&function_exists('imagejpeg'),'short_links_ready'=>app(\App\Support\SocialMedia\PostLinkShortener::class)->available(),'telegram_destinations'=>$db::table('social_media_pages')->where('provider','telegram')->count()],JSON_THROW_ON_ERROR);
"""
class Block(Exception):pass
def need(ok,label):
    if not ok:raise Block(label)
def out(s):print(s,flush=True)
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def smoke(label):
    p=subprocess.run(["/usr/bin/curl","--silent","--show-error","--max-time","25","--proto","=https","--output","/dev/null","--write-out","%{http_code}","https://bambodia.com/?smm78="+str(time.time_ns())],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=35)
    status=p.stdout.decode("ascii",errors="replace").strip()
    out(label+"_HTTP_STATUS="+(status if re.fullmatch(r"[0-9]{3}",status) else "UNAVAILABLE"))
    need(p.returncode==0 and status=="200",label+"_HTTP_SMOKE")
def main():
    os.umask(0o077)
    need(os.geteuid()==0 and len(sys.argv)==3 and sys.argv[2]=="--install-and-enable-composer","AUTHORIZATION")
    source=pathlib.Path(sys.argv[1])
    need(blob(source.read_bytes())==ORIGINAL_PIN,"ORIGINAL_OPERATOR_PIN")
    # One earlier manifest entry was malformed. Resolve only that exact path
    # from the authenticated Contents API response for the accepted commit.
    # The shell stages the matching immutable blob; the root operator rechecks
    # its full SHA and exact decoded Contents API bytes before any writes.
    import base64
    global ROWS
    publisher_path="app/Support/SocialMedia/TelegramListingPublisher.php"
    record=json.loads((source.parent/"publisher.json").read_bytes())
    pin=record.get("sha","")
    need(record.get("path")==publisher_path and record.get("type")=="file" and record.get("encoding")=="base64" and re.fullmatch(r"[0-9a-f]{40}",pin) is not None,"PUBLISHER_COMMIT_METADATA")
    encoded=record.get("content","")
    need(isinstance(encoded,str) and len(encoded)<=6*1024*1024,"PUBLISHER_CONTENT_LIMIT")
    content=base64.b64decode("".join(encoded.split()),validate=True)
    need(blob(content)==pin and len(content)==record.get("size"),"PUBLISHER_COMMIT_BLOB")
    need((source.parent/"blobs"/pin).read_bytes()==content,"PUBLISHER_STAGED_CONTENT")
    need(sum(p==publisher_path and h=="RESOLVE_PINNED_COMMIT" for p,_,h in ROWS)==1,"PUBLISHER_MANIFEST_CONTEXT")
    ROWS=[(p,b,pin if p==publisher_path else h) for p,b,h in ROWS]
    need(len(ROWS)==21 and all(re.fullmatch(r"[0-9a-f]{40}",h) for _,_,h in ROWS),"FULL_MANIFEST")
    out("PUBLISHER_COMMIT_BLOB=PASS; FULL_MANIFEST=21/21")
    m=runpy.run_path(str(source))
    site=m["SITE"];read=m["read"];meta=m["meta"];write=m["write"];sha=m["sha"]
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m["runtime"]()
    # Include the new flag in process and service override checks.
    m["runtime"].__globals__["KEYS"]=m["KEYS"]+(FLAG.decode(),)
    m["runtime"]()
    env=site/".env";original=read(env);em=meta(env)
    need(not em.st_mode&0o007 and b"\0" not in original and b"\r" not in original,"ENV_PERMISSION_OR_FORMAT")
    need(not re.search(rb"(?m)^\s*(?:export\s+)?"+FLAG+rb"\s*=",original),"COMPOSER_FLAG_ALREADY_PRESENT")
    need(original.splitlines().count(b"TELEGRAM_LISTINGS_PUBLISHING_ENABLED=true")==1,"DIRECT_PUBLISHING_FLAG")
    m["safe_dir"](ACTIVATION)
    need(stat.S_IMODE(ACTIVATION.stat().st_mode)==0o700,"ACTIVATION_RECOVERY_PERMISSIONS")
    for name in ["activation.json","accepted.json"]:
        need(stat.S_IMODE(meta(ACTIVATION/name).st_mode)==0o600,"ACTIVATION_RECORD_PERMISSIONS")
    activation=json.loads(read(ACTIVATION/"activation.json"))
    accepted=json.loads(read(ACTIVATION/"accepted.json"))
    need(accepted["status"]=="PASS" and accepted["candidate"]==m["CANDIDATE"] and activation["candidate"]==m["CANDIDATE"],"ACCEPTED_ACTIVATION")
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["db"]==activation["db_fingerprint"] and before["mcp"] is True and before["flags"][0] is True and before["flags"][2] is True,"PRODUCTION_STATE")
    need(before["preview"] is True and before["publish"] is True and before["token_configured"] is True and before["chat"]=="-1004331880380","TELEGRAM_DIRECT_STATE")
    need(before["exists"] and before["unique"] and before["migrations"].count(m["MIG_NAME"])==1,"ACCEPTED_SCHEMA")
    def extra():return json.loads(m["php"](["-r",EXTRA_STATE],"READ_ONLY_PUBLICATION_STATE",180))
    first=extra()
    need(first["composer"] is False and first["telegram_destinations"]==0,"COMPOSER_BASELINE")
    need(first["busy"]==0 and first["direct"]==0,"ACTIVE_OR_IMMINENT_PUBLICATIONS")
    need(first["gd"] and first["short_links_ready"],"GD_OR_SHORT_LINKS_UNAVAILABLE")
    protected_paths=set(m["PROTECTED"])-{p for p,_,_ in ROWS}
    protected_paths.update(["public/css/footer-two-tone-themes.css","public/js/social-media-short-links.js","resources/views/dashboard/social-media/short-links.blade.php","app/Http/Controllers/Dashboard/ShortLinkManagerController.php","public/js/social-media-composer.js",m["MIG"]])
    protected={p:read(site/p) for p in sorted(protected_paths)}
    def protection():
        need(all(read(site/p)==v for p,v in protected.items()),"UNRELATED_SOURCE_DRIFT")
    stage={};old={};metadata={}
    for p,base,pin in ROWS:
        dest=site/p;m["safe_dir"](dest.parent)
        if base:
            old[p]=read(dest);metadata[p]=meta(dest)
            need(blob(old[p])==base,"BASELINE_MISMATCH="+p+" LIVE="+blob(old[p]))
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+p);old[p]=None;metadata[p]=None
        # Stage immutable git blobs through the authenticated CLI before sudo.
        # Never execute or install staged data before checking its exact pin.
        staged=source.parent/"blobs"/pin
        need(staged.is_file() and not staged.is_symlink(),"STAGED_BLOB_MISSING="+p)
        with staged.open("rb") as response:data=response.read(4*1024*1024+1)
        actual=blob(data)
        need(len(data)<=4*1024*1024 and actual==pin,"CANDIDATE_PIN="+p+" EXPECTED="+pin+" ACTUAL="+actual)
        stage[p]=data
    out("RUNTIME_BASELINE=PASS; CANDIDATE_FILES=21/21_PASS")
    out("ACTIVE_OR_IMMINENT_PUBLICATIONS=NONE; GD_AND_SHORT_LINKS=PASS")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm78-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    (work/"env.original").write_bytes(original)
    planned=original+b"\nTELEGRAM_COMPOSER_ENABLED=true\n"
    for p,_,_ in ROWS:
        f=work/"candidate"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(stage[p])
        if not p.endswith(".blade.php"):m["command"]([m["PHP"],"-n","-l",str(f)],"PHP_LINT="+p)
        if old[p] is not None:
            f=work/"original"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(old[p])
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"env_before":sha(original),"env_after":sha(planned),"env_mode":stat.S_IMODE(em.st_mode),"env_uid":em.st_uid,"env_gid":em.st_gid,"files":[{"path":p,"before":sha(old[p]) if old[p] is not None else None,"after":sha(stage[p]),"uid":metadata[p].st_uid if metadata[p] else 0,"gid":metadata[p].st_gid if metadata[p] else 0,"mode":stat.S_IMODE(metadata[p].st_mode) if metadata[p] else 0o644} for p,_,_ in ROWS]},indent=2)+"\n")
    smoke("BASELINE")
    need(read(env)==original and extra()==first,"PRE_INSTALL_DRIFT")
    protection()
    for p,_,_ in ROWS:need(read(site/p)==old[p] if old[p] is not None else not os.path.lexists(site/p),"SOURCE_DRIFT="+p)
    installed=[];env_changed=False
    def verify(after):
        for k,v in before.items():
            if k!="routes":need(after[k]==v,"EXISTING_RUNTIME_DRIFT="+k)
        a=set(before["routes"]);b=set(after["routes"])
        need(a<=b,"EXISTING_ROUTES_DRIFT")
        added=[json.loads(row) for row in b-a]
        need(added and len(added)==14,"NEW_COMPOSER_ROUTE_COUNT")
        for methods,uri,name,action,middleware in added:
            need(methods==["POST"] and uri.endswith("social-media/connect-telegram") and "TelegramComposerController@connect" in action and all(x in middleware for x in ["auth","role:super_admin,admin","capability:social_media_manager","capability:social_media_publish"]),"NEW_COMPOSER_ROUTE_GUARD")
        need("dashboard.social-media.connect-telegram" in {row[2] for row in added},"CANONICAL_COMPOSER_ROUTE")
        protection()
        for p,_,pin in ROWS:need(blob(read(site/p))==pin,"INSTALLED_FINGERPRINT="+p)
    try:
        for p,_,_ in ROWS:
            installed.append(p);write(site/p,stage[p],metadata[p])
            m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(site/p)],"RUNTIME_READ="+p)
        verify(m["state"]())
        need(extra()==first,"PRE_ACTIVATION_RECORD_DRIFT")
        out("LEGACY_ROUTES_AND_PENDING_APPROVALS_PRESERVED=PASS")
        m["php"](["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        need(read(env)==original,"ENV_DRIFT")
        env_changed=True;write(env,planned,em)
        after=m["state"]();verify(after)
        expected=dict(first);expected["composer"]=True
        need(extra()==expected,"COMPOSER_ACTIVATION_DELTA")
        smoke("UPGRADED")
        verify(m["state"]())
        need(extra()==expected and read(env)==planned,"FINAL_RUNTIME_DRIFT")
        s=meta(env);need((s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode))==(em.st_uid,em.st_gid,stat.S_IMODE(em.st_mode)),"ENV_METADATA")
        out("PRODUCTION_FILES=21/21_PASS")
        out("EXISTING_RECORDS_AND_PENDING_APPROVAL_FINGERPRINTS=PRESERVED")
        out("TELEGRAM_DIRECT_PUBLISHING=PRESERVED; TELEGRAM_COMPOSER=ENABLED")
        out("TELEGRAM_GROUP_CONNECTION=MANUAL_ADMIN_ACTION_REQUIRED")
        out("DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE; MESSAGES_PUBLISHED=NONE")
        (work/"accepted.json").write_text(json.dumps({"candidate":CANDIDATE,"status":"PASS","runtime_files":21,"migrations":0,"provider_requests":0},indent=2)+"\n")
        out("SMM78_INSTALLATION=PASS")
    except BaseException:
        # Never roll back data. Before restoring source ensure no Telegram composer
        # destination has been connected or records changed during the window.
        if env_changed:
            try:
                if read(env)==planned:write(env,original,em);out("COMPOSER_ENV_RESTORED")
                else:out("ENV_DRIFT_MANUAL_REVIEW")
            except BaseException:out("ENV_RECOVERY_FAILED")
        try:
            current=extra()
            safe=current["records"]==first["records"] and current["busy"]==0 and current["direct"]==0
        except BaseException:
            safe=False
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
        else:out("SOURCE_RETAINED_FOR_REVIEW; RECORDS_NOT_ROLLED_BACK")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM78_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("SMM78_BLOCKED="+type(e).__name__);sys.exit(1)
