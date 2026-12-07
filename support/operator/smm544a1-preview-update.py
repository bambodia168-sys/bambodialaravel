#!/usr/bin/env python3
"""SMM.5.4.4A.1 four-file video eligibility correction; preserve active video flags and draft 5."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request

REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="4e2bd858d7d72eff74273f0a95f1de28ad325333"
BASE="3db6e3c23460bffc9dd13a36bcf84c59a596f8c7"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
FLAGS=["SOCIAL_MEDIA_MANAGER_ENABLED","SOCIAL_MEDIA_OAUTH_ENABLED","SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED","SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED","SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED","SOCIAL_MEDIA_LINKEDIN_MEMBER_PUBLISHING_ENABLED","SOCIAL_MEDIA_LINKEDIN_MEMBER_VIDEO_ENABLED"]
ROWS=json.loads(r'''[{"path":"app/Support/SocialMedia/PublicationBatch.php","base":"93a6edea7a32dfa35868b2190570786b5e2cbd5b","candidate":"d23b4cd92f3d327213a08fb387e921f4622c3843"},{"path":"app/Support/SocialMedia/VideoPublisher.php","base":"dad43b545de4553a3ad2433a0f0ab33b5b2bdb54","candidate":"20a4dd042b8a9456dd287c6fa618ab539b0c8abf"},{"path":"resources/views/dashboard/social-media/preview.blade.php","base":"3e25b29f9e7c36194edb4542117908352eff9ff7","candidate":"fb762f9daf43eb8c99d673c48c40265d51719e4a"},{"path":"resources/views/dashboard/social-media/pages.blade.php","base":"fb5ed9ebfe5568c62c028232c7cde4f10a25a604","candidate":"e8fd7db7f8ba81fcd6bc0d8a660aed58f110a216"}]''')
MIGRATION_NAME='2026_12_06_160000_add_social_media_token_expiry_verification'
CI_RUNS=[47841074614,47841074455,47841074446,47841074719,47841074495]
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
    p=subprocess.run(args,cwd=cwd,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
    need(p.returncode==0,label+" exit="+str(p.returncode))
    return p.stdout
def safe_dir(p):
    for d in [p,*p.parents]:
        s=d.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"UNSAFE_DIRECTORY="+str(d))
def safe_file(p):
    safe_dir(p.parent)
    s=p.lstat()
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
    return command(["runuser","-u",ACTOR,"--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",PHP,"-d","display_errors=0",*args],label,timeout,SITE)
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
    # Revalidate exact successful Actions records without running new CI.
    def api(path):
        request=urllib.request.Request("https://api.github.com/repos/"+REPO+path,
            headers={"Accept":"application/vnd.github+json","User-Agent":"bambodia-smm44-preview"})
        with urllib.request.urlopen(request,timeout=30) as response:
            raw=response.read(2*1024*1024+1)
        need(len(raw)<=2*1024*1024,"GITHUB_RESPONSE_LIMIT")
        return json.loads(raw)
    pr=api("/pulls/217")
    need(pr.get("state")=="open" and pr.get("draft") is True and pr.get("merged") is False and pr.get("head",{}).get("sha")==CANDIDATE,"PR_HEAD_OR_STATE_DRIFT")
    names=set()
    for run_id in CI_RUNS:
        run=api("/actions/runs/"+str(run_id))
        need(run.get("id")==run_id and run.get("head_sha")==CANDIDATE and run.get("event")=="pull_request" and run.get("status")=="completed" and run.get("conclusion")=="success","CI_GATE="+str(run_id))
        names.add(run.get("name"))
    need(names=={"Bambodia Quality","Bambodia MySQL Installer Acceptance","Bambodia Operational Acceptance","Bambodia Isolated Authenticated Journeys","Bambodia Browser Emulation Acceptance"},"CI_WORKFLOW_SET")
    out("CI_5_OF_5=PASS; PR217_DRAFT_UNMERGED=PASS")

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

def draft5():
    code=PHP_STATE.split("$schema=",1)[0]+r'''
$post=\App\Models\SocialMediaPost::findOrFail(5);
$items=$post->attachments()->get();
$item=$items->count()===1?$items->first():null;
$pages=\App\Models\SocialMediaPage::connected()->whereIn('id',$post->page_ids??[])->get();
$member=$pages->firstWhere('provider','linkedin_member');
$batch=app(\App\Support\SocialMedia\PublicationBatch::class);
if($post->status!=='draft'||$post->publications()->exists()||!$item||$item->mime!=='video/mp4'||(int)$item->bytes!==38503831||!$member||$pages->count()!==2||!$pages->contains('provider','facebook')||!$member->expires_at?->isFuture())exit(55);
$file=\Illuminate\Support\Facades\Storage::disk('local')->path($item->path);
if($item->disk!=='local'||!preg_match('~^social-media/snapshots/[a-f0-9-]{36}$~D',$item->path)||!is_file($file)||is_link($file)||filesize($file)!==(int)$item->bytes||!hash_equals($item->sha256,hash_file('sha256',$file)))exit(56);
echo json_encode(['fingerprint'=>$batch->fingerprint($post),'eligible'=>$batch->memberAllowed($post,$member,(int)$member->connected_by,'now'),'limit'=>method_exists($batch,'memberVideoMaxBytes')?$batch::memberVideoMaxBytes():20971520],JSON_THROW_ON_ERROR);
'''
    return json.loads(runphp(["-r",code],"POST5_READ_ONLY_CHECK"))
def main():
    p=argparse.ArgumentParser();p.add_argument("--apply",action="store_true");p.add_argument("--authorize");a=p.parse_args()
    need(not a.apply or a.authorize=="UPDATE_ADMIN_PREVIEW_ONLY","EXPLICIT_AUTHORIZATION_REQUIRED")
    need(os.geteuid()==0,"ROOT_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    ci_gate()
    runtime()
    health()
    initial=state()
    need(initial["url"].rstrip("/")=="https://bambodia.com" and initial["mcp"] is True and initial["flags"]==[True,True,True,True,True] and initial["member_enabled"] is True and initial["member_video_enabled"] is True and set(initial["tables"])==set(TABLES) and len(initial["migrations"])==2 and initial["mode"] and not initial["missing"],"PREVIEW_BASELINE_DRIFT")
    protected=[".env","routes/console.php","routes/web.php","routes/social-media.php",MCP,*["resources/views/dashboard/social-media/select-pages.blade.php","app/Support/SocialMedia/ListingContent.php","app/Http/Controllers/Dashboard/SocialMediaAttachmentController.php","public/js/social-media-composer.js","resources/views/dashboard/social-media/attachment-sidebar.blade.php","resources/views/dashboard/social-media/media.blade.php","resources/views/dashboard/social-media/compose.blade.php","app/Support/SocialMedia/LinkedInMemberPublisher.php","database/migrations/2026_12_06_160000_add_social_media_token_expiry_verification.php","app/Models/SocialMediaPage.php","app/Support/SocialMedia/PageAuthorization.php","app/Support/SocialMedia/ProviderPublisher.php","app/Http/Controllers/Dashboard/SocialMediaConnectionController.php","resources/views/dashboard/social-media/styles.blade.php","app/Http/Controllers/Dashboard/SocialMediaPublicationController.php","app/Http/Controllers/Dashboard/SocialMediaController.php","resources/views/dashboard/social-media/table.blade.php","config/social_media.php","app/Support/SocialMedia/PublicationWorker.php","resources/views/dashboard/social-media/form.blade.php"]]
    for name,pin in {"resources/views/dashboard/social-media/select-pages.blade.php":"3360e78802999d8f7e40b6187b337a2a0ce73768","app/Support/SocialMedia/ListingContent.php":"6ee8fbc6f99bf7ee67c974f469d5ebc46f18e9f0","app/Http/Controllers/Dashboard/SocialMediaAttachmentController.php":"e9a79b9b20ae95f4d6e2c194099766a3974c2041","public/js/social-media-composer.js":"e0530fa0adf864dfb1ce89a820aa7b68f37baea2","resources/views/dashboard/social-media/attachment-sidebar.blade.php":"d094f7ed4ef758596bca911cbb95d32195390b9d","resources/views/dashboard/social-media/media.blade.php":"c95192480f9c3b54bf3e5677adce2af75ba0f2d6","resources/views/dashboard/social-media/compose.blade.php":"4ffc15813c98ae86206a8b4c59b268e6a5771965","app/Support/SocialMedia/LinkedInMemberPublisher.php":"5a90edf94faaa974fc4d5ad3978e273ad6596f9b","database/migrations/2026_12_06_160000_add_social_media_token_expiry_verification.php":"81fcb3f08c4e65e806eff8a557f5745e12cb4380","app/Models/SocialMediaPage.php":"8f03f1b88273b25fa10994e1a8f1b317b4a5893a","app/Support/SocialMedia/PageAuthorization.php":"c27b4543e4fbec4c511906adfcde68e8113b999b","app/Support/SocialMedia/ProviderPublisher.php":"5aea4c990400d7702d9a5df6ecaab43232b3f08d","app/Http/Controllers/Dashboard/SocialMediaConnectionController.php":"a38946dace17980c24881986cc99cce849427840","resources/views/dashboard/social-media/styles.blade.php":"6893d5b5667e9c0bd805de07704837a78dc9c948","app/Http/Controllers/Dashboard/SocialMediaPublicationController.php":"3cd22b19329b80ae472fed7994b93c55c4ce9147","app/Http/Controllers/Dashboard/SocialMediaController.php":"55f9ecbff115057d738310069f5e1232d646f6c0","resources/views/dashboard/social-media/table.blade.php":"bc672dd020ae183c8c5f9897f09df81ccac03bad","config/social_media.php":"d763ac2ca6aab97fff8cf5de72202f31463571bc","app/Support/SocialMedia/PublicationWorker.php":"93e71f685e2128ad2dd89497a9626d654a4a5be0","resources/views/dashboard/social-media/form.blade.php":"dec9826f6dd983e09daee9d612add6748faa8f18"}.items():
        need(blob(get(SITE/name))==pin,"SMM43_BASELINE_DRIFT="+name)
    out("ACCEPTED_FACEBOOK_LINKEDIN_AND_COMPOSER_SOURCE=PASS")
    unchanged={name:sha(get(SITE/name)) for name in protected}
    env=get(SITE/".env");console=get(SITE/"routes/console.php");routes=get(SITE/"routes/web.php")
    need(initial["member_enabled"] is True,"MEMBER_PUBLISHING_MUST_REMAIN_ENABLED")
    applied=[m for m in initial["all_migrations"] if m["migration"]==MIGRATION_NAME]
    need(len(applied)==1 and initial["expiry_column"] is True and initial["expiry_valid"],"ACCEPTED_EXPIRY_SCHEMA_DRIFT")
    need(initial["pending"]==0 and initial["pending_posts"]==0,"PUBLICATIONS_IN_FLIGHT")
    out("FACEBOOK_LINKEDIN_AND_SCHEDULED_PUBLISHING_ENABLED=PASS; PENDING_PUBLICATIONS=0")
    out("GLOBAL_AND_MEMBER_VIDEO_ENABLED=PASS")
    out("ACCEPTED_TOKEN_EXPIRY_SCHEMA=PASS")
    draft_before=draft5()
    out("POST5_DRAFT_ATTACHMENT_INTEGRITY=PASS")
    old={};new={};meta={};installed=[]
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm544a1-",dir="/var/backups"));work.chmod(0o700)
    out("REPORT="+str(work));need(len(ROWS)==4 and len({r["path"] for r in ROWS})==4 and all(r["base"] is not None for r in ROWS),"SCOPE_COUNT")
    for row in ROWS:
        name=row["path"];dest=SITE/name;safe_dir(dest.parent)
        # Existing hardened source directories may be root-owned 0750 with
        # traversal granted to the dedicated runtime group. Do not require
        # world access or alter permission bits. Test effective access instead.
        command(["runuser","-u",ACTOR,"--","/usr/bin/test","-x",str(dest.parent)],"SOURCE_PARENT_RUNTIME_TRAVERSE="+name)
        candidate=fetch(CANDIDATE,name,row["candidate"])
        if os.path.lexists(dest):
            data=get(dest);meta[name]=safe_file(dest)
            command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(dest)],"SOURCE_READ="+name)
            need(blob(data) in (row["base"],row["candidate"]),"LIVE_SOURCE_DRIFT="+name)
        else:
            need(row["base"] is None,"MISSING_BASE_FILE="+name)
            data=None;meta[name]=None
        old[name]=data;new[name]=candidate
        for folder,contents in [("original",data),("candidate",candidate)]:
            if contents is None:continue
            q=work/folder/name;q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(contents)
        if name.endswith(".php") and not name.endswith(".blade.php"):command([PHP,"-n","-l",str(work/"candidate"/name)],"PHP_SYNTAX="+name)
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"files":[{"path":k,"before":sha(old[k]) if old[k] is not None else None,"after":sha(v),"uid":meta[k].st_uid if meta[k] else 0,"gid":meta[k].st_gid if meta[k] else 0,"mode":stat.S_IMODE(meta[k].st_mode) if meta[k] else 0o644} for k,v in new.items()],"env_sha256":sha(env),"console_sha256":sha(console),"routes_sha256":sha(routes),"protected_sha256":unchanged},indent=2)+"\n")
    out("RUNTIME_PARENT_TRAVERSAL=PASS; DIRECTORY_PERMISSIONS_UNCHANGED")
    out("PINNED_RUNTIME_FILES=4; PHP_SYNTAX=PASS")
    out("JAVASCRIPT_UNCHANGED=PASS")
    for name,data in new.items():
        if name.endswith(".blade.php"):compile_blade(name,data,work)
    out("BLADE_PREFLIGHT_COMPILATION=PASS")
    if not a.apply:out("PREFLIGHT_ONLY=PASS");return
    try:
        for name,data in old.items():
            dest=SITE/name
            need((not os.path.lexists(dest)) if data is None else get(dest)==data,"LIVE_SOURCE_DRIFT="+name)
        need(all(sha(get(SITE/name))==digest for name,digest in unchanged.items()),"PROTECTED_SOURCE_DRIFT")
        need(state()==initial and draft5()==draft_before,"PREINSTALL_RUNTIME_DRIFT")
        order=[row["path"] for row in ROWS]
        for name in order:
            data=new[name]
            if old[name]!=data:
                installed.append(name)
                write(SITE/name,data,meta[name])
            command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(SITE/name)],"INSTALLED_SOURCE_READ="+name)
        final=state()
        need(final==initial and final["member_routes"] is True and final["member_model"] is True,"POSTINSTALL_RUNTIME_DRIFT")
        need(get(SITE/".env")==env and get(SITE/"routes/console.php")==console and get(SITE/"routes/web.php")==routes and blob(get(SITE/MCP))==MCP_BLOB,"UNRELATED_SOURCE_DRIFT")
        need(all(sha(get(SITE/name))==digest for name,digest in unchanged.items()),"PROTECTED_SOURCE_DRIFT")
        for name,data in new.items():
            need(get(SITE/name)==data,"FINAL_SOURCE_DRIFT="+name)
            current=safe_file(SITE/name)
            prior=meta[name]
            expected=(prior.st_uid,prior.st_gid,stat.S_IMODE(prior.st_mode)) if prior else (0,0,0o644)
            need((current.st_uid,current.st_gid,stat.S_IMODE(current.st_mode))==expected,"SOURCE_METADATA_DRIFT="+name)
        draft_after=draft5()
        need(draft_after["fingerprint"]==draft_before["fingerprint"] and draft_after["eligible"] is True and draft_after["limit"]==47185920,"POST5_ELIGIBILITY_OR_FINGERPRINT")
        health()
        out("POST5_DRAFT_AND_APPROVAL_FINGERPRINT_UNCHANGED=PASS; MEMBER_VIDEO_ELIGIBLE=PASS; MEMBER_VIDEO_LIMIT_MIB=45")
        out("LINKEDIN_MEMBER_ROUTE_AND_MODEL=PASS; EXISTING_CONNECTED_RECORDS_DRAFTS_ATTACHMENTS_PUBLICATIONS_UNCHANGED=PASS")
        out("SMM544A1_ROUTES_AND_RUNTIME_SOURCE=PASS; FOUR_FILE_PREVIEW_UPDATE=PASS")
        out("ENV_SCHEDULER_MCP_UNCHANGED=PASS; MIGRATIONS_EXECUTED=0")
        out("OAUTH=ENABLED; MANUAL_PUBLISHING=ENABLED; LINKEDIN_MEMBER_PUBLISHING=ENABLED; SCHEDULED_PUBLISHING=ENABLED; GLOBAL_AND_MEMBER_VIDEO=ENABLED; LOCAL_HTTPS_HEALTH=PASS")
        out("ELIGIBLE_MEMBER_CONNECTIONS="+str(final["member_connections"]))
        out("NO_DIRECT_PROVIDER_REQUESTS; NO_PUBLICATION_REQUESTS_BY_OPERATOR")
        out("MANUAL_AUTHENTICATED_BROWSER_ACCEPTANCE=PENDING")
    except BaseException:
        try:
            for name in reversed(installed):
                dest=SITE/name
                if not os.path.lexists(dest):
                    need(old[name] is None,"ROLLBACK_SOURCE_MISSING="+name)
                    continue
                current=get(dest)
                if current==old[name]:continue
                need(current==new[name],"ROLLBACK_SOURCE_DRIFT="+name)
                if old[name] is None:
                    dest.unlink();syncdir(dest.parent)
                else:write(dest,old[name],meta[name])
            out("FAILURE_RECOVERY=SCOPED_APPLICATION_FILES_RESTORED")
        except BaseException:out("FAILURE_RECOVERY=OPERATOR_REVIEW_REQUIRED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM544A1_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("SMM544A1_BLOCKED="+type(e).__name__);raise SystemExit(1)
