#!/usr/bin/env python3
"""SMM.4.4 thirteen-file preview update. No provider calls, merges or service restarts."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request

REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="2abd70000ba2776d2bfc912ba6ad99040747cffc"
BASE="6d076cfc576b91184049273d8f599090dd34fc1c"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
FLAGS=["SOCIAL_MEDIA_MANAGER_ENABLED","SOCIAL_MEDIA_OAUTH_ENABLED","SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED","SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED","SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED"]
ROWS=json.loads(r'''[{"path":"app/Http/Controllers/Dashboard/SocialMediaConnectionController.php","base":"517663385486208d67901c4b1443c88c94f6b0e8","candidate":"ef9fd44d7b2becc07f17da09fa7c8022c74be3d7"},{"path":"app/Http/Controllers/Dashboard/SocialMediaController.php","base":"cc4a4f15a0d3473f4ff0f3bd69b5ec257a268cda","candidate":"0cf35284cd3484bd9136094615a35d06e458ddf5"},{"path":"app/Http/Controllers/Dashboard/SocialMediaPublicationController.php","base":"126d19a3762d079abf19a81a924fec721c42d178","candidate":"5b1caffad0f7656e12b830dfa584c06d051671a7"},{"path":"app/Models/SocialMediaPage.php","base":"64d99cfe54bb15c273780213e91fc908f9688245","candidate":"f9684509292e9618377a74eaf683461de7b765e9"},{"path":"app/Support/SocialMedia/PageAuthorization.php","base":"15939b9c14f453b9224015d838404d56f7ac4839","candidate":"550cea0f4797be32d769eaa584a30ca9200c529c"},{"path":"app/Support/SocialMedia/PublicationBatch.php","base":"89cc22cead0d8e4821d00e56e3022f0b525b5006","candidate":"860b365fe638d4196d1dada526739c5eff4b9342"},{"path":"app/Support/SocialMedia/PublicationWorker.php","base":"2328ca0591d4200d6f5471a71c71e4f11b4db5c0","candidate":"51a4afeaa60ea680630b748dd21498eccbc599fe"},{"path":"resources/views/dashboard/social-media/form.blade.php","base":"522582b0f2dd53140baf733c3eef2db2110f3f00","candidate":"7ee01c665c568bb63e2186da8c443d190f16ce57"},{"path":"resources/views/dashboard/social-media/overview.blade.php","base":"ed6ee256bfa386fed1e475e34ead13d9a9396245","candidate":"5539ef0f25540c510806e0ae97a6973b7093c04d"},{"path":"resources/views/dashboard/social-media/pages.blade.php","base":"e4f876ad3002df26594b0df0b76b5368b9651e5d","candidate":"f36a6839e503b0226e88ba1358665cc9e2284de7"},{"path":"resources/views/dashboard/social-media/preview.blade.php","base":"407631e49a2f91111be24d3270af990c7c4f7860","candidate":"fd91824ef2ff1e2e87c07b55ad6c2d77e314c4ec"},{"path":"resources/views/dashboard/social-media/select-pages.blade.php","base":"7b6cbee5060d262a08d9b14d7d657b66f052b28e","candidate":"9fec122974315ab581af3246ad188a98d667f487"},{"path":"routes/social-media.php","base":"afca13d9527d6b8fb57fe35c72a2b6d15a30a20f","candidate":"0919dce3d3004dc0341129668bd456a02a68495b"}]''')
CI_RUNS=[47461568852,47461568781,47461568761,47461568748,47461568763]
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

echo json_encode(['url'=>config('app.url'),'db'=>hash('sha256',json_encode($identity)),'tables'=>$present,'counts'=>$counts,'migrations'=>$migrations,'mode'=>$schema::hasTable('social_media_publications')&&$schema::hasColumn('social_media_publications','mode'),'flags'=>array_map(fn($k)=>config('social_media.'.$k),['enabled','oauth_enabled','live_publishing_enabled','scheduled_publishing_enabled','video_enabled']),'mcp'=>config('mcp_operational_read.enabled'),'missing'=>$missing,'member_routes'=>$memberRoutes,'member_model'=>$memberModel],JSON_THROW_ON_ERROR);
'''
def state():
    return json.loads(runphp(["-r",PHP_STATE],"LOCAL_RUNTIME_CHECK"))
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

def main():
    p=argparse.ArgumentParser();p.add_argument("--apply",action="store_true");p.add_argument("--authorize");a=p.parse_args()
    need(not a.apply or a.authorize=="UPDATE_ADMIN_PREVIEW_ONLY","EXPLICIT_AUTHORIZATION_REQUIRED")
    need(os.geteuid()==0,"ROOT_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    ci_gate()
    runtime()
    initial=state()
    need(initial["url"].rstrip("/")=="https://bambodia.com" and initial["mcp"] is True and initial["flags"]==[True,False,False,False,False] and set(initial["tables"])==set(TABLES) and len(initial["migrations"])==2 and initial["mode"] and not initial["missing"],"PREVIEW_BASELINE_DRIFT")
    protected=[".env","routes/console.php","routes/web.php","config/social_media.php",MCP,"public/js/social-media-composer.js","resources/views/dashboard/social-media/compose.blade.php","resources/views/dashboard/social-media/styles.blade.php"]
    for name,pin in {"public/js/social-media-composer.js":"37e2070cd17e31f336989d478f74bb32a03617f5","resources/views/dashboard/social-media/compose.blade.php":"c31908413b533ce41ebcef45d179be9f7ac90729","resources/views/dashboard/social-media/styles.blade.php":"0efb2d129ea2ef3679d046a358589ea9269cf878"}.items():
        need(blob(get(SITE/name))==pin,"SMM43_BASELINE_DRIFT="+name)
    out("SMM43_UNCHANGED_COMPOSER_ASSETS=PASS")
    unchanged={name:sha(get(SITE/name)) for name in protected}
    env=get(SITE/".env");console=get(SITE/"routes/console.php");routes=get(SITE/"routes/web.php")
    old={};new={};meta={};installed=[]
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm44-",dir="/var/backups"));work.chmod(0o700)
    out("REPORT="+str(work));need(len(ROWS)==13 and len({r["path"] for r in ROWS})==13,"SCOPE_COUNT")
    for row in ROWS:
        name=row["path"];dest=SITE/name;safe_dir(dest.parent)
        # Existing hardened source directories may be root-owned 0750 with
        # traversal granted to the dedicated runtime group. Do not require
        # world access or alter permission bits. Test effective access instead.
        command(["runuser","-u",ACTOR,"--","/usr/bin/test","-x",str(dest.parent)],"SOURCE_PARENT_RUNTIME_TRAVERSE="+name)
        candidate=fetch(CANDIDATE,name,row["candidate"])
        need(os.path.lexists(dest),"MISSING_BASE_FILE="+name)
        data=get(dest);meta[name]=safe_file(dest)
        command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(dest)],"SOURCE_READ="+name)
        need(blob(data) in (row["base"],row["candidate"]),"LIVE_SOURCE_DRIFT="+name)
        old[name]=data;new[name]=candidate
        for folder,contents in [("original",data),("candidate",candidate)]:
            if contents is None:continue
            q=work/folder/name;q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(contents)
        if name.endswith(".php") and not name.endswith(".blade.php"):command([PHP,"-n","-l",str(work/"candidate"/name)],"PHP_SYNTAX="+name)
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"files":[{"path":k,"before":sha(old[k]) if old[k] is not None else None,"after":sha(v),"uid":meta[k].st_uid,"gid":meta[k].st_gid,"mode":stat.S_IMODE(meta[k].st_mode)} for k,v in new.items()],"env_sha256":sha(env),"console_sha256":sha(console),"routes_sha256":sha(routes),"protected_sha256":unchanged},indent=2)+"\n")
    out("RUNTIME_PARENT_TRAVERSAL=PASS; DIRECTORY_PERMISSIONS_UNCHANGED")
    out("PINNED_RUNTIME_FILES=13; PHP_SYNTAX=PASS; JS_UNCHANGED=PASS")
    for name,data in new.items():
        if name.endswith(".blade.php"):compile_blade(name,data,work)
    out("BLADE_PREFLIGHT_COMPILATION=PASS")
    if not a.apply:out("PREFLIGHT_ONLY=PASS");return
    try:
        for name,data in old.items():
            dest=SITE/name
            need((not os.path.lexists(dest)) if data is None else get(dest)==data,"LIVE_SOURCE_DRIFT="+name)
        need(all(sha(get(SITE/name))==digest for name,digest in unchanged.items()),"PROTECTED_SOURCE_DRIFT")
        # Install model and services first, then controllers, templates and routes.
        order=sorted(new,key=lambda n:0 if n.startswith("app/Models/") else 1 if n.startswith("app/Support/") else 2 if n.startswith("app/Http/") else 3 if n.startswith("resources/") else 4)
        for name in order:
            data=new[name]
            if old[name]!=data:
                installed.append(name)
                write(SITE/name,data,meta[name])
            command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(SITE/name)],"INSTALLED_SOURCE_READ="+name)
        final=state()
        need(final["db"]==initial["db"] and final["flags"]==initial["flags"] and final["mcp"] is True and final["tables"]==initial["tables"] and final["migrations"]==initial["migrations"] and final["mode"] and not final["missing"] and final["member_routes"] is True and final["member_model"] is True,"POSTINSTALL_RUNTIME_DRIFT")
        need(get(SITE/".env")==env and get(SITE/"routes/console.php")==console and get(SITE/"routes/web.php")==routes and blob(get(SITE/MCP))==MCP_BLOB,"UNRELATED_SOURCE_DRIFT")
        need(all(sha(get(SITE/name))==digest for name,digest in unchanged.items()),"PROTECTED_SOURCE_DRIFT")
        for name,data in new.items():
            need(get(SITE/name)==data,"FINAL_SOURCE_DRIFT="+name)
            current=safe_file(SITE/name)
            prior=meta[name]
            need((current.st_uid,current.st_gid,stat.S_IMODE(current.st_mode))==(prior.st_uid,prior.st_gid,stat.S_IMODE(prior.st_mode)),"SOURCE_METADATA_DRIFT="+name)
        out("LINKEDIN_MEMBER_ROUTE_AND_MODEL=PASS")
        out("SMM44_ROUTES_AND_RUNTIME_SOURCE=PASS; THIRTEEN_FILE_PREVIEW_UPDATE=PASS")
        out("ENV_SCHEDULER_MCP_UNCHANGED=PASS")
        out("MIGRATIONS_EXECUTED=0; PROVIDER_OAUTH_LIVE_SCHEDULE_VIDEO=DISABLED")
        out("MANUAL_AUTHENTICATED_BROWSER_ACCEPTANCE=PENDING")
    except BaseException:
        try:
            for name in reversed(installed):
                dest=SITE/name
                current=get(dest)
                if current==old[name]:continue
                need(current==new[name],"ROLLBACK_SOURCE_DRIFT="+name)
                write(dest,old[name],meta[name])
            out("FAILURE_RECOVERY=SCOPED_FILES_RESTORED")
        except BaseException:out("FAILURE_RECOVERY=OPERATOR_REVIEW_REQUIRED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM44_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("SMM44_BLOCKED="+type(e).__name__);raise SystemExit(1)
