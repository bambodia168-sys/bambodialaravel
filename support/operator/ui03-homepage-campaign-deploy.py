#!/usr/bin/env python3
"""UI.03: install nine accepted campaign files; no publication or settings writes."""
import fcntl, hashlib, json, os, pathlib, re, runpy, stat, subprocess, sys, tempfile, time
from html.parser import HTMLParser
from urllib.parse import urlsplit
CANDIDATE="c5732f5e5f137ba6bfdd15673261e65a6f691c78"
BASE="7efb7aeab0f9f465c2bccc8e97935aa3dfae836d"
FOOTER_FINAL="83ac7212f6fae8dba5db92e255b6da30a388369e"
FOOTER_RECOVERY=pathlib.Path("/var/backups/bambodia-ui02-8c13pna8")
HERO_BASE="c2737c68f05bb8d41667733f50b7263aaf1479ff"
HERO_FINAL="d6623fcbd027b90fc6bf3ee6ae9c74736769f611"
HERO_RECOVERY=pathlib.Path("/var/backups/bambodia-ui0115-1lz37s14")
LAYOUT="a76887447dfe8e6158ab733033da0d84c013ebfb"
INITIAL="58cce4fdc57b53792b034cdf974739aebc284066"
HELPER="efc88b15353170cf5322c20a40ac5606e5408742"
LAYOUT_RECOVERY=pathlib.Path("/var/backups/bambodia-ui0111a-e7qhuon4")
RECOVERY=pathlib.Path("/var/backups/bambodia-ui0113-e9bxtuph")
INITIAL_RECOVERY=pathlib.Path("/var/backups/bambodia-ui01-54cbndr9")
ROWS=[
("app/Support/HomepageCampaign.php",None,"20203ab873fd19edebb7b06eb6f6486237f6057a"),
("app/Http/Controllers/Dashboard/HomepageCampaignController.php",None,"3c15b5cfb9c127833bf35c767ef0cdc28d193c8c"),
("public/css/homepage-campaign.css",None,"b6f2a7fd7624c3f2e00655cd8f9e2cc3d49763db"),
("public/js/homepage-campaign.js",None,"44cd98d15f3a916adc58c7d72527408ddd37fda9"),
("resources/views/home/campaign.blade.php",None,"f0e9b7b3fc61b928349e202722f7e7ba35e6340d"),
("resources/views/dashboard/homepage-campaign.blade.php",None,"9ff2980a6b214de183f5f312d6bf63f350a13acc"),
("resources/views/dashboard/site-settings.blade.php","d8c71834abd1fd09218e44273d17081d49f375b1","5b84def248c86878d27f72bd49c9b692ad552769"),
("resources/views/home.blade.php","be5da62a6884e0c14b3bbcf39eacbe288785eba0","2aa7b445ef367ae4991f8bc9a25d92a932e9a441"),
("routes/web.php","066748512c64b0409e91e8db5d5c354f32b4b4a2","5cf334b1e336e056fd6de97870484ecf2c8b036c"),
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
    for directory,commit,count in [(INITIAL_RECOVERY,INITIAL,9),(LAYOUT_RECOVERY,LAYOUT,3),(RECOVERY,HERO_BASE,7),(HERO_RECOVERY,HERO_FINAL,7),(FOOTER_RECOVERY,FOOTER_FINAL,11)]:
        m["safe_dir"](directory)
        need(stat.S_IMODE(directory.stat().st_mode)==0o700,"RECOVERY_PERMISSIONS")
        accepted=json.loads(read(directory/"accepted.json"));manifest=json.loads(read(directory/"manifest.json"))
        need(accepted["status"]=="PASS" and accepted["candidate"]==commit and manifest["candidate"]==commit,"PREVIOUS_ACCEPTANCE")
        need(len(manifest["files"])==count,"PREVIOUS_MANIFEST")
        previous.update({r["path"]:r for r in manifest["files"]})
    out("PRIOR_DEPLOYMENT_MANIFESTS=5/5_PASS")
    before=m["state"]()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["mcp"] is True,"PRODUCTION_STATE")
    check=r"""
require 'vendor/autoload.php';
$a=require 'bootstrap/app.php';
$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$settings=$db::table('site_settings')->orderBy('key')->get();
echo json_encode(['settings'=>hash('sha256',json_encode($settings,JSON_THROW_ON_ERROR)),'campaign_keys'=>$db::table('site_settings')->where('key','like','appearance.homepage_campaign.%')->count(),'social'=>hash('sha256',json_encode($db::table('site_social_links')->orderBy('id')->get(),JSON_THROW_ON_ERROR)),'brand'=>hash('sha256',json_encode($db::table('site_brand_assets')->orderBy('slot')->get(),JSON_THROW_ON_ERROR)),'webp'=>function_exists('imagewebp')&&is_writable(\Illuminate\Support\Facades\Storage::disk('local')->path('')),'composer'=>config('telegram_listings.composer_enabled',false),'busy'=>$db::table('social_media_publications')->where(function($q){$q->whereIn('status',['publishing','processing'])->orWhere(function($q){$q->where('status','scheduled')->where('scheduled_at','<=',now()->addMinutes(3));});})->count(),'direct'=>$db::table('telegram_listing_publications')->where('status','sending')->count()],JSON_THROW_ON_ERROR);
"""
    def state():return json.loads(php(["-r",check],"READ_ONLY_SETTINGS"))
    first=state();need(first["busy"]==0 and first["direct"]==0 and first["composer"],"PUBLICATION_OR_COMPOSER_BASELINE")
    need(first["campaign_keys"]==0,"CAMPAIGN_ALREADY_CONFIGURED")
    env=read(site/".env")
    changed={p for p,_,_ in ROWS}
    protected_paths=(set(m["PROTECTED"])|set(previous)|{"routes/social-media.php","public/css/footer-two-tone-themes.css","public/js/social-media-composer.js","resources/views/dashboard/social-media/form.blade.php","resources/views/dashboard/social-media/styles.blade.php","app/Support/VideoPlayerSettings.php","app/Models/MediaAsset.php","app/Http/Controllers/MediaLibraryController.php","resources/js/video-player.js","resources/css/video-player.css"})-changed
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
            base_data=load(base)
            if blob(old[p])==base:stage[p]=new
            else:stage[p]=merge(base_data,new,old[p],p);custom.append(p)
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+p)
            old[p]=None;metadata[p]=None;stage[p]=new
    need(b'Save Live' in stage[ROWS[5][0]] and b'data-hc-slot' in stage[ROWS[5][0]],"MANAGER_MARKERS")
    need(all(x in stage[ROWS[7][0]] for x in (b'$publishedCampaign',b'id="bambodia-advantage"',b'id="bambodia-join"',b'home.campaign')),"HOMEPAGE_MARKERS")
    out("BASELINE_AND_CANDIDATE=9/9_PASS; LOCAL_CUSTOMIZATIONS_PRESERVED="+str(len(custom)))
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-ui03-",dir="/var/backups"));out("RECOVERY="+str(work))
    for p,_,_ in ROWS:
        f=work/"candidate"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(stage[p])
        if old[p] is not None:
            f=work/"original"/p;f.parent.mkdir(parents=True,exist_ok=True);f.write_bytes(old[p])
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"baseline":BASE,"settings_fingerprint":first["settings"],"files":[{"path":p,"before":sha(old[p]) if old[p] is not None else None,"after":sha(stage[p]),"accepted_blob":pin,"uid":metadata[p].st_uid if metadata[p] else 0,"gid":metadata[p].st_gid if metadata[p] else 0,"mode":stat.S_IMODE(metadata[p].st_mode) if metadata[p] else 0o644} for p,_,pin in ROWS],"incremental":custom},indent=2)+"\n")
    def preserve():
        need(read(site/".env")==env and all(read(site/p)==v for p,v in protected.items()),"PROTECTED_SOURCE_DRIFT")
        after=m["state"]()
        need(all(after[k]==v for k,v in before.items() if k not in ("rows","routes")),"RUNTIME_OR_ROUTE_DRIFT")
        current=state()
        need(all(current[k]==first[k] for k in ("settings","composer","campaign_keys","social","brand")),"SETTINGS_OR_FOOTER_RECORD_DRIFT")
    def get(path,local,expected=200):
        args=["/usr/bin/curl","--silent","--show-error","--max-time","15","--noproxy","*","--proto","=https","-H","Cache-Control: no-cache","--write-out","\n%{http_code}"]
        if local:args+=["--resolve","bambodia.com:443:127.0.0.1"]
        args+=["https://bambodia.com"+path+"?ui03="+str(time.time_ns())]
        r=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=20)
        body,_,status=r.stdout.rpartition(b"\n")
        return r.returncode==0 and status==str(expected).encode(),body
    def home_smoke(label):
        for local in (True,False):
            ok,body=get("/",local)
            need(ok and all(x in body for x in (b"home-hero-background.css",b"marketplace-hero-scene",b"hero-search")) ,label+"_HOME_HTTP")
        out(label+"_HOME_ORIGIN_AND_PUBLIC=PASS")
    def asset_smoke():
        for p in (ROWS[2][0],ROWS[3][0]):
            for local in (True,False):
                ok=False
                for i in range(5):
                    valid,body=get("/"+p.removeprefix("public/"),local)
                    if valid and body==stage[p]:ok=True;break
                    if i<4:time.sleep(2)
                need(ok,"ASSET_HTTP="+p)
        out("CSS_JS_ORIGIN_AND_PUBLIC=PASS")
    def route_check():
        after=m["state"]()
        old=set(before["routes"]);new=set(after["routes"])
        need(old<=new,"LEGACY_ROUTES_CHANGED")
        additions=[json.loads(x) for x in new-old]
        base_expected={
            "home.campaign.video":("site.footer.background","homepage-campaign/video/{publicId}","video",{"publicId":"[0-9]{9}"}),
            "dashboard.homepage-campaign.index":("dashboard.footer-background.index","dashboard/appearance/homepage-campaign","index",{}),
            "dashboard.homepage-campaign.save":("dashboard.footer-background.save","dashboard/appearance/homepage-campaign/save","save",{}),
            "dashboard.homepage-campaign.reset":("dashboard.footer-background.reset","dashboard/appearance/homepage-campaign/reset","reset",{}),
        }
        code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$routes=[];foreach($a['router']->getRoutes() as $r){$n=$r->getName();if($n!==null&&(str_contains($n,'homepage-campaign')||str_contains($n,'footer-background')||str_ends_with($n,'home.campaign.video')||str_ends_with($n,'site.footer.background'))){$w=$r->wheres;ksort($w);$routes[$n]=[(object)$w,$r->locksFor(),$r->waitsFor()];}}echo json_encode(['languages'=>\App\Http\Middleware\SetLocale::SUPPORTED,'guards'=>$routes],JSON_THROW_ON_ERROR);"""
        runtime=json.loads(php(["-r",code],"CAMPAIGN_ROUTE_CONSTRAINTS"))
        languages=runtime["languages"]
        need(isinstance(languages,list) and len(languages)==len(set(languages)) and all(isinstance(x,str) and re.fullmatch(r"[a-z]{2}(?:-[A-Za-z0-9]+)?",x) for x in languages),"LOCALIZATION_CONFIG")
        expected=dict(base_expected)
        for language in languages:
            for name,(prior,uri,action,wheres) in base_expected.items():
                expected["localized."+language+"."+name]=("localized."+language+"."+prior,language+"/"+uri,action,wheres)
        original={json.loads(x)[2]:json.loads(x) for x in old}
        names=[x[2] for x in additions]
        need(len(additions)==len(expected) and set(names)==set(expected),"CAMPAIGN_ROUTE_COUNT expected="+str(len(expected))+" actual="+str(len(additions))+" missing="+",".join(sorted(set(expected)-set(names)))+" unexpected="+",".join(sorted(str(n) for n in set(names)-set(expected))))
        for methods,uri,name,action,middleware in additions:
            prior,target,method,wheres=expected[name]
            need(prior in original and prior in runtime["guards"] and name in runtime["guards"],"CAMPAIGN_ROUTE_COUNTERPART="+name)
            previous=original[prior]
            guard=runtime["guards"][name]
            # Preserve localized prefix constraints, if present, while replacing only route-specific parameters.
            prior_constraints={k:v for k,v in runtime["guards"][prior][0].items() if k not in ("theme","device","hash")}
            need(methods==previous[0] and uri==previous[1].replace("footer-background/{theme}/{device}/{hash}.webp","homepage-campaign/video/{publicId}").replace("footer-background/{theme}/","homepage-campaign/").replace("footer-background","homepage-campaign") and action==previous[3].rsplit("@",1)[0].replace("FooterBackgroundController","HomepageCampaignController")+"@"+method and middleware==previous[4] and guard[0]==dict(prior_constraints,**wheres) and guard[1:]==runtime["guards"][prior][1:],"CAMPAIGN_ROUTE_GUARD="+name)
        out("LEGACY_ROUTES_PRESERVED=PASS; CAMPAIGN_ROUTE_NAMES=4/4_PASS")
        out("LOCALIZED_CAMPAIGN_ROUTES="+str(len(expected)-4)+"/"+str(len(expected)-4)+"_PASS; LANGUAGES="+str(len(languages)))
        out("CAMPAIGN_ROUTE_METHODS_ACTIONS_MIDDLEWARE_CONSTRAINTS=PASS")
    def render_expected():
        code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$h=app(\App\Support\HomeHeroBackground::class);$result=[];foreach(['light','dark'] as $t){$s=$h->read($t,'live');$result[$t]=['type'=>$s['type'],'preset'=>$s['preset'],'animate'=>$s['animate']?'1':'0','revision'=>$h->revision($s),'gradient'=>$h->gradient($s,$t),'effects'=>!empty($s['effects_enabled'])?'1':'0','effect-style'=>$s['effect_style']??'ambient','background'=>array_diff_key($s,array_flip(['effects_enabled','effect_style']))];}echo json_encode($result,JSON_THROW_ON_ERROR);"""
        return json.loads(php(["-r",code],"READ_ONLY_LIVE_HERO"))
    def decode_cf_email(value):
        # Cloudflare chooses a fresh XOR key. Compare the decoded address,
        # never the randomized ciphertext, and never print the address.
        if not isinstance(value,str) or not re.fullmatch(r"(?:[0-9a-fA-F]{2}){4,512}",value):
            return None
        try:
            b=bytes.fromhex(value)
            address=bytes(x^b[0] for x in b[1:]).decode("utf-8")
        except (ValueError,UnicodeError):
            return None
        if not re.fullmatch(r"[^@\s<>\x00-\x1f]+@[^@\s<>\x00-\x1f]+",address):return None
        return address
    def normalize_public_attrs(tag,attrs):
        d=dict(attrs)
        if tag=="a" and d.get("href"):
            url=urlsplit(d["href"])
            if url.path=="/cdn-cgi/l/email-protection" and not url.query and (not url.netloc or (url.scheme=="https" and url.netloc=="bambodia.com")):
                decoded=decode_cf_email(url.fragment)
                if decoded is not None:d["href"]="mailto:"+decoded
        if tag=="span" and "__cf_email__" in (d.get("class") or "").split() and "data-cfemail" in d:
            decoded=decode_cf_email(d["data-cfemail"])
            if decoded is not None:d["data-cfemail"]="decoded:"+decoded
        return sorted(d.items())
    def check_normalization():
        def encode(address,key):
            return (bytes([key])+bytes(x^key for x in address.encode())).hex()
        address="fixture@example.test"
        first="/cdn-cgi/l/email-protection#"+encode(address,13)
        second="/cdn-cgi/l/email-protection#"+encode(address,137)
        wrong="/cdn-cgi/l/email-protection#"+encode("different@example.test",137)
        def norm(href):return normalize_public_attrs("a",[("href",href),("class","support")])
        need(norm(first)==norm(second)==norm("mailto:"+address),"CF_NORMALIZATION_EQUIVALENCE")
        need(norm(wrong)!=norm(first) and norm(first)!=norm("/unrelated"),"CF_NORMALIZATION_NEGATIVE")
        need(norm("https://other.example"+first)!=norm(first),"CF_NORMALIZATION_HOST")
        need(norm("/cdn-cgi/l/email-protection#invalid")!=norm(first),"CF_NORMALIZATION_INVALID")
        need(normalize_public_attrs("a",[("href",first),("class","different")])!=norm(first),"CF_NORMALIZATION_ATTRIBUTES")
        need(normalize_public_attrs("span",[("class","__cf_email__"),("data-cfemail",encode(address,13))])==normalize_public_attrs("span",[("class","__cf_email__"),("data-cfemail",encode(address,137))]),"CF_NORMALIZATION_SPAN")
        out("PUBLIC_EMAIL_NORMALIZATION_SELF_TEST=PASS")
    check_normalization()
    class FooterParser(HTMLParser):
        def __init__(self,local):
            super().__init__(convert_charrefs=True);self.local=local;self.footer=[];self.inside=False;self.layers={};self.styles=[];self.raw_footer=[];self.sections={};self.section=None;self.depth=0
        def handle_starttag(self,tag,attrs):
            a=dict(attrs);classes=(a.get("class") or "").split()
            if tag=="link":self.styles.append(a.get("href",""))
            if tag=="div" and "hb-public" in classes:
                for t in ("light","dark"):
                    if "hb-"+t in classes:self.layers.setdefault(t,[]).append(a)
            if tag=="section" and a.get("id") in ("bambodia-advantage","bambodia-join"):
                self.section=a["id"];self.sections[self.section]=[];self.depth=0
            if self.section:
                if tag=="section":self.depth+=1
                self.sections[self.section].append(("start",tag,sorted(attrs) if self.local else normalize_public_attrs(tag,attrs)))
            if tag=="footer" and "site-footer" in classes:self.inside=True
            if self.inside:
                self.raw_footer.append(("start",tag,sorted(attrs)))
                self.footer.append(("start",tag,sorted(attrs) if self.local else normalize_public_attrs(tag,attrs)))
        def handle_endtag(self,tag):
            if self.inside:
                self.footer.append(("end",tag));self.raw_footer.append(("end",tag))
            if tag=="footer":self.inside=False
            if self.section:
                self.sections[self.section].append(("end",tag))
                if tag=="section":
                    self.depth-=1
                    if self.depth==0:self.section=None
        def handle_data(self,data):
            if self.inside and data.strip():
                token=("text"," ".join(data.split()));self.footer.append(token);self.raw_footer.append(token)
            if self.section and data.strip():self.sections[self.section].append(("text"," ".join(data.split())))
    def capture(local):
        ok,body=get("/",local);parser=FooterParser(local)
        if ok:parser.feed(body.decode("utf-8",errors="replace"))
        return ok,parser,body
    def render_checks(ok,p,body,local,upgraded):
        return {
            "HTTP":ok,
            "FOOTER":p.footer==baseline_footer[local],
            "HERO":p.layers==baseline_layers[local],
            "FOOTER_STYLESHEET":any("footer-background.css?v=1" in h for h in p.styles),
            "LEGACY_SECTIONS":p.sections==baseline_sections[local],
            "NO_CAMPAIGN":b'id="bambodia-campaign"' not in body and b"homepage-campaign.js" not in body and b"homepage-campaign.css" not in body,
        }
    def diagnostic(p,local,checks):
        out("RENDER_CHECKS="+("ORIGIN" if local else "PUBLIC")+"; "+",".join(k+"="+("PASS" if v else "FAIL") for k,v in checks.items()))
        if not checks["FOOTER"]:
            old=baseline_footer[local];new=p.footer
            out("FOOTER_TOKEN_COUNTS="+str(len(old))+"/"+str(len(new)))
            for idx,(a,b) in enumerate(zip(old,new)):
                if a==b:continue
                # Attribute names and token categories only; no URL, text,
                # email, cookies, credentials or raw response are disclosed.
                detail="index="+str(idx)+" before="+a[0]+" after="+b[0]
                if a[0]==b[0]=="start":
                    detail+=" tags="+a[1]+"/"+b[1]
                    aa=dict(a[2]);bb=dict(b[2]);detail+=" attributes="+",".join(sorted(k for k in set(aa)|set(bb) if aa.get(k)!=bb.get(k)))
                out("FIRST_FOOTER_DIFFERENCE="+detail);break
        if not checks["HERO"]:
            out("HERO_LAYER_COUNTS="+str(len(baseline_layers[local]))+"/"+str(len(p.layers)))
            for theme in sorted(set(baseline_layers[local])|set(p.layers)):
                a=baseline_layers[local].get(theme,[]);b=p.layers.get(theme,[])
                if len(a)!=len(b):out("HERO_LAYER_COUNT_DIFFERENCE="+theme);continue
                for aa,bb in zip(a,b):
                    keys=sorted(k for k in set(aa)|set(bb) if aa.get(k)!=bb.get(k))
                    if keys:out("HERO_ATTRIBUTE_DIFFERENCE="+theme+":"+",".join(keys))
    def verify_render():
        need(render_expected()==baseline_render,"HERO_SETTINGS_DRIFT")
        code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();$c=app(\App\Support\HomepageCampaign::class);$d=$c->defaults();$media=[];$eligible=$c->orderedAssets($d['video_ids'])->keyBy('public_id');foreach($d['video_ids'] as $id){$asset=$eligible->get($id);$available=false;if($asset){try{$available=\Illuminate\Support\Facades\Storage::disk($asset->storage_disk?:'local')->exists($asset->storage_path);}catch(\Throwable){}}$media[]=['id'=>$id,'eligible'=>(bool)$asset,'available'=>$available];}echo json_encode(['unpublished'=>$c->live()===null&&$c->published()===null,'ids'=>$d['video_ids'],'layout'=>$d['layout'],'light'=>$d['light_palette'],'dark'=>$d['dark_palette'],'player'=>$d['player'],'flags'=>[$d['autoplay'],$d['continuous'],$d['repeat'],$d['muted']],'media'=>$media],JSON_THROW_ON_ERROR);"""
        result=json.loads(php(["-r",code],"READ_ONLY_CAMPAIGN_DEFAULTS"))
        ids=["135677558","229852800"]
        need(all(result.get(k)==v for k,v in {"unpublished":True,"ids":ids,"layout":"split","light":"pearl","dark":"midnight","player":"bambo","flags":[True,True,True,True]}.items()),"CAMPAIGN_DEFAULTS_OR_PUBLICATION_DRIFT")
        need([m["id"] for m in result["media"]]==ids,"MEDIA_IDENTITY")
        for item in result["media"]:
            out("CAMPAIGN_MEDIA="+item["id"]+"; ELIGIBLE="+("PASS" if item["eligible"] else "FAIL")+"; STORAGE="+("PASS" if item["available"] else "UNAVAILABLE"))
        # Installation alone is safe even if a default media record is ineligible.
        # Save Live enforces eligibility, rights confirmation and storage existence.
        out("CAMPAIGN_MEDIA_READINESS="+("2/2_PASS" if all(x["eligible"] and x["available"] for x in result["media"]) else "REVIEW_BEFORE_SAVE_LIVE"))
        for local in (True,False):
            passed=False
            for i in range(6):
                ok,p,body=capture(local)
                checks=render_checks(ok,p,body,local,True)
                if all(checks.values()):passed=True;break
                if i<5:time.sleep(2)
            if not passed:diagnostic(p,local,checks)
            need(passed,"LEGACY_RENDER_DRIFT="+("ORIGIN" if local else "PUBLIC"))
            for id in ids:
                ok,_=get("/homepage-campaign/video/"+id,local,404)
                need(ok,"UNPUBLISHED_MEDIA_ACCESS="+("ORIGIN" if local else "PUBLIC")+"; ID="+id)
            out(("ORIGIN" if local else "PUBLIC")+"_LEGACY_SECTIONS_HERO_FOOTER_AND_PRIVATE_MEDIA=PASS")
        out("CAMPAIGN_UNPUBLISHED=PASS")
    home_smoke("BASELINE");preserve()
    baseline_render=render_expected()
    baseline_footer={};baseline_layers={};baseline_sections={}
    for local in (True,False):
        ok,p,body=capture(local)
        need(ok and p.footer and len(p.layers)==2 and set(p.sections)=={"bambodia-advantage","bambodia-join"} and any("footer-two-tone-themes.css" in x for x in p.styles) and b'id="bambodia-campaign"' not in body,"LEGACY_HOMEPAGE_BASELINE")
        baseline_footer[local]=p.footer;baseline_layers[local]=p.layers;baseline_sections[local]=p.sections
        raw=p.raw_footer
        for sample in range(2):
            ok,p,body=capture(local)
            checks=render_checks(ok,p,body,local,False)
            if not all(checks.values()):diagnostic(p,local,checks)
            need(all(checks.values()),"UNSTABLE_PREINSTALL_RENDER="+("ORIGIN" if local else "PUBLIC"))
            if not local and raw!=p.raw_footer:out("PUBLIC_RAW_FOOTER_VARIATION_CANONICAL_MATCH=PASS")
        out(("ORIGIN" if local else "PUBLIC")+"_BASELINE_STABILITY=3/3_PASS")
    out("LEGACY_HOMEPAGE_BASELINE=ORIGIN_AND_PUBLIC_PASS")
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
        out("TARGETED_PHP_VALIDATION=3/3_PASS")
        # Validate the four changed Blade templates through the runtime compiler.
        for p,_,_ in ROWS:
            if not p.endswith(".blade.php"):continue
            code=r"""require 'vendor/autoload.php';$a=require 'bootstrap/app.php';$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();echo app('blade.compiler')->compileString(file_get_contents($argv[1]));"""
            compiled=php(["-r",code,str(site/p)],"TARGETED_BLADE_COMPILE="+p)
            lint=subprocess.run([m["PHP"],"-n","-l"],input=compiled,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30)
            need(lint.returncode==0,"TARGETED_BLADE_LINT="+p)
        out("TARGETED_BLADE_VALIDATION=4/4_PASS")
        php(["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        route_check();asset_smoke();verify_render();home_smoke("UPGRADED");preserve()
        need(all(read(site/p)==stage[p] for p,_,_ in ROWS),"FINAL_FINGERPRINT")
        (work/"accepted.json").write_text(json.dumps({"status":"PASS","candidate":CANDIDATE,"files":9,"migrations":0,"social_provider_requests":0},indent=2)+"\n")
        out("PRODUCTION_FILES=9/9_PASS")
        out("HERO_FOOTER_PLAYER_SETTINGS_AND_EXISTING_ROUTES_PRESERVED=PASS")
        out("ENV_CHANGES=NONE; DATABASE_MIGRATIONS=NONE; SOCIAL_PROVIDER_REQUESTS=NONE")
        out("UI03_DEPLOYMENT=PASS")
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
        out("RECOVERY_FILES="+str(restored)+"/9"+("_PASS" if restored==9 else "_REVIEW_REQUIRED"))
        out("SOURCE_RECOVERY_ATTEMPTED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("UI03_BLOCKED="+str(e));sys.exit(1)
    except FileNotFoundError as e:out("UI03_BLOCKED=FileNotFoundError; MISSING_PATH="+str(e.filename));sys.exit(1)
    except Exception as e:out("UI03_BLOCKED="+type(e).__name__);sys.exit(1)
