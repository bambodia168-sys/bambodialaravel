#!/usr/bin/env python3
"""Focused read-only request-configuration provenance. No PHP/FastCGI execution."""
import os,sys,re,pathlib,glob,stat
P=pathlib.Path
SITE=P("/www/wwwroot/bambodia-staging-qa")
SOCK="/tmp/php-cgi-85.sock"
PHPROOT=P("/www/server/php/85")
NGROOT=P("/www/server/nginx/conf")
VHOST=P("/www/server/panel/vhost/nginx/bambodia.com.conf")
class Blocked(Exception):pass
def need(ok,k):
    if not ok:raise Blocked(k)
def out(k,v):print(k+"="+str(v),flush=True)
def plain(p):
    return p.is_file() and p.resolve()==p
def read(p):
    need(plain(p),"CONFIG_PATH_REVIEW")
    return p.read_text(errors="replace")
def text_without_comments(s):
    return "\n".join(l for l in s.splitlines() if not l.lstrip().startswith(("#",";")))
def expand(roots,pattern_reader,base,allowed):
    seen=set();files={};unresolved=0
    while roots:
        p=roots.pop()
        if p in seen:continue
        seen.add(p)
        if not plain(p) or not any(p.is_relative_to(a) for a in allowed):
            unresolved+=1;continue
        src=text_without_comments(read(p));files[p]=src
        for raw in pattern_reader(src):
            raw=raw.strip().strip('"').strip("'")
            path=P(raw) if raw.startswith("/") else base/raw
            if "$" in str(path) or ".." in path.parts or not any(path.is_relative_to(a) for a in allowed):
                unresolved+=1;continue
            matches=glob.glob(str(path))
            if not matches:
                # Nginx wildcard include may legitimately be empty.
                if not any(c in str(path) for c in "*?["):unresolved+=1
            else:roots.extend(P(x) for x in sorted(matches))
    return files,unresolved
def main():
    need(os.geteuid()==0 and len(sys.argv)==1,"ROOT_REQUIRED")
    # Identify the actual PHP 8.5 listener master from the kernel socket.
    ids=set()
    for l in P("/proc/net/unix").read_text().splitlines()[1:]:
        x=l.split(maxsplit=7)
        if len(x)==8 and x[7]==SOCK and x[3]=="00010000" and x[4]=="0001":ids.add(x[6])
    need(len(ids)==1,"SOCKET_LISTENER_AMBIGUOUS")
    targets={"socket:["+x+"]" for x in ids}
    parents=set();workers=0;poolnames=set()
    for p in P("/proc").iterdir():
        if not p.name.isdecimal():continue
        try:
            exe=os.readlink(p/"exe")
            if not exe.startswith(str(PHPROOT)+"/") or "php-fpm" not in P(exe).name:continue
            title=(p/"cmdline").read_bytes().split(b"\0")[0].decode(errors="replace")
            if not title.startswith("php-fpm: pool "):continue
            linked=False
            for fd in (p/"fd").iterdir():
                try:
                    if os.readlink(fd) in targets:linked=True;break
                except OSError:continue
            if not linked:continue
            st=dict(l.split(":",1) for l in (p/"status").read_text().splitlines() if ":" in l)
            need(st["Uid"].split()[1]=="1000" and st["Gid"].split()[1]=="1000","WORKER_IDENTITY_DRIFT")
            parents.add(int(st["PPid"].strip()));workers+=1
            poolnames.add(title.removeprefix("php-fpm: pool ").strip())
        except (FileNotFoundError,ProcessLookupError,PermissionError):continue
    need(workers>0 and len(parents)==1 and len(poolnames)==1,"ACTIVE_POOL_AMBIGUOUS")
    master=P("/proc")/str(next(iter(parents)))
    title=(master/"cmdline").read_bytes().split(b"\0")[0].decode(errors="replace")
    m=re.fullmatch(r"php-fpm: master process \((/[^()\r\n]+)\)\s*",title)
    out("ACTIVE_PHP85_SOCKET_WORKERS",workers)
    out("ACTIVE_POOL_IDENTITY","PASS")
    if not m:
        out("FPM_MASTER_CONFIG_PATH","UNRESOLVED")
        out("PHASE5B5B_RUNTIME_CAPTURE","REVIEW_REQUIRED")
        return
    config=P(m.group(1))
    need(config.is_relative_to(PHPROOT) and plain(config),"MASTER_CONFIG_PATH_REVIEW")
    out("FPM_MASTER_CONFIG_PATH",str(config))
    env=(master/"environ").read_bytes().split(b"\0")
    out("FPM_MASTER_INI_ENV_OVERRIDES",sum(x.startswith((b"PHPRC=",b"PHP_INI_SCAN_DIR=")) for x in env))
    fpm,unresolved=expand([config],lambda s:re.findall(r"(?m)^\s*include\s*=\s*([^;\r\n]+)",s),config.parent,[PHPROOT])
    sections=[]
    for p,s in fpm.items():
        name=None;lines=[]
        for l in s.splitlines():
            q=re.fullmatch(r"\s*\[([^\]]+)\]\s*(?:;.*)?",l)
            if q:
                if name is not None:sections.append((name,"\n".join(lines)))
                name=q.group(1);lines=[]
            else:lines.append(l)
        if name is not None:sections.append((name,"\n".join(lines)))
    selected=[s for n,s in sections if n in poolnames]
    out("FPM_CONFIG_FILES_INSPECTED",len(fpm))
    out("FPM_INCLUDE_UNRESOLVED",unresolved)
    out("FPM_ACTIVE_POOL_SECTIONS",len(selected))
    pool="\n".join(selected)
    out("FPM_POOL_SOCKET_CONFIG_MATCH","YES" if re.search(r"(?m)^\s*listen\s*=\s*/tmp/php-cgi-85\.sock\s*(?:;.*)?$",pool) else "NOT_VERIFIED")
    out("FPM_POOL_DB_OR_FEATURE_ENV_DIRECTIVES",len(re.findall(r"(?im)^\s*env\[\s*(?:DB_|MCP_|INVOICES_|BAMBODIA_MCP_|COMMERCE_)",pool)))
    out("FPM_POOL_ADMIN_INI_DIRECTIVES",len(re.findall(r"(?im)^\s*php_admin_(?:value|flag)\[",pool)))
    out("FPM_POOL_OPEN_BASEDIR_DIRECTIVES",len(re.findall(r"(?im)^\s*php_(?:admin_)?value\[\s*open_basedir\s*\]",pool)))
    # Read site-specific Nginx includes. This does not claim loaded Nginx parity.
    nginx,nunresolved=expand([VHOST],lambda s:re.findall(r"\binclude\s+([^;{}\r\n]+)\s*;",s),NGROOT,[NGROOT,P("/www/server/panel/vhost")])
    ntext="\n".join(nginx.values())
    out("NGINX_SITE_FILES_INSPECTED",len(nginx))
    out("NGINX_SITE_INCLUDE_UNRESOLVED",nunresolved)
    out("NGINX_CONFIGURED_ROOT_MATCH","YES" if re.search(r"\broot\s+/www/wwwroot/bambodia-staging-qa/public\s*;",ntext) else "NOT_VERIFIED")
    out("NGINX_CONFIGURED_PHP85_SOCKET_MATCH","YES" if re.search(r"\bfastcgi_pass\s+unix:/tmp/php-cgi-85\.sock\s*;",ntext) else "NOT_VERIFIED")
    out("NGINX_FASTCGI_PHP_OR_DB_OVERRIDE_DIRECTIVES",len(re.findall(r"\bfastcgi_param\s+(?:PHP_VALUE|PHP_ADMIN_VALUE|DB_[A-Za-z0-9_]+|MCP_[A-Za-z0-9_]+|INVOICES_[A-Za-z0-9_]+|BAMBODIA_MCP_[A-Za-z0-9_]+|COMMERCE_[A-Za-z0-9_]+)\s+",ntext)))
    # Candidate ini paths and .user.ini files, not guaranteed loaded configuration.
    ini=[PHPROOT/"etc/php.ini",PHPROOT/"lib/php.ini",SITE/".user.ini",SITE/"public/.user.ini"]
    ini+=[P(x) for x in glob.glob(str(PHPROOT/"etc/php.d/*.ini"))]
    texts=[read(p) for p in dict.fromkeys(ini) if plain(p)]
    combined=pool+"\n"+"\n".join(text_without_comments(s) for s in texts)
    out("INI_CANDIDATE_FILES_INSPECTED",len(texts))
    for key in ("open_basedir","disable_functions","opcache.validate_timestamps","opcache.revalidate_freq","user_ini.filename","user_ini.cache_ttl"):
        count=len(re.findall(r"(?im)^\s*(?:php_(?:admin_)?(?:value|flag)\[\s*)?"+re.escape(key)+r"\s*\]?\s*=",combined))
        out("INI_"+key.upper().replace(".","_")+"_DIRECTIVES",count)
    # Ensure no obvious native issuance/void entry points are being enabled
    # by the service-level preview flag. Inspect only fixed live source paths.
    routes=read(SITE/"routes/web.php")
    native=read(SITE/"app/Http/Controllers/MarketplaceInvoiceController.php")
    markers=re.compile(r"InvoiceLifecycleService|InvoiceVoidService|issueReview|voidReview|voidInvoice|native_issuance_enabled",re.I)
    out("NATIVE_INVOICE_LIFECYCLE_SOURCE_REVIEW","REQUIRED" if markers.search(native) or re.search(r"MarketplaceInvoiceController::class\s*,\s*['\"](?:issue|issueReview|voidInvoice|voidReview)['\"]",routes) else "NO_DIRECT_LIFECYCLE_ENTRY_MARKERS")
    out("FPM_EFFECTIVE_REQUEST_PARITY","NOT_VERIFIED_NO_REQUEST_DIAGNOSTIC")
    out("PHASE5B5B_RUNTIME_CAPTURE","COMPLETE")
    out("PRODUCTION_FILES_MODIFIED",0)
    out("PRODUCTION_DATABASE_WRITES",0)
    out("PRODUCTION_DEPLOYMENT","NOT_AUTHORIZED")
if __name__=="__main__":
    try:main()
    except Blocked as e:out("PHASE5B5B_BLOCKED",str(e));sys.exit(1)
    except Exception as e:out("PHASE5B5B_BLOCKED","UNEXPECTED_"+type(e).__name__);sys.exit(1)
