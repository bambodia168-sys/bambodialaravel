#!/usr/bin/env python3
"""SMM.7.2: install only pinned Telegram listing files; preview only."""
import fcntl, getpass, hashlib, json, os, pathlib, pwd, re, stat, subprocess, sys, tempfile, urllib.request
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="5fbdc8384fbf9da1ebf03178c7050fe6d0b8655b"
MIG="database/migrations/2026_12_08_120000_create_telegram_listing_publications.php"
MIG_NAME=pathlib.Path(MIG).stem
ROWS=[
("app/Http/Controllers/Dashboard/TelegramListingController.php",None,"0dc874f418e28a408c023f3df2c3d39c15740e8c"),
("app/Support/SocialMedia/TelegramListingPublisher.php",None,"472c2b3a7dd7ceb4cee3af40fd92fa940af59e2c"),
("config/telegram_listings.php",None,"cc54fe08f5f96b8fe05557bf7ad15814eb2f2f41"),
(MIG,None,"d256175b52da6245e53feedca72f7db9701344e2"),
("resources/views/dashboard/social-media/telegram-listing.blade.php",None,"b60590e7d1b3f84b0f194fad52c4a8f1fdb52ad6"),
("routes/social-media.php","28e263b5d08f6911396e4c5a6516cb3abdd44868","0781bf7995c281dd156561e77f970499f2b2982c"),
("resources/views/dashboard/social-media/listings.blade.php","eedc76448639bbd2d2b89f895221354cceb3d71b","f5f7ab6af61588db50b52ffc2f3ef5754d428471"),
]
KEYS=("TELEGRAM_LISTINGS_ENABLED","TELEGRAM_LISTINGS_PUBLISHING_ENABLED","TELEGRAM_LISTINGS_BOT_TOKEN","TELEGRAM_LISTINGS_CHAT_ID")
PROTECTED=["routes/web.php","routes/console.php","resources/views/layouts/main.blade.php","resources/views/layouts/workspace.blade.php","app/Http/Controllers/Api/BambodiaMcpController.php","config/social_media.php","config/short_links.php","app/Support/SocialMedia/ProviderPublisher.php","app/Support/SocialMedia/PublicationWorker.php","app/Support/SocialMedia/ShortLinkService.php","app/Support/SocialMedia/VideoPublisher.php","app/Support/SocialMedia/ListingContent.php"]
class Block(Exception): pass
def need(ok,label):
    if not ok: raise Block(label)
def out(s): print(s,flush=True)
def blob(b): return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def sha(b): return hashlib.sha256(b).hexdigest()
def command(args,label,timeout=90):
    p=subprocess.run(args,cwd=SITE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout)
    need(p.returncode==0,label+" exit="+str(p.returncode))
    return p.stdout
def php(args,label,timeout=120):
    return command(["runuser","-u",ACTOR,"--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",PHP,"-d","display_errors=0",*args],label,timeout)
def safe_dir(p):
    for d in [p,*p.parents]:
        s=d.lstat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode&0o022,"UNSAFE_DIRECTORY="+str(d))
def meta(p):
    safe_dir(p.parent)
    s=p.lstat()
    need(stat.S_ISREG(s.st_mode) and s.st_uid==0 and s.st_nlink==1 and not s.st_mode&0o022 and not os.listxattr(p,follow_symlinks=False),"UNSAFE_FILE="+str(p))
    return s
def read(p):
    meta(p);return p.read_bytes()
def syncdir(p):
    fd=os.open(p,os.O_RDONLY|os.O_DIRECTORY)
    try: os.fsync(fd)
    finally: os.close(fd)
def write(p,data,m=None):
    safe_dir(p.parent)
    if os.path.lexists(p):meta(p)
    fd,tmp=tempfile.mkstemp(prefix=".smm72-",dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            os.fchown(f.fileno(),m.st_uid if m else 0,m.st_gid if m else 0)
            os.fchmod(f.fileno(),stat.S_IMODE(m.st_mode) if m else 0o644)
            f.write(data);f.flush();os.fsync(f.fileno())
        os.replace(tmp,p);syncdir(p.parent)
    finally:
        if os.path.lexists(tmp):os.unlink(tmp)
def fetch(path,pin):
    url="https://raw.githubusercontent.com/"+REPO+"/"+CANDIDATE+"/"+path
    with urllib.request.urlopen(url,timeout=30) as r: data=r.read(2*1024*1024+1)
    need(len(data)<=2*1024*1024 and blob(data)==pin,"SOURCE_PIN="+path)
    return data
STATE=r"""
require 'vendor/autoload.php';
$a=require 'bootstrap/app.php';
$a->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=\Illuminate\Support\Facades\DB::class;$s=\Illuminate\Support\Facades\Schema::class;
if($db::getDriverName()!=='mysql')exit(41);
$identity=$db::selectOne('SELECT DATABASE() AS db, @@hostname AS host, @@port AS port');
$routes=[];foreach($a['router']->getRoutes() as $r){$routes[]=json_encode([$r->methods(),$r->uri(),$r->getName(),$r->getActionName(),$r->gatherMiddleware()],JSON_THROW_ON_ERROR);}
sort($routes);
$tables=['social_media_pages','social_media_posts','social_media_attachments','social_media_publications','short_links'];
foreach($tables as $t)if(!$s::hasTable($t))exit(42);
$m=$db::table('migrations')->orderBy('migration')->pluck('migration')->all();
$exists=$s::hasTable('telegram_listing_publications');
$columns=$exists?$s::getColumnListing('telegram_listing_publications'):[];
$indexes=$exists?$s::getIndexes('telegram_listing_publications'):[];
$unique=false;foreach($indexes as $i)if(($i['unique']??false)&&($i['columns']??[])===['listing_type','listing_public_id','chat_id'])$unique=true;
echo json_encode(['url'=>config('app.url'),'debug'=>config('app.debug'),'db'=>hash('sha256',json_encode($identity)),'routes'=>$routes,'migrations'=>$m,'exists'=>$exists,'columns'=>$columns,'unique'=>$unique,'rows'=>$exists?$db::table('telegram_listing_publications')->count():null,'flags'=>array_map(fn($k)=>config('social_media.'.$k),['enabled','oauth_enabled','live_publishing_enabled','scheduled_publishing_enabled','video_enabled','linkedin_member_publishing_enabled','linkedin_member_video_enabled']),'short'=>hash('sha256',json_encode(config('short_links'))),'mcp'=>config('mcp_operational_read.enabled'),'preview'=>config('telegram_listings.enabled',false),'publish'=>config('telegram_listings.publishing_enabled',false),'token_configured'=>is_string(config('telegram_listings.bot_token'))&&config('telegram_listings.bot_token')!=='','chat'=>(string)config('telegram_listings.chat_id','')],JSON_THROW_ON_ERROR);
"""
def state(): return json.loads(php(["-r",STATE],"RUNTIME_STATE"))
def runtime():
    need(os.geteuid()==0 and SITE.resolve()==SITE,"ROOT_OR_SITE")
    safe_dir(SITE)
    need((SITE/"artisan").is_file() and (SITE/"vendor/autoload.php").is_file(),"LARAVEL_ROOT")
    u=pwd.getpwnam(ACTOR);need((u.pw_uid,u.pw_gid)==(62000,62000),"RUNTIME_IDENTITY")
    for unit,conf in [("bambodia-http-gateway.service","/etc/bambodia/http-gateway.conf"),("bambodia-php-fpm.service","/etc/bambodia/php-fpm.conf")]:
        need(command(["systemctl","is-active",unit],"SERVICE").strip()==b"active","SERVICE_INACTIVE="+unit)
        pid=int(command(["systemctl","show","-p","MainPID","--value",unit],"PID").strip())
        need(pid>1 and conf.encode() in pathlib.Path("/proc",str(pid),"cmdline").read_bytes(),"RUNNING_CONFIG_UNCONFIRMED="+unit)
        data=pathlib.Path(conf).read_bytes()
        if "gateway" in unit:
            need(re.search(rb"(?m)^\s*fastcgi_param\s+SCRIPT_FILENAME\s+/www/wwwroot/bambodia-staging-qa/public/index\.php\s*;",data) is not None,"GATEWAY_PATH")
        else:
            need(not any(k.encode() in data for k in KEYS),"FPM_CONFIG_OVERRIDE")
            for proc in [str(pid)]+pathlib.Path("/proc",str(pid),"task",str(pid),"children").read_text().split():
                try: env=pathlib.Path("/proc",proc,"environ").read_bytes().split(b"\0")
                except FileNotFoundError:continue
                need(not any(v.startswith(k.encode()+b"=") for v in env for k in KEYS),"FPM_ENV_OVERRIDE")
    need(not os.path.lexists(SITE/"bootstrap/cache/config.php") and not list((SITE/"bootstrap/cache").glob("routes*.php")),"CONFIG_OR_ROUTE_CACHE_PRESENT")
def unchanged(before,after):
    for k in ["url","debug","db","flags","short","mcp"]:need(before[k]==after[k],"RUNTIME_DRIFT="+k)
    need(all(read(SITE/p)==protected[p] for p in PROTECTED),"PROTECTED_SOURCE_DRIFT")
def routes_check(before,after):
    old=set(before["routes"]);new=set(after["routes"])
    need(old<=new,"LEGACY_ROUTE_DRIFT")
    added=[json.loads(x) for x in new-old]
    expected={"dashboard.social-media.listings.telegram.preview","dashboard.social-media.listings.telegram.publish"}
    names=set()
    for methods,uri,name,action,middleware in added:
        need("TelegramListingController@" in action and "role:super_admin,admin" in middleware and "capability:social_media_manager" in middleware and "capability:social_media_publish" in middleware and "auth" in middleware,"TELEGRAM_ROUTE_GUARD")
        need(uri.endswith("social-media/listings/{type}/{publicId}/telegram"),"UNEXPECTED_ROUTE")
        if name in expected:names.add(name)
    need(names==expected and len(added)>=2,"TELEGRAM_ROUTE_REGISTRATION")
    out("LEGACY_ROUTES_PRESERVED=PASS; TELEGRAM_ROUTES="+str(len(added)))
def main():
    global protected
    os.umask(0o077)
    need(sys.argv[1:]==["--preview-only"],"PREVIEW_AUTHORIZATION_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    runtime()
    before=state()
    need(before["url"].rstrip("/")=="https://bambodia.com" and before["debug"] is False and before["flags"][0] is True and before["mcp"] is True,"PRODUCTION_STATE")
    need(not before["exists"] and MIG_NAME not in before["migrations"],"TELEGRAM_SCHEMA_ALREADY_PRESENT_REVIEW")
    need(before["preview"] is False and before["publish"] is False,"TELEGRAM_FLAG_ALREADY_SET")
    env=SITE/".env";em=meta(env);original=read(env)
    need(not em.st_mode&0o007 and b"\0" not in original and b"\r" not in original,"ENV_PERMISSION_OR_FORMAT")
    need(not any(re.search(rb"(?m)^\s*(?:export\s+)?"+k.encode()+rb"\s*=",original) for k in KEYS),"TELEGRAM_ENV_ALREADY_PRESENT_REVIEW")
    protected={p:read(SITE/p) for p in PROTECTED}
    stage={};old={};metadata={}
    for path,base,pin in ROWS:
        dest=SITE/path;safe_dir(dest.parent)
        if base:
            old[path]=read(dest);metadata[path]=meta(dest)
            need(blob(old[path])==base,"BASELINE_MISMATCH="+path+" LIVE="+blob(old[path]))
        else:
            need(not os.path.lexists(dest),"NEW_PATH_EXISTS="+path);old[path]=None;metadata[path]=None
        stage[path]=fetch(path,pin)
    out("RUNTIME_TARGET=PASS; PINNED_FILES=7/7; BASELINE=PASS")
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm72-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    for path,_,pin in ROWS:
        p=work/"candidate"/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(stage[path])
        if not path.endswith(".blade.php"):command([PHP,"-n","-l",str(p)],"PHP_SYNTAX="+path)
        if old[path] is not None:
            q=work/"original"/path;q.parent.mkdir(parents=True,exist_ok=True);q.write_bytes(old[path])
    (work/"env.original").write_bytes(original)
    (work/"manifest.json").write_text(json.dumps({"candidate":CANDIDATE,"files":[{"path":p,"before":sha(old[p]) if old[p] is not None else None,"after":sha(stage[p]),"uid":metadata[p].st_uid if metadata[p] else 0,"gid":metadata[p].st_gid if metadata[p] else 0,"mode":stat.S_IMODE(metadata[p].st_mode) if metadata[p] else 0o644} for p,_,_ in ROWS],"env_before":sha(original),"env_mode":stat.S_IMODE(em.st_mode),"env_uid":em.st_uid,"env_gid":em.st_gid,"db_fingerprint":before["db"]},indent=2)+"\n")
    need(os.path.exists("/dev/tty"),"TERMINAL_REQUIRED")
    token=getpass.getpass("Enter the previously verified NEW @BambodiaListingBot token (hidden): ").strip()
    need(re.fullmatch(r"[0-9]{5,20}:[A-Za-z0-9_-]{20,150}",token) is not None,"BOT_TOKEN_FORMAT")
    config=("\nTELEGRAM_LISTINGS_ENABLED=true\nTELEGRAM_LISTINGS_PUBLISHING_ENABLED=false\nTELEGRAM_LISTINGS_BOT_TOKEN="+token+"\nTELEGRAM_LISTINGS_CHAT_ID=-1004331880380\n").encode()
    del token
    planned=original+config
    installed=[];env_changed=False;migration_started=False
    try:
        need(read(env)==original,"ENV_DRIFT")
        need(all(read(SITE/p)==protected[p] for p in PROTECTED),"PROTECTED_SOURCE_DRIFT")
        for p,_,_ in ROWS:
            need((read(SITE/p)==old[p]) if old[p] is not None else not os.path.lexists(SITE/p),"SOURCE_DRIFT="+p)
        for p,_,_ in ROWS:
            installed.append(p);write(SITE/p,stage[p],metadata[p])
            need(read(SITE/p)==stage[p],"INSTALL_FINGERPRINT="+p)
            command(["runuser","-u",ACTOR,"--","test","-r",str(SITE/p)],"RUNTIME_READ="+p)
        middle=state();unchanged(before,middle);routes_check(before,middle)
        need(middle["migrations"]==before["migrations"] and not middle["exists"] and middle["preview"] is False and middle["publish"] is False,"PRE_MIGRATION_GATES")
        # Run exactly the single new migration, never unrelated pending migrations.
        migration_started=True
        php(["artisan","migrate","--path="+MIG,"--force","--no-interaction"],"SCOPED_MIGRATION",180)
        after=state();unchanged(before,after)
        need(set(after["migrations"])==set(before["migrations"])|{MIG_NAME} and len(after["migrations"])==len(before["migrations"])+1,"MIGRATION_SCOPE")
        need(after["exists"] and after["unique"] and after["rows"]==0 and set(after["columns"])=={"id","listing_type","listing_public_id","chat_id","created_by","status","body","message_id","created_at","updated_at"},"TELEGRAM_SCHEMA")
        out("ADDITIVE_MIGRATION=1/1_PASS; DUPLICATE_INDEX=PASS")
        need(read(env)==original,"ENV_DRIFT")
        env_changed=True;write(env,planned,em)
        command(["runuser","-u",ACTOR,"--","test","-r",str(env)],"ENV_RUNTIME_READ")
        php(["artisan","view:clear","--no-interaction"],"VIEW_CLEAR")
        final=state();unchanged(before,final);routes_check(before,final)
        need(final["migrations"]==after["migrations"] and final["exists"] and final["unique"] and final["rows"]==0,"SCHEMA_DRIFT")
        need(final["preview"] is True and final["publish"] is False and final["token_configured"] is True and final["chat"]=="-1004331880380","PREVIEW_CONFIG")
        need(read(env)==planned and all(read(SITE/p)==stage[p] for p,_,_ in ROWS),"FINAL_FINGERPRINT")
        # Public unauthenticated GET only; no provider request.
        with urllib.request.urlopen("https://bambodia.com/",timeout=30) as response:need(response.status==200,"HTTP_SMOKE")
        out("PRODUCTION_FILES=7/7_PASS")
        out("EXISTING_SOURCE_AND_RUNTIME_FLAGS=PRESERVED")
        out("TELEGRAM_PREVIEW=ENABLED; TELEGRAM_LIVE_PUBLISHING=DISABLED")
        out("TELEGRAM_PUBLICATION_RECORDS=0; TELEGRAM_MESSAGES_SENT_BY_OPERATOR=NONE")
        out("HTTP_SMOKE_TEST=PASS")
        out("SMM72_INSTALLATION=PASS")
    except BaseException:
        # Never roll back or drop a table after any migration attempt.
        # Restore dotenv first to disable preview/publishing; retain additive source
        # after migration starts for investigation, not a destructive rollback.
        if env_changed:
            try:
                if read(env)==planned:write(env,original,em);out("TELEGRAM_ENV_RESTORED")
                else:out("ENV_DRIFT_MANUAL_REVIEW")
            except BaseException:out("ENV_RECOVERY_FAILED_MANUAL_REVIEW")
        if not migration_started:
            for p in reversed(installed):
                try:
                    dest=SITE/p
                    if not os.path.lexists(dest):continue
                    current=read(dest)
                    if current!=stage[p]:
                        if current!=old[p]:out("FILE_DRIFT_MANUAL_REVIEW="+p)
                        continue
                    if old[p] is None:dest.unlink();syncdir(dest.parent)
                    else:write(dest,old[p],metadata[p])
                except BaseException:out("FILE_RECOVERY_FAILED="+p)
            out("PRE_MIGRATION_SOURCE_RECOVERY_ATTEMPTED")
        else:out("ADDITIVE_SCHEMA_AND_SOURCE_RETAINED_FOR_REVIEW; NO_DROP_OR_ROLLBACK")
        raise
if __name__=="__main__":
    try: main()
    except Block as e:out("SMM72_BLOCKED="+str(e));sys.exit(1)
    except BaseException as e:out("SMM72_BLOCKED="+type(e).__name__);sys.exit(1)
