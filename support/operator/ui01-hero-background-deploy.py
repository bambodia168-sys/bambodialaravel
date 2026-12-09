#!/usr/bin/env python3
"""UI.01 accepted nine-file deployment. No migration, settings or provider writes."""
import fcntl, json, os, pathlib, re, runpy, stat, subprocess, sys, tempfile, time, difflib
CANDIDATE="58cce4fdc57b53792b034cdf974739aebc284066"
BASE="1524a045ffd8351d49afeb58ec0b89fbc490470a"
ORIGINAL_PIN="efc88b15353170cf5322c20a40ac5606e5408742"
ROWS=[
("app/Support/HomeHeroBackground.php",None,"a0d921cd66d2325205b896d6abd6ffafda8d49fb"),
("app/Http/Controllers/Dashboard/HomeHeroBackgroundController.php",None,"397d10af09d3bbe452672f0c1d4ec04fbd1e5e6e"),
("public/css/home-hero-background.css",None,"d5335b3aedcfbd8573d773a31d34ceee876309d5"),
("public/js/home-hero-background.js",None,"77008d1aa6b2f0b6aaa8a3830a02383bad981118"),
("resources/views/dashboard/hero-background.blade.php",None,"caa248adb766a5862f6f277de9b855975a4c658a"),
("resources/views/home/hero-background.blade.php",None,"b18e153f78275edd37756a440e27554a96a66490"),
("resources/views/dashboard/site-settings.blade.php","b0f05af59561eceae7d33fbc1ce3ec551784f4cf","e81807b5b593ec6da3fe5ecd662fefbb201d7f56"),
("routes/web.php","42dee5dff63c367321a16d42980db1e7366caa06","75adff83b57b353a789c478a47cc7afbeafd9c05"),
("resources/views/home.blade.php","4bcffa99a69983c40314ad0569f2072141138c44","f022f7c42e72fca03da899f5772bf2fc33021ae8"),
]
class Block(Exception):pass
def need(ok,label):
    if not ok:raise Block(label)
def out(s):print(s,flush=True)
def main():
    os.umask(0o077)
    need(os.geteuid()==0 and len(sys.argv)==4 and sys.argv[3]=="--deploy-with-conditional-fpm-reload","AUTHORIZATION")
    original=pathlib.Path(sys.argv[1]);blobs=pathlib.Path(sys.argv[2])
    # The shell independently verifies this previously accepted helper before execution.
    import hashlib
    def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
    need(blob(original.read_bytes())==ORIGINAL_PIN,"SUPPORT_OPERATOR_PIN")
    m=runpy.run_path(str(original))
    site=m["SITE"];read=m["read"];meta=m["meta"];write=m["write"];sha=m["sha"]
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m["runtime"].__globals__["KEYS"]=m["KEYS"]+("TELEGRAM_COMPOSER_ENABLED",)
    m["runtime"]()
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True,"PRODUCTION_STATE")
    need(before["preview"] is True and before["publish"] is True and before["token_configured"] is True,"TELEGRAM_BASELINE")
    php=m["php"]
    check=r"""
require 'vendor/autoload.php';
$a=require 'bootstrap/app.php';
$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
echo json_encode(['gd'=>function_exists('imagewebp')&&function_exists('imagecreatefromstring')&&(gd_info()['WebP Support']??false),'storage'=>is_writable(\Illuminate\Support\Facades\Storage::disk('local')->path('')),'composer'=>config('telegram_listings.composer_enabled',false),'settings'=>$db::table('site_settings')->where('key','like','appearance.hero_background.%')->count(),'busy'=>$db::table('social_media_publications')->where(function($q){$q->whereIn('status',['publishing','processing'])->orWhere(function($q){$q->where('status','scheduled')->where('scheduled_at','<=',now()->addMinutes(3));});})->count(),'direct'=>$db::table('telegram_listing_publications')->where('status','sending')->count()],JSON_THROW_ON_ERROR);
"""
    first=json.loads(php(["-r",check],"READ_ONLY_PREFLIGHT"))
    need(first["gd"] and first["storage"] and first["composer"] and first["settings"]==0,"WEBP_STORAGE_OR_EXISTING_HERO_SETTINGS")
    need(first["busy"]==0 and first["direct"]==0,"ACTIVE_OR_IMMINENT_PUBLICATIONS")
    env=read(site/".env")
    protected_paths=set(m["PROTECTED"])-{p for p,_,_ in ROWS}
    protected_paths.update(["routes/social-media.php","public/css/footer-two-tone-themes.css","public/js/social-media-composer.js","resources/views/dashboard/social-media/form.blade.php","resources/views/dashboard/social-media/styles.blade.php"])
    protected={p:read(site/p) for p in sorted(protected_paths)}
    def load(pin):
        p=blobs/pin
        need(p.is_file() and not p.is_symlink(),"STAGED_BLOB_MISSING="+pin)
        b=p.read_bytes()
        need(len(b)<=4*1024*1024 and blob(b)==pin,"BLOB_PIN="+pin)
        return b
    def homepage_patch(base,candidate,live):
        # Validate exact accepted additions against the pinned source before
        # adapting only their insertion points to the locally customized file.
        css=b"  <link rel=\"stylesheet\" href=\"{{ asset('css/home-hero-background.css') }}?v=1\">"
        include=b"@include('home.hero-background')"
        def insert(data):
            need(b"home-hero-background.css" not in data and b"home.hero-background" not in data,"HOME_ALREADY_PATCHED")
            # The local cache version and neighboring creator assets may differ.
            # Match only the existing home directory stylesheet in page-styles.
            push=re.compile(rb"(?m)^([ \t]*@push\('page-styles'\)[ \t]*)(\r?\n)")
            blocks=list(push.finditer(data))
            need(len(blocks)==1,"HOME_PAGE_STYLES_ANCHOR")
            start=blocks[0].end()
            end=re.search(rb"(?m)^[ \t]*@endpush[ \t]*(?:\r?\n|$)",data[start:])
            need(end is not None,"HOME_PAGE_STYLES_END")
            segment=data[start:start+end.start()]
            pattern=rb"(?m)^[ \t]*<link[ \t]+rel=\"stylesheet\"[ \t]+href=\"\{\{[ \t]*asset\('css/home-type-directory\.css'\)[ \t]*\}\}(?:\?v=[A-Za-z0-9._-]+)?\"[ \t]*/?>[ \t]*(\r?\n)"
            matches=list(re.finditer(pattern,segment))
            need(len(matches)==1,"HOME_DIRECTORY_STYLESHEET_ANCHOR")
            match=matches[0];pos=start+match.end()
            line=css+match.group(1)
            data=data[:pos]+line+data[pos:]
            # The hero layer must be inside the existing unique hero scene,
            # before the content section. Never alter the surrounding markup.
            scenes=list(re.finditer(rb'(?m)^[ \t]*<div class="marketplace-hero-scene">[ \t]*(\r?\n)',data))
            need(len(scenes)==1,"HOME_HERO_SCENE_ANCHOR")
            scene=scenes[0];pos=scene.end()
            need(re.match(rb'[ \t]*<section\b[^>\r\n]*\bmarketplace-home-hero\b[^>\r\n]*>',data[pos:]) is not None,"HOME_HERO_CONTENT_ANCHOR")
            second=include+scene.group(1)
            data=data[:pos]+second+data[pos:]
            return data,line,second
        pinned,_,_=insert(base)
        need(pinned==candidate,"HOMEPAGE_ACCEPTED_DELTA_MISMATCH")
        result,first,second=insert(live)
        need(result.count(first)==1 and result.count(second)==1,"HOME_INSERTION_UNIQUENESS")
        need(result.replace(first,b"",1).replace(second,b"",1)==live,"HOME_ROUNDTRIP")
        out("HOME_INCREMENTAL_INSERTIONS=2/2_PASS")
        return result
    def incremental(base,candidate,live,path):
        if path=="resources/views/home.blade.php":
            return homepage_patch(base,candidate,live)
        # All accepted edits to shared files are additive. Require the exact
        # unmodified adjacent baseline lines and apply each insertion once.
        b=base.splitlines(keepends=True);c=candidate.splitlines(keepends=True)
        edits=[]
        for tag,i,j,k,l in difflib.SequenceMatcher(None,b,c,autojunk=False).get_opcodes():
            if tag=="equal":continue
            need(tag=="insert" and i==j and i>0 and i<len(b),"NON_ADDITIVE_PATCH="+path)
            old=b"".join(b[max(0,i-2):i+2])
            new=b"".join(b[max(0,i-2):i])+b"".join(c[k:l])+b"".join(b[i:i+2])
            edits.append((old,new))
        need(bool(edits),"EMPTY_PATCH="+path)
        result=live
        for old,new in edits:
            need(result.count(old)==1 and new not in result,"LOCAL_CONTEXT_MISMATCH="+path)
            result=result.replace(old,new,1)
        # Exact round trip proves all bytes outside the insertions are preserved.
        reverse=result
        for old,new in reversed(edits):
            need(reverse.count(new)==1,"PATCH_ROUNDTRIP="+path)
            reverse=reverse.replace(new,old,1)
        need(reverse==live,"LOCAL_CUSTOMIZATIONS_NOT_PRESERVED="+path)
        return result
    stage={};old={};metadata={};custom=[]
    newdir=site/"resources/views/home"
    for p,base,pin in ROWS:
        dest=site/p
        if dest.parent==newdir and not os.path.lexists(newdir):m["safe_dir"](newdir.parent)
        else:m["safe_dir"](dest.parent)
        accepted=load(pin)
        if base:
            old[p]=read(dest);metadata[p]=meta(dest)
            b=load(base)
            if blob(old[p])==base:stage[p]=accepted
            else:
                stage[p]=incremental(b,accepted,old[p],p);custom.append(p)
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+p)
            old[p]=None;metadata[p]=None;stage[p]=accepted
    out("RUNTIME_BASELINE=PASS; CANDIDATE_FILES=9/9_PASS; GD_WEBP_AND_STORAGE=PASS")
    out("LOCAL_CUSTOMIZATIONS_INCREMENTALLY_PRESERVED="+str(len(custom)))
    out("ACTIVE_OR_IMMINENT_PUBLICATIONS=NONE")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-ui01-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    for p,_,_ in ROWS:
        f=work/"candidate"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(stage[p])
        if p.endswith(".php") and not p.endswith(".blade.php"):m["command"]([m["PHP"],"-n","-l",str(f)],"PHP_LINT="+p)
        if old[p] is not None:
            f=work/"original"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(old[p])
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"baseline":BASE,"env_sha256":sha(env),"incremental":custom,"files":[{"path":p,"before":sha(old[p]) if old[p] is not None else None,"after":sha(stage[p]),"accepted_blob":pin,"uid":metadata[p].st_uid if metadata[p] else 0,"gid":metadata[p].st_gid if metadata[p] else 0,"mode":stat.S_IMODE(metadata[p].st_mode) if metadata[p] else 0o644} for p,_,pin in ROWS]},indent=2)+"\n")
    hero_markers=[b'home-hero-background.css',b'data-hb-preset="champagne"',b'data-hb-preset="royal"']
    legacy_markers=[b'marketplace-hero-scene',b'home-type-directory.css',b'hero-search',b'hero-links']
    fpm_unit="bambodia-php-fpm.service"
    def probe(label,local):
        args=["/usr/bin/curl","--silent","--show-error","--max-time","10","--proto","=https","--noproxy","*","-H","Cache-Control: no-cache","-H","Pragma: no-cache","--write-out","\n%{http_code}"]
        if local:args.extend(["--resolve","bambodia.com:443:127.0.0.1"])
        args.append("https://bambodia.com/?ui01="+str(time.time_ns()))
        r=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=15)
        body,_,status=r.stdout.rpartition(b"\n")
        valid=r.returncode==0 and status==b"200"
        count=sum(token in body for token in hero_markers)
        legacy=all(token in body for token in legacy_markers)
        out(label+"_HTTP_STATUS="+(status.decode() if re.fullmatch(rb"[0-9]{3}",status) else "UNAVAILABLE")+"; HERO_MARKERS="+str(count)+"/3; LEGACY_HERO="+("PASS" if legacy else "FAIL"))
        return valid and legacy,count
    def wait_for(label,local,upgraded,attempts):
        for i in range(attempts):
            valid,count=probe(label,local)
            if valid and count==(3 if upgraded else 0):return True
            if i+1<attempts:time.sleep(2)
        return False
    def reload_fpm(label,require_idle=True):
        if require_idle:
            current=json.loads(php(["-r",check],"BEFORE_FPM_RELOAD"))
            need(current["busy"]==0 and current["direct"]==0,"ACTIVE_OR_IMMINENT_PUBLICATIONS")
        need(m["command"](["systemctl","show","-p","CanReload","--value",fpm_unit],"FPM_RELOAD_CAPABILITY").strip()==b"yes","FPM_GRACEFUL_RELOAD_UNAVAILABLE")
        # Only the dedicated, already verified Bambodia FPM unit. Never
        # restart a service, modify ini, clear application caches, or reload nginx.
        m["command"](["systemctl","reload",fpm_unit],label+"_FPM_RELOAD",60)
        out(label+"_FPM_GRACEFUL_RELOAD=REQUEST_ACCEPTED")
    def smoke(label,upgraded=False):
        if not upgraded:
            need(wait_for(label+"_ORIGIN",True,False,1),"BASELINE_ORIGIN")
            need(wait_for(label+"_PUBLIC",False,False,1),"BASELINE_PUBLIC")
            return
        if not wait_for(label+"_ORIGIN",True,True,3):
            # A successful old page is a reason to refresh FPM; a broken
            # origin is not. No reload is attempted for an HTTP error.
            valid,count=probe("ORIGIN_BEFORE_REFRESH",True)
            need(valid and count<3,"ORIGIN_NOT_SAFE_TO_REFRESH")
            reload_fpm("UPGRADED")
            need(wait_for(label+"_ORIGIN_AFTER_REFRESH",True,True,5),"UPGRADED_ORIGIN_MARKERS")
        else:
            out("FPM_RELOAD_REQUIRED=NO")
        need(wait_for(label+"_PUBLIC",False,True,3),"UPGRADED_PUBLIC_MARKERS")
        out("UPGRADED_HERO_MARKERS=ORIGIN_AND_PUBLIC_PASS")
    def preserve(after):
        need(read(site/".env")==env,"ENV_DRIFT")
        need(all(read(site/p)==v for p,v in protected.items()),"PROTECTED_SOURCE_DRIFT")
        for k in before:
            if k not in ("routes","rows"):need(before[k]==after[k],"RUNTIME_DRIFT="+k)
        need(set(before["routes"])<=set(after["routes"]),"LEGACY_ROUTE_DRIFT")
    smoke("BASELINE");preserve(m["state"]())
    installed=[];made_dir=False
    try:
        for p,_,_ in ROWS:
            dest=site/p
            need(read(dest)==old[p] if old[p] is not None else not os.path.lexists(dest),"SOURCE_DRIFT="+p)
        if not os.path.lexists(newdir):
            newdir.mkdir(mode=0o755);os.chmod(newdir,0o755);made_dir=True
        for p,_,_ in ROWS:
            installed.append(p);write(site/p,stage[p],metadata[p])
            m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(site/p)],"RUNTIME_READ="+p)
        php(["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        after=m["state"]();preserve(after)
        expected={"home.hero.background","dashboard.hero-background.index","dashboard.hero-background.save","dashboard.hero-background.publish","dashboard.hero-background.reset"}
        seen=set()
        for item in set(after["routes"])-set(before["routes"]):
            methods,uri,name,action,middleware=json.loads(item)
            normalized=re.sub(r"^localized\.[^.]+\.", "",name or "")
            need(normalized in expected and "HomeHeroBackgroundController@" in action,"UNEXPECTED_ROUTE")
            if normalized.startswith("dashboard."):
                need("auth" in middleware and "role:super_admin,admin" in middleware,"ADMIN_ROUTE_GUARD")
            seen.add(normalized)
        need(seen==expected,"NEW_ROUTE_REGISTRATION")
        out("LEGACY_ROUTES_PRESERVED=PASS; HERO_ROUTE_NAMES=5/5_PASS")
        smoke("UPGRADED",True)
        need(all(read(site/p)==stage[p] for p,_,_ in ROWS),"FINAL_FINGERPRINT")
        last=json.loads(php(["-r",check],"FINAL_READ_ONLY_PREFLIGHT"))
        need(last["settings"]==0 and last["gd"] and last["composer"],"HERO_SETTINGS_OR_RUNTIME_DRIFT")
        preserve(m["state"]())
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":9,"migrations":0,"provider_requests":0,"incremental":custom},indent=2)+"\n")
        out("PRODUCTION_FILES=9/9_PASS")
        out("EXISTING_ROUTES_FLAGS_AND_PROTECTED_SOURCE=PRESERVED")
        out("HERO_DEFAULTS=CHAMPAGNE_LIGHT_ROYAL_DARK")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE")
        out("UI01_DEPLOYMENT=PASS")
    except BaseException:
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
        if made_dir:
            try:newdir.rmdir()
            except OSError:pass
        try:php(["artisan","view:clear","--no-interaction"],"ROLLBACK_VIEW_CLEAR")
        except BaseException:out("VIEW_RECOVERY_FAILED")
        restored=sum((not os.path.lexists(site/p)) if old[p] is None else (os.path.lexists(site/p) and read(site/p)==old[p]) for p,_,_ in ROWS)
        out("RECOVERY_FILES="+str(restored)+"/9"+("_PASS" if restored==9 else "_REVIEW_REQUIRED"))
        if restored==9:
            try:
                if not wait_for("RECOVERY_ORIGIN",True,False,2):
                    # Restored files must also be reflected in the FPM response.
                    # The original state may still be cached after a failed install.
                    reload_fpm("RECOVERY",require_idle=False)
                    need(wait_for("RECOVERY_ORIGIN_AFTER_REFRESH",True,False,5),"RECOVERY_ORIGIN_MARKERS")
                need(wait_for("RECOVERY_PUBLIC",False,False,3),"RECOVERY_PUBLIC_MARKERS")
                out("RECOVERY_HTTP=PASS")
            except BaseException:out("RECOVERY_HTTP=REVIEW_REQUIRED")
        out("SOURCE_RECOVERY_ATTEMPTED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("UI01_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("UI01_BLOCKED="+type(e).__name__+":"+str(e) if isinstance(e,RuntimeError) else "UI01_BLOCKED="+type(e).__name__);sys.exit(1)
