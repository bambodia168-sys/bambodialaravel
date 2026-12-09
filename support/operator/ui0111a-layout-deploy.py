#!/usr/bin/env python3
"""Install only the accepted UI.01.11A admin layout files."""
import fcntl, hashlib, json, os, pathlib, re, runpy, stat, subprocess, sys, tempfile, time
CANDIDATE="a76887447dfe8e6158ab733033da0d84c013ebfb"
BASE="58cce4fdc57b53792b034cdf974739aebc284066"
HELPER="efc88b15353170cf5322c20a40ac5606e5408742"
RECOVERY=pathlib.Path("/var/backups/bambodia-ui01-54cbndr9")
ROWS=[
("public/css/home-hero-background-admin.css",None,"7d5c8567373743c953f094320ab530ea36699baf"),
("resources/views/dashboard/hero-background.blade.php","caa248adb766a5862f6f277de9b855975a4c658a","d4373ec2ac423390eca14789ecb948d7c4b7b022"),
("resources/views/dashboard/site-settings.blade.php","e81807b5b593ec6da3fe5ecd662fefbb201d7f56","5871fef0e987f558e2b41f2c8954f9225aa4f7d3"),
]
class Block(Exception):pass
def need(ok,msg):
    if not ok:raise Block(msg)
def out(s):print(s,flush=True)
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def sha(b):return hashlib.sha256(b).hexdigest()
def main():
    os.umask(0o077)
    need(os.geteuid()==0 and len(sys.argv)==4 and sys.argv[3]=="--deploy-only","AUTHORIZATION")
    helper=pathlib.Path(sys.argv[1]);staged=pathlib.Path(sys.argv[2])
    need(blob(helper.read_bytes())==HELPER,"HELPER_PIN")
    m=runpy.run_path(str(helper));site=m["SITE"];read=m["read"];write=m["write"];meta=m["meta"];php=m["php"]
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    m["runtime"].__globals__["KEYS"]=m["KEYS"]+("TELEGRAM_COMPOSER_ENABLED",)
    m["runtime"]()
    m["safe_dir"](RECOVERY)
    need(stat.S_IMODE(RECOVERY.stat().st_mode)==0o700,"RECOVERY_PERMISSIONS")
    accepted=json.loads(read(RECOVERY/"accepted.json"));manifest=json.loads(read(RECOVERY/"manifest.json"))
    need(accepted["status"]=="PASS" and accepted["candidate"]==BASE and manifest["candidate"]==BASE,"PREVIOUS_ACCEPTANCE")
    previous={r["path"]:r for r in manifest["files"]}
    need(len(previous)==9,"PREVIOUS_MANIFEST")
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True,"PRODUCTION_STATE")
    check=r"""
require 'vendor/autoload.php';
$a=require 'bootstrap/app.php';
$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$settings=$db::table('site_settings')->orderBy('key')->get();
echo json_encode(['settings'=>hash('sha256',json_encode($settings,JSON_THROW_ON_ERROR)),'composer'=>config('telegram_listings.composer_enabled',false),'busy'=>$db::table('social_media_publications')->where(function($q){$q->whereIn('status',['publishing','processing'])->orWhere(function($q){$q->where('status','scheduled')->where('scheduled_at','<=',now()->addMinutes(3));});})->count(),'direct'=>$db::table('telegram_listing_publications')->where('status','sending')->count()],JSON_THROW_ON_ERROR);
"""
    def state():return json.loads(php(["-r",check],"READ_ONLY_SETTINGS"))
    first=state();need(first["busy"]==0 and first["direct"]==0 and first["composer"],"PUBLICATION_OR_COMPOSER_BASELINE")
    env=read(site/".env")
    changed={p for p,_,_ in ROWS}
    protected_paths=(set(m["PROTECTED"])|set(previous)|{"routes/social-media.php","public/css/footer-two-tone-themes.css","public/js/social-media-composer.js","resources/views/dashboard/social-media/form.blade.php","resources/views/dashboard/social-media/styles.blade.php"})-changed
    protected={p:read(site/p) for p in sorted(protected_paths)}
    def load(pin):
        p=staged/pin
        need(p.is_file() and not p.is_symlink(),"MISSING_BLOB")
        b=p.read_bytes();need(len(b)<=4*1024*1024 and blob(b)==pin,"BLOB_PIN")
        return b
    def merge(base,new,live,path):
        # Three-way merge only the accepted delta, then reverse it to prove
        # every local customization remains intact.
        with tempfile.TemporaryDirectory(prefix="ui0111-merge-") as d:
            q=pathlib.Path(d)
            def apply(local,ancestor,other):
                for name,data in (("local",local),("ancestor",ancestor),("other",other)):(q/name).write_bytes(data)
                r=subprocess.run(["git","merge-file","-p",str(q/"local"),str(q/"ancestor"),str(q/"other")],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=20)
                need(r.returncode==0,"LOCAL_MERGE_CONFLICT="+path)
                return r.stdout
            result=apply(live,base,new)
            need(apply(result,new,base)==live,"LOCAL_ROUNDTRIP="+path)
            return result
    stage={};old={};metadata={};custom=[]
    for p,base,pin in ROWS:
        dest=site/p;m["safe_dir"](dest.parent)
        new=load(pin)
        if base:
            old[p]=read(dest);metadata[p]=meta(dest)
            need(p in previous and sha(old[p])==previous[p]["after"],"PRODUCTION_BASELINE_DRIFT="+p)
            base_data=load(base)
            if blob(old[p])==base:stage[p]=new
            else:stage[p]=merge(base_data,new,old[p],p);custom.append(p)
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+p)
            old[p]=None;metadata[p]=None;stage[p]=new
    need(b'data-hb-appearance-row' in stage[ROWS[2][0]],"TABLE_MARKER")
    need(b'home-hero-background-admin.css' in stage[ROWS[1][0]] and b'settings-form hb-fields' in stage[ROWS[1][0]],"MANAGER_MARKERS")
    out("BASELINE_AND_CANDIDATE=3/3_PASS; LOCAL_CUSTOMIZATIONS_PRESERVED="+str(len(custom)))
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-ui0111a-",dir="/var/backups"));out("RECOVERY="+str(work))
    for p,_,_ in ROWS:
        f=work/"candidate"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(stage[p])
        if old[p] is not None:
            f=work/"original"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(old[p])
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"baseline":BASE,"settings_fingerprint":first["settings"],"files":[{"path":p,"before":sha(old[p]) if old[p] is not None else None,"after":sha(stage[p]),"accepted_blob":pin,"uid":metadata[p].st_uid if metadata[p] else 0,"gid":metadata[p].st_gid if metadata[p] else 0,"mode":stat.S_IMODE(metadata[p].st_mode) if metadata[p] else 0o644} for p,_,pin in ROWS],"incremental":custom},indent=2)+"\n")
    def preserve():
        need(read(site/".env")==env and all(read(site/p)==v for p,v in protected.items()),"PROTECTED_SOURCE_DRIFT")
        after=m["state"]()
        need(all(after[k]==v for k,v in before.items() if k!="rows"),"RUNTIME_OR_ROUTE_DRIFT")
        current=state()
        need(current["settings"]==first["settings"] and current["composer"]==first["composer"],"SETTINGS_DRIFT")
    def get(path,local):
        args=["/usr/bin/curl","--silent","--show-error","--max-time","15","--noproxy","*","--proto","=https","-H","Cache-Control: no-cache","--write-out","\n%{http_code}"]
        if local:args+=["--resolve","bambodia.com:443:127.0.0.1"]
        args+=["https://bambodia.com"+path+"?ui0111a="+str(time.time_ns())]
        r=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=20)
        body,_,status=r.stdout.rpartition(b"\n")
        return r.returncode==0 and status==b"200",body
    def home_smoke(label):
        for local in (True,False):
            ok,body=get("/",local)
            need(ok and all(x in body for x in (b"home-hero-background.css",b"marketplace-hero-scene",b"hero-search")) ,label+"_HOME_HTTP")
        out(label+"_HOME_ORIGIN_AND_PUBLIC=PASS")
    def css_smoke():
        for local in (True,False):
            ok=False
            for i in range(4):
                valid,body=get("/css/home-hero-background-admin.css",local)
                if valid and body==stage[ROWS[0][0]]:ok=True;break
                if i<3:time.sleep(2)
            need(ok,"ADMIN_CSS_HTTP_"+("ORIGIN" if local else "PUBLIC"))
        out("ADMIN_CSS_ORIGIN_AND_PUBLIC=PASS")
    home_smoke("BASELINE");preserve()
    installed=[]
    try:
        for p,_,_ in ROWS:
            dest=site/p;need(read(dest)==old[p] if old[p] is not None else not os.path.lexists(dest),"SOURCE_DRIFT="+p)
        for p,_,_ in ROWS:
            installed.append(p);write(site/p,stage[p],metadata[p])
            m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(site/p)],"RUNTIME_READ="+p)
        # Compile the two changed templates as the runtime account; validate
        # compiled PHP via stdin, without writing compiled artifacts to webroot.
        for p,_,_ in ROWS:
            if not p.endswith(".blade.php"):continue
            code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();echo app('blade.compiler')->compileString(file_get_contents($argv[1]));"""
            compiled=php(["-r",code,str(site/p)],"TARGETED_BLADE_COMPILE="+p)
            lint=subprocess.run([m["PHP"],"-n","-l"],input=compiled,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30)
            need(lint.returncode==0,"TARGETED_BLADE_LINT="+p)
        out("TARGETED_BLADE_VALIDATION=2/2_PASS")
        php(["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        css_smoke();home_smoke("UPGRADED");preserve()
        need(all(read(site/p)==stage[p] for p,_,_ in ROWS),"FINAL_FINGERPRINT")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":3,"migrations":0,"provider_requests":0},indent=2)+"\n")
        out("PRODUCTION_FILES=3/3_PASS")
        out("HERO_SETTINGS_AND_EXISTING_ROUTES_PRESERVED=PASS")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE")
        out("UI0111A_DEPLOYMENT=PASS")
    except BaseException:
        for p in reversed(installed):
            try:
                dest=site/p
                if read(dest)!=stage[p]:
                    out("SOURCE_DRIFT_MANUAL_REVIEW="+p);continue
                if old[p] is None:dest.unlink();m["syncdir"](dest.parent)
                else:write(dest,old[p],metadata[p])
            except BaseException:out("SOURCE_RECOVERY_FAILED="+p)
        try:php(["artisan","view:clear","--no-interaction"],"RECOVERY_VIEW_CLEAR")
        except BaseException:out("RECOVERY_VIEW_CLEAR_FAILED")
        out("SOURCE_RECOVERY_ATTEMPTED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("UI0111A_BLOCKED="+str(e));sys.exit(1)
    except Exception as e:out("UI0111A_BLOCKED="+type(e).__name__);sys.exit(1)
