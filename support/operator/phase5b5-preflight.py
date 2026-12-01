#!/usr/bin/env python3
"""Read-only host evidence. Never execute PHP via FPM or expose credentials."""
import os,sys,re,stat,subprocess,pathlib,json,hashlib
P=pathlib.Path
SITE=P("/www/wwwroot/bambodia-staging-qa")
REL=P("/var/tmp/bambodia-phase5b4-release.yb3g0spp")
REC=P("/var/backups/bambodia-phase5b4c-recovery.9z2swyqj")
PHP="/www/server/php/85/bin/php"
SOCKET="/tmp/php-cgi-85.sock"
FLAGS=["MCP_CONTRACT_MILESTONE_WRITES_ENABLED","MCP_INVOICE_LIFECYCLE_READ_ENABLED","MCP_INVOICE_LIFECYCLE_WRITE_ENABLED","INVOICES_NATIVE_ISSUANCE_ENABLED","INVOICES_ISSUANCE_ENABLED","INVOICES_BILLING_IDENTITY_APPROVED","INVOICES_NUMBERING_RECONCILED","INVOICES_VOID_ENABLED","INVOICES_PDF_ENABLED","INVOICES_PDF_MULTILINGUAL_ENABLED","INVOICES_PDF_RECOVERY_ENABLED","INVOICES_PDF_WORKER_ENABLED","INVOICES_DELIVERY_ENABLED","INVOICES_DELIVERY_WORKER_ENABLED"]
class Blocked(Exception):pass
def need(ok,msg):
    if not ok:raise Blocked(msg)
def sha(p):
    h=hashlib.sha256()
    with p.open("rb") as f:
        for b in iter(lambda:f.read(1048576),b""):h.update(b)
    return h.hexdigest()
def blob(p):
    b=p.read_bytes();return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def verify(root,name,pin):
    need(root.is_dir() and root.resolve()==root and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,"UNSAFE_PACKAGE")
    p=root/name
    need(p.is_file() and p.resolve()==p and sha(p)==pin,"PACKAGE_SEAL_DRIFT")
    subprocess.run(["sha256sum","--check","--strict","--status",name],cwd=root,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
def result(k,v):print(k+"="+str(v),flush=True)
def main():
    need(os.geteuid()==0 and len(sys.argv)==1,"ROOT_REQUIRED")
    verify(REL,"package.sha256","aee4bef97c06de9c665e641f98b4ed1a76178eaae67211d3c4f54138aaef645d")
    verify(REC,"manifest.sha256","e1a96768a7e156d0ddeba5bdef834c48d4dd9240352f2771a0377a5d99221947")
    need(SITE.resolve()==SITE and SITE.is_dir(),"SITE_PATH")
    m=json.loads((REL/"release-manifest.json").read_text())
    need(len(m["files"])==29,"MANIFEST_COUNT")
    for row in m["files"]:
        p=SITE/row["path"]
        need(p.resolve()==p,"SOURCE_SYMLINK")
        if row["before"]=="-":need(not p.exists(),"BASELINE_ADDITION")
        else:need(p.is_file() and blob(p)==row["before"],"BASELINE_DRIFT")
    result("RELEASE_AND_RECOVERY_SEALS","PASS")
    result("BASELINE_29_PATHS","PASS")
    # The previously accepted helper's credential-bearing response never leaves this process.
    helper=P(__file__).resolve().parent/"phase5b4c-db.php"
    need(blob(helper)=="5415eafd9d6200ae321e6cf69c2a344082b1eb75","DB_HELPER_DRIFT")
    proc=subprocess.run([PHP,"-d","display_errors=0","-d","log_errors=0",str(helper),"--private-parent-pipe"],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    need(proc.returncode==0,"DB_CAPTURE_FAILED")
    meta=json.loads(proc.stdout)
    need(meta["counts"]["marketplace_invoices"]==0 and meta["lifecycle_present"]==0 and meta["migration"]==0 and meta["binlog"]==0 and not meta["missing_privileges"],"DB_BASELINE_DRIFT")
    need(isinstance(meta["flags"],dict) and all(v in ["false","(false)","0",""] for v in meta["flags"].values()),"NEW_FLAGS_NOT_OFF")
    result("DATABASE_AND_DIRECT_PRIVILEGE_PREFLIGHT","PASS")
    # Match kernel listener inode to real process file descriptors, not a guessed user.
    inodes=set()
    for l in P("/proc/net/unix").read_text().splitlines()[1:]:
        v=l.split(maxsplit=7)
        if len(v)==8 and v[7]==SOCKET and v[3]=="00010000" and v[4]=="0001":inodes.add(v[6])
    need(len(inodes)==1,"FPM_LISTENER_INODE")
    ident=set();workers=[]
    for p in P("/proc").iterdir():
        if not p.name.isdecimal():continue
        try:
            exe=os.readlink(p/"exe")
            if not exe.startswith("/www/server/php/85/") or "php-fpm" not in P(exe).name:continue
            if not any(os.readlink(fd) in {"socket:["+i+"]" for i in inodes} for fd in (p/"fd").iterdir()):continue
            status=dict(line.split(":",1) for line in (p/"status").read_text().splitlines() if ":" in line)
            uid=int(status["Uid"].split()[1]);gid=int(status["Gid"].split()[1])
            if uid==0:continue
            groups=tuple(sorted(int(g) for g in status.get("Groups","").split()))
            need(os.readlink(p/"root")=="/","FPM_WORKER_CHROOT_REVIEW")
            ident.add((uid,gid,groups));workers.append(p)
        except (FileNotFoundError,ProcessLookupError,PermissionError):continue
    need(len(ident)==1 and workers,"FPM_WORKER_IDENTITY_AMBIGUOUS_OR_UNAVAILABLE")
    uid,gid,groups=next(iter(ident))
    result("FPM_SOCKET_WORKERS",len(workers))
    result("FPM_EXECUTABLE_FAMILY","PHP_85")
    result("FPM_WORKER_UID",uid);result("FPM_WORKER_GID",gid)
    expected={"DB_CONNECTION":"mysql","DB_DATABASE":meta["db"],"DB_HOST":meta["host"],"DB_PORT":meta["port"],"DB_SOCKET":meta["socket"],"DB_USERNAME":meta["user"],"DB_PASSWORD":meta["password"],"DB_PREFIX":"","DB_URL":""}
    overrides=set();present=set();conflicts=set()
    for p in workers:
        try:env=dict(x.split(b"=",1) for x in (p/"environ").read_bytes().split(b"\0") if b"=" in x)
        except (FileNotFoundError,ProcessLookupError,PermissionError):raise Blocked("FPM_PROCESS_ENV_UNAVAILABLE")
        for k,v in expected.items():
            if k.encode() in env:
                present.add(k)
                if env[k.encode()].decode(errors="replace")!=v:conflicts.add(k)
        for k in FLAGS:
            if k.encode() in env:
                overrides.add(k)
                if env[k.encode()].decode(errors="replace").strip().lower() not in ["false","(false)","0",""]:conflicts.add(k)
    result("FPM_STARTUP_DB_VARIABLES_PRESENT",len(present));result("FPM_STARTUP_NEW_FLAG_OVERRIDES",len(overrides))
    need(not conflicts,"FPM_STARTUP_ENV_CONFLICT")
    result("FPM_STARTUP_ENV_CONFLICTS",0)
    result("CONFIG_CACHE","PRESENT" if (SITE/"bootstrap/cache/config.php").exists() else "ABSENT")
    need(not (SITE/"bootstrap/cache/config.php").exists(),"CONFIG_CACHE_REVIEW_REQUIRED")
    # Check OS access with actual effective IDs and supplementary groups. No touch/mkdir.
    base=["setpriv","--reuid="+str(uid),"--regid="+str(gid),"--no-new-privs"]
    base+=["--groups="+",".join(map(str,groups))] if groups else ["--clear-groups"]
    def access(flag,path):
        return subprocess.run(base+["/usr/bin/test",flag,str(path)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==0
    for rel in ["public/index.php",".env","vendor/autoload.php"]:
        need(access("-r",SITE/rel),"FPM_REQUIRED_SOURCE_READ_DENIED")
    root=SITE/"storage/app/private/invoice-pdfs"
    need(root.resolve()==root,"PDF_PATH_SYMLINK")
    need(not root.is_relative_to(SITE/"public"),"PUBLIC_PDF_PATH")
    parent=root
    while not parent.exists():parent=parent.parent
    need(parent.is_relative_to(SITE/"storage") and parent.is_dir(),"PDF_PARENT_UNSAFE")
    need(access("-w",parent) and access("-x",parent),"PDF_PARENT_OS_ACCESS_DENIED")
    result("PRIVATE_PDF_PARENT_OS_ACCESS","PASS")
    result("PRIVATE_PDF_ROOT","PRESENT" if root.exists() else "ABSENT")
    result("PDF_ACTUAL_ATOMIC_WRITE","NOT_TESTED")
    # On-disk dependency presence, not a claim of actual worker readiness.
    for name,path,pin in [("CONSOLE_WORKER","routes/console.php","5a4c84073290e9460fb0e36534b35ba5c7513469"),("MULTILINGUAL_RENDERER","support/invoice-pdf-v2/render.py","e6587b17190c1387185d4b8d20189d0352394612")]:
        p=SITE/path
        result(name+"_PIN","MATCH" if p.is_file() and p.resolve()==p and blob(p)==pin else ("ABSENT" if not p.exists() else "DIFFERS"))
    bundle=P("/opt/bambodia-invoice-pdf-v2")
    approved=False
    try:
        def protected(p):return p.resolve()==p and p.stat().st_uid==0 and not(p.stat().st_mode&0o022)
        names={"NotoSans-Regular.ttf","NotoSans-Bold.ttf","NotoSansKhmer-Regular.ttf","NotoSansThai-Regular.ttf","NotoSansCJK-Regular.ttc"}
        manifest=bundle/"manifest.json"
        pins=json.loads(manifest.read_text())
        approved=all(protected(p) for p in (bundle,bundle/"fonts",manifest,bundle/"fonts.conf")) and set(pins)==names and set(p.name for p in (bundle/"fonts").iterdir())==names and all(protected(bundle/"fonts"/n) and sha(bundle/"fonts"/n)==pins[n] and access("-r",bundle/"fonts"/n) for n in names)
    except (OSError,ValueError,TypeError):pass
    result("PDF_FONT_BUNDLE_LOCAL_MANIFEST","MATCH" if approved else "NOT_VERIFIED")
    result("PDF_RENDERER_RUNTIME_VERSIONS","NOT_TESTED")
    result("FPM_REQUEST_LEVEL_DB_AND_INI_PARITY","NOT_VERIFIED")
    result("FPM_RUNTIME_PROBE_REQUIRED_BEFORE_INSTALL","YES")
    result("PHASE5B5_READ_ONLY_PREFLIGHT","COMPLETE")
    result("PRODUCTION_FILES_MODIFIED",0);result("PRODUCTION_DATABASE_WRITES",0);result("PRODUCTION_DEPLOYMENT","NOT_AUTHORIZED")
if __name__=="__main__":
    try:main()
    except Blocked as e:
        result("PHASE5B5_BLOCKED",str(e));sys.exit(1)
    except Exception as e:
        result("PHASE5B5_BLOCKED","UNEXPECTED_"+type(e).__name__);sys.exit(1)
