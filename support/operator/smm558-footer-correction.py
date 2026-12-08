#!/usr/bin/env python3
"""Repository-accepted two-file footer correction; explicit apply authorization required."""
import argparse, fcntl, hashlib, json, os, pathlib, pwd, re, stat, subprocess, tempfile, urllib.request
REPO="bambodia168-sys/bambodialaravel"
CANDIDATE="b59544f1e1364eb1ded01d43b91f3ecdb5012820"
MERGED="f72fb24a5df5f218b2bdb92a2351f87e3b2d7142"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
ACTOR="bambodia-invoice"
CSS="public/css/footer-two-tone-themes.css"
LAYOUT="resources/views/layouts/main.blade.php"
ROWS=[{"path":CSS},{"path":LAYOUT}]
BASE_CSS="f6a2330777f723ea966cff8dc7b7fa7a06f537ce"
NEW_CSS="86deb447df50e9a583396b5998c1f07889b44833"
BASE_LAYOUT="a105c5caac490d9e2bfcc1567a2fcac767aaae6b"
NEW_LAYOUT="69b163958275d891a497093fc43fc9316481ea91"
BASE="a9370e056da9452962e6506a1ada002767d1e1fc"
OLD=b"{{ asset('css/footer-two-tone-themes.css') }}?v=4"
NEW=b"{{ asset('css/footer-two-tone-themes.css') }}?v=5"
PROTECTED={
 "app/Http/Controllers/Dashboard/ShortLinkManagerController.php":"f26c048bf8f9ef94c0dc4edf2cb3d9bd6696b196",
 "public/js/social-media-short-links.js":"23a3af6f9d40eedbcc958c2715c4cac36b01d1b6",
 "resources/views/dashboard/social-media/short-links.blade.php":"071a40a4eb4fc0f52f80f81b382c0563e5a00cf8",
 "public/js/social-media-composer.js":"62599bc39c8a4f851b0b1d24120e84cb15b87ea1",
 "resources/views/dashboard/social-media/form.blade.php":"d309b85391fac3c326f305b3a52db5aeab2d495b",
 "app/Http/Controllers/Api/BambodiaMcpController.php":"15271472a445485626c7803dc4984afe357e74e7"
}
RUNS={48052025421:"pull_request",48052025434:"pull_request",48052025404:"pull_request",48052025403:"pull_request",48052025538:"pull_request",48052014027:"push"}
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
    if(!is_array($input)||!isset($input['path'],$input['absolute_path'],$input['source'])||!is_string($input['source'])||!is_string($input['path'])||!preg_match('~\Aresources/views/(?:dashboard/social-media/[a-z-]+|layouts/(?:workspace|main))\.blade\.php\z~D',$input['path']))throw new \RuntimeException('Invalid pinned template payload');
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




def api(path):
    req=urllib.request.Request("https://api.github.com/repos/"+REPO+path,headers={"Accept":"application/vnd.github+json","User-Agent":"bambodia-footer-correction"})
    with urllib.request.urlopen(req,timeout=30) as response:
        return json.loads(response.read(2*1024*1024))
def health(path):
    return command(["curl","--fail","--silent","--show-error","--noproxy","*","--resolve","bambodia.com:443:127.0.0.1","--connect-timeout","5","--max-time","25","https://bambodia.com"+path],"HTTPS_SMOKE="+path,timeout=30)
def backup(path,data):
    path.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
    with path.open("xb") as f:
        f.write(data); f.flush(); os.fsync(f.fileno())
    syncdir(path.parent)
def main():
    os.umask(0o077)
    p=argparse.ArgumentParser()
    p.add_argument("--apply",action="store_true")
    p.add_argument("--authorize")
    args=p.parse_args()
    need(os.geteuid()==0,"ROOT_REQUIRED")
    need(args.apply and args.authorize=="UPDATE_TWO_FOOTER_FILES_ONLY","AUTHORIZATION_REQUIRED")
    lock=os.open("/var/lock/bambodia-phase5c4c3.lock",os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW,0o600)
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    pr=api("/pulls/218")
    need(pr.get("merged") is True and pr.get("merge_commit_sha")==MERGED and pr.get("head",{}).get("sha")==CANDIDATE,"MERGED_PR_PIN")
    for run,event in RUNS.items():
        q=api("/actions/runs/"+str(run))
        need(q.get("head_sha")==CANDIDATE and q.get("event")==event and q.get("status")=="completed" and q.get("conclusion")=="success","CI_PIN="+str(run))
    out("MERGED_PR218_AND_SIX_CI=PASS")
    safe_dir(SITE)
    need(SITE.resolve()==SITE and (SITE/"artisan").is_file() and (SITE/"vendor/autoload.php").is_file(),"RUNTIME_PATH")
    u=pwd.getpwnam(ACTOR);need((u.pw_uid,u.pw_gid)==(62000,62000),"RUNTIME_IDENTITY")
    for unit in ("bambodia-php-fpm.service","bambodia-http-gateway.service"):
        need(command(["systemctl","is-active",unit],"SERVICE").strip()==b"active","SERVICE_INACTIVE="+unit)
    gw=get(pathlib.Path("/etc/bambodia/http-gateway.conf"))
    need(re.search(rb"(?m)^\\s*fastcgi_param\\s+SCRIPT_FILENAME\\s+/www/wwwroot/bambodia-staging-qa/public/index\\.php\\s*;",gw) is not None,"GATEWAY_PATH")
    need(pathlib.Path("/var/backups/bambodia-smm558-table-kc1_5k3h/accepted.json").is_file(),"SHORT_LINK_RECOVERY_RECEIPT")
    out("RUNTIME_TARGET=PASS")
    old={k:get(SITE/k) for k in (CSS,LAYOUT)}
    meta={k:safe_file(SITE/k) for k in old}
    need(blob(old[CSS]) in (BASE_CSS,NEW_CSS),"FOOTER_CSS_DRIFT")
    repo_old=fetch(BASE,LAYOUT,BASE_LAYOUT)
    repo_new=fetch(MERGED,LAYOUT,NEW_LAYOUT)
    need(repo_old.count(OLD)==1 and repo_old.replace(OLD,NEW,1)==repo_new,"REPOSITORY_LAYOUT_CHANGE_SCOPE")
    need(old[LAYOUT].count(OLD)+old[LAYOUT].count(NEW)==1,"LOCAL_LAYOUT_VERSION_DRIFT")
    need(b'<footer class="site-footer">' in old[LAYOUT] and b"footer-social" in old[LAYOUT],"LOCAL_LAYOUT_FOOTER_MISSING")
    candidate={CSS:fetch(MERGED,CSS,NEW_CSS),LAYOUT:old[LAYOUT].replace(OLD,NEW,1)}
    changed=[k for k in old if old[k]!=candidate[k]]
    def verify_protected():
        for path,pin in PROTECTED.items():
            need(blob(get(SITE/path))==pin,"PROTECTED_SOURCE_DRIFT="+path)
        need(sha(get(SITE/".env"))==env,"ENV_DRIFT")
        for path,digest in shared.items():
            need(sha(get(SITE/path))==digest,"SHARED_SOURCE_DRIFT="+path)
    env=sha(get(SITE/".env"))
    shared={path:sha(get(SITE/path)) for path in ("routes/web.php","resources/views/layouts/workspace.blade.php","app/Models/SiteSocialLink.php","resources/views/components/icon.blade.php","routes/social-media.php")}
    verify_protected()
    out("SHORT_LINKS_COMPOSER_MCP_AND_SHARED_SOURCE=PASS")
    health("/up")
    if not changed:
        out("FOOTER_ALREADY_CORRECTED=PASS; NO_FILES_CHANGED");return
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-smm558-footer-",dir="/var/backups"))
    out("RECOVERY="+str(work))
    for path in changed:
        backup(work/"original"/path,old[path])
        backup(work/"candidate"/path,candidate[path])
        need(get(work/"original"/path)==old[path] and get(work/"candidate"/path)==candidate[path],"RECOVERY_READBACK")
    backup(work/"manifest.json",json.dumps({"merged":MERGED,"files":[{"path":k,"old_blob":blob(old[k]),"new_blob":blob(candidate[k]),"old_sha256":sha(old[k]),"new_sha256":sha(candidate[k]),"uid":meta[k].st_uid,"gid":meta[k].st_gid,"mode":stat.S_IMODE(meta[k].st_mode)} for k in changed]},indent=2).encode())
    if LAYOUT in changed:compile_blade(LAYOUT,candidate[LAYOUT],work)
    installed=[]
    try:
        for path in changed:
            need(get(SITE/path)==old[path],"LIVE_SOURCE_DRIFT="+path)
            installed.append(path)
            write(SITE/path,candidate[path],meta[path])
        for path in old:
            need(get(SITE/path)==candidate[path],"INSTALL_READBACK="+path)
            st=safe_file(SITE/path)
            need((st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))==(meta[path].st_uid,meta[path].st_gid,stat.S_IMODE(meta[path].st_mode)),"METADATA_DRIFT="+path)
        verify_protected()
        if LAYOUT in changed:runphp(["artisan","view:clear"],"BLADE_CACHE_CLEAR")
        health("/up")
        page=health("/")
        need(b"footer-two-tone-themes.css?v=5" in page and b"footer-social" in page,"PUBLIC_FOOTER_HTML")
        need(health("/css/footer-two-tone-themes.css?v=5")==candidate[CSS],"SERVED_CSS_BYTES")
        backup(work/"accepted.json",json.dumps({"merged":MERGED,"files_updated":changed,"protected_sources_preserved":True,"manual_visual_acceptance":"pending"},indent=2).encode())
        out("FOOTER_FILES_UPDATED="+str(len(changed))+"; LOCAL_LAYOUT_CUSTOMIZATIONS_PRESERVED=PASS")
        out("SHORT_LINKS_COMPOSER_MCP_AND_SHARED_SOURCE_UNCHANGED=PASS")
        out("PUBLIC_FOOTER_HTML_AND_SERVED_CSS=PASS; FOOTER_CORRECTION_DEPLOYMENT=PASS")
        out("NO_MIGRATIONS; NO_PROVIDER_REQUESTS; NO_EXPLICIT_DATABASE_WRITES; MANUAL_MOBILE_VISUAL_ACCEPTANCE=PENDING")
    except BaseException:
        try:
            for path in reversed(installed):
                live=get(SITE/path)
                if live==old[path]:continue
                need(live==candidate[path],"ROLLBACK_SOURCE_DRIFT="+path)
                write(SITE/path,old[path],meta[path])
            if LAYOUT in installed:runphp(["artisan","view:clear"],"ROLLBACK_VIEW_CLEAR")
            need(all(get(SITE/k)==v for k,v in old.items()),"ROLLBACK_READBACK")
            out("FOOTER_ROLLBACK=PASS")
        except BaseException:out("RECOVERY_REVIEW_REQUIRED")
        raise
if __name__=="__main__":
    try:main()
    except Block as e:out("FOOTER_CORRECTION_BLOCKED="+str(e));raise SystemExit(1)
    except BaseException as e:out("FOOTER_CORRECTION_BLOCKED="+type(e).__name__);raise SystemExit(1)
