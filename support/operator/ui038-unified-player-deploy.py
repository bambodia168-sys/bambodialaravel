#!/usr/bin/env python3
"""Deploy exactly the accepted UI.03.8 delta; never publish or change settings."""
import fcntl, hashlib, json, os, pathlib, stat, subprocess, sys, tempfile, time
from html.parser import HTMLParser

SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="0a402c0f379357fffa2b4fbd83d3ced93584f309"
BASE="c5732f5e5f137ba6bfdd15673261e65a6f691c78"
RUNS=(48534252030,48534252029)
ROWS=(
 ("public/css/homepage-campaign.css","b6f2a7fd7624c3f2e00655cd8f9e2cc3d49763db","bc5a3a388d53a4770843b934640ef27209c67da4"),
 ("public/js/homepage-campaign.js","44cd98d15f3a916adc58c7d72527408ddd37fda9","0183a90fa5d7507c3dabf8ad5319527df2ff1ca2"),
 ("resources/views/home/campaign.blade.php","f0e9b7b3fc61b928349e202722f7e7ba35e6340d","3ddcda4bb0b87f541fcb82b9c3c0403e68df11d8"),
 ("resources/views/dashboard/homepage-campaign.blade.php","9ff2980a6b214de183f5f312d6bf63f350a13acc","e02815146b0c546eae5e33210efe636076e703b4"),
)
PROTECTED=(".env","app/Support/HomepageCampaign.php","app/Http/Controllers/Dashboard/HomepageCampaignController.php","routes/web.php","routes/social-media.php","resources/views/home.blade.php","resources/views/dashboard/site-settings.blade.php","app/Support/VideoPlayerSettings.php","resources/js/video-player.js","resources/css/video-player.css","public/css/footer-two-tone-themes.css","public/js/social-media-composer.js")

class Block(Exception): pass
def need(ok,label):
    if not ok: raise Block(label)
def out(s): print(s,flush=True)
def run(args, label, data=None, cwd=None, timeout=90, env=None):
    r=subprocess.run(args,input=data,stdout=subprocess.PIPE,stderr=subprocess.PIPE,cwd=cwd,timeout=timeout,env=env)
    need(r.returncode==0,label+" EXIT="+str(r.returncode))
    return r.stdout
def blob(b): return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def sha(b): return hashlib.sha256(b).hexdigest()
def safe(p):
    need(p.is_absolute() and p.resolve(strict=True)==p,"UNSAFE_PATH="+str(p))
    need(stat.S_ISREG(p.lstat().st_mode),"NOT_REGULAR="+str(p))
    return p
def php(args,label):
    return run(["runuser","-u",ACTOR,"--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",PHP,"-d","display_errors=0",*args],label,cwd=SITE)
def read_state():
    code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$c=app(\App\Support\HomepageCampaign::class);$p=$c->published();$db=\Illuminate\Support\Facades\DB::class;$ids=$p['settings']['video_ids']??[];$settings=$db::table('site_settings')->where('key','like','appearance.homepage_campaign.%')->orderBy('key')->get();$media=$db::table('media_assets')->whereIn('public_id',$ids)->orderBy('public_id')->get();echo json_encode(['url'=>config('app.url'),'published'=>(bool)$p,'ids'=>$ids,'player'=>$p['settings']['player']??null,'flags'=>array_map(fn($k)=>$p['settings'][$k]??null,['autoplay','continuous','repeat','muted']),'settings'=>hash('sha256',json_encode($settings,JSON_THROW_ON_ERROR)),'media'=>hash('sha256',json_encode($media,JSON_THROW_ON_ERROR))],JSON_THROW_ON_ERROR);"""
    return json.loads(php(["-r",code],"READ_ONLY_CAMPAIGN_STATE"))
def gitapi(endpoint,raw=False):
    cmd=["gh","api"]
    if raw: cmd+=["-H","Accept: application/vnd.github.raw+json"]
    return run(cmd+[endpoint],"GITHUB_API",timeout=60)
def fetch(path,pin):
    data=gitapi("repos/"+REPO+"/contents/"+path+"?ref="+CANDIDATE,True)
    need(blob(data)==pin,"CANDIDATE_BLOB="+path)
    return data
def write(path,data,meta):
    fd,tmp=tempfile.mkstemp(prefix=".ui038-",dir=path.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data);f.flush()
            os.fchown(f.fileno(),meta.st_uid,meta.st_gid)
            os.fchmod(f.fileno(),stat.S_IMODE(meta.st_mode))
            os.fsync(f.fileno())
        os.replace(tmp,path)
        d=os.open(path.parent,os.O_DIRECTORY)
        try: os.fsync(d)
        finally: os.close(d)
    finally:
        if os.path.lexists(tmp): os.unlink(tmp)
def get(path,origin):
    args=["/usr/bin/curl","--fail","--silent","--show-error","--max-time","15","--noproxy","*","--proto","=https","-H","Cache-Control: no-cache"]
    if origin: args+=["--resolve","bambodia.com:443:127.0.0.1"]
    return run(args+["https://bambodia.com"+path+("&" if "?" in path else "?")+"ui038="+str(time.time_ns())],"HTTP_SMOKE",timeout=20)
class Campaign(HTMLParser):
    def __init__(self):
        super().__init__();self.depth=0;self.root=[];self.video=[];self.playlist=[];self.tracks=[];self.toolbar=0;self.toggle=0;self.seek=0;self.legacy=False
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if a.get("id") in ("bambodia-advantage","bambodia-join"): self.legacy=True
        if tag=="section":
            if a.get("id")=="bambodia-campaign": self.depth=1;self.root.append(a)
            elif self.depth: self.depth+=1
        if not self.depth: return
        if tag=="video" and "data-hc-video" in a: self.video.append(a)
        if "data-hc-playlist" in a: self.playlist.append(a)
        if "data-hc-track" in a: self.tracks.append((tag,a))
        if "hc-toolbar" in (a.get("class") or "").split(): self.toolbar+=1
        if "data-hc-toggle" in a: self.toggle+=1
        if "data-hc-seek" in a: self.seek+=1
    def handle_endtag(self,tag):
        if tag=="section" and self.depth: self.depth-=1
def home(origin,state,new):
    body=get("/",origin);p=Campaign();p.feed(body.decode("utf-8",errors="replace"))
    need(len(p.root)==1 and len(p.video)==1 and len(p.playlist)==1 and p.toolbar==1 and not p.legacy,"CAMPAIGN_RENDER")
    need([a.get("data-id") for _,a in p.tracks]==state["ids"],"LIVE_PLAYLIST_ORDER")
    for name,flag in zip(("autoplay","continuous","repeat","muted"),state["flags"]):
        need(p.root[0].get("data-hc-"+name)==("1" if flag else "0"),"LIVE_PLAYBACK_SETTING="+name)
    if new:
        need("controls" not in p.video[0] and "hidden" in p.playlist[0] and all(t=="span" for t,_ in p.tracks) and p.toggle==1 and p.seek==1,"UNIFIED_PLAYER_MARKUP")
        need(b"homepage-campaign.css?v=2" in body and b"homepage-campaign.js?v=2" in body,"ASSET_CACHE_VERSION")
    else:
        need("controls" in p.video[0] and "hidden" not in p.playlist[0],"OLD_PLAYER_BASELINE")
    return True
def verify(state,new,files=None):
    for origin in (True,False):
        for attempt in range(4):
            try:
                home(origin,state,new)
                if new:
                    for path in (ROWS[0][0],ROWS[1][0]):
                        need(get("/"+path.removeprefix("public/")+"?v=2",origin)==files[path],"HTTP_ASSET_BYTES="+path)
                break
            except Block:
                if attempt==3: raise
                time.sleep(2)
        out(("ORIGIN" if origin else "PUBLIC")+"_CAMPAIGN_RENDER=PASS")
def compile_blade(path):
    code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();echo app('blade.compiler')->compileString(file_get_contents($argv[1]));"""
    compiled=php(["-r",code,str(path)],"BLADE_COMPILE")
    run([PHP,"-n","-l"],"COMPILED_BLADE_LINT",data=compiled)
def main():
    os.umask(0o077)
    need(os.geteuid()==0 and sys.argv[1:] in (["--prepare"],["--deploy-only"]),"AUTHORIZATION")
    deploy=sys.argv[1]=="--deploy-only"
    need(SITE.resolve(strict=True)==SITE,"SITE_PATH")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    for rid in RUNS:
        r=json.loads(gitapi("repos/"+REPO+"/actions/runs/"+str(rid)))
        need(r["head_sha"]==CANDIDATE and r["status"]=="completed" and r["conclusion"]=="success","CI_PIN="+str(rid))
    out("TARGETED_CI=2/2_PASS")
    old={};new={};meta={}
    for path,base,pin in ROWS:
        p=safe(SITE/path);old[path]=p.read_bytes();meta[path]=p.stat()
        need(blob(old[path])==base,"LIVE_BASELINE_MISMATCH="+path)
        new[path]=fetch(path,pin)
    out("BASELINE_AND_CANDIDATE_BLOBS=4/4_PASS")
    protected={p:sha(safe(SITE/p).read_bytes()) for p in PROTECTED}
    before=read_state()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["published"] and before["player"]=="bambo","LIVE_CAMPAIGN_BASELINE")
    need(before["ids"]==["135677558","229852800"] and before["flags"]==[True,True,True,True],"LIVE_PLAYLIST_OR_FLAGS")
    verify(before,False)
    need(read_state()==before,"CAMPAIGN_STATE_DRIFT")
    out("PUBLISHED_CAMPAIGN_BASELINE=PASS")
    if not deploy:
        out("UI038_PREPARE=PASS; LIVE_FILE_CHANGES=NONE")
        return
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-ui038-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    manifest={"candidate":CANDIDATE,"baseline":BASE,"settings_fingerprint":before["settings"],"media_fingerprint":before["media"],"files":[]}
    for p,b,n in ROWS:
        for folder,contents in (("original",old),("candidate",new)):
            f=work/folder/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(contents[p])
        m=meta[p]
        manifest["files"].append({"path":p,"before":sha(old[p]),"after":sha(new[p]),"before_blob":b,"after_blob":n,"uid":m.st_uid,"gid":m.st_gid,"mode":stat.S_IMODE(m.st_mode)})
    (work/"manifest.json").write_text(json.dumps(manifest,indent=2)+"\n")
    out("RECOVERY_FILES=4/4_SAVED")
    def preserve():
        need(read_state()==before,"CAMPAIGN_OR_MEDIA_STATE_DRIFT")
        need(all(sha(safe(SITE/p).read_bytes())==h for p,h in protected.items()),"PROTECTED_FILE_DRIFT")
    installed=[]
    try:
        preserve()
        for p,_,_ in ROWS:
            need(safe(SITE/p).read_bytes()==old[p],"CONCURRENT_SOURCE_DRIFT="+p)
        for p,_,_ in ROWS:
            installed.append(p)
            write(SITE/p,new[p],meta[p])
        for p,_,_ in ROWS:
            need(safe(SITE/p).read_bytes()==new[p],"INSTALLED_BYTES="+p)
            run(["runuser","-u",ACTOR,"--","test","-r",str(SITE/p)],"RUNTIME_READ="+p)
            if p.endswith(".blade.php"): compile_blade(SITE/p)
        out("RUNTIME_FILES=4/4_PASS; BLADE_VALIDATION=2/2_PASS")
        php(["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        verify(before,True,new)
        preserve()
        need(all(safe(SITE/p).read_bytes()==new[p] for p,_,_ in ROWS),"FINAL_FILE_DRIFT")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":4,"migrations":0},indent=2)+"\n")
        out("LIVE_CAMPAIGN_SETTINGS_AND_MEDIA=UNCHANGED")
        out("PROTECTED_FILES=PASS; MIGRATIONS=NONE; MERGE=NONE")
        out("UI038_DEPLOYMENT=PASS")
    except BaseException:
        for p in reversed(installed):
            try:
                current=safe(SITE/p).read_bytes()
                if current==new[p]: write(SITE/p,old[p],meta[p])
                elif current!=old[p]: out("RECOVERY_CONFLICT="+p)
            except BaseException: out("RECOVERY_FAILED="+p)
        try: php(["artisan","view:clear","--no-interaction"],"ROLLBACK_VIEW_CLEAR")
        except BaseException: out("ROLLBACK_VIEW_CLEAR_FAILED")
        restored=sum((SITE/p).is_file() and (SITE/p).read_bytes()==old[p] for p,_,_ in ROWS)
        out("ROLLBACK_FILES="+str(restored)+"/4")
        raise
if __name__=="__main__":
    try: main()
    except Block as e: out("UI038_BLOCKED="+str(e));sys.exit(1)
    except Exception as e: out("UI038_BLOCKED="+type(e).__name__);sys.exit(1)
