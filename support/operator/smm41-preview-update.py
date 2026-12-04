#!/usr/bin/env python3
"""SMM.4 scoped preview operator. No provider calls, merges or service restarts."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request

REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="17c9fa807580e5b0afc1b9bbc817222d3e85c90b"
BASE="d44cf2b6ad54cf1ffd361f7322924e5b63e68ff1"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
FLAGS=["SOCIAL_MEDIA_MANAGER_ENABLED","SOCIAL_MEDIA_OAUTH_ENABLED","SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED","SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED","SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED"]
ROWS=json.loads(r'''[{"path":"app/Http/Controllers/Dashboard/SocialMediaAttachmentController.php","base":"aa54c5df6d6fb989321a61a9728a93c8805faee9","candidate":"b660e67c9d38de66031ff8656a3739d774a50c02"},{"path":"app/Http/Controllers/Dashboard/SocialMediaController.php","base":"5e30af5e82dcdfc8ff7c99553267fe2c9586bed6","candidate":"5e7bbc6aeb01cfc7c97d12272bc706f63c0ca2ff"},{"path":"resources/views/dashboard/social-media/compose.blade.php","base":"1df4d29188543216128bff9d0e513da454802545","candidate":"cde2815ae24e98fd6c81cb0a7bdec937ddaf00a8"},{"path":"resources/views/dashboard/social-media/form.blade.php","base":"6b99925ea5da57d445f851e247e800ca4c56263f","candidate":"f49f994b92d19c185c682136b93cc83f851b4760"},{"path":"resources/views/dashboard/social-media/overview.blade.php","base":"367b0e3698bb424ea364cfb5cb17f4ccc5ed8a2b","candidate":"87461fae2cfba73d7496c287822f45b3bb9f0754"},{"path":"resources/views/dashboard/social-media/pages.blade.php","base":"1ec69951746ffafef690f94354f2cb1122652fac","candidate":"63fcea2c82552c718de1a60d84cbd3aa45a749a8"},{"path":"resources/views/dashboard/social-media/preview.blade.php","base":"805569326c309a897e51153b03c5f73b7600e8ad","candidate":"407631e49a2f91111be24d3270af990c7c4f7860"},{"path":"resources/views/dashboard/social-media/styles.blade.php","base":"d5b5aa58c4f24fa6c5fc0b7577711cb75c199efa","candidate":"4d72091eb1afe8ac44893138311841ff06df3569"}]''')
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
def mkdirs(p,created):
    if p.exists(): safe_dir(p);return
    mkdirs(p.parent,created);p.mkdir(mode=0o755);created.append(p);safe_dir(p)
def reconcile_console(live,base,new):
    # The accepted console change is append-only. Preserve every existing byte,
    # including newer invoice worker registrations. No textual conflict override.
    need(new.startswith(base),"CONSOLE_DELTA_NOT_APPEND_ONLY")
    suffix=new[len(base):]
    need(suffix.startswith(b"\n\n// Use the existing Laravel scheduler; no additional cron entry.\n") and suffix.count(b"social-media:publish-due")==2 and suffix.endswith(b"->runInBackground();\n"),"CONSOLE_DELTA_UNEXPECTED")
    need(live.startswith(b"<?php") and b"?>" not in live and b"\x00" not in live,"CONSOLE_PHP_BOUNDARY_REVIEW")
    for facade in (b"use Illuminate\\Support\\Facades\\Artisan;",b"use Illuminate\\Support\\Facades\\Schedule;"):
        need(live.count(facade)==1,"CONSOLE_FACADE_REVIEW")
    if live.endswith(suffix) and live.count(b"social-media:publish-due")==2:
        return live
    need(b"social-media:publish-due" not in live and b"SocialMedia\\PublicationWorker" not in live,"CONSOLE_SOCIAL_REGISTRATION_ALREADY_PRESENT_REVIEW")
    merged=live+suffix
    need(merged[:len(live)]==live,"CONSOLE_EXISTING_BYTES_DRIFT")
    out("CONSOLE_APPEND_ONLY_RECONCILIATION=PASS; EXISTING_BYTES_PRESERVED")
    return merged
def merge(live,base,new,work,path):
    if path=="routes/console.php":return reconcile_console(live,base,new)
    if live==new:return live
    if live==base:return new
    # Only a conflict-free three-way merge is permitted for newer shared live source.
    a,b,c=(work/(x+".merge") for x in ("live","base","candidate"))
    for p,d in [(a,live),(b,base),(c,new)]:p.write_bytes(d)
    p=subprocess.run(["git","merge-file","-p",str(a),str(b),str(c)],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    need(p.returncode==0,"SHARED_FILE_CONFLICT="+path)
    return p.stdout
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
$missing=[];foreach($names as $n){if(!$routes->getByName('dashboard.social-media.'.$n))$missing[]=$n;}
echo json_encode(['url'=>config('app.url'),'db'=>hash('sha256',json_encode($identity)),'tables'=>$present,'counts'=>$counts,'migrations'=>$migrations,'mode'=>$schema::hasTable('social_media_publications')&&$schema::hasColumn('social_media_publications','mode'),'flags'=>array_map(fn($k)=>config('social_media.'.$k),['enabled','oauth_enabled','live_publishing_enabled','scheduled_publishing_enabled','video_enabled']),'mcp'=>config('mcp_operational_read.enabled'),'missing'=>$missing],JSON_THROW_ON_ERROR);
'''
def state():
    return json.loads(runphp(["-r",PHP_STATE],"LOCAL_RUNTIME_CHECK"))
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
SOURCE_DIRECTORY_PINS=json.loads(r'''[{"path":"app/Support/SocialMedia/PageAuthorization.php","base":null,"candidate":"15939b9c14f453b9224015d838404d56f7ac4839"},{"path":"app/Support/SocialMedia/ProviderPublisher.php","base":null,"candidate":"50e21a59e7e2be7f6a5c5f87aae7a336cdacec86"},{"path":"app/Support/SocialMedia/PublicationBatch.php","base":null,"candidate":"89cc22cead0d8e4821d00e56e3022f0b525b5006"},{"path":"app/Support/SocialMedia/PublicationWorker.php","base":null,"candidate":"2328ca0591d4200d6f5471a71c71e4f11b4db5c0"},{"path":"app/Support/SocialMedia/VideoPublisher.php","base":null,"candidate":"a6fad2b789ce81211393c0c16e0c1b2a44ed8ab3"},{"path":"resources/views/dashboard/social-media/compose.blade.php","base":null,"candidate":"1df4d29188543216128bff9d0e513da454802545"},{"path":"resources/views/dashboard/social-media/form.blade.php","base":null,"candidate":"6b99925ea5da57d445f851e247e800ca4c56263f"},{"path":"resources/views/dashboard/social-media/media.blade.php","base":null,"candidate":"f487344874423daebdcbe4f438f7a5d78fd241a3"},{"path":"resources/views/dashboard/social-media/overview.blade.php","base":null,"candidate":"367b0e3698bb424ea364cfb5cb17f4ccc5ed8a2b"},{"path":"resources/views/dashboard/social-media/pages.blade.php","base":null,"candidate":"1ec69951746ffafef690f94354f2cb1122652fac"},{"path":"resources/views/dashboard/social-media/posts.blade.php","base":null,"candidate":"65e3f4f4a5f3f08dfd3be941e0d709c305f836e8"},{"path":"resources/views/dashboard/social-media/preview.blade.php","base":null,"candidate":"805569326c309a897e51153b03c5f73b7600e8ad"},{"path":"resources/views/dashboard/social-media/select-pages.blade.php","base":null,"candidate":"7b6cbee5060d262a08d9b14d7d657b66f052b28e"},{"path":"resources/views/dashboard/social-media/styles.blade.php","base":null,"candidate":"d5b5aa58c4f24fa6c5fc0b7577711cb75c199efa"},{"path":"resources/views/dashboard/social-media/table.blade.php","base":null,"candidate":"d9314883e43b2c5b2ddc29552d66ab0dd3532a54"}]''')
def repair_source_directories(apply,work):
    # Original installer ran under umask 077. mkdir(0755) therefore created
    # 0700 directories even though source files were explicitly chmod'ed 0644.
    # Only the two newly introduced, fingerprint-verified source directories
    # are eligible. Never change storage, .env, private media or ancestors.
    groups={}
    for row in SOURCE_DIRECTORY_PINS:
        groups.setdefault(str(pathlib.Path(row["path"]).parent),[]).append(row)
    need(set(groups)=={"app/Support/SocialMedia","resources/views/dashboard/social-media"},"DIRECTORY_SCOPE")
    current_pins={r["path"]:r["candidate"] for r in ROWS}
    plan=[]
    for name,entries in sorted(groups.items()):
        directory=SITE/name
        safe_dir(directory)
        st=directory.lstat()
        mode=stat.S_IMODE(st.st_mode)
        need(st.st_uid==0 and st.st_gid==0 and mode in (0o700,0o755) and not os.listxattr(directory,follow_symlinks=False),"DIRECTORY_METADATA_REVIEW="+name)
        need(set(x.name for x in directory.iterdir())=={pathlib.Path(x["path"]).name for x in entries},"DIRECTORY_CONTENT_REVIEW="+name)
        for row in entries:
            file=SITE/row["path"]
            file_st=safe_file(file)
            need(file_st.st_uid==0 and file_st.st_gid==0 and stat.S_IMODE(file_st.st_mode)==0o644,"SOURCE_FILE_METADATA_REVIEW="+row["path"])
            need(blob(get(file)) in (row["candidate"],current_pins.get(row["path"])),"SOURCE_FILE_DRIFT="+row["path"])
        plan.append((name,directory,mode,entries))
        out("SOURCE_DIRECTORY_MODE="+name+" "+format(mode,"04o"))
    (work/"source-directory-permissions.json").write_text(json.dumps([{"path":n,"before":format(m,"04o"),"after":"0755"} for n,d,m,e in plan],indent=2)+"\n")
    if not apply and any(mode!=0o755 for name,directory,mode,entries in plan):
        out("PREFLIGHT_ONLY=PASS; SOURCE_DIRECTORY_REPAIR_REQUIRED")
        return False
    repaired=[]
    try:
        for name,directory,mode,entries in plan:
            if mode!=0o755:
                need(stat.S_IMODE(directory.lstat().st_mode)==mode,"DIRECTORY_MODE_DRIFT="+name)
                os.chmod(directory,0o755,follow_symlinks=False)
                repaired.append((directory,mode))
                syncdir(directory.parent)
            for row in entries:
                command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(SITE/row["path"])],"RUNTIME_SOURCE_READ="+row["path"])
        out("SOURCE_DIRECTORY_ACCESS=PASS; FILES_READABLE=15; DIRECTORIES_REPAIRED="+str(len(repaired)))
    except BaseException:
        for directory,mode in reversed(repaired):
            os.chmod(directory,mode,follow_symlinks=False)
        out("DIRECTORY_PERMISSION_RECOVERY=PASS")
        raise
    # Retain the independently verified repair even if the optional UI update
    # subsequently fails. The original preview needs these same directories.
    return True

def compile_blade(name,data,work):
    # No dependence on register_argc_argv or a relative source filename.
    # Python already verified each live regular file and its pinned bytes.
    # The compiler operates on candidate strings, not the on-disk template.
    # Give it the explicit, verified absolute path rather than asking the
    # bootstrapped CLI application to locate the file via base_path().
    need(any(r["path"]==name for r in ROWS) and name.endswith(".blade.php"),"BLADE_MANIFEST_PATH")
    live=SITE/name
    safe_file(live)
    command(["runuser","-u",ACTOR,"--","/usr/bin/test","-r",str(live)],"BLADE_OS_READ_PERMISSION="+name)
    php=r'''$stage='bootstrap';
try {
    require 'vendor/autoload.php';
    $a=require 'bootstrap/app.php';
    $a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $stage='input';
    $input=json_decode(file_get_contents('php://stdin'),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($input)||!isset($input['path'],$input['absolute_path'],$input['source'])||!is_string($input['source'])||!is_string($input['path'])||!preg_match('~\Aresources/views/dashboard/social-media/[a-z-]+\.blade\.php\z~D',$input['path']))throw new \RuntimeException('Invalid pinned template payload');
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
    if not probe["base_matches"] or not probe["php_is_file"] or not probe["php_readable"]:
        raise Block("PHP_TEMPLATE_PATH_REVIEW="+name)
    out("BLADE_TEMPLATE=PASS "+name)

def main():
    p=argparse.ArgumentParser();p.add_argument("--apply",action="store_true");p.add_argument("--authorize");a=p.parse_args()
    need(not a.apply or a.authorize=="UPDATE_ADMIN_PREVIEW_ONLY","EXPLICIT_AUTHORIZATION_REQUIRED")
    need(os.geteuid()==0,"ROOT_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    runtime()
    initial=state()
    need(initial["url"].rstrip("/")=="https://bambodia.com" and initial["mcp"] is True and initial["flags"]==[True,False,False,False,False] and set(initial["tables"])==set(TABLES) and len(initial["migrations"])==2 and initial["mode"] and not initial["missing"],"PREVIEW_BASELINE_DRIFT")
    env=get(SITE/".env")
    console=get(SITE/"routes/console.php")
    routes=get(SITE/"routes/web.php")
    old={};new={};meta={};installed=[]
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm41-",dir="/var/backups"));work.chmod(0o700)
    out("REPORT="+str(work))
    need(len(ROWS)==8,"SCOPE_COUNT")
    for row in ROWS:
        name=row["path"];dest=SITE/name
        data=get(dest);meta[name]=safe_file(dest);old[name]=data
        need(blob(data) in (row["base"],row["candidate"]),"LIVE_SOURCE_DRIFT="+name)
        new[name]=fetch(CANDIDATE,name,row["candidate"])
        for folder,contents in [("original",data),("candidate",new[name])]:
            q=work/folder/name;q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(contents)
        if not name.endswith(".blade.php"):command([PHP,"-n","-l",str(work/"candidate"/name)],"PHP_SYNTAX="+name)
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"files":[{"path":k,"before":sha(old[k]),"after":sha(v)} for k,v in new.items()],"env_sha256":sha(env),"console_sha256":sha(console),"routes_sha256":sha(routes)},indent=2)+"\n")
    out("PINNED_RUNTIME_FILES=8; PHP_SYNTAX=PASS")
    if not repair_source_directories(a.apply,work):return
    for name,data in new.items():
        if name.endswith(".blade.php"):compile_blade(name,data,work)
    out("BLADE_PREFLIGHT_COMPILATION=PASS")
    if not a.apply:out("PREFLIGHT_ONLY=PASS");return
    try:
        for name,data in old.items():need(get(SITE/name)==data,"LIVE_SOURCE_DRIFT="+name)
        need(get(SITE/".env")==env,"ENV_DRIFT")
        for name,data in new.items():
            if old[name]!=data:write(SITE/name,data,meta[name]);installed.append(name)
        final=state()
        need(final["db"]==initial["db"] and final["flags"]==initial["flags"] and final["mcp"] is True and final["tables"]==initial["tables"] and final["migrations"]==initial["migrations"] and final["mode"] and not final["missing"],"POSTINSTALL_RUNTIME_DRIFT")
        need(get(SITE/".env")==env and get(SITE/"routes/console.php")==console and get(SITE/"routes/web.php")==routes and blob(get(SITE/MCP))==MCP_BLOB,"UNRELATED_SOURCE_DRIFT")
        for name,data in new.items():need(get(SITE/name)==data,"FINAL_SOURCE_DRIFT="+name)
        # The exact installed bytes match the preflight-compiled candidates.
        out("BLADE_COMPILATION=PASS")
        out("LOCAL_REFINED_PREVIEW=PASS")
        out("ENV_SCHEDULER_ROUTES_MCP_UNCHANGED=PASS")
        out("MIGRATIONS_EXECUTED=0; PROVIDER_OAUTH_LIVE_SCHEDULE_VIDEO=DISABLED")
        out("MANUAL_AUTHENTICATED_BROWSER_ACCEPTANCE=PENDING")
    except BaseException:
        try:
            for name in reversed(installed):
                need(get(SITE/name)==new[name],"ROLLBACK_SOURCE_DRIFT="+name)
                write(SITE/name,old[name],meta[name])
            out("FAILURE_RECOVERY=SCOPED_FILES_RESTORED")
        except BaseException:out("FAILURE_RECOVERY=OPERATOR_REVIEW_REQUIRED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM41_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("SMM41_BLOCKED="+type(e).__name__);raise SystemExit(1)
