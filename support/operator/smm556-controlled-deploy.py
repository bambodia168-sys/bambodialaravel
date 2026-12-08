#!/usr/bin/env python3
"""SMM.5.5.6 — controlled short-link install and two additive migrations."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request

REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="4953dcdf1f84b3a03a6745199b08bc51aedd1fe1"
BASE="4e2bd858d7d72eff74273f0a95f1de28ad325333"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
FLAGS=["SOCIAL_MEDIA_MANAGER_ENABLED","SOCIAL_MEDIA_OAUTH_ENABLED","SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED","SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED","SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED","SOCIAL_MEDIA_LINKEDIN_MEMBER_PUBLISHING_ENABLED","SOCIAL_MEDIA_LINKEDIN_MEMBER_VIDEO_ENABLED","SHORT_LINK_CREATION_ENABLED","SHORT_LINK_REDIRECT_ENABLED","SHORT_LINK_EXTERNAL_HOSTS"]
ROWS=json.loads(r'''[{"path":"app/Http/Controllers/Dashboard/ShortLinkManagerController.php","base":null,"candidate":"aba0bc37f383567780ea96d17aebd46582fe427f"},{"path":"app/Http/Controllers/Dashboard/SocialMediaController.php","base":"55f9ecbff115057d738310069f5e1232d646f6c0","candidate":"ffc41f71ed79edb176704b3c1528fd3da23936ed"},{"path":"app/Http/Controllers/ShortLinkController.php","base":null,"candidate":"64bbe51b334519ea06d3c8f295de44cf78213f7b"},{"path":"app/Models/AuditEvent.php","base":"5f08cbda4f06dc847b9fbcfcf3b5be56135b8742","candidate":"f4266d61948cdf62ac7d5815dc2bbddbb6d2431f"},{"path":"app/Models/ShortLink.php","base":null,"candidate":"21bdedc3ec70e37678059f39b26a5aa70d6b62c5"},{"path":"app/Models/SocialMediaPost.php","base":"91e7484af03358a85c5e6bc7d5daa87af1385d57","candidate":"ed0d34f89f77350b96e86b2d1976a380dd0972fd"},{"path":"app/Support/SocialMedia/PostLinkShortener.php","base":null,"candidate":"a0889572a738e57b49c12020b570143ca1ddb836"},{"path":"app/Support/SocialMedia/ProviderPublisher.php","base":"5aea4c990400d7702d9a5df6ecaab43232b3f08d","candidate":"f870eb8d8ff53caeb3712242b9e159cc00f535f4"},{"path":"app/Support/SocialMedia/PublicationBatch.php","base":"d23b4cd92f3d327213a08fb387e921f4622c3843","candidate":"e466bc3a5c754e16aa47990988fb2766ebb7af1c"},{"path":"app/Support/SocialMedia/PublicationWorker.php","base":"93e71f685e2128ad2dd89497a9626d654a4a5be0","candidate":"f94c709b3488aaafd8ecd0279d926484aa82784c"},{"path":"app/Support/SocialMedia/ShortLinkService.php","base":null,"candidate":"3efdfa82169721dad55ed735b9653e35b3e4b2b1"},{"path":"app/Support/SocialMedia/VideoPublisher.php","base":"20a4dd042b8a9456dd287c6fa618ab539b0c8abf","candidate":"3bfac1942eca6b3ae2eb22256115d7a01eb634a4"},{"path":"config/short_links.php","base":null,"candidate":"237cd84550bdb780d5db2d3d831c82390b357f1c"},{"path":"database/migrations/2026_12_07_180000_create_short_links_table.php","base":null,"candidate":"16e6b892e72518acfee86cd910200ad26bd7b646"},{"path":"database/migrations/2026_12_07_190000_add_shortened_content_to_social_media_posts.php","base":null,"candidate":"589e40e34b79b463d9894115dc17861a7ce42bd4"},{"path":"public/js/social-media-composer.js","base":"e0530fa0adf864dfb1ce89a820aa7b68f37baea2","candidate":"f7d080ab2a26d1dfe38ff66f62cd2b5ea8aa6bd8"},{"path":"public/js/social-media-short-links.js","base":null,"candidate":"9a657ed79bac0c335f1ad5ec138377e95df1503e"},{"path":"resources/views/dashboard/social-media/compose.blade.php","base":"4ffc15813c98ae86206a8b4c59b268e6a5771965","candidate":"3316cfe9b46f9c1b56cab15fe7a39ed1b2b5f599"},{"path":"resources/views/dashboard/social-media/form.blade.php","base":"dec9826f6dd983e09daee9d612add6748faa8f18","candidate":"d9b22182bdeef5586493701c2b25ac2a4e414735"},{"path":"resources/views/dashboard/social-media/preview.blade.php","base":"fb762f9daf43eb8c99d673c48c40265d51719e4a","candidate":"59f0cd2729cf8bfd60b2369023fc82dea1844ea7"},{"path":"resources/views/dashboard/social-media/short-links.blade.php","base":null,"candidate":"f76c0f9c75dab1823037850d564e57e029a696e3"},{"path":"resources/views/layouts/workspace.blade.php","base":"9eaaed873a501b33122794f4a49fcd226ab7ff9c","candidate":"1db46c65467fa52ee8d4a1fba2e43fce0ebef723"},{"path":"routes/social-media.php","base":"0919dce3d3004dc0341129668bd456a02a68495b","candidate":"28e263b5d08f6911396e4c5a6516cb3abdd44868"},{"path":"routes/web.php","base":"7aa62a5bfdf4d417833415dd7cff27b671fdc17b","candidate":"42dee5dff63c367321a16d42980db1e7366caa06"}]''')
MIGRATION_NAME='2026_12_06_160000_add_social_media_token_expiry_verification'
CI_HEAD="73b5438cb1391e20c4b4841eff5ca1aa443141a7"
CI_RUN=47850239931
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
    need(pr.get("state")=="open" and pr.get("draft") is True and pr.get("merged") is False and pr.get("head",{}).get("sha")==BASE,"PR217_BASELINE_DRIFT")
    r=api("/actions/runs/"+str(CI_RUN))
    need(r.get("head_sha")==CI_HEAD and r.get("event")=="push" and r.get("status")=="completed" and r.get("conclusion")=="success" and r.get("name")=="SMM.5.5.5 Preview Reconciliation","RECONCILIATION_CI_GATE")
    prior=api("/actions/runs/47843033834")
    need(prior.get("head_sha")=="7ff8579312f3f6b32e863c868364be98f02e1bcd" and prior.get("status")=="completed" and prior.get("conclusion")=="success","ACCEPTED_SHORT_LINK_CI_GATE")
    out("ACCEPTED_RECONCILIATION_CI=PASS; PR217_DRAFT_UNMERGED=PASS")
    out("ACCEPTED_SHORT_LINK_SYNTAX_CI=PASS")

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


SHORT_MIGRATIONS=["2026_12_07_180000_create_short_links_table","2026_12_07_190000_add_shortened_content_to_social_media_posts"]
SHORT_FLAGS=[b"SHORT_LINK_CREATION_ENABLED",b"SHORT_LINK_REDIRECT_ENABLED"]
PROTECTED_PINS={"resources/views/dashboard/social-media/select-pages.blade.php":"3360e78802999d8f7e40b6187b337a2a0ce73768","app/Support/SocialMedia/ListingContent.php":"6ee8fbc6f99bf7ee67c974f469d5ebc46f18e9f0","app/Http/Controllers/Dashboard/SocialMediaAttachmentController.php":"e9a79b9b20ae95f4d6e2c194099766a3974c2041","resources/views/dashboard/social-media/attachment-sidebar.blade.php":"d094f7ed4ef758596bca911cbb95d32195390b9d","resources/views/dashboard/social-media/media.blade.php":"c95192480f9c3b54bf3e5677adce2af75ba0f2d6","app/Support/SocialMedia/LinkedInMemberPublisher.php":"5a90edf94faaa974fc4d5ad3978e273ad6596f9b","database/migrations/2026_12_06_160000_add_social_media_token_expiry_verification.php":"81fcb3f08c4e65e806eff8a557f5745e12cb4380","app/Models/SocialMediaPage.php":"8f03f1b88273b25fa10994e1a8f1b317b4a5893a","app/Support/SocialMedia/PageAuthorization.php":"c27b4543e4fbec4c511906adfcde68e8113b999b","app/Http/Controllers/Dashboard/SocialMediaConnectionController.php":"a38946dace17980c24881986cc99cce849427840","resources/views/dashboard/social-media/styles.blade.php":"6893d5b5667e9c0bd805de07704837a78dc9c948","app/Http/Controllers/Dashboard/SocialMediaPublicationController.php":"3cd22b19329b80ae472fed7994b93c55c4ce9147","resources/views/dashboard/social-media/table.blade.php":"bc672dd020ae183c8c5f9897f09df81ccac03bad","config/social_media.php":"d763ac2ca6aab97fff8cf5de72202f31463571bc","resources/views/dashboard/social-media/pages.blade.php":"e8fd7db7f8ba81fcd6bc0d8a660aed58f110a216"}
PHP_SNAPSHOT=r'''
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;
$schema=\Illuminate\Support\Facades\Schema::class;
if($db::getDriverName()!=='mysql')exit(41);
$db::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$db::statement('SET TRANSACTION READ ONLY');
$db::beginTransaction();
try {
    $tables=['social_media_pages','social_media_posts','social_media_attachments','social_media_publications','migrations'];
    $hasLinks=$schema::hasTable('short_links');
    $hasBody=$schema::hasColumn('social_media_posts','publishing_body');
    $hasToggle=$schema::hasColumn('social_media_posts','shorten_urls');
    if($hasLinks)$tables[]='short_links';
    $rows=[];$ddl=[];
    foreach($tables as $table){
        $rows[$table]=$db::table($table)->orderBy('id')->get()->map(fn($r)=>(array)$r)->all();
        $ddl[$table]=(array)$db::selectOne('SHOW CREATE TABLE '.$table);
    }
    $fingerprints=[];
    $batch=app(\App\Support\SocialMedia\PublicationBatch::class);
    foreach(\App\Models\SocialMediaPost::orderBy('id')->get() as $post)$fingerprints[(string)$post->id]=$batch->fingerprint($post);
    $post=\App\Models\SocialMediaPost::findOrFail(5);
    $item=$post->attachments()->sole();
    if($item->disk!=='local'||$item->mime!=='video/mp4'||(int)$item->bytes!==38503831||!preg_match('~^social-media/snapshots/[a-f0-9-]{36}$~D',$item->path))exit(56);
    $file=\Illuminate\Support\Facades\Storage::disk('local')->path($item->path);
    if(!is_file($file)||is_link($file)||filesize($file)!==(int)$item->bytes||!hash_equals($item->sha256,hash_file('sha256',$file)))exit(57);
    $route=$app['router']->getRoutes();
    $names=['short-links.redirect','dashboard.social-media.short-links.index','dashboard.social-media.short-links.store','dashboard.social-media.short-links.availability'];
    $routeChecks=[];foreach($names as $name)$routeChecks[$name]=$route->getByName($name)!==null;
    $redirect=$route->getByName('short-links.redirect');
    if($redirect && ($redirect->uri()!=='s/{code}' || $redirect->getActionName()!=='App\Http\Controllers\ShortLinkController' && $redirect->getActionName()!=='App\Http\Controllers\ShortLinkController@__invoke' || $redirect->wheres['code']!=='[a-z0-9]{8}' || !in_array('GET',$redirect->methods(),true) || !in_array('throttle:120,1,short-link:',$redirect->middleware(),true)))exit(58);
    $legacyRoutes=[];
    foreach($route as $r){
        if(in_array($r->getName(),$names,true))continue;
        $legacyRoutes[]=[$r->methods(),$r->uri(),$r->getName(),$r->getActionName(),$r->getDomain(),$r->wheres,$r->middleware()];
    }
    $legacyRouteHash=hash('sha256',json_encode($legacyRoutes,JSON_THROW_ON_ERROR));
    $columns=$db::select("SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name,DATA_TYPE AS data_type,IS_NULLABLE AS nullable,COLUMN_DEFAULT AS default_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (TABLE_NAME='short_links' OR (TABLE_NAME='social_media_posts' AND COLUMN_NAME IN ('publishing_body','shorten_urls'))) ORDER BY TABLE_NAME,ORDINAL_POSITION");
    $indexes=$hasLinks?$db::select("SELECT INDEX_NAME AS index_name,NON_UNIQUE AS non_unique,COLUMN_NAME AS column_name,SEQ_IN_INDEX AS seq FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='short_links' ORDER BY INDEX_NAME,SEQ_IN_INDEX"):[];
    echo json_encode(['rows'=>$rows,'ddl'=>$ddl,'fingerprints'=>$fingerprints,'post5_status'=>$post->status,'schema'=>[$hasLinks,$hasBody,$hasToggle],'columns'=>$columns,'indexes'=>$indexes,'routes'=>$routeChecks,'legacy_route_hash'=>$legacyRouteHash,'flags'=>[config('short_links.creation_enabled',false),config('short_links.redirect_enabled',false)],'external_hosts'=>config('short_links.external_hosts',[])],JSON_THROW_ON_ERROR);
} finally {$db::rollBack();}
'''
def snapshot():
    # Contains encrypted database values; retained only in root-private recovery.
    return json.loads(runphp(["-r",PHP_SNAPSHOT],"PRIVATE_READ_ONLY_SNAPSHOT"))
def legacy(x):
    rows=x["rows"]
    return {k:([{a:b for a,b in r.items() if a not in ("publishing_body","shorten_urls")} for r in rows[k]] if k=="social_media_posts" else rows[k]) for k in TABLES}
def pending_free(s):
    need(s["pending"]==0 and s["pending_posts"]==0,"PUBLICATIONS_IN_FLIGHT")
def same_runtime(before,after):
    omit=("all_migrations","records")
    return {k:v for k,v in before.items() if k not in omit}=={k:v for k,v in after.items() if k not in omit}
def verify_records(before,after):
    need(legacy(before)==legacy(after) and before["fingerprints"]==after["fingerprints"],"LEGACY_RECORD_OR_APPROVAL_DRIFT")
    need(before["legacy_route_hash"]==after["legacy_route_hash"],"LEGACY_ROUTE_DEFINITION_DRIFT")
def verify_schema(before,after):
    need(after["schema"]==[True,True,True],"ADDITIVE_SCHEMA_INCOMPLETE")
    new=after["rows"]["migrations"]
    original=before["rows"]["migrations"]
    need([m for m in new if m["migration"] not in SHORT_MIGRATIONS]==original and sorted(m["migration"] for m in new if m["migration"] in SHORT_MIGRATIONS)==sorted(SHORT_MIGRATIONS),"MIGRATION_SCOPE_DRIFT")
    cols={(c["table_name"],c["column_name"]):c for c in after["columns"]}
    need(set(k[1] for k in cols if k[0]=="short_links")=={"id","code","original_url","url_hash","created_by","is_active","tracking_enabled","click_count","created_at","updated_at"},"SHORT_LINK_COLUMNS_DRIFT")
    need(cols[("social_media_posts","publishing_body")]["data_type"]=="text" and cols[("social_media_posts","publishing_body")]["nullable"]=="YES","PUBLISHING_BODY_SCHEMA")
    t=cols[("social_media_posts","shorten_urls")]
    need(t["data_type"]=="tinyint" and t["nullable"]=="NO" and str(t["default_value"])=="0","SHORTEN_URLS_SCHEMA")
    unique={}
    for i in after["indexes"]:
        if int(i["non_unique"])==0:unique.setdefault(i["index_name"],[]).append(i["column_name"])
    need(["code"] in unique.values() and ["created_by","url_hash","tracking_enabled"] in unique.values(),"SHORT_LINK_UNIQUE_INDEXES")
    need(not after["rows"]["short_links"] and all(r["publishing_body"] is None and int(r["shorten_urls"])==0 for r in after["rows"]["social_media_posts"]),"UNEXPECTED_SHORT_LINK_DATA")
def activate_env(original):
    candidate=original
    for key in SHORT_FLAGS:
        pattern=rb"(?m)^([ \t]*(?:export[ \t]+)?"+re.escape(key)+rb"[ \t]*=[ \t]*)([^\r\n]*)"
        matches=list(re.finditer(pattern,candidate))
        need(len(matches)<=1,"DUPLICATE_SHORT_LINK_FLAG")
        if matches:
            m=matches[0]
            v=re.fullmatch(rb"""(?i)(false|\(false\)|0|"false"|'false')([ \t]*(?:#[^\r\n]*)?)""",m.group(2))
            need(v is not None,"UNEXPECTED_SHORT_LINK_FLAG_VALUE")
            candidate=candidate[:m.start()]+m.group(1)+b"true"+v.group(2)+candidate[m.end():]
        else:
            nl=b"\r\n" if b"\r\n" in candidate else b"\n"
            if candidate and not candidate.endswith(b"\n"):candidate+=nl
            candidate+=key+b"=true"+nl
    return candidate
def durable(path,data):
    path.parent.mkdir(mode=0o700,parents=True,exist_ok=True)
    with path.open("xb") as f:
        f.write(data);f.flush();os.fsync(f.fileno())
    syncdir(path.parent)
SHARED_INSERTIONS={"routes/web.php":{"before":"\nRoute::get('/', [HomeController::class,'index'])->name('home');\n","after":"Route::get('/creators', [CreatorProfileController::class,'directory'])->name('creators.index');\nRoute::get('/creators/{creator}', [CreatorProfileController::class,'show'])\n    ->where('creator','[0-9]{8}')->name('creators.show');\n","insertion":"Route::get('/s/{code}', \\App\\Http\\Controllers\\ShortLinkController::class)\n    ->where('code', '[a-z0-9]{8}')->middleware('throttle:120,1,short-link:')->name('short-links.redirect');\n","base":"7aa62a5bfdf4d417833415dd7cff27b671fdc17b","candidate":"42dee5dff63c367321a16d42980db1e7366caa06"},"resources/views/layouts/workspace.blade.php":{"before":"    if (config('social_media.enabled') && \\App\\Support\\UserManagementAccess::allows($user, 'social_media_manager')) {\n      $groups[] = ['heading'=>'Social Media Manager','items'=>[\n        ['route'=>'dashboard.social-media.overview','label'=>'Overview','icon'=>'share-2'],\n        ['route'=>'dashboard.social-media.create','label'=>'Create Post','icon'=>'edit'],\n        ['route'=>'dashboard.social-media.posts','label'=>'All Posts','icon'=>'history'],\n        ['route'=>'dashboard.social-media.listings','label'=>'Listings','icon'=>'package'],\n        ['route'=>'dashboard.social-media.pages','label'=>'Connected Pages','icon'=>'link'],\n      ]];\n","after":"    }\n    $adminSupport = [\n      ['route'=>'dashboard.support-tickets.index','label'=>'My Support Tickets','icon'=>'message'],\n","insertion":"      if (config('short_links.creation_enabled') || config('short_links.redirect_enabled')) {\n        $groups[array_key_last($groups)]['items'][] = ['route'=>'dashboard.social-media.short-links.index','label'=>'Short Links','icon'=>'link'];\n      }\n","base":"9eaaed873a501b33122794f4a49fcd226ab7ff9c","candidate":"1db46c65467fa52ee8d4a1fba2e43fce0ebef723"}}
def reconcile_shared(row,live):
    name=row["path"];p=SHARED_INSERTIONS[name]
    need(row["base"]==p["base"] and row["candidate"]==p["candidate"],"SHARED_REPOSITORY_PIN="+name)
    base=fetch(BASE,name,p["base"])
    repo=fetch(CANDIDATE,name,p["candidate"])
    before=p["before"].encode();after=p["after"].encode();addition=p["insertion"].encode()
    anchor=before+after
    need(base.count(anchor)==1 and base.replace(anchor,before+addition+after,1)==repo,"REPOSITORY_INSERTION_PROOF="+name)
    if live==base:return repo
    if name=="routes/web.php":
        receipt=json.loads(get(pathlib.Path("/var/backups/bambodia-smm544a1-u_g1wm04/manifest.json")))
        need(receipt.get("candidate")==BASE and receipt.get("routes_sha256")==sha(live) and receipt.get("protected_sha256",{}).get(name)==sha(live),"SHARED_ROUTE_PRIOR_RECEIPT_DRIFT")
        need(b"short-links.redirect" not in live and b"ShortLinkController" not in live and b"'/s/" not in live and b'"/s/' not in live,"EXISTING_SHORT_ROUTE_CONFLICT")
    else:
        need(b"dashboard.social-media.short-links" not in live and b"short_links.creation_enabled" not in live and b"short_links.redirect_enabled" not in live,"EXISTING_SHORT_MENU_CONFLICT")
    # Preserve every existing byte, including any unrelated live edits.
    # Accept only a unique, byte-identical insertion context from CI source.
    # Uniform CRLF files receive the same inserted lines in their own newline style.
    if b"\r\n" in live:
        need(b"\n" not in live.replace(b"\r\n",b""),"MIXED_SHARED_LINE_ENDINGS="+name)
        before=before.replace(b"\n",b"\r\n");after=after.replace(b"\n",b"\r\n");addition=addition.replace(b"\n",b"\r\n")
    anchor=before+after
    need(live.count(anchor)==1,"SHARED_INSERTION_CONTEXT_DRIFT="+name)
    position=live.index(anchor)+len(before)
    result=live[:position]+addition+live[position:]
    need(result[:position]+result[position+len(addition):]==live,"SHARED_INSERTION_REVERSIBILITY="+name)
    out("SHARED_FILE_INSERTION_ONLY=PASS "+name+" BEFORE_SHA256="+sha(live)+" AFTER_SHA256="+sha(result))
    return result
def main():
    import shutil
    os.umask(0o077)
    p=argparse.ArgumentParser()
    p.add_argument("--apply",action="store_true")
    p.add_argument("--authorize")
    a=p.parse_args()
    need(a.apply and a.authorize=="INSTALL_TWO_MIGRATIONS_AND_ENABLE_SHORT_LINKS","EXPLICIT_AUTHORIZATION_REQUIRED")
    need(os.geteuid()==0,"ROOT_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    ci_gate();runtime();health()
    need(len(ROWS)==24 and len({r["path"] for r in ROWS})==24,"SCOPE_COUNT")
    migration_paths=[r["path"] for r in ROWS if r["path"].startswith("database/migrations/")]
    need(migration_paths==["database/migrations/"+m+".php" for m in SHORT_MIGRATIONS],"MIGRATION_PATHS")
    initial=state()
    need(initial["url"].rstrip("/")=="https://bambodia.com" and initial["mcp"] is True and initial["flags"]==[True]*5 and initial["member_enabled"] is True and initial["member_video_enabled"] is True and initial["expiry_valid"] and initial["mode"] and not initial["missing"] and initial["member_routes"] and initial["member_model"],"ACTIVE_RUNTIME_BASELINE_DRIFT")
    pending_free(initial)
    out("EXISTING_PUBLISHING_AND_VIDEO_FLAGS=PASS; PENDING_PUBLICATIONS=0")
    for name,pin in PROTECTED_PINS.items():need(blob(get(SITE/name))==pin,"PROTECTED_BASELINE_DRIFT="+name)
    scheduler=get(SITE/"routes/console.php")
    repo_scheduler=fetch(BASE,"routes/console.php","7ac28717e0189fb1b7c23f09c649af63733e2c4b")
    if scheduler==repo_scheduler:
        out("SCHEDULER_BASELINE=EXACT_REPOSITORY_PIN")
    else:
        # SMM.5.4.4A.1 accepted deployment preserved the actual live scheduler
        # byte-for-byte. Reuse its private before/after recovery manifest,
        # not an arbitrary new live hash or an automatic source replacement.
        previous=pathlib.Path("/var/backups/bambodia-smm544a1-u_g1wm04")
        pstat=previous.lstat()
        need(stat.S_ISDIR(pstat.st_mode) and pstat.st_uid==0 and stat.S_IMODE(pstat.st_mode)==0o700,"PRIOR_RECOVERY_DIRECTORY")
        receipt=json.loads(get(previous/"manifest.json"))
        need(receipt.get("candidate")==BASE,"PRIOR_ACCEPTED_CANDIDATE")
        recorded=receipt.get("console_sha256")
        need(isinstance(recorded,str) and re.fullmatch(r"[a-f0-9]{64}",recorded) and receipt.get("protected_sha256",{}).get("routes/console.php")==recorded,"PRIOR_SCHEDULER_RECEIPT")
        need(sha(scheduler)==recorded,"SCHEDULER_CHANGED_SINCE_ACCEPTED_DEPLOYMENT")
        previous_files=receipt.get("files",[])
        expected_paths={"app/Support/SocialMedia/PublicationBatch.php","app/Support/SocialMedia/VideoPublisher.php","resources/views/dashboard/social-media/preview.blade.php","resources/views/dashboard/social-media/pages.blade.php"}
        need(len(previous_files)==4 and {f["path"] for f in previous_files}==expected_paths,"PRIOR_RECOVERY_MANIFEST_SCOPE")
        for f in previous_files:
            live=get(SITE/f["path"])
            need(sha(live)==f["after"] and get(previous/"candidate"/f["path"])==live,"PRIOR_ACCEPTED_FILE_DRIFT="+f["path"])
        marker=b"// Use the existing Laravel scheduler; no additional cron entry."
        expected=repo_scheduler.split(marker,1)
        need(len(expected)==2,"REPOSITORY_SCHEDULER_SECTION")
        block=(marker+expected[1]).replace(b"\r\n",b"\n").strip()
        actual=scheduler.replace(b"\r\n",b"\n")
        need(actual.count(block)==1 and actual.count(b"Artisan::command('social-media:publish-due'")==1 and actual.count(b"Schedule::command('social-media:publish-due')")==1,"SOCIAL_MEDIA_SCHEDULER_SECTION_DRIFT")
        out("SCHEDULER_BASELINE=PRIOR_ACCEPTED_RUNTIME_MANIFEST")
        out("SOCIAL_MEDIA_SCHEDULER_SECTION=EXACT_MATCH; SCHEDULER_SOURCE_PRESERVED")
    out("ACCEPTED_SCHEDULER_SOURCE=PASS")
    # Report all unexpected manifest paths before any database or live writes.
    drift=[];shared={};shared_original={}
    for row in ROWS:
        name=row["path"];dest=SITE/name
        if row["base"] is None:
            if os.path.lexists(dest):drift.append((name,"UNEXPECTED_NEW_PATH"))
        elif not os.path.lexists(dest):
            drift.append((name,"MISSING_BASE_FILE"))
        elif blob(get(dest))!=row["base"]:
            if name in SHARED_INSERTIONS:
                original=get(dest)
                shared[name]=reconcile_shared(row,original)
                shared_original[name]=original
            else:drift.append((name,"LIVE_BASELINE_DRIFT"))
    for name,reason in drift:out("MANIFEST_BASELINE_MISMATCH="+name+" "+reason)
    need(not drift,"RUNTIME_MANIFEST_BASELINE_DRIFT")
    out("RUNTIME_MANIFEST_BASELINE=PASS; EXACT_REPOSITORY_PATHS="+str(24-len(shared))+"; INSERTION_ONLY_SHARED_PATHS="+str(len(shared)))
    env=get(SITE/".env");env_meta=safe_file(SITE/".env")
    candidate_env=activate_env(env)
    protected={name:sha(get(SITE/name)) for name in [*PROTECTED_PINS,"routes/console.php",MCP]}
    server_files=[pathlib.Path("/etc/bambodia/http-gateway.conf"),pathlib.Path("/etc/bambodia/php-fpm.conf")]
    server_hashes={str(path):sha(get(path)) for path in server_files}
    before=snapshot()
    need(before["schema"]==[False,False,False] and before["flags"]==[False,False] and not before["external_hosts"] and not any(before["routes"].values()) and not any(m["migration"] in SHORT_MIGRATIONS for m in before["rows"]["migrations"]),"SHORT_LINK_BASELINE_NOT_PRISTINE")
    # Config does not exist yet; reject an already configured external allowlist.
    hosts=re.findall(rb"(?m)^[ \t]*(?:export[ \t]+)?SHORT_LINK_EXTERNAL_HOSTS[ \t]*=[ \t]*([^\r\n]*)",env)
    need(len(hosts)<=1 and all(re.fullmatch(rb"""(?:""|'')?[ \t]*(?:#[^\r\n]*)?""",v) for v in hosts),"EXTERNAL_HOST_CONFIGURATION_REVIEW")
    out("POST5_ATTACHMENT_AND_LEGACY_APPROVALS=PASS")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm556-",dir="/var/backups"))
    work.chmod(0o700)
    out("RECOVERY="+str(work))
    backup=json.dumps(before,ensure_ascii=True,separators=(",",":")).encode()
    need(shutil.disk_usage(work).free>max(256*1024*1024,len(backup)*3),"RECOVERY_SPACE")
    durable(work/"original.env",env)
    durable(work/"affected-tables.json",backup)
    need(get(work/"original.env")==env and sha(get(work/"affected-tables.json"))==sha(backup) and json.loads(get(work/"affected-tables.json"))==before,"RECOVERY_READBACK")
    out("PRIVATE_AFFECTED_TABLE_ROWS_AND_DDL_BACKUP=PASS")
    old={};new={};meta={};installed=[]
    js_pins={"public/js/social-media-composer.js":"f7d080ab2a26d1dfe38ff66f62cd2b5ea8aa6bd8","public/js/social-media-short-links.js":"9a657ed79bac0c335f1ad5ec138377e95df1503e"}
    for r in ROWS:
        name=r["path"];dest=SITE/name
        out("STAGING_FILE="+name)
        safe_dir(dest.parent)
        command(["runuser","-u",ACTOR,"--","/usr/bin/test","-x",str(dest.parent)],"PARENT_TRAVERSAL="+name)
        if r["base"] is None:
            need(not os.path.lexists(dest),"UNEXPECTED_NEW_PATH="+name)
            old[name]=None;meta[name]=None
        else:
            old[name]=get(dest);meta[name]=safe_file(dest)
            need(old[name]==shared_original[name] if name in shared else blob(old[name])==r["base"],"LIVE_BASELINE_DRIFT="+name)
            durable(work/"original"/name,old[name])
        new[name]=shared[name] if name in shared else fetch(CANDIDATE,name,r["candidate"])
        durable(work/"candidate"/name,new[name])
        if name.endswith(".blade.php"):compile_blade(name,new[name],work)
        elif name.endswith(".php"):command([PHP,"-n","-l",str(work/"candidate"/name)],"PHP_SYNTAX="+name)
        elif name.endswith(".js"):
            # Both exact blobs passed node --check in accepted run 47843033834.
            # No Node dependency or repeat syntax test on the live server.
            need(name in js_pins and r["candidate"]==js_pins[name] and blob(new[name])==js_pins[name],"JS_ACCEPTED_BLOB_DRIFT="+name)
            out("JS_SYNTAX_CI_REUSED=PASS "+name)
    file_manifest=[dict(r,actual_base_blob=blob(old[r["path"]]) if old[r["path"]] is not None else None,actual_candidate_blob=blob(new[r["path"]]),installation_mode="accepted_insertion_only" if r["path"] in shared else "exact_repository_blob",original_sha256=sha(old[r["path"]]) if old[r["path"]] is not None else None,candidate_sha256=sha(new[r["path"]]),original_metadata={"uid":meta[r["path"]].st_uid,"gid":meta[r["path"]].st_gid,"mode":stat.S_IMODE(meta[r["path"]].st_mode)} if meta[r["path"]] is not None else None) for r in ROWS]
    durable(work/"manifest.json",json.dumps({"baseline":BASE,"candidate":CANDIDATE,"files":file_manifest,"env_sha256":sha(env),"env_metadata":{"uid":env_meta.st_uid,"gid":env_meta.st_gid,"mode":stat.S_IMODE(env_meta.st_mode)},"affected_tables_sha256":sha(backup),"protected":protected,"server_config":server_hashes},indent=2).encode())
    need(all((old[n] is None or get(work/"original"/n)==old[n]) and get(work/"candidate"/n)==new[n] for n in new),"RECOVERY_SOURCE_READBACK")
    out("RECOVERY_FILE_METADATA_AND_SOURCE_READBACK=PASS")
    out("RUNTIME_FILES=24; EXACT_PINS="+str(24-len(shared))+"; VERIFIED_INSERTIONS="+str(len(shared))+"; PHP_BLADE_PREFLIGHT=PASS; EXACT_JS_SYNTAX_EVIDENCE_REUSED=PASS")
    def unchanged():
        need(get(SITE/".env")==env and all(sha(get(SITE/n))==h for n,h in protected.items()) and all(sha(get(pathlib.Path(n)))==h for n,h in server_hashes.items()),"PROTECTED_SOURCE_OR_CONFIG_DRIFT")
    def install(name):
        dest=SITE/name
        need((not os.path.lexists(dest)) if old[name] is None else get(dest)==old[name],"SOURCE_DRIFT="+name)
        installed.append(name)
        write(dest,new[name],meta[name])
        command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(dest)],"SOURCE_READ="+name)
    activation_attempted=False
    migration_attempted=False
    try:
        unchanged();need(state()==initial and snapshot()==before,"PREINSTALL_RUNTIME_DRIFT")
        # Additive schema first; old application continues reading original columns.
        for name in migration_paths:install(name)
        for name in migration_paths:
            migration_attempted=True
            runphp(["artisan","migrate","--force","--no-interaction","--path="+name],"SCOPED_MIGRATION="+name,180)
            out("MIGRATION_APPLIED="+pathlib.Path(name).stem)
        mid=snapshot()
        verify_schema(before,mid);verify_records(before,mid);unchanged()
        need(same_runtime(initial,state()),"POST_MIGRATION_RUNTIME_DRIFT")
        out("TWO_ADDITIVE_MIGRATIONS_ONLY=PASS")
        # Install dependencies before callers, templates and routes.
        order=["config/short_links.php","app/Models/ShortLink.php","app/Models/SocialMediaPost.php","app/Models/AuditEvent.php","app/Support/SocialMedia/ShortLinkService.php","app/Support/SocialMedia/PostLinkShortener.php","app/Http/Controllers/ShortLinkController.php","app/Http/Controllers/Dashboard/ShortLinkManagerController.php","app/Support/SocialMedia/PublicationBatch.php","app/Support/SocialMedia/ProviderPublisher.php","app/Support/SocialMedia/VideoPublisher.php","app/Support/SocialMedia/PublicationWorker.php","app/Http/Controllers/Dashboard/SocialMediaController.php","public/js/social-media-composer.js","public/js/social-media-short-links.js","resources/views/dashboard/social-media/compose.blade.php","resources/views/dashboard/social-media/form.blade.php","resources/views/dashboard/social-media/preview.blade.php","resources/views/dashboard/social-media/short-links.blade.php","resources/views/layouts/workspace.blade.php","routes/social-media.php","routes/web.php"]
        need(set(order)==set(new)-set(migration_paths) and len(order)==22,"APPLICATION_ORDER_SCOPE")
        for name in order:install(name)
        for name,data in new.items():
            need(get(SITE/name)==data,"FINAL_SOURCE_DRIFT="+name)
            m=safe_file(SITE/name);prior=meta[name]
            need((m.st_uid,m.st_gid,stat.S_IMODE(m.st_mode))==((prior.st_uid,prior.st_gid,stat.S_IMODE(prior.st_mode)) if prior else (0,0,0o644)),"METADATA_DRIFT="+name)
        final=snapshot();verify_schema(before,final);verify_records(before,final)
        need(all(final["routes"].values()) and final["flags"]==[False,False] and not final["external_hosts"],"DISABLED_SHORT_LINK_RUNTIME")
        need(same_runtime(initial,state()),"EXISTING_RUNTIME_DRIFT")
        unchanged();health()
        out("22_APPLICATION_FILES_VERIFIED=PASS; SHORT_LINK_ROUTES=PASS; LEGACY_ROUTE_DEFINITIONS_UNCHANGED=PASS")
        out("ALL_LEGACY_POSTS_ATTACHMENTS_PUBLICATIONS_AND_APPROVALS_UNCHANGED=PASS")
        out("POST5_PRESERVED=PASS")
        # Public unknown code must fail closed, without following redirects.
        def missing():
            return command(["curl","--silent","--show-error","--noproxy","*","--resolve","bambodia.com:443:127.0.0.1","--connect-timeout","5","--max-time","15","--output","/dev/null","--write-out","%{http_code}","https://bambodia.com/s/zzzzzzzz"],"UNKNOWN_SHORT_CODE_HTTP",20).strip()
        need(missing()==b"404","DISABLED_REDIRECT_HTTP")
        unchanged()
        need(snapshot()==final and same_runtime(initial,state()),"PREACTIVATION_DRIFT")
        # After the activation attempt, never automatically revert code or
        # redirect settings: a concurrent administrator could issue a link.
        activation_attempted=True
        write(SITE/".env",candidate_env,env_meta)
        active=snapshot()
        verify_schema(before,active);verify_records(before,active)
        need(active["flags"]==[True,True] and not active["external_hosts"] and all(active["routes"].values()),"SHORT_LINK_ACTIVATION_MISMATCH")
        current_env_meta=safe_file(SITE/".env")
        need((current_env_meta.st_uid,current_env_meta.st_gid,stat.S_IMODE(current_env_meta.st_mode))==(env_meta.st_uid,env_meta.st_gid,stat.S_IMODE(env_meta.st_mode)),"ENV_METADATA_DRIFT")
        need(get(SITE/".env")==candidate_env and same_runtime(initial,state()),"ACTIVE_RUNTIME_DRIFT")
        need(all(sha(get(SITE/n))==h for n,h in protected.items()) and all(sha(get(pathlib.Path(n)))==h for n,h in server_hashes.items()),"PROTECTED_SOURCE_OR_CONFIG_DRIFT")
        health();need(missing()==b"404","UNKNOWN_SHORT_CODE_NOT_REJECTED")
        out("ONLY_TWO_SHORT_LINK_FLAGS_CHANGED=PASS")
        out("SHORT_LINK_CREATION=ENABLED; SHORT_LINK_REDIRECT=ENABLED; EXTERNAL_HOSTS=NONE")
        out("EXISTING_VIDEO_FLAGS_SCHEDULER_MCP_AND_CREDENTIALS_PRESERVED=PASS")
        out("UNKNOWN_SHORT_CODE_HTTP=404; LOCAL_HTTPS_HEALTH=PASS")
        out("SMM556_DEPLOYMENT_AND_ACTIVATION=PASS")
        out("NO_PROVIDER_OR_PUBLICATION_REQUESTS; MANUAL_SHORT_LINK_ACCEPTANCE=PENDING")
    except BaseException:
        if activation_attempted:
            out("ACTIVATION_ATTEMPTED=YES; KEEP_COMPATIBLE_CODE_AND_SCHEMA; FORWARD_REVIEW_REQUIRED")
        else:
            try:
                observed=snapshot()
                need(not observed["rows"].get("short_links") and all(r.get("publishing_body") is None and not r.get("shorten_urls") for r in observed["rows"]["social_media_posts"]),"SHORT_LINK_DATA_PRESENT")
                verify_records(before,observed)
                pending_free(state())
                # Keep additive schema and migration source files even after a
                # partial migration; never execute destructive down migrations.
                for name in reversed(installed):
                    if migration_attempted and name in migration_paths:continue
                    dest=SITE/name
                    if old[name] is None and not os.path.lexists(dest):continue
                    if old[name] is not None and get(dest)==old[name]:continue
                    need(get(dest)==new[name],"ROLLBACK_SOURCE_DRIFT="+name)
                    if old[name] is None:dest.unlink();syncdir(dest.parent)
                    else:write(dest,old[name],meta[name])
                out("SCOPED_APPLICATION_ROLLBACK=PASS; ADDITIVE_SCHEMA_RETAINED_IF_APPLIED")
            except BaseException:out("RECOVERY_REVIEW_REQUIRED; NO_DESTRUCTIVE_ROLLBACK")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM556_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("SMM556_BLOCKED="+type(e).__name__);raise SystemExit(1)
