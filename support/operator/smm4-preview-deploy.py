#!/usr/bin/env python3
"""SMM.4 scoped preview operator. No provider calls, merges or service restarts."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request

REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="d44cf2b6ad54cf1ffd361f7322924e5b63e68ff1"
BASE="e5131d3ff44502fac586b8ae92b6d2a52a79ee4b"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
FLAGS=["SOCIAL_MEDIA_MANAGER_ENABLED","SOCIAL_MEDIA_OAUTH_ENABLED","SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED","SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED","SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED"]
ROWS=json.loads(r'''[{"path":"app/Http/Controllers/Dashboard/SocialMediaAttachmentController.php","base":null,"candidate":"aa54c5df6d6fb989321a61a9728a93c8805faee9"},{"path":"app/Http/Controllers/Dashboard/SocialMediaConnectionController.php","base":null,"candidate":"517663385486208d67901c4b1443c88c94f6b0e8"},{"path":"app/Http/Controllers/Dashboard/SocialMediaController.php","base":null,"candidate":"5e30af5e82dcdfc8ff7c99553267fe2c9586bed6"},{"path":"app/Http/Controllers/Dashboard/SocialMediaPublicationController.php","base":null,"candidate":"126d19a3762d079abf19a81a924fec721c42d178"},{"path":"app/Http/Controllers/Dashboard/UserManagerController.php","base":"0ed2f8f471703147fcedf43d16e7d7e124baded9","candidate":"6177a1959ff15f476bf790af3bb723d124316239"},{"path":"app/Models/AuditEvent.php","base":"3eef90aaa2799efffc52557af2dcb2aac662dd85","candidate":"5f08cbda4f06dc847b9fbcfcf3b5be56135b8742"},{"path":"app/Models/SocialMediaAttachment.php","base":null,"candidate":"653df8c782a2cac2ed4513c796b016035409f758"},{"path":"app/Models/SocialMediaPage.php","base":null,"candidate":"64d99cfe54bb15c273780213e91fc908f9688245"},{"path":"app/Models/SocialMediaPost.php","base":null,"candidate":"91e7484af03358a85c5e6bc7d5daa87af1385d57"},{"path":"app/Models/SocialMediaPublication.php","base":null,"candidate":"1d1ee05629893f37bc52fe715878343f2d2ee4f8"},{"path":"app/Support/SocialMedia/PageAuthorization.php","base":null,"candidate":"15939b9c14f453b9224015d838404d56f7ac4839"},{"path":"app/Support/SocialMedia/ProviderPublisher.php","base":null,"candidate":"50e21a59e7e2be7f6a5c5f87aae7a336cdacec86"},{"path":"app/Support/SocialMedia/PublicationBatch.php","base":null,"candidate":"89cc22cead0d8e4821d00e56e3022f0b525b5006"},{"path":"app/Support/SocialMedia/PublicationWorker.php","base":null,"candidate":"2328ca0591d4200d6f5471a71c71e4f11b4db5c0"},{"path":"app/Support/SocialMedia/VideoPublisher.php","base":null,"candidate":"a6fad2b789ce81211393c0c16e0c1b2a44ed8ab3"},{"path":"app/Support/UserManagementAccess.php","base":"0bf504a43389af477f722e167199463b8a2d27e5","candidate":"f34ded3f8b06c21ce97ed58e9b4ec409e23ed1db"},{"path":"config/social_media.php","base":null,"candidate":"65ef20baf00550d3aa8ede906ac386900c7c4dfa"},{"path":"database/migrations/2026_12_03_230000_create_social_media_manager_tables.php","base":null,"candidate":"14d7194876150c5c304cab9c7e5f09da06f45189"},{"path":"database/migrations/2026_12_04_080000_add_social_media_publication_mode.php","base":null,"candidate":"1f0c0997b4a00812ad31d465be11709b573b05d5"},{"path":"resources/views/dashboard/social-media/compose.blade.php","base":null,"candidate":"1df4d29188543216128bff9d0e513da454802545"},{"path":"resources/views/dashboard/social-media/form.blade.php","base":null,"candidate":"6b99925ea5da57d445f851e247e800ca4c56263f"},{"path":"resources/views/dashboard/social-media/media.blade.php","base":null,"candidate":"f487344874423daebdcbe4f438f7a5d78fd241a3"},{"path":"resources/views/dashboard/social-media/overview.blade.php","base":null,"candidate":"367b0e3698bb424ea364cfb5cb17f4ccc5ed8a2b"},{"path":"resources/views/dashboard/social-media/pages.blade.php","base":null,"candidate":"1ec69951746ffafef690f94354f2cb1122652fac"},{"path":"resources/views/dashboard/social-media/posts.blade.php","base":null,"candidate":"65e3f4f4a5f3f08dfd3be941e0d709c305f836e8"},{"path":"resources/views/dashboard/social-media/preview.blade.php","base":null,"candidate":"805569326c309a897e51153b03c5f73b7600e8ad"},{"path":"resources/views/dashboard/social-media/select-pages.blade.php","base":null,"candidate":"7b6cbee5060d262a08d9b14d7d657b66f052b28e"},{"path":"resources/views/dashboard/social-media/styles.blade.php","base":null,"candidate":"d5b5aa58c4f24fa6c5fc0b7577711cb75c199efa"},{"path":"resources/views/dashboard/social-media/table.blade.php","base":null,"candidate":"d9314883e43b2c5b2ddc29552d66ab0dd3532a54"},{"path":"resources/views/layouts/workspace.blade.php","base":"eb152f83ba286f009ed747152d0c94a08775b78e","candidate":"e7ce7539b8729b3a5aaf3b36d7bcb9e7b9931109"},{"path":"routes/console.php","base":"5a4c84073290e9460fb0e36534b35ba5c7513469","candidate":"7ac28717e0189fb1b7c23f09c649af63733e2c4b"},{"path":"routes/social-media.php","base":null,"candidate":"130fea64f74c4a00c7a98548c0f4a71744e375ad"},{"path":"routes/web.php","base":"2aa1b7ef52ba6681cbeff6254736648cd471e306","candidate":"7aa62a5bfdf4d417833415dd7cff27b671fdc17b"}]''')
MIGRATIONS=[r["path"] for r in ROWS if r["path"].startswith("database/migrations/")]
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
    mkdirs(p.parent,created);p.mkdir(mode=0o700);created.append(p)
    os.chmod(p,0o755,follow_symlinks=False);safe_dir(p)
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
def env_plan(raw):
    need(b"\0" not in raw and b"\r" not in raw,"ENV_FORMAT_REVIEW")
    extra=[]
    for i,key in enumerate(FLAGS):
        pattern=rb"(?m)^[ \t]*(?:export[ \t]+)?"+key.encode()+rb"[ \t]*=.*$"
        matches=list(re.finditer(pattern,raw));need(len(matches)<=1,"DUPLICATE_FLAG="+key)
        if matches:
            need(matches[0].group()==key.encode()+b"=false","EXISTING_FLAG_REVIEW="+key)
        else: extra.append(key.encode()+b"=false")
    off=raw
    if extra: off+=(b"" if off.endswith(b"\n") else b"\n")+b"\n".join(extra)+b"\n"
    on=re.sub(rb"(?m)^SOCIAL_MEDIA_MANAGER_ENABLED=false$",b"SOCIAL_MEDIA_MANAGER_ENABLED=true",off)
    need(on!=off,"PREVIEW_FLAG_NOT_SET")
    return off,on
def main():
    parser=argparse.ArgumentParser();parser.add_argument("--apply",action="store_true");parser.add_argument("--authorize");args=parser.parse_args()
    need(not args.apply or args.authorize=="ENABLE_ADMIN_PREVIEW_ONLY","EXPLICIT_PREVIEW_AUTHORIZATION_REQUIRED")
    need(os.geteuid()==0,"ROOT_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    runtime()
    initial=state()
    need(initial["url"].rstrip("/")=="https://bambodia.com" and initial["mcp"] is True,"APP_URL_OR_OPERATIONAL_READ_DRIFT")
    need(not initial["tables"] and not initial["migrations"],"SOCIAL_SCHEMA_ALREADY_PRESENT_REVIEW")
    env=SITE/".env";original=get(env);meta=safe_file(env);off,on=env_plan(original)
    need(all(v is False or v is None for v in initial["flags"]),"PREEXISTING_SOCIAL_FLAG")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm4-",dir="/var/backups"));work.chmod(0o700)
    out("REPORT="+str(work))
    staged={};old={};metadata={};created=[];installed=[];env_changed=False;migration_started=False
    try:
        for row in ROWS:
            name=row["path"];p=SITE/name
            ancestor=p.parent
            while not ancestor.exists():ancestor=ancestor.parent
            safe_dir(ancestor)
            data=fetch(CANDIDATE,name,row["candidate"])
            if row["base"]:
                before=get(p);metadata[name]=safe_file(p);old[name]=before
                data=merge(before,fetch(BASE,name,row["base"]),data,work,name)
            else:
                need(not os.path.lexists(p),"NEW_PATH_EXISTS="+name);old[name]=None
            staged[name]=data
            staged_file=work/"candidate"/name;staged_file.parent.mkdir(parents=True,exist_ok=True);staged_file.write_bytes(data)
            if name.endswith(".php") and not name.endswith(".blade.php"):command([PHP,"-n","-l",str(staged_file)],"PHP_SYNTAX="+name)
        need(len(staged)==33 and len(MIGRATIONS)==2,"MANIFEST_COUNT")
        for name,data in old.items():
            if data is not None:
                b=work/"original"/name;b.parent.mkdir(parents=True,exist_ok=True);b.write_bytes(data)
        (work/"env.original").write_bytes(original);(work/"env.preview").write_bytes(on)
        manifest={"candidate":CANDIDATE,"base":BASE,"runtime":str(SITE),"db_fingerprint":initial["db"],"files":[{"path":k,"before":sha(old[k]) if old[k] is not None else None,"after":sha(v)} for k,v in staged.items()],"env_before":sha(original),"env_after":sha(on)}
        (work/"manifest.json").write_text(json.dumps(manifest,indent=2)+"\n")
        out("PINNED_RUNTIME_FILES=33; SHARED_RECONCILIATION=PASS; PHP_SYNTAX=PASS")
        if not args.apply:out("PREFLIGHT_ONLY=PASS; NO_LIVE_CHANGES");return
        # Recheck all original bytes before mutation; gate stays disabled throughout installation.
        for name,data in old.items():
            p=SITE/name
            need((not os.path.lexists(p)) if data is None else get(p)==data,"LIVE_SOURCE_DRIFT="+name)
        need(get(env)==original,"ENV_DRIFT")
        for name,data in staged.items():
            p=SITE/name;mkdirs(p.parent,created);write(p,data,metadata.get(name));installed.append(name)
        if off!=original:write(env,off,meta);env_changed=True
        before=state()
        need(before["db"]==initial["db"] and before["flags"]==[False]*5 and not before["missing"] and before["mcp"] is True,"INSTALLED_GATE_OFF_CHECK")
        # Read-only command and schedule inventory; never run due tasks.
        commands=json.loads(runphp(["artisan","list","--format=json","--no-ansi"],"CONSOLE_REGISTRATION"))
        need(sum(x.get("name")=="social-media:publish-due" for x in commands.get("commands",[]))==1,"SOCIAL_COMMAND_REGISTRATION")
        schedule=runphp(["artisan","schedule:list","--no-ansi"],"SCHEDULE_INVENTORY")
        need(schedule.count(b"social-media:publish-due")==1,"SOCIAL_SCHEDULE_REGISTRATION")
        out("GATE_OFF_ROUTES=PASS; SOCIAL_COMMAND_AND_SCHEDULE=PASS")
        migration_started=True
        for name in MIGRATIONS:
            runphp(["artisan","migrate","--path="+name,"--force","--no-interaction"],"SCOPED_MIGRATION="+name,180)
        after=state()
        need(after["db"]==initial["db"] and set(after["tables"])==set(TABLES) and len(after["migrations"])==2 and after["mode"] and all(n==0 for n in after["counts"].values()) and after["flags"]==[False]*5,"SCOPED_SCHEMA_CHECK")
        out("SCOPED_MIGRATIONS=2; EMPTY_SOCIAL_TABLES=4")
        write(env,on,meta);env_changed=True
        final=state()
        need(final["db"]==initial["db"] and final["flags"]==[True,False,False,False,False] and not final["missing"] and final["mcp"] is True and blob(get(SITE/MCP))==MCP_BLOB,"PREVIEW_RUNTIME_CHECK")
        for name,data in staged.items():need(get(SITE/name)==data,"FINAL_SOURCE_DRIFT="+name)
        out("LOCAL_PREVIEW_ACTIVATION=PASS")
        out("PROVIDER_OAUTH_LIVE_SCHEDULE_VIDEO=DISABLED")
        out("MANUAL_AUTHENTICATED_BROWSER_ACCEPTANCE=PENDING")
        out("PREVIEW_URL=https://bambodia.com/dashboard/social-media")
    except BaseException:
        # Before schema execution restore source and exact dotenv. After schema execution
        # retain additive migration files and gate OFF for safe diagnosis. Never drop tables.
        if installed or env_changed:
            try:
                if migration_started:write(env,off,meta);out("FAILURE_RECOVERY=GATE_OFF_ADDITIVE_SCHEMA_RETAINED")
                else:
                    if env_changed:write(env,original,meta)
                    for name in reversed(installed):
                        p=SITE/name
                        if old[name] is None:p.unlink();syncdir(p.parent)
                        else:write(p,old[name],metadata[name])
                    for p in reversed(created):
                        if p.exists() and not any(p.iterdir()):p.rmdir()
                    out("FAILURE_RECOVERY=SCOPED_SOURCE_RESTORED")
            except BaseException:out("FAILURE_RECOVERY=OPERATOR_REVIEW_REQUIRED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("SMM4_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("SMM4_BLOCKED="+type(e).__name__);raise SystemExit(1)
