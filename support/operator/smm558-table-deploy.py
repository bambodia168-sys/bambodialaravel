#!/usr/bin/env python3
"""SMM.5.5.8 — pinned three-file table deployment; no database/configuration writes."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request

REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="033c00b30c332f514771b3449a4e54018c6e653c"
PREMIUM="6bf150d223b804fe9d117d479fff63a2b31f18b3"
MERGED="8221f05b6427a13da8dc15f1cf15b3cb5fb9be9c"
PREMIUM_PINS={"public/js/social-media-short-links.js":"eaa7f77b557ff261a4b84704bf672180ef33755c","resources/views/dashboard/social-media/short-links.blade.php":"76e9b31923f6a71696c36bf4f298b74d92a0529e"}
RELEASE="d98310ad418ee4872c411f5b3b1dfb22456df7f9"
COMPOSER="6140f16216f4cab211d1a39fdcf95303a38ef81a"
COMPOSER_PINS={"public/js/social-media-composer.js":"62599bc39c8a4f851b0b1d24120e84cb15b87ea1","resources/views/dashboard/social-media/form.blade.php":"d309b85391fac3c326f305b3a52db5aeab2d495b"}
SHARED_PINS={"resources/views/layouts/workspace.blade.php":"e369935cfd94b752d376cdbf99e041697f8d8b2f","routes/web.php":"11660c7bffdddf0f1ae9955cf275654a620902cc"}
BASE="4e2bd858d7d72eff74273f0a95f1de28ad325333"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
FLAGS=["SOCIAL_MEDIA_MANAGER_ENABLED","SOCIAL_MEDIA_OAUTH_ENABLED","SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED","SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED","SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED","SOCIAL_MEDIA_LINKEDIN_MEMBER_PUBLISHING_ENABLED","SOCIAL_MEDIA_LINKEDIN_MEMBER_VIDEO_ENABLED","SHORT_LINK_CREATION_ENABLED","SHORT_LINK_REDIRECT_ENABLED","SHORT_LINK_EXTERNAL_HOSTS"]
ROWS=[{"path":"app/Http/Controllers/Dashboard/ShortLinkManagerController.php","base":"aba0bc37f383567780ea96d17aebd46582fe427f","candidate":"f26c048bf8f9ef94c0dc4edf2cb3d9bd6696b196"},{"path":"public/js/social-media-short-links.js","base":"eaa7f77b557ff261a4b84704bf672180ef33755c","candidate":"23a3af6f9d40eedbcc958c2715c4cac36b01d1b6"},{"path":"resources/views/dashboard/social-media/short-links.blade.php","base":"76e9b31923f6a71696c36bf4f298b74d92a0529e","candidate":"071a40a4eb4fc0f52f80f81b382c0563e5a00cf8"}]
MIGRATION_NAME='2026_12_06_160000_add_social_media_token_expiry_verification'
CI_HEAD=CANDIDATE
CI_RUN=48036840728
TABLES=["social_media_pages","social_media_posts","social_media_attachments","social_media_publications"]
MCP="app/Http/Controllers/Api/BambodiaMcpController.php"
MCP_BLOB="15271472a445485626c7803dc4984afe357e74e7"
class Block(Exception): pass
def need(ok,code):
    if not ok: raise Block(code)
def blob(b): return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def sha(b): return hashlib.sha256(b).hexdigest()
def out(s): print(s,flush=True)
def command(args,label,timeout=90,cwd=None):
    try:
        p=subprocess.run(args,cwd=cwd,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
    except FileNotFoundError:
        raise Block("COMMAND_OR_CWD_NOT_FOUND="+label+" executable="+str(args[0])) from None
    need(p.returncode==0,label+" exit="+str(p.returncode))
    return p.stdout
def safe_dir(p):
    for d in [p,*p.parents]:
        try:s=d.lstat()
        except FileNotFoundError:raise Block("REQUIRED_DIRECTORY_MISSING="+str(d)) from None
        need(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"UNSAFE_DIRECTORY="+str(d))
def safe_file(p):
    safe_dir(p.parent)
    try:s=p.lstat()
    except FileNotFoundError:raise Block("REQUIRED_FILE_MISSING="+str(p)) from None
    need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and not os.listxattr(p,follow_symlinks=False),"UNSAFE_FILE="+str(p))
    return s
def get(p):
    safe_file(p)
    return p.read_bytes()
def fetch(ref,path,pin):
    url="https://raw.githubusercontent.com/"+REPO+"/"+ref+"/"+path
    with urllib.request.urlopen(url,timeout=30) as r: data=r.read(4*1024*1024+1)
    need(len(data)<=4*1024*1024 and blob(data)==pin,"SOURCE_PIN="+path)
    return data
def syncdir(p):
    fd=os.open(p,os.O_RDONLY|os.O_DIRECTORY)
    try: os.fsync(fd)
    finally: os.close(fd)
def write(p,data,meta=None):
    safe_dir(p.parent)
    if os.path.lexists(p): safe_file(p)
    fd,tmp=tempfile.mkstemp(prefix=".smm-preview-",dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            if meta: os.fchown(f.fileno(),meta.st_uid,meta.st_gid);os.fchmod(f.fileno(),stat.S_IMODE(meta.st_mode))
            else: os.fchown(f.fileno(),0,0);os.fchmod(f.fileno(),0o644)
            f.write(data);f.flush();os.fsync(f.fileno())
        os.replace(tmp,p);syncdir(p.parent)
    finally:
        if os.path.lexists(tmp): os.unlink(tmp)
def runphp(args,label,timeout=120):
    return command(["runuser","-u",ACTOR,"--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",PHP,"-d","display_errors=0","-d","log_errors=0",*args],label,timeout,SITE)
PHP_STATE=r'''
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$schema=\Illuminate\Support\Facades\Schema::class;
$db=\Illuminate\Support\Facades\DB::class;
if($db::getDriverName()!=='mysql')exit(41);
$identity=$db::selectOne('SELECT DATABASE() AS db, @@hostname AS host, @@port AS port');
$tables=['social_media_pages','social_media_posts','social_media_attachments','social_media_publications'];
$present=[];$counts=[];
foreach($tables as $t){if($schema::hasTable($t)){$present[]=$t;$counts[$t]=$db::table($t)->count();}}
$migrations=$db::table('migrations')->whereIn('migration',['2026_12_03_230000_create_social_media_manager_tables','2026_12_04_080000_add_social_media_publication_mode'])->orderBy('migration')->pluck('migration')->all();
$routes=$app['router']->getRoutes();
$names=['overview','create','posts','pages','store','show','update','duplicate','destroy','preview','media.index','media.store','media.preview','media.destroy','connect','callback','select-pages','save-pages','disconnect','confirm','reschedule','cancel','check'];
$names[]='listings';$names[]='listings.search';
$missing=[];foreach($names as $n){if(!$routes->getByName('dashboard.social-media.'.$n))$missing[]=$n;}
$memberRoutes=true;
foreach(['connect','callback'] as $n){
    $route=$routes->getByName('dashboard.social-media.'.$n);
    $constraint=$route?->wheres['provider']??'';
    foreach(['facebook','linkedin','linkedin_member'] as $provider){
        if(!preg_match('~^(?:'.$constraint.')$~D',$provider))$memberRoutes=false;
    }
    if(preg_match('~^(?:'.$constraint.')$~D','unexpected_provider'))$memberRoutes=false;
}
$memberModel=defined(\App\Models\SocialMediaPage::class.'::MEMBER_PROVIDER')&&constant(\App\Models\SocialMediaPage::class.'::MEMBER_PROVIDER')==='linkedin_member';

$pageColumns=['id','connected_by','provider','provider_page_id','name','access_token','refresh_token','expires_at','verified_at','disconnected_at','created_at','updated_at'];
$pageFingerprint=hash('sha256',json_encode($db::table('social_media_pages')->orderBy('id')->get(),JSON_THROW_ON_ERROR));
$records=[];foreach(['social_media_posts','social_media_attachments','social_media_publications'] as $t){$records[$t]=hash('sha256',json_encode($db::table($t)->orderBy('id')->get(),JSON_THROW_ON_ERROR));}
$expiry=$schema::hasColumn('social_media_pages','token_expiry_verified');
$column=$expiry?$db::selectOne("SELECT DATA_TYPE AS data_type, IS_NULLABLE AS nullable, COLUMN_DEFAULT AS default_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='social_media_pages' AND COLUMN_NAME='token_expiry_verified'"):null;
$expiryValid=$expiry&&$column&&$column->data_type==='tinyint'&&$column->nullable==='NO'&&(string)$column->default_value==='0';
$allMigrations=$db::table('migrations')->orderBy('id')->get(['migration','batch'])->all();
$pending=$db::table('social_media_publications')->whereIn('status',['scheduled','processing','publishing'])->count();
$pendingPosts=$db::table('social_media_posts')->whereIn('status',['scheduled','processing','publishing'])->count();
echo json_encode(['page_fingerprint'=>$pageFingerprint,'records'=>$records,'expiry_column'=>$expiry,'expiry_valid'=>$expiryValid,'expiry_true_count'=>$expiry?$db::table('social_media_pages')->where('token_expiry_verified',true)->count():0,'all_migrations'=>$allMigrations,'pending'=>$pending,'pending_posts'=>$pendingPosts,'member_video_enabled'=>config('social_media.linkedin_member_video_enabled',false),'member_enabled'=>config('social_media.linkedin_member_publishing_enabled',false),'member_connections'=>$db::table('social_media_pages')->where('provider','linkedin_member')->whereNotNull('verified_at')->whereNull('disconnected_at')->whereNotNull('access_token')->where('expires_at','>',now())->count(),'url'=>config('app.url'),'db'=>hash('sha256',json_encode($identity)),'tables'=>$present,'counts'=>$counts,'migrations'=>$migrations,'mode'=>$schema::hasTable('social_media_publications')&&$schema::hasColumn('social_media_publications','mode'),'flags'=>array_map(fn($k)=>config('social_media.'.$k),['enabled','oauth_enabled','live_publishing_enabled','scheduled_publishing_enabled','video_enabled']),'mcp'=>config('mcp_operational_read.enabled'),'missing'=>$missing,'member_routes'=>$memberRoutes,'member_model'=>$memberModel],JSON_THROW_ON_ERROR);
'''
def state():
    return json.loads(runphp(["-r",PHP_STATE],"LOCAL_RUNTIME_CHECK"))
def health():
    result=command(["curl","--silent","--show-error","--noproxy","*","--resolve","bambodia.com:443:127.0.0.1","--connect-timeout","5","--max-time","15","--output","/dev/null","--write-out","%{http_code}","https://bambodia.com/up"],"LOCAL_HTTPS_HEALTH",timeout=20)
    need(result.strip()==b"200","LOCAL_HTTPS_HEALTH_FAILED")
def ci_gate():
    def api(path):
        req=urllib.request.Request("https://api.github.com/repos/"+REPO+path,headers={"Accept":"application/vnd.github+json","User-Agent":"bambodia-smm556"})
        with urllib.request.urlopen(req,timeout=30) as r: raw=r.read(2*1024*1024+1)
        need(len(raw)<=2*1024*1024,"GITHUB_RESPONSE_LIMIT")
        return json.loads(raw)
    pr=api("/pulls/217")
    need(pr.get("state")=="closed" and pr.get("merged") is True and pr.get("merge_commit_sha")==MERGED and pr.get("head",{}).get("sha")=="5a195d14c76f6aea63c535d641afa72e3e4a937c","MERGED_BASELINE_DRIFT")
    r=api("/actions/runs/"+str(CI_RUN))
    need(r.get("head_sha")==CANDIDATE and r.get("event")=="push" and r.get("status")=="completed" and r.get("conclusion")=="success" and r.get("name")=="SMM.5.5.8 Premium Short Links Table Acceptance","TARGETED_CI_GATE")
    out("TARGETED_CI=PASS; EXISTING_PR217_MERGED_BASELINE=PASS")
    composer=api("/actions/runs/48000476716")
    need(composer.get("head_sha")==COMPOSER and composer.get("status")=="completed" and composer.get("conclusion")=="success","COMPOSER_CI_GATE")
    premium=api("/actions/runs/47970762901")
    need(premium.get("head_sha")==PREMIUM and premium.get("status")=="completed" and premium.get("conclusion")=="success","PREMIUM_CI_GATE")
    out("PREVIOUS_PREMIUM_UI_AND_COMPOSER_CI_REUSED=PASS")

def runtime():
    need(os.geteuid()==0,"ROOT_REQUIRED")
    safe_dir(SITE)
    need(SITE.resolve()==SITE and (SITE/"artisan").is_file() and (SITE/"vendor/autoload.php").is_file(),"RUNTIME_PATH")
    u=pwd.getpwnam(ACTOR);need((u.pw_uid,u.pw_gid)==(62000,62000),"RUNTIME_IDENTITY")
    for unit in ("bambodia-php-fpm.service","bambodia-http-gateway.service"):
        need(command(["systemctl","is-active",unit],"SERVICE").strip()==b"active","SERVICE_INACTIVE="+unit)
    gw=get(pathlib.Path("/etc/bambodia/http-gateway.conf"))
    need(re.search(rb"(?m)^\s*fastcgi_param\s+SCRIPT_FILENAME\s+/www/wwwroot/bambodia-staging-qa/public/index\.php\s*;",gw) is not None,"GATEWAY_PATH_UNCONFIRMED")
    # Verify running gateway command line is the accepted configuration.
    for unit,conf in [("bambodia-http-gateway.service","/etc/bambodia/http-gateway.conf"),("bambodia-php-fpm.service","/etc/bambodia/php-fpm.conf")]:
        pid=int(command(["systemctl","show","-p","MainPID","--value",unit],"PID").strip())
        need(pid>1 and conf.encode() in pathlib.Path("/proc",str(pid),"cmdline").read_bytes(),"RUNNING_CONFIG_UNCONFIRMED="+unit)
        if "php-fpm" in unit:
            data=get(pathlib.Path(conf))
            need(not any(x.encode() in data for x in FLAGS),"FPM_FLAG_OVERRIDE")
            for proc in [str(pid)]+pathlib.Path("/proc",str(pid),"task",str(pid),"children").read_text().split():
                try: env=pathlib.Path("/proc",proc,"environ").read_bytes().split(b"\0")
                except FileNotFoundError: continue
                need(not any(v.startswith(k.encode()+b"=") for v in env for k in FLAGS),"FPM_FLAG_OVERRIDE")
    need(not os.path.lexists(SITE/"bootstrap/cache/config.php") and not list((SITE/"bootstrap/cache").glob("routes*.php")),"CONFIG_OR_ROUTE_CACHE_PRESENT")
    need(blob(get(SITE/MCP))==MCP_BLOB,"ACCEPTED_MCP_CONTROLLER_DRIFT")
    out("RUNTIME_TARGET_AND_MCP_CONTROLLER=PASS")
def compile_blade(name,data,work):
    # No dependence on register_argc_argv or a relative source filename.
    # Python already verified each live regular file and its pinned bytes.
    # The compiler operates on candidate strings, not the on-disk template.
    # Give it the explicit, verified absolute path rather than asking the
    # bootstrapped CLI application to locate the file via base_path().
    need(any(r["path"]==name for r in ROWS) and name.endswith(".blade.php"),"BLADE_MANIFEST_PATH")
    live=SITE/name
    if live.exists():
        safe_file(live)
        command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(live)],"BLADE_OS_READ_PERMISSION="+name)
    else:safe_dir(live.parent)
    php=r'''$stage='bootstrap';
try {
    require 'vendor/autoload.php';
    $a=require 'bootstrap/app.php';
    $a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $stage='input';
    $input=json_decode(file_get_contents('php://stdin'),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($input)||!isset($input['path'],$input['absolute_path'],$input['source'])||!is_string($input['source'])||!is_string($input['path'])||!preg_match('~\Aresources/views/(?:dashboard/social-media/[a-z-]+|layouts/workspace)\.blade\.php\z~D',$input['path']))throw new \RuntimeException('Invalid pinned template payload');
    $path=$input['absolute_path'];
    if($path!=='/www/wwwroot/bambodia-staging-qa/'.$input['path'])throw new \RuntimeException('Invalid compiler context path');
    // compileString does not read the source file. The root-side manifest
    // and runtime-actor OS permission checks establish its real identity.
    $pathProbe=['base_matches'=>$a->basePath()==='/www/wwwroot/bambodia-staging-qa','php_is_file'=>@is_file($path),'php_readable'=>@is_readable($path)];
    $stage='compiler';
    $compiler=$a->make('blade.compiler');
    $compiler->setPath($path);
    $stage='compile';
    $compiled=$compiler->compileString($input['source']);
    $stage='output';
    echo json_encode(['ok'=>true,'compiled'=>base64_encode($compiled),'path_probe'=>$pathProbe],JSON_THROW_ON_ERROR);
} catch (\Throwable $e) {
    echo json_encode(['ok'=>false,'stage'=>$stage,'class'=>get_class($e)],JSON_THROW_ON_ERROR);
    exit(42);
}'''
    import base64
    payload=json.dumps({"path":name,"absolute_path":str(live),"source":data.decode("utf-8")}).encode()
    result=subprocess.run(["runuser","-u",ACTOR,"--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",PHP,"-d","display_errors=0","-r",php],cwd=SITE,input=payload,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    log=work/("blade-"+pathlib.Path(name).name+".diagnostic")
    log.write_bytes(result.stderr+b"\n"+(result.stdout if result.returncode else b""))
    try: report=json.loads(result.stdout)
    except (ValueError,UnicodeError): raise Block("BLADE_DIAGNOSTIC="+name+" exit="+str(result.returncode))
    if result.returncode or report.get("ok") is not True:
        stage=report.get("stage","unknown")
        cls=report.get("class","unknown")
        need(False,"BLADE_DIAGNOSTIC="+name+" stage="+re.sub(r"[^A-Za-z0-9_-]","",str(stage))+" class="+re.sub(r"[^A-Za-z0-9_\\]","",str(cls))+" exit="+str(result.returncode))
    compiled=base64.b64decode(report["compiled"],validate=True)
    need(bool(compiled),"EMPTY_BLADE_COMPILATION="+name)
    tmp=work/"compiled.php";tmp.write_bytes(compiled)
    command([PHP,"-n","-l",str(tmp)],"BLADE_SYNTAX="+name)
    probe=report.get("path_probe",{})
    need(set(probe)=={"base_matches","php_is_file","php_readable"} and all(isinstance(v,bool) for v in probe.values()),"BLADE_PATH_PROBE_INVALID="+name)
    out("BLADE_PATH_PROBE "+name+" "+json.dumps(probe,sort_keys=True,separators=(",",":")))
    if not probe["base_matches"] or (live.exists() and (not probe["php_is_file"] or not probe["php_readable"])):
        raise Block("PHP_TEMPLATE_PATH_REVIEW="+name)
    out("BLADE_TEMPLATE=PASS "+name)



def short_state():
    php=r'''
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$schema=\Illuminate\Support\Facades\Schema::class;
if(!$schema::hasTable('short_links')||!$schema::hasColumn('social_media_posts','publishing_body')||!$schema::hasColumn('social_media_posts','shorten_urls'))exit(51);
$links=$db::table('short_links')->orderBy('id')->get();
$identity=$links->map(function($r){$a=(array)$r;unset($a['click_count'],$a['updated_at']);return $a;});
$counts=$links->pluck('click_count','id');
$post6=$db::table('social_media_posts')->where('id',6)->first();
$post5=$db::table('social_media_posts')->where('id',5)->exists();
$migrations=$db::table('migrations')->whereIn('migration',['2026_12_07_180000_create_short_links_table','2026_12_07_190000_add_shortened_content_to_social_media_posts'])->count();
if(!$post5||(int)$migrations!==2)exit(52);
echo json_encode(['post5_exists'=>$post5,'short_migrations'=>$migrations,'video_max_kb'=>config('social_media.video_max_kb'),'flags'=>[config('short_links.creation_enabled'),config('short_links.redirect_enabled')],'hosts'=>config('short_links.external_hosts',[]),'links'=>hash('sha256',json_encode($identity,JSON_THROW_ON_ERROR)),'counts'=>$counts,'post6_exists'=>$post6!==null,'post6_saved_shortened'=>$post6!==null&&$post6->publishing_body!==null],JSON_THROW_ON_ERROR);
'''
    return json.loads(runphp(["-r",php],"SHORT_LINK_READ_ONLY_STATE"))
def compare_links(before,after):
    need({k:v for k,v in before.items() if k!="counts"}=={k:v for k,v in after.items() if k!="counts"},"SHORT_LINK_RECORD_DRIFT")
    def counts(x):
        return {str(i):int(v) for i,v in enumerate(x)} if isinstance(x,list) else {k:int(v) for k,v in x.items()}
    a,b=counts(before["counts"]),counts(after["counts"])
    need(a.keys()==b.keys() and all(b[k]>=v for k,v in a.items()),"SHORT_LINK_CLICK_COUNT_DRIFT")
def durable(p,data):
    p.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
    with p.open("xb") as f:
        f.write(data);f.flush();os.fsync(f.fileno())
    syncdir(p.parent)
def main():
    os.umask(0o077)
    parser=argparse.ArgumentParser()
    parser.add_argument("--apply",action="store_true")
    parser.add_argument("--authorize")
    args=parser.parse_args()
    need(args.apply and args.authorize=="UPDATE_THREE_SHORT_LINK_TABLE_FILES_ONLY","AUTHORIZATION_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    ci_gate();runtime();health()
    prior=pathlib.Path("/var/backups/bambodia-smm556-72dh1tk5")
    manifest=get(prior/"manifest.json")
    receipt=json.loads(manifest)
    resume=json.loads(get(prior/"smm556-resume-wz7242yd/verification.json"))
    need(resume["original_manifest_sha256"]==sha(manifest) and receipt["candidate"]=="4953dcdf1f84b3a03a6745199b08bc51aedd1fe1" and len(receipt["files"])==24 and len({r["path"] for r in receipt["files"]})==24,"ACCEPTED_RECOVERY_RECEIPT")
    changed={r["path"] for r in ROWS}
    need(changed.issubset({r["path"] for r in receipt["files"]}),"UPDATE_SCOPE")
    newer=pathlib.Path("/var/backups/bambodia-smm557a-__wtwpoe")
    newer_manifest=get(newer/"manifest.json")
    newer_receipt=json.loads(newer_manifest)
    accepted=json.loads(get(newer/"accepted.json"))
    need(accepted["candidate"]==COMPOSER and accepted["manifest_sha256"]==sha(newer_manifest) and accepted["runtime_files"]==2 and accepted["migrations_executed"]==0 and newer_receipt["candidate"]==COMPOSER,"COMPOSER_RECOVERY_RECEIPT")
    overlays={f["path"]:f for f in newer_receipt["files"]}
    need(len(newer_receipt["files"])==2 and set(overlays)==set(COMPOSER_PINS),"COMPOSER_RECOVERY_SCOPE")
    pinned=fetch(RELEASE,"support/smm55-preview-runtime.manifest","569145f80828a7fce0430b905a8241a770b84c0a").decode()
    entries=[s.split("|") for s in pinned.splitlines() if s and not s.startswith("#")]
    final_pins={e[0]:e[2] for e in entries}
    need(len(entries)==24 and len(final_pins)==24 and set(final_pins)=={f["path"] for f in receipt["files"]},"FINAL_MANIFEST_SCOPE")
    need(all(final_pins[row["path"]]==row["base"] for row in ROWS),"PREMIUM_LIVE_BASELINE_PIN")
    premium_dir=pathlib.Path("/var/backups/bambodia-smm556-premium-ui-of2w9z8d")
    premium_manifest=get(premium_dir/"manifest.json")
    premium_receipt=json.loads(premium_manifest)
    premium_accepted=json.loads(get(premium_dir/"accepted.json"))
    need(premium_accepted["candidate"]==PREMIUM and premium_accepted["manifest_sha256"]==sha(premium_manifest) and premium_accepted["runtime_files"]==2 and premium_receipt["candidate"]==PREMIUM,"PREMIUM_RECOVERY_RECEIPT")
    premium_overlay={f["path"]:f for f in premium_receipt["files"]}
    need(len(premium_receipt["files"])==2 and set(premium_overlay)==set(PREMIUM_PINS),"PREMIUM_RECOVERY_SCOPE")
    protected=dict(receipt["protected"])
    need(not set(protected)&changed,"UI_PROTECTED_SCOPE")
    for f in receipt["files"]:
        name=f["path"]
        live=get(SITE/name)
        if name in COMPOSER_PINS:
            o=overlays[name]
            need(o["base"]==f["candidate"] and o["candidate"]==COMPOSER_PINS[name] and blob(live)==COMPOSER_PINS[name] and sha(live)==o["candidate_sha256"],"COMPOSER_OVERLAY_DRIFT="+name)
            need(sha(get(newer/"original"/name))==o["original_sha256"] and blob(get(newer/"original"/name))==o["base"] and get(newer/"candidate"/name)==live,"COMPOSER_BACKUP_DRIFT="+name)
        elif name in PREMIUM_PINS:
            o=premium_overlay[name]
            need(o["base"]==f["candidate"] and o["candidate"]==PREMIUM_PINS[name] and blob(live)==PREMIUM_PINS[name] and sha(live)==o["candidate_sha256"],"PREMIUM_OVERLAY_DRIFT="+name)
            need(sha(get(premium_dir/"original"/name))==o["original_sha256"] and blob(get(premium_dir/"original"/name))==o["base"] and get(premium_dir/"candidate"/name)==live,"PREMIUM_BACKUP_DRIFT="+name)
        else:
            need(sha(live)==f["candidate_sha256"],"ACCEPTED_RUNTIME_DRIFT="+name)
            need(blob(live)==SHARED_PINS.get(name,f["candidate"]),"INSTALLED_SOURCE_PIN="+name)
            if name not in SHARED_PINS and name not in changed:
                need(blob(live)==final_pins[name],"FINAL_MANIFEST_PIN="+name)
        if name not in changed:protected[name]=sha(live)
    out("ORIGINAL_INSTALL_COMPOSER_AND_PREMIUM_UI_RECEIPTS=PASS")
    for n,h in protected.items():need(sha(get(SITE/n))==h,"PROTECTED_SOURCE_DRIFT="+n)
    for n,h in receipt["server_config"].items():need(sha(get(pathlib.Path(n)))==h,"PROTECTED_SERVER_CONFIGURATION_DRIFT")
    env=sha(get(SITE/".env"))
    before=state();links=short_state()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["mcp"] is True and before["flags"]==[True]*5 and before["member_enabled"] is True and before["member_video_enabled"] is True and before["expiry_valid"] and not before["missing"] and before["member_routes"] and before["member_model"],"EXISTING_RUNTIME_BASELINE")
    need(before["pending"]==0 and before["pending_posts"]==0,"PUBLICATIONS_IN_FLIGHT")
    need(links["flags"]==[True,True] and not links["hosts"],"SHORT_LINK_ACTIVATION_BASELINE")
    need(links["post6_exists"],"POST6_MISSING")
    out("ACCEPTED_24_FILE_RUNTIME=PASS; EXISTING_FLAGS=PASS; POST6_EXISTS=PASS")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm558-table-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    old={};new={};meta={}
    for row in ROWS:
        name=row["path"];p=SITE/name
        meta[name]=safe_file(p);old[name]=get(p)
        need(blob(old[name])==row["base"],"BASE_PIN="+name)
        new[name]=fetch(CANDIDATE,name,row["candidate"])
        durable(work/"original"/name,old[name]);durable(work/"candidate"/name,new[name])
        need(get(work/"original"/name)==old[name] and get(work/"candidate"/name)==new[name],"RECOVERY_READBACK")
        if name.endswith(".blade.php"):compile_blade(name,new[name],work)
        elif name.endswith(".php"):command([PHP,"-n","-l",str(work/"candidate"/name)],"CONTROLLER_SYNTAX")
    durable(work/"manifest.json",json.dumps({"candidate":CANDIDATE,"files":[dict(row,original_sha256=sha(old[row["path"]]),candidate_sha256=sha(new[row["path"]]),uid=meta[row["path"]].st_uid,gid=meta[row["path"]].st_gid,mode=stat.S_IMODE(meta[row["path"]].st_mode)) for row in ROWS],"env_sha256":env,"before_state":before,"short_links_state":links,"protected":protected},indent=2).encode())
    def verify_protected():
        need(sha(get(SITE/".env"))==env,"ENV_DRIFT")
        need(all(sha(get(SITE/n))==h for n,h in protected.items()),"PROTECTED_SOURCE_DRIFT")
        need(all(sha(get(pathlib.Path(n)))==h for n,h in receipt["server_config"].items()),"PROTECTED_SERVER_CONFIGURATION_DRIFT")
    verify_protected();need(state()==before,"PREINSTALL_RUNTIME_DRIFT");compare_links(links,short_state())
    installed=[]
    try:
        for row in ROWS:
            name=row["path"];p=SITE/name
            need(get(p)==old[name],"PREINSTALL_SOURCE_DRIFT="+name)
            installed.append(name);write(p,new[name],meta[name])
            command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(p)],"RUNTIME_FILE_READ="+name)
        for name in installed:
            p=SITE/name;current=safe_file(p)
            need(get(p)==new[name] and (current.st_uid,current.st_gid,stat.S_IMODE(current.st_mode))==(meta[name].st_uid,meta[name].st_gid,stat.S_IMODE(meta[name].st_mode)),"INSTALL_VERIFICATION="+name)
        verify_protected()
        runphp(["artisan","view:clear"],"PREMIUM_UI_VIEW_CLEAR")
        need(state()==before,"EXISTING_POSTS_CONNECTIONS_PUBLICATIONS_OR_RUNTIME_DRIFT")
        compare_links(links,short_state());health()
        durable(work/"accepted.json",json.dumps({"candidate":CANDIDATE,"manifest_sha256":sha(get(work/"manifest.json")),"runtime_files":3,"short_links_preserved":True,"post6_preserved":True,"migrations_executed":0},indent=2).encode())
        out("THREE_RUNTIME_FILES_UPDATED=PASS")
        out("EXISTING_POSTS_ATTACHMENTS_PUBLICATIONS_AND_CREDENTIALS_UNCHANGED=PASS")
        out("SHORT_LINK_DESTINATIONS_CODES_AND_AVAILABILITY_PRESERVED=PASS")
        out("POST6_PRESERVED=PASS; VIDEO_FLAGS_SCHEDULER_MCP_UNCHANGED=PASS")
        out("POST5_PRESERVED=PASS; NEWER_COMPOSER_PRESERVED=PASS; BOTH_SHORT_LINK_FLAGS_UNCHANGED=PASS")
        out("LOCAL_HTTPS_HEALTH=PASS; SMM558_TABLE_DEPLOYMENT=PASS")
        out("NO_DATABASE_WRITES_BY_OPERATOR; NO_MIGRATIONS; NO_PROVIDER_OR_PUBLICATION_REQUESTS")
        out("MANUAL_AUTHENTICATED_BROWSER_ACCEPTANCE=PENDING")
    except BaseException:
        try:
            for name in reversed(installed):
                p=SITE/name;live=get(p)
                if live==old[name]:continue
                need(live==new[name],"ROLLBACK_SOURCE_DRIFT="+name)
                write(p,old[name],meta[name])
            need(all(get(SITE/n)==v for n,v in old.items()),"ROLLBACK_VERIFY")
            runphp(["artisan","view:clear"],"ROLLBACK_VIEW_CLEAR")
            out("THREE_FILE_ROLLBACK=PASS")
        except BaseException:out("RECOVERY_REVIEW_REQUIRED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM558_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("SMM558_BLOCKED="+type(e).__name__);raise SystemExit(1)
