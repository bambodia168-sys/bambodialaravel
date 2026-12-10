#!/usr/bin/env python3
"""Install seven accepted UI.01.15 hero effects files, with disabled-by-default preservation."""
import fcntl, hashlib, json, os, pathlib, re, runpy, stat, subprocess, sys, tempfile, time
from html.parser import HTMLParser
CANDIDATE="d6623fcbd027b90fc6bf3ee6ae9c74736769f611"
BASE="c2737c68f05bb8d41667733f50b7263aaf1479ff"
LAYOUT="a76887447dfe8e6158ab733033da0d84c013ebfb"
INITIAL="58cce4fdc57b53792b034cdf974739aebc284066"
HELPER="efc88b15353170cf5322c20a40ac5606e5408742"
LAYOUT_RECOVERY=pathlib.Path("/var/backups/bambodia-ui0111a-e7qhuon4")
RECOVERY=pathlib.Path("/var/backups/bambodia-ui0113-e9bxtuph")
INITIAL_RECOVERY=pathlib.Path("/var/backups/bambodia-ui01-54cbndr9")
ROWS=[
("app/Support/HomeHeroBackground.php","06b20fa4fbcaa51fcf4184c63df86c555be1e138","7a8f6c79dad537b90c5d0699bb016ce4c69526ea"),
("public/css/home-hero-background.css","5c1396f47e2e31af894570caec0116f62f58eb93","6fde85d358d839727c452f1bea1a076110337384"),
("public/js/home-hero-background.js","880158bdef0f9fbd561c59b5669b81376cce9992","7ce71a7daa109a503efc89578b93c781d752d9c9"),
("resources/views/home/hero-effects.blade.php",None,"fff2c74c5cb65208bd4d837abe4f51ac9f287825"),
("resources/views/dashboard/hero-background.blade.php","e549a1f69345d73e6fa77ae6a4db98c000ee1b9e","3c00d9655d9a70206bdc584acae6fb84c536ef3a"),
("resources/views/home.blade.php","a594c7d97c467806e714de4a50ad595ba045bdfa","be5da62a6884e0c14b3bbcf39eacbe288785eba0"),
("resources/views/home/hero-background.blade.php","bddda3b672f3be0054575cb4236eb7440b203c3c","8790536c5330470f5726c4b63b248032eed364ba"),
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
    previous={}
    for directory,commit,count in [(INITIAL_RECOVERY,INITIAL,9),(LAYOUT_RECOVERY,LAYOUT,3),(RECOVERY,BASE,7)]:
        m["safe_dir"](directory)
        need(stat.S_IMODE(directory.stat().st_mode)==0o700,"RECOVERY_PERMISSIONS")
        accepted=json.loads(read(directory/"accepted.json"));manifest=json.loads(read(directory/"manifest.json"))
        need(accepted["status"]=="PASS" and accepted["candidate"]==commit and manifest["candidate"]==commit,"PREVIOUS_ACCEPTANCE")
        need(len(manifest["files"])==count,"PREVIOUS_MANIFEST")
        previous.update({r["path"]:r for r in manifest["files"]})
    out("PRIOR_DEPLOYMENT_MANIFESTS=3/3_PASS")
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
            elif p=="resources/views/home.blade.php":
                v1=b"{{ asset('css/home-hero-background.css') }}?v=2"
                v2=b"{{ asset('css/home-hero-background.css') }}?v=3"
                need(base_data.count(v1)==1 and base_data.replace(v1,v2,1)==new,"HOME_ACCEPTED_DELTA")
                need(old[p].count(v1)==1 and v2 not in old[p],"HOME_LOCAL_ANCHOR")
                stage[p]=old[p].replace(v1,v2,1)
                need(stage[p].replace(v2,v1,1)==old[p],"HOME_LOCAL_ROUNDTRIP")
                custom.append(p)
            else:stage[p]=merge(base_data,new,old[p],p);custom.append(p)
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+p)
            old[p]=None;metadata[p]=None;stage[p]=new
    need(b'Save Live' in stage[ROWS[4][0]] and b'effects_enabled' in stage[ROWS[4][0]],"MANAGER_MARKERS")
    need(stage[ROWS[1][0]].startswith(old[ROWS[1][0]]),"EXISTING_CSS_CHANGED")
    need(b'home-hero-background.css' in stage[ROWS[5][0]] and b'data-hb-revision' in stage[ROWS[6][0]],"HOME_MARKERS")
    out("BASELINE_AND_CANDIDATE=7/7_PASS; LOCAL_CUSTOMIZATIONS_PRESERVED="+str(len(custom)))
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-ui0115-",dir="/var/backups"));out("RECOVERY="+str(work))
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
        args+=["https://bambodia.com"+path+"?ui0115="+str(time.time_ns())]
        r=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=20)
        body,_,status=r.stdout.rpartition(b"\n")
        return r.returncode==0 and status==b"200",body
    def home_smoke(label):
        for local in (True,False):
            ok,body=get("/",local)
            need(ok and all(x in body for x in (b"home-hero-background.css",b"marketplace-hero-scene",b"hero-search")) ,label+"_HOME_HTTP")
        out(label+"_HOME_ORIGIN_AND_PUBLIC=PASS")
    def asset_smoke():
        for p in (ROWS[1][0],ROWS[2][0]):
            for local in (True,False):
                ok=False
                for i in range(5):
                    valid,body=get("/"+p.removeprefix("public/"),local)
                    if valid and body==stage[p]:ok=True;break
                    if i<4:time.sleep(2)
                need(ok,"ASSET_HTTP="+p)
        out("CSS_JS_ORIGIN_AND_PUBLIC=PASS")
    def render_expected():
        code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$h=app(\App\Support\HomeHeroBackground::class);$result=[];foreach(['light','dark'] as $t){$s=$h->read($t,'live');$result[$t]=['type'=>$s['type'],'preset'=>$s['preset'],'animate'=>$s['animate']?'1':'0','revision'=>$h->revision($s),'gradient'=>$h->gradient($s,$t),'effects'=>!empty($s['effects_enabled'])?'1':'0','effect-style'=>$s['effect_style']??'ambient','background'=>array_diff_key($s,array_flip(['effects_enabled','effect_style']))];}echo json_encode($result,JSON_THROW_ON_ERROR);"""
        return json.loads(php(["-r",code],"READ_ONLY_LIVE_HERO"))
    class HeroParser(HTMLParser):
        def __init__(self):super().__init__();self.layers={};self.styles=[]
        def handle_starttag(self,tag,attrs):
            a=dict(attrs)
            if tag=="link":self.styles.append(a.get("href",""))
            classes=(a.get("class") or "").split()
            if tag=="div" and "hb-public" in classes:
                for t in ("light","dark"):
                    if "hb-"+t in classes:self.layers.setdefault(t,[]).append(a)
    def verify_render():
        expected=render_expected()
        need(all(expected[t]["background"]==baseline_render[t]["background"] and expected[t]["gradient"]==baseline_render[t]["gradient"] and expected[t]["effects"]=="0" for t in ("light","dark")),"EXISTING_BACKGROUND_OR_DEFAULT_EFFECT_DRIFT")
        out("EXISTING_LIGHT_DARK_BACKGROUND=2/2_PASS; EFFECTS_DEFAULT_DISABLED=2/2_PASS")
        for local in (True,False):
            passed=False
            for i in range(6):
                ok,body=get("/",local)
                parser=HeroParser()
                if ok:parser.feed(body.decode("utf-8",errors="replace"))
                good=ok and any("home-hero-background.css?v=3" in h for h in parser.styles)
                for theme,e in expected.items():
                    entries=parser.layers.get(theme,[])
                    if len(entries)!=1:good=False;continue
                    a=entries[0]
                    good=good and all(a.get("data-hb-"+k)==e[k] for k in ("type","preset","animate","revision","effects","effect-style"))
                    good=good and ("--hb-base:"+e["gradient"]+";") in a.get("style","")
                good=good and b"data-hb-effects-layer" not in body
                if good:passed=True;break
                if i<5:time.sleep(2)
            need(passed,"LIVE_PALETTE_OR_REVISION_MISMATCH="+("ORIGIN" if local else "PUBLIC"))
            out(("ORIGIN" if local else "PUBLIC")+"_LIVE_HERO_SETTINGS_AND_PALETTE=2/2_PASS")
        out("LIVE_HERO_REVISION_ANIMATION_AND_DISABLED_EFFECTS=PASS")
    home_smoke("BASELINE");preserve()
    baseline_render=render_expected()
    need(all(e["effects"]=="0" for e in baseline_render.values()),"UNEXPECTED_EXISTING_EFFECTS")
    installed=[]
    try:
        for p,_,_ in ROWS:
            dest=site/p;need(read(dest)==old[p] if old[p] is not None else not os.path.lexists(dest),"SOURCE_DRIFT="+p)
        for p,_,_ in ROWS:
            installed.append(p);write(site/p,stage[p],metadata[p])
            m["command"](["runuser","-u",m["ACTOR"],"--","test","-r",str(site/p)],"RUNTIME_READ="+p)
        for p,_,_ in ROWS:
            if p.endswith(".php") and not p.endswith(".blade.php"):
                m["command"]([m["PHP"],"-n","-l",str(site/p)],"TARGETED_PHP_LINT="+p)
        out("TARGETED_PHP_VALIDATION=1/1_PASS")
        # Validate the four changed Blade templates through the runtime compiler.
        for p,_,_ in ROWS:
            if not p.endswith(".blade.php"):continue
            code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();echo app('blade.compiler')->compileString(file_get_contents($argv[1]));"""
            compiled=php(["-r",code,str(site/p)],"TARGETED_BLADE_COMPILE="+p)
            lint=subprocess.run([m["PHP"],"-n","-l"],input=compiled,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30)
            need(lint.returncode==0,"TARGETED_BLADE_LINT="+p)
        out("TARGETED_BLADE_VALIDATION=4/4_PASS")
        php(["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        asset_smoke();verify_render();home_smoke("UPGRADED");preserve()
        need(all(read(site/p)==stage[p] for p,_,_ in ROWS),"FINAL_FINGERPRINT")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":7,"migrations":0,"provider_requests":0},indent=2)+"\n")
        out("PRODUCTION_FILES=7/7_PASS")
        out("HERO_SETTINGS_AND_EXISTING_ROUTES_PRESERVED=PASS")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; PROVIDER_REQUESTS=NONE")
        out("UI0115_DEPLOYMENT=PASS")
    except BaseException:
        for p in reversed(installed):
            try:
                dest=site/p
                if not os.path.lexists(dest):
                    if old[p] is not None:out("SOURCE_RECOVERY_FAILED="+p)
                    continue
                if read(dest)!=stage[p]:
                    if read(dest)!=old[p]:out("SOURCE_DRIFT_MANUAL_REVIEW="+p)
                    continue
                if old[p] is None:dest.unlink();m["syncdir"](dest.parent)
                else:write(dest,old[p],metadata[p])
            except BaseException:out("SOURCE_RECOVERY_FAILED="+p)
        try:php(["artisan","view:clear","--no-interaction"],"RECOVERY_VIEW_CLEAR")
        except BaseException:out("RECOVERY_VIEW_CLEAR_FAILED")
        restored=sum((not os.path.lexists(site/p)) if old[p] is None else (os.path.lexists(site/p) and read(site/p)==old[p]) for p,_,_ in ROWS)
        out("RECOVERY_FILES="+str(restored)+"/7"+("_PASS" if restored==7 else "_REVIEW_REQUIRED"))
        out("SOURCE_RECOVERY_ATTEMPTED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("UI0115_BLOCKED="+str(e));sys.exit(1)
    except FileNotFoundError as e:out("UI0115_BLOCKED=FileNotFoundError; MISSING_PATH="+str(e.filename));sys.exit(1)
    except Exception as e:out("UI0115_BLOCKED="+type(e).__name__);sys.exit(1)
