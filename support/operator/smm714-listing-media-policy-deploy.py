#!/usr/bin/env python3
"""Deploy nine accepted listing-level media eligibility files without configuration or database writes."""
import fcntl,hashlib,json,os,pathlib,re,runpy,stat,subprocess,sys,tempfile,time
BASE="72390afb7d9401f571cfeaf946b8a075dc3c3989"
CANDIDATE="8d8f419d98ca4b7b86fe8fd70ec9949395c1a626"
ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
PREVIOUS_PIN="4995bbf58948777914518280f62435ff4274b5b8"
RECOVERY=pathlib.Path("/var/backups/bambodia-smm712-63ao27r4")
ATTACHMENT_RECOVERY=pathlib.Path("/var/backups/bambodia-smm710-afaxj2rq")
COMBINED_RECOVERY=pathlib.Path("/var/backups/bambodia-smm78-lv79m3e_")
ROWS=[
("app/Support/SocialMedia/ListingContent.php","cc8dd3792383f7b5793081b53b6480e5e995e36f","1066fb3a0e5b392a846e600c70d6073bd9262d1f"),
("app/Support/SocialMedia/TelegramListingMedia.php","ce4b5567afc958f2d9fca297a4e6ec80b3056865","fa5385825b019c17ba73a3e53de121e451d1a491"),
("app/Support/SocialMedia/ListingDraftAttachment.php","764d83f63472856c74d8d1bed76a7db1f6c87c11","2d3a3073886272a458b5d5ff6cacf6feae8a05c2"),
("app/Http/Controllers/Dashboard/TelegramListingController.php","b578d973a2acb1e0c146a0534c2f79f7ec6b158f","935318eccc2ed237641c8056161fd98ff32ce0a9"),
("resources/views/dashboard/social-media/listing-media.blade.php","ac55a1f2d8c8ee34d6c64f665fa65655f3cef443","0789042ee426af4612a27d056e89dbe9b39f9263"),
("resources/views/dashboard/social-media/telegram-listing.blade.php","c7db8174f4c8842f45e6c050c8fc3ef21980d31b","79d5daae23cb7677c857ee3e22dc397573f0a3a4"),
("resources/views/dashboard/social-media/attachment-sidebar.blade.php","30c7109e4861b15fe33f9c695e15ab3f7e0310ad","6766d30dac4ef86a4c441f400e929fa25fe553f9"),
("public/js/social-media-composer.js","fa4f737c419f14dfd7b12e25992730a7301242e7","1a0f0eadeee9cde78171b30214d91ac8c6f9705d"),
("resources/views/dashboard/social-media/form.blade.php","f5e85367df1f1a4fa1504c2cb4586742d0d24d8e","968bb5c5392e7741f14d1e2526f977251219ab77"),
]

TARGETS=r"""
require 'vendor/autoload.php';
$a=require 'bootstrap/app.php';
$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=[];
foreach(['513489715'=>['service',145],'931317526'=>['freelance',144]] as $id=>[$type,$mediaId]){
    $listing=\App\Models\MarketplaceListing::query()->publiclyAvailable()->where('type',$type)->where('public_id',(string)$id)->first();
    $asset=$listing?->featuredAsset;
    $row=['listing'=>(string)$id,'linked'=>(int)($asset?->id??0)===$mediaId,'owner_match'=>$asset&&$listing&&(int)$asset->user_id===(int)$listing->user_id,'status'=>$asset?->review_status,'mime'=>$asset?->mime_type];
    if($row['linked']&&$row['owner_match']&&in_array($row['status'],['pending','approved'],true)){
        try{
            $item=app(\App\Support\SocialMedia\ListingContent::class)->find($type,(string)$id);
            $row['eligible']=$item['image_asset_id']===$mediaId&&!empty($item['composer_media_key']);
            if($row['eligible']){
                $photo=app(\App\Support\SocialMedia\TelegramListingMedia::class)->photo($item['composer_media_key']);
                $info=@getimagesizefromstring($photo['bytes']);
                $row['photo_valid']=is_array($info)&&in_array($photo['mime'],['image/jpeg','image/png'],true)&&$info['mime']===$photo['mime']&&strlen($photo['bytes'])<=5*1024*1024;
            }
        }catch(\Throwable){$row['photo_valid']=false;}
    }
    $out[]=$row;
}
echo json_encode($out,JSON_THROW_ON_ERROR);
"""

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
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True and before["flags"][0] is True and before["flags"][2] is True,"PRODUCTION_STATE")
    need(before["preview"] is True and before["publish"] is True and before["token_configured"] is True and before["chat"]=="-1004331880380" and before["exists"] and before["unique"],"TELEGRAM_STATE")
    env=read(site/".env")
    def extra():return json.loads(m["php"](["-r",prev["EXTRA_STATE"]],"READ_ONLY_PUBLICATION_STATE",180))
    first=extra()
    need(first["composer"] is True and first["telegram_destinations"]>=1 and first["gd"] and first["short_links_ready"],"COMPOSER_BASELINE")
    need(first["busy"]==0 and first["direct"]==0,"ACTIVE_OR_IMMINENT_PUBLICATIONS")
    changed={p for p,_,_ in ROWS}
    protected_paths=(set(m["PROTECTED"])|{r["path"] for r in manifest["files"]}|{r["path"] for r in combined["files"]}|{r["path"] for r in attachment["files"]}|{"public/css/footer-two-tone-themes.css","public/js/social-media-short-links.js","resources/views/dashboard/social-media/short-links.blade.php","app/Http/Controllers/Dashboard/ShortLinkManagerController.php",m["MIG"]})-changed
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
    out("RUNTIME_BASELINE=PASS; CANDIDATE_FILES=9/9_PASS")
    out("ACTIVE_OR_IMMINENT_PUBLICATIONS=NONE")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm714-",dir="/var/backups"))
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
        # Verify the actual reported listing assets and R2 byte conversion,
        # without changing approval records or calling a social provider.
        targets=json.loads(m["php"](["-r",TARGETS],"ACTUAL_LISTING_MEDIA",120))
        need(len(targets)==2,"ACTUAL_LISTING_COUNT")
        for row in targets:
            out("LISTING_MEDIA="+json.dumps(row,sort_keys=True))
            need(row.get("linked") and row.get("owner_match") and row.get("eligible") and row.get("photo_valid"),"ACTUAL_LISTING_MEDIA="+row["listing"])
        out("ACTUAL_LISTING_MEDIA_AND_PHOTO_CONVERSION=2/2_PASS")
        preserve()
        need(all(blob(read(site/p))==pin for p,_,pin in ROWS),"FINAL_FINGERPRINT")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":9,"migrations":0,"provider_requests":0},indent=2)+"\n")
        out("PRODUCTION_FILES=9/9_PASS")
        out("EXISTING_RECORDS_ROUTES_PENDING_APPROVALS_AND_FLAGS=PRESERVED")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE")
        out("SMM714_DEPLOYMENT=PASS")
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
    except Block as e:out("SMM714_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("SMM714_BLOCKED="+type(e).__name__);sys.exit(1)
