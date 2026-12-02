#!/usr/bin/python3
"""Phase 5C.4C.3: site-only controlled cutover, invoice gates stay disabled."""
import os, sys, pathlib, hashlib, json, stat, subprocess, re, time, secrets, shutil, tempfile, signal, fcntl, pwd, grp, socket, errno, struct
os.umask(0o077)
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
ST=pathlib.Path("/var/tmp/bambodia-phase5c4c2-stage.cs87q0rj")
PL=pathlib.Path("/var/tmp/bambodia-phase5c4c-plan.kiv73mff")
A=ST/"candidate"; B=ST/"rollback"
V=pathlib.Path("/www/server/panel/vhost/nginx/bambodia.com.conf")
N=pathlib.Path("/www/server/nginx/conf/enable-php-85.conf")
F=pathlib.Path("/www/server/php/85/etc/php-fpm.conf")
EDGE=pathlib.Path("/www/server/nginx/conf/enable-php-bambodia-85.conf")
R=pathlib.Path("/opt/bambodia-invoice-renderer")
CFG=pathlib.Path("/etc/bambodia")
UNIT=pathlib.Path("/etc/systemd/system")
NG="/www/server/nginx/sbin/nginx"; PHP="/www/server/php/85/bin/php"; FPM="/www/server/php/85/sbin/php-fpm"
SERVICES=["bambodia-php-fpm.service","bambodia-http-gateway.service","bambodia-invoice-worker.service","bambodia-invoice-worker.timer"]
WPATH=S/"app/Support/Invoices/MultilingualInvoicePdfRenderer.php"
CLIENT=S/"app/Support/Invoices/InvoicePdfSocketClient.php"
DISK=S/"storage/app/private/invoice-pdfs"
HTTP="/run/bambodia-http-gateway/edge/http.sock"
FAST="/run/bambodia-php-fpm/php.sock"
ENV_HASH="aa9364d6cf131fa115354965d5a16eef7f3f20f9938dc05f02c1a8b27d5d63a1"
U=62000; G=62001
class Block(Exception): pass
class StatusSampleUnavailable(Block): pass

def exception_location(exc):
    # Never print exception arguments, request data, PHP status bodies or secrets.
    tb=exc.__traceback__;frames=[]
    while tb is not None:
        frames.append({"function":tb.tb_frame.f_code.co_name,"line":tb.tb_lineno})
        tb=tb.tb_next
    return {"class":type(exc).__name__,"frames":frames}
def report_exception_location(exc):
    for frame in exception_location(exc)["frames"]:
        emit("EXCEPTION_LOCATION="+frame["function"]+":"+str(frame["line"]))
# Preflight blocks are reported without a traceback; cutover failures retain the existing rollback handler.
def report_uncaught(kind,exc,tb):
    if isinstance(exc,Block):
        print("INSTALLATION_PREFLIGHT_BLOCKER="+str(exc),flush=True)
    else:
        print("INSTALLATION_PREFLIGHT_EXCEPTION="+type(exc).__name__,flush=True)
        report_exception_location(exc)
sys.excepthook=report_uncaught
def gate(ok,code):
    if not ok: raise Block(code)
def emit(s): print(s,flush=True)
def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()
def hs(b): return hashlib.sha256(b).hexdigest()
def metadata(p):
    st=p.lstat()
    return [st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode),st.st_ino,st.st_dev,stat.S_IFMT(st.st_mode),st.st_nlink]
def noentry(p): return not p.exists() and not p.is_symlink()
def blob(p): return subprocess.check_output(["git","hash-object","--no-filters",str(p)]).decode().strip()
def restore_mode(p,uid,gid,mode):
    os.chown(p,uid,gid,follow_symlinks=False)
    if not p.is_symlink(): os.chmod(p,mode,follow_symlinks=False)
def safe_rel(rel):
    p=pathlib.PurePosixPath(rel)
    gate(not p.is_absolute() and ".." not in p.parts,"UNSAFE_MANIFEST_PATH")
    return p
def walk(inspect_xattrs=False):
    # Do not follow the one public storage symlink. Inspect xattrs as each
    # path is visited rather than after enumerating the entire live tree.
    out={}
    stack=[S]
    while stack:
        p=stack.pop()
        rel=str(p.relative_to(S)) or "."
        st=p.lstat()
        gate(st.st_dev==S.stat().st_dev,"SITE_MOUNT_BOUNDARY")
        if inspect_xattrs:
            gate(not os.listxattr(p,follow_symlinks=False),"NEW_SITE_XATTR")
        out[rel]=[st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode),st.st_ino,st.st_dev,stat.S_IFMT(st.st_mode),st.st_nlink]
        if stat.S_ISDIR(st.st_mode):
            stack.extend(p.iterdir())
    return out
def exact_replace(s,pat,rep,code):
    s,n=re.subn(pat,lambda m:rep(m) if callable(rep) else rep,s,flags=re.M)
    gate(n==1,code)
    return s
def atomic(p,data,uid,gid,mode):
    gate(not p.is_symlink(),"UNSAFE_DESTINATION")
    fd,tmp=tempfile.mkstemp(prefix=".bambodia-install-",dir=p.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data); f.flush();os.fsync(f.fileno());os.fchown(f.fileno(),uid,gid);os.fchmod(f.fileno(),mode)
        os.replace(tmp,p)
    finally:
        if os.path.exists(tmp): os.unlink(tmp)
def local_user(name,args): return ["runuser","-u",name,"--",*args]
def getid(db,name):
    return subprocess.run(["getent",db,str(name)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode
def check_seal(root,filename,digest):
    gate(root.resolve()==root and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,"PRIVATE_SEAL_ROOT")
    gate(sha(root/filename)==digest,"MANIFEST_SEAL")
    m=json.loads((root/filename).read_text())
    for rel,h in m.items():
        p=root/safe_rel(rel)
        gate(p.resolve()==p and p.is_file() and sha(p)==h,"SEALED_FILE_DRIFT")
    return m
def trusted_library_path(p):
    # Resolve the actual path, never interpolate symlinks or arbitrary config.
    p=p.resolve(strict=True)
    for parent in (p,*p.parents):
        st=parent.lstat()
        gate(st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"LUA_LIBRARY_ANCESTOR_NOT_ROOT_CONTROLLED")
    return p
def gateway_lua_package_path():
    # The shared Nginx is already operational. Read only its Lua search
    # directives from the effective configuration, never import Lua hooks,
    # vhost includes or other sites' settings. Do not print nginx -T.
    q=subprocess.run([NG,"-T"],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30)
    gate(q.returncode==0,"EXISTING_NGINX_CONFIGURATION_CHECK")
    config=q.stdout.decode(errors="replace")
    roots=[]
    allowed_prefixes=tuple(pathlib.Path(p) for p in (
        "/www/server/nginx","/www/server/openresty","/www/server/luajit",
        "/www/server/lua","/www/server/ngx_lua","/usr/local/openresty",
        "/usr/local/share/lua","/usr/local/lib/lua","/usr/share/lua",
        "/usr/lib/lua","/usr/local/share/luajit-2.1.0-beta3"))
    def add(raw):
        p=pathlib.Path(raw)
        if not p.is_absolute() or not p.is_dir():return
        p=p.resolve(strict=True)
        if not any(p==base or base in p.parents for base in allowed_prefixes):return
        if not re.fullmatch(r"/[A-Za-z0-9_./+-]+",str(p)):return
        # Limit the search paths to directories containing the required Lua modules.
        if not ((p/"resty/core.lua").is_file() or (p/"resty/lrucache.lua").is_file()):return
        if p not in roots:roots.append(p)
    for m in re.finditer(r'(?m)^[ \t]*lua_package_path[ \t]+(?:"([^"\n]+)"|\'([^\'\n]+)\'|([^;\s]+))\s*;',config):
        value=next(x for x in m.groups() if x is not None)
        value=value.replace("$"+"{prefix}","/www/server/nginx/").replace("$prefix","/www/server/nginx/")
        for part in value.split(";"):
            for suffix in ("/?.lua","/?/init.lua"):
                if part.endswith(suffix):add(part[:-len(suffix)])
    for p in ("/www/server/nginx/lib/lua","/www/server/nginx/lualib",
              "/www/server/nginx/lua","/www/server/nginx/lua/lib",
              "/www/server/nginx/lib","/www/server/openresty/lualib",
              "/usr/local/openresty/lualib","/usr/local/share/lua/5.1",
              "/usr/local/lib/lua","/usr/share/lua/5.1",
              "/usr/local/share/luajit-2.1.0-beta3"):
        add(p)
    def has(rel):return any((p/rel).is_file() for p in roots)
    # Fallback for aaPanel installations with an alternate library layout.
    # Bounded traversal of known software installation roots, no site trees.
    if not (has("resty/core.lua") and has("resty/lrucache.lua")):
        for base in allowed_prefixes:
            if not base.is_dir():continue
            for directory,dirs,files in os.walk(base,followlinks=False):
                p=pathlib.Path(directory)
                dirs[:]=[d for d in dirs if d not in ("logs","log","cache","html","client_body_temp","proxy_temp","fastcgi_temp","scgi_temp","uwsgi_temp",".git") and not (p/d).is_symlink()]
                if len(p.relative_to(base).parts)>=6:dirs[:]=[]
                if p.name=="resty" and ("core.lua" in files or "lrucache.lua" in files):add(str(p.parent))
    gate(has("resty/core.lua"),"INSTALLED_RESTY_CORE_NOT_FOUND")
    gate(has("resty/lrucache.lua"),"INSTALLED_RESTY_LRUCACHE_NOT_FOUND")
    # Select the first actual core and lrucache roots, preferring the existing
    # nginx search path. Do not blend alternate resty.core versions.
    selected=[]
    for module in ("resty/core.lua","resty/lrucache.lua"):
        p=next(p for p in roots if (p/module).is_file())
        if p not in selected:selected.append(p)
    for root in selected:
        trusted_library_path(root)
        # Every reachable library in the selected search tree must be root
        # controlled. Reject symlinked library trees/files and special files.
        for directory,dirs,files in os.walk(root,followlinks=False):
            p=pathlib.Path(directory)
            for item in [p,*[p/x for x in dirs+files]]:
                st=item.lstat()
                gate(not item.is_symlink() and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022 and (stat.S_ISDIR(st.st_mode) or stat.S_ISREG(st.st_mode)),"LUA_LIBRARY_TREE_UNSAFE")
        emit("TRUSTED_LUA_LIBRARY_ROOT="+str(root))
    emit("RESTY_CORE_AND_LRUCACHE=FOUND")
    # Explicit absolute Lua paths: no current-directory lookup, no unrelated
    # init_by_lua hooks, no package installation or global configuration edit.
    return ";".join(str(p)+suffix for p in selected for suffix in ("/?.lua","/?/init.lua"))

def shared_fpm_status():
    # Exact existing pool, not an HTTP endpoint; no application script executes.
    # The accepted config is pinned by the plan in both modes.
    p=pathlib.Path("/tmp/php-cgi-85.sock")
    st=p.lstat()
    gate(stat.S_ISSOCK(st.st_mode) and [st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode)]==[1000,1000,0o600],"SHARED_FPM_SOCKET_DRIFT")
    conf=F.read_text()
    paths=re.findall(r"(?m)^[ \t]*pm\.status_path[ \t]*=[ \t]*([^\s;#]+)[ \t]*(?:;[^\n]*)?$",conf)
    gate(len(paths)==1 and re.fullmatch(r"/[A-Za-z0-9_/-]+",paths[0]),"FPM_STATUS_PATH_REVIEW")
    status=paths[0]
    gate(not re.search(r"(?m)^[ \t]*pm\.status_listen[ \t]*=",conf),"FPM_SEPARATE_STATUS_LISTENER_REVIEW")
    master_text=pathlib.Path("/www/server/php/85/var/run/php-fpm.pid").read_text().strip()
    gate(re.fullmatch(r"[1-9][0-9]{0,9}",master_text) is not None,"SHARED_FPM_MASTER_PID_INVALID")
    master=int(master_text)
    gate(master>1 and (pathlib.Path("/proc")/str(master)/"comm").read_text().strip().startswith("php-fpm"),"SHARED_FPM_MASTER_DRIFT")
    def record(typ,data=b""):
        return struct.pack("!BBHHBB",1,typ,1,len(data),0,0)+data
    params={"REQUEST_METHOD":"GET","SCRIPT_NAME":status,"SCRIPT_FILENAME":status,
            "REQUEST_URI":status+"?json&full","QUERY_STRING":"json&full",
            "SERVER_PROTOCOL":"HTTP/1.1","GATEWAY_INTERFACE":"CGI/1.1",
            "SERVER_NAME":"localhost","SERVER_ADDR":"127.0.0.1",
            "SERVER_PORT":"80","REMOTE_ADDR":"127.0.0.1","REMOTE_PORT":"0",
            "DOCUMENT_ROOT":"/","CONTENT_LENGTH":"0","REDIRECT_STATUS":"200"}
    enc=lambda n:bytes([n]) if n<128 else struct.pack("!I",n|0x80000000)
    payload=b"".join(enc(len(k))+enc(len(v))+k.encode()+v.encode() for k,v in params.items())
    deadline=time.monotonic()+8
    output=bytearray();err=bytearray()
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as conn:
        conn.settimeout(8);conn.connect(str(p))
        conn.sendall(record(1,b"\x00\x01\x00"+b"\x00"*5)+record(4,payload)+record(4)+record(5))
        def exact(n):
            out=bytearray()
            while len(out)<n:
                left=deadline-time.monotonic()
                gate(left>0,"FPM_STATUS_TIMEOUT")
                conn.settimeout(left)
                part=conn.recv(n-len(out))
                gate(bool(part),"FPM_STATUS_TRUNCATED")
                out.extend(part)
            return bytes(out)
        while True:
            ver,typ,rid,n,pad,_=struct.unpack("!BBHHBB",exact(8))
            gate(ver==1 and rid==1 and typ in (3,6,7),"FPM_STATUS_PROTOCOL")
            data=exact(n);exact(pad)
            if typ==3:
                gate(len(data)==8 and data[:5]==b"\x00"*5,"FPM_STATUS_END_REQUEST")
                break
            (output if typ==6 else err).extend(data)
            gate(len(output)+len(err)<=2*1024*1024,"FPM_STATUS_SIZE")
    gate(not err,"FPM_STATUS_STDERR")
    header,sep,body=bytes(output).partition(b"\r\n\r\n")
    if not sep:header,sep,body=bytes(output).partition(b"\n\n")
    gate(bool(sep) and b"application/json" in header.lower() and not re.search(rb"(?im)^status:\s*[45]",header),"FPM_STATUS_HTTP_RESPONSE")
    # A changing scoreboard or malformed JSON is not an idle observation.
    # Retry only this well-defined sample failure, never accept it as drained.
    try:
        data=json.loads(body)
    except (ValueError,UnicodeError) as exc:
        report_exception_location(exc)
        raise StatusSampleUnavailable("FPM_STATUS_JSON_INVALID") from None
    gate(isinstance(data,dict),"FPM_STATUS_ROOT_TYPE")
    rows=data.get("processes")
    gate(isinstance(rows,list) and 0<len(rows)<=1000,"FPM_STATUS_PROCESS_LIST")
    if len(rows)!=data.get("total processes"):
        raise StatusSampleUnavailable("FPM_STATUS_SCOREBOARD_CHURN")
    seen={}
    for row in rows:
        gate(isinstance(row,dict),"FPM_STATUS_ROW_TYPE")
        pid=row.get("pid");state=row.get("state");script=row.get("script");uri=row.get("request uri")
        gate(isinstance(pid,int) and pid>1 and pid not in seen and isinstance(state,str) and isinstance(script,str) and isinstance(uri,str),"FPM_STATUS_ROW")
        seen[pid]=row
    gate(isinstance(data.get("listen queue"),int) and data["listen queue"]>=0,"FPM_STATUS_QUEUE")
    gate(pathlib.Path("/www/server/php/85/var/run/php-fpm.pid").read_text().strip()==master_text,"SHARED_FPM_MASTER_CHANGED_DURING_SAMPLE")
    return master,status,seen,data["listen queue"]
def classify_site_php():
    # Never log status response, request URLs, auth-user fields or full argv.
    master,status,rows,queued=shared_fpm_status()
    blocked=set();idle=set();other=set();probe=set()
    site=str(S)
    def target(path):return path==site or path.startswith(site+"/")
    for p in pathlib.Path("/proc").iterdir():
        if not p.name.isdigit():continue
        try:
            comm=(p/"comm").read_text().strip()
            if not comm.startswith("php"):continue
            cwd=os.readlink(p/"cwd");cmd=(p/"cmdline").read_bytes()
            match=target(cwd) or (site+"/").encode() in cmd
            if not match:continue
            pid=int(p.name)
            info=(p/"status").read_text()
            parent=re.search(r"(?m)^PPid:\s*(\d+)",info)
            uid=re.search(r"(?m)^Uid:\s*(\d+)\s+(\d+)",info)
            row=rows.get(pid)
            shared=parent and int(parent.group(1))==master and uid and uid.group(2)=="1000" and b"php-fpm: pool" in cmd
            if not shared or row is None:blocked.add(pid);continue
            # Idle is authoritative; stale cwd is not proof of an active job.
            if row["state"]=="Idle":idle.add(pid);continue
            # The status request itself has no application script. Do not
            # mistake our private GET json&full probe for a Bambodia request.
            if row["script"]=="-" and row["request uri"]==status+"?json&full" and row.get("request method")=="GET":probe.add(pid);continue
            # Active matching worker, even if it retained a previous cwd:
            # conservatively wait, rather than infer it belongs elsewhere.
            blocked.add(pid)
        except (FileNotFoundError,ProcessLookupError):continue
        except PermissionError:raise Block("PHP_PROCESS_INSPECTION_DENIED")
        except OSError as exc:
            if exc.errno in (errno.ENOENT,errno.ESRCH):continue
            raise Block("PHP_PROCESS_INSPECTION_FAILED")
    # Also catch active site scripts whose worker cwd has not yet changed.
    for pid,row in rows.items():
        if row["state"]!="Idle" and target(row["script"]):blocked.add(pid)
        # Reading request stage may precede identification of its script.
        if row["state"]!="Idle" and row["script"] in ("-","") and not (row["request uri"]==status+"?json&full" and row.get("request method")=="GET"):blocked.add(pid)
    return blocked,idle,probe,queued
def print_fpm_snapshot():
    blocked,idle,probe,queued=classify_site_php()
    emit("SHARED_FPM_STATUS=PASS")
    emit("STALE_CWD_IDLE_WORKERS="+str(len(idle)))
    emit("STATUS_PROBE_WORKERS="+str(len(probe)))
    emit("MATCHING_OR_UNKNOWN_ACTIVE_PHP="+str(len(blocked)))
    emit("SHARED_FPM_LISTEN_QUEUE="+str(queued))
    return blocked,queued

def build_gateway(token):
    gw=(A/"http-gateway.conf").read_text()
    # Keep any compiled-in lock-file default out of the shared Nginx instance.
    gw=exact_replace(gw,r"^pid /run/bambodia-http-gateway/nginx\.pid;$","pid /run/bambodia-http-gateway/nginx.pid;\nlock_file /run/bambodia-http-gateway/nginx.lock;","GATEWAY_LOCK_PATH")
    lua_path=gateway_lua_package_path()
    gw=exact_replace(gw,r"^http \{[ \t]*$","http {\n    map_hash_bucket_size 128;\n    lua_package_path \""+lua_path+"\";","GATEWAY_MAP_HASH_CONFIGURATION")
    gw=gw.replace("listen unix:/run/bambodia-http-gateway/http.sock;","listen unix:"+HTTP+";").replace("client_max_body_size 0;","client_max_body_size 0;\n    fastcgi_read_timeout 600s;\n    fastcgi_send_timeout 600s;")
    gw=gw.replace("    server {",'''    map $http_x_bambodia_edge_token $bambodia_edge_ok {
            default 0;
            "'''+token+'''" 1;
        }
        map $http_x_bambodia_edge_scheme $bambodia_https {
            default "";
            https on;
        }
        map $http_x_bambodia_edge_scheme $bambodia_scheme {
            default "";
            http http;
            https https;
        }
        map $host $bambodia_host_ok {
            default 0;
            bambodia.com 1;
            www.bambodia.com 1;
        }
        server {''',1)
    gw=gw.replace("        location / {","        location / {\n            if ($bambodia_edge_ok = 0) { return 403; }\n            if ($bambodia_host_ok = 0) { return 403; }\n            if ($bambodia_scheme = \"\") { return 403; }")
    gw=gw.replace("fastcgi_param SERVER_PORT 443;","fastcgi_param SERVER_PORT $http_x_bambodia_edge_server_port;").replace("fastcgi_param REQUEST_SCHEME https;","fastcgi_param REQUEST_SCHEME $bambodia_scheme;").replace("fastcgi_param HTTPS on;","fastcgi_param HTTPS $bambodia_https if_not_empty;")
    gw=gw.replace('fastcgi_param HTTP_X_BAMBODIA_EDGE_PORT "";','fastcgi_param HTTP_X_BAMBODIA_EDGE_PORT "";\n            fastcgi_param HTTP_X_BAMBODIA_EDGE_TOKEN "";\n            fastcgi_param HTTP_X_BAMBODIA_EDGE_SCHEME "";\n            fastcgi_param HTTP_X_BAMBODIA_EDGE_SERVER_PORT "";\n            fastcgi_param HTTP_X_FORWARDED_FOR "";\n            fastcgi_param HTTP_X_FORWARDED_HOST "";\n            fastcgi_param HTTP_X_FORWARDED_PROTO "";\n            fastcgi_param HTTP_FORWARDED "";')
    return gw

def validate_gateway_only():
    # Uses the same gateway generator as apply, but replaces all instance paths.
    # No service registration, application boot, vhost edit, cron edit or DB access.
    check_seal(ST,"stage-sha256.json","1a6824c92f22c332270dbaaecee195b2bfc6064a7386af9ecf37d1ab30c07f36")
    gate(pwd.getpwnam("bambodia-gateway").pw_uid==G and grp.getgrnam("bambodia-gateway").gr_gid==G,"GATEWAY_IDENTITY_DRIFT")
    gate(subprocess.check_output(["id","-G","bambodia-gateway"]).split()==[str(G).encode()],"GATEWAY_GROUP_DRIFT")
    gate(subprocess.check_output(["id","-u","www"]).strip()==b"1000" and subprocess.check_output(["id","-g","www"]).strip()==b"1000","SHARED_IDENTITY_DRIFT")
    gate(all(noentry(p) for p in (CFG,pathlib.Path("/run/bambodia-http-gateway"),pathlib.Path("/run/bambodia-php-fpm"))),"LIVE_INSTANCE_PRESENT")
    token=secrets.token_hex(32)
    with tempfile.TemporaryDirectory(prefix="bambodia-gwtest-",dir="/run") as name:
        w=pathlib.Path(name)
        os.chmod(w,0o711)
        runtime=w/"runtime";runtime.mkdir(mode=0o755);os.chmod(runtime,0o755)
        edge_dir=runtime/"edge";edge_dir.mkdir(mode=0o710);os.chown(edge_dir,0,1000);os.chmod(edge_dir,0o710)
        prefix=w/"state";prefix.mkdir(mode=0o750);os.chown(prefix,0,G);os.chmod(prefix,0o750)
        for sub in ("client","fastcgi","proxy","scgi","uwsgi"):
            p=prefix/sub;p.mkdir(mode=0o700);os.chown(p,G,G)
        (prefix/"logs").mkdir(mode=0o750)
        logs=w/"logs";logs.mkdir(mode=0o700)
        cfg=w/"gateway.conf"
        sock=edge_dir/"http.sock";pid=runtime/"nginx.pid"
        # Backend intentionally absent: authenticated requests must reach FastCGI
        # and receive 502, not 403. No live application or database contacted.
        gw=build_gateway(token)
        gw=gw.replace("/run/bambodia-http-gateway",str(runtime)).replace("/var/lib/bambodia-http-gateway",str(prefix)).replace("/var/log/bambodia-http-gateway",str(logs)).replace(FAST,str(w/"absent-backend.sock"))
        cfg.write_text(gw);os.chmod(cfg,0o600)
        args=[NG,"-e",str(logs/"bootstrap.log"),"-p",str(prefix)+"/","-c",str(cfg)]
        def check(args,marker):
            result=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30)
            if result.returncode:
                # Do not disclose the temporary authentication token.
                err=(result.stdout+result.stderr).decode(errors="replace").replace(token,"[REDACTED]")
                print(err[-3000:],flush=True)
                raise Block(marker)
            emit(marker+"=PASS")
        check([*args,"-t"],"STANDALONE_GATEWAY_SYNTAX")
        remove_test_socket(sock)
        remove_empty_test_pid(pid)
        # Keep stderr and all dedicated logs until startup/shutdown are resolved.
        # Unlike the previous DEVNULL launch, a failure yields actual diagnostics.
        console=logs/"master-console.log"
        def startup_evidence(code,rc=None):
            evidence=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-gateway-diagnostic-",dir="/var/tmp"))
            report=[]
            for p in (console,logs/"bootstrap.log",logs/"error.log",prefix/"logs/error.log"):
                if not p.is_file() or p.is_symlink():continue
                with p.open("rb") as f:
                    f.seek(max(0,p.stat().st_size-16384))
                    content=f.read().decode(errors="replace")
                content=re.sub(r"(?i)\b[0-9a-f]{64}\b","[REDACTED]",content.replace(token,"[REDACTED]"))
                report.append("=== "+str(p.relative_to(w))+" ===\n"+content)
            text="\n".join(report)
            (evidence/"startup.log").write_text("BLOCKER="+code+"\nEXIT_CODE="+str(rc)+"\n"+text)
            emit("GATEWAY_DIAGNOSTIC_DIRECTORY="+str(evidence))
            emit("GATEWAY_EXIT_CODE="+str(rc))
            print(text[-7000:] if text.strip() else "NO_STARTUP_LOG_OUTPUT",flush=True)
        with console.open("wb") as stream:
            proc=subprocess.Popen([*args,"-g","daemon off;"],stdout=stream,stderr=subprocess.STDOUT,start_new_session=True)
        try:
            ready=False
            for _ in range(150):
                if proc.poll() is not None:raise Block("STANDALONE_GATEWAY_EARLY_EXIT")
                if sock.is_socket() and pid.is_file():
                    # PID belongs to this launch; a bound socket alone is not readiness.
                    if pid.read_text().strip()==str(proc.pid):
                        ready=True
                        break
                time.sleep(.05)
            gate(ready,"STANDALONE_GATEWAY_NOT_READY")
            os.chown(sock,1000,1000);os.chmod(sock,0o600)
            emit("STANDALONE_GATEWAY_STARTUP=PASS")
            def http(headers=None):
                cmd=["curl","--noproxy","*","-sS","--unix-socket",str(sock),"--max-time","10","-o","/dev/null","-w","%{http_code}","http://bambodia.com/"]
                if headers is None:
                    return subprocess.check_output(local_user("www",cmd),timeout=15).strip()
                return subprocess.check_output([*cmd,"--config","-"],input=headers,timeout=15).strip()
            gate(http()==b"403","STANDALONE_GATEWAY_UNAUTHENTICATED")
            emit("STANDALONE_UNAUTHENTICATED_HTTP=403")
            headers=('header = "X-Bambodia-Edge-Token: '+token+'"\nheader = "X-Bambodia-Edge-Scheme: https"\nheader = "X-Bambodia-Edge-Server-Port: 443"\nheader = "X-Bambodia-Edge-IP: 127.0.0.1"\nheader = "X-Bambodia-Edge-Port: 443"\n').encode()
            gate(http(headers)==b"502","STANDALONE_GATEWAY_AUTHENTICATED_UPSTREAM")
            emit("STANDALONE_AUTHENTICATED_UPSTREAM=502_EXPECTED")
        except BaseException as exc:
            startup_evidence(str(exc) if isinstance(exc,Block) else type(exc).__name__,proc.poll())
            raise
        finally:
            if proc.poll() is None:
                proc.send_signal(signal.SIGQUIT)
                try:proc.wait(timeout=15)
                except subprocess.TimeoutExpired:
                    proc.terminate()
                    try:proc.wait(timeout=10)
                    except subprocess.TimeoutExpired:
                        os.killpg(proc.pid,signal.SIGKILL);proc.wait(timeout=10)
            # TemporaryDirectory cleans only this invocation's isolated files.
        if proc.returncode!=0:
            startup_evidence("STANDALONE_GATEWAY_SHUTDOWN",proc.returncode)
            raise Block("STANDALONE_GATEWAY_SHUTDOWN")
    emit("STANDALONE_GATEWAY_VALIDATION=PASS")
    emit("PRODUCTION_CHANGES=0")
def remove_test_socket(path):
    if noentry(path):return
    st=path.lstat()
    gate(stat.S_ISSOCK(st.st_mode) and st.st_uid==0 and st.st_gid==0,"GATEWAY_TEST_SOCKET_UNEXPECTED")
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as conn:
        conn.settimeout(1)
        try:conn.connect(str(path))
        except OSError as exc:gate(exc.errno==errno.ECONNREFUSED,"GATEWAY_TEST_SOCKET_STATE")
        else:raise Block("GATEWAY_TEST_SOCKET_ACTIVE")
    path.unlink()
def remove_empty_test_pid(path):
    if noentry(path):return
    st=path.lstat()
    gate(stat.S_ISREG(st.st_mode) and st.st_uid==0 and st.st_gid==0 and st.st_nlink==1 and st.st_size==0,"GATEWAY_TEST_PID_UNEXPECTED")
    path.unlink()

gate(os.geteuid()==0 and sys.argv[1:] in (["--apply"],["--validate-gateway"],["--validate-fpm-status"]),"EXPLICIT_MODE_REQUIRED")
lock=open("/var/lock/bambodia-phase5c4c3.lock","a+")
fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
if sys.argv[1:]==["--validate-gateway"]:
    try:
        validate_gateway_only()
    except BaseException:
        emit("PRODUCTION_CHANGES=0")
        raise
    sys.exit(0)
check_seal(ST,"stage-sha256.json","1a6824c92f22c332270dbaaecee195b2bfc6064a7386af9ecf37d1ab30c07f36")
check_seal(PL,"plan-sha256.json","fc7507d2a31933102310bb8bc0b0e1e03c10687b2021b69b03b4704217dc5449")
if sys.argv[1:]==["--validate-fpm-status"]:
    accepted=json.loads((PL/"identity-plan.json").read_text())
    gate(sha(F)==accepted["config_sources"][str(F)],"SHARED_FPM_CONFIG_DRIFT")
    # Validate consecutive snapshots without requiring live requests to be absent.
    valid=0
    for attempt in range(12):
        try:
            print_fpm_snapshot()
            valid+=1
        except StatusSampleUnavailable as exc:
            emit("FPM_STATUS_SAMPLE_UNAVAILABLE="+str(exc));valid=0
        if valid>=5:break
        time.sleep(1)
    gate(valid>=5,"FPM_STATUS_STABILITY_NOT_ESTABLISHED")
    emit("FPM_STATUS_CONSECUTIVE_VALID_SAMPLES=5")
    emit("FPM_STATUS_INTERFACE_VALIDATED=PASS")
    emit("PRODUCTION_CHANGES=0")
    sys.exit(0)
plan=json.loads((PL/"identity-plan.json").read_text())
gate(plan["source"]==str(S) and len(plan["rows"])==38312 and not plan["review"],"PLAN_SHAPE")
for p,h in plan["config_sources"].items():
    gate(pathlib.Path(p) in (V,N,F) and sha(pathlib.Path(p))==h,"LIVE_CONFIGURATION_DRIFT")
gate(sha(S/".env")==ENV_HASH,"ENVIRONMENT_DRIFT")
gate(blob(WPATH)=="63dc3476d6e9942efb6c28c856f921f1d6e40f2a","WRAPPER_DRIFT")
gate(blob(S/"app/Support/Invoices/InvoicePdfStorage.php")=="8d5ea133e51fcfedac9d55434c0e5076305e42cc","STORAGE_DRIFT")
gate(blob(S/"app/Support/Invoices/InvoicePdfService.php")=="34ced056f8389e41eb4b997dd635ed9b74320903","WORKER_DRIFT")
gate(blob(R/"socket-broker.py")=="55dfa0c515e69c01375f926f9de8dfa952cc040d","BROKER_DRIFT")
gate(blob(R/"runtime-directory.sh")=="477974cc0f9e10a7e46c883f7e8b93769ce3c5be","HELPER_DRIFT")
gate(blob(UNIT/"bambodia-invoice-renderer.service")=="5a6e225bf883c5e823b3735bf345e6b38bb88a5a","RENDERER_UNIT_DRIFT")
gate(subprocess.check_output(["systemctl","is-active","bambodia-invoice-renderer.service"]).strip()==b"active","RENDERER_NOT_ACTIVE")
gate(S.resolve()==S and all(noentry(p) for p in (CFG,EDGE,CLIENT,DISK,R/"production-worker.php",pathlib.Path("/run/bambodia-php-fpm"),pathlib.Path("/run/bambodia-http-gateway"),pathlib.Path("/var/lib/bambodia-http-gateway"),*[UNIT/n for n in SERVICES])),"INSTALL_DESTINATION_EXISTS")
# Reuse only the exact locked accounts retained by the known successful rollback.
PRIOR=pathlib.Path("/var/backups/bambodia-phase5c4c3-kyyevdp5")
check_seal(PRIOR,"rollback-sha256.json","3a48af6124ee7f46b12be8022a258fcce6b9b50bce4fbf2475c86f7d80c192dd")
gate((PRIOR/"state").read_text().strip()=="ROLLBACK=PASS","PRIOR_ROLLBACK_STATE")
LATEST_PRIOR=pathlib.Path("/var/backups/bambodia-phase5c4c3-x0ee19je")
check_seal(LATEST_PRIOR,"rollback-sha256.json","f426ca7442f426eaa5bd9b8121f0d6ac37164f40c03c9b278f9dcf10de652309")
gate((LATEST_PRIOR/"state").read_text().strip()=="ROLLBACK=PASS","LATEST_PRIOR_ROLLBACK_STATE")
MOST_RECENT=pathlib.Path("/var/backups/bambodia-phase5c4c3-zb_f12po")
check_seal(MOST_RECENT,"rollback-sha256.json","eaaf7a375ea1104ab82f9d238703bc0dd407d170ca6751f41481800c0b7b9c04")
gate((MOST_RECENT/"state").read_text().strip()=="ROLLBACK=PASS","MOST_RECENT_ROLLBACK_STATE")
DRAIN_PRIOR=pathlib.Path("/var/backups/bambodia-phase5c4c3-fyc_lp36")
check_seal(DRAIN_PRIOR,"rollback-sha256.json","eb2bbd4f6667d671c73bf635d3cf5ab647baa05cdecf504ca81b63c82b69adf8")
gate((DRAIN_PRIOR/"state").read_text().strip()=="ROLLBACK=PASS","DRAIN_PRIOR_ROLLBACK_STATE")
STATUS_PRIOR=pathlib.Path("/var/backups/bambodia-phase5c4c3-kxr_aigh")
check_seal(STATUS_PRIOR,"rollback-sha256.json","b1337964500af5aa930e551cdeb3acd7daf0a064ef451077f7dd7331213ffa7e")
gate((STATUS_PRIOR/"state").read_text().strip()=="ROLLBACK=PASS","STATUS_PRIOR_ROLLBACK_STATE")
TUPLE_PRIOR=pathlib.Path("/var/backups/bambodia-phase5c4c3-_060u3z_")
check_seal(TUPLE_PRIOR,"rollback-sha256.json","aba8563481fa524b3cc5e3a100229daa31ac0190f915ca6888c72fa1a3805834")
gate((TUPLE_PRIOR/"state").read_text().strip()=="ROLLBACK=PASS","TUPLE_PRIOR_ROLLBACK_STATE")
def check_account(name,ident):
    try:
        pw=pwd.getpwnam(name)
        gr=grp.getgrnam(name)
        gate(pwd.getpwuid(ident).pw_name==name and grp.getgrgid(ident).gr_name==name,"RETAINED_IDENTITY_COLLISION")
    except KeyError:raise Block("RETAINED_IDENTITY_MISSING")
    gate(pw.pw_uid==ident and pw.pw_gid==ident and gr.gr_gid==ident,"RETAINED_IDENTITY_NUMERIC_DRIFT")
    gate(pw.pw_dir=="/nonexistent" and pw.pw_shell=="/usr/sbin/nologin","RETAINED_IDENTITY_LOGIN_DRIFT")
    gate(not set(gr.gr_mem)-{name},"RETAINED_GROUP_MEMBERS")
    gate(all(x.pw_name==name for x in pwd.getpwall() if x.pw_gid==ident or x.pw_uid==ident),"RETAINED_PRIMARY_GROUP_MEMBERS")
    gate(subprocess.check_output(["id","-G",name]).split()==[str(ident).encode()],"RETAINED_SUPPLEMENTARY_GROUPS")
    status=subprocess.check_output(["passwd","-S",name]).split()
    gate(len(status)>=2 and status[:2]==[name.encode(),b"L"],"RETAINED_IDENTITY_UNLOCKED")
for name,ident in (("bambodia-invoice",U),("bambodia-gateway",G)):check_account(name,ident)
for p in pathlib.Path("/proc").iterdir():
    if not p.name.isdigit():continue
    try:
        st=(p/"status").read_text()
        match=re.search(r"(?m)^Uid:\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)",st)
        if match:gate(not {U,G}.intersection(map(int,match.groups())),"RETAINED_IDENTITY_PROCESS_ACTIVE")
    except (FileNotFoundError,ProcessLookupError,PermissionError):pass
emit("RETAINED_LOCKED_IDENTITIES=VERIFIED")
FPMLOG=pathlib.Path("/var/log/bambodia-php-fpm")
GWLOG=pathlib.Path("/var/log/bambodia-http-gateway")
GWRUN=pathlib.Path("/run/bambodia-http-gateway")
def check_retained_log(root,names,label):
    if noentry(root):return
    st=root.lstat()
    gate(stat.S_ISDIR(st.st_mode) and root.resolve()==root and st.st_uid==0 and st.st_gid==0 and not stat.S_IMODE(st.st_mode)&0o7027,"RETAINED_"+label+"_LOG_DIRECTORY_UNSAFE")
    for p in root.iterdir():
        st=p.lstat()
        gate(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and st.st_gid==0 and not stat.S_IMODE(st.st_mode)&0o7022,"RETAINED_"+label+"_LOG_ENTRY_UNSAFE")
        gate(p.name in names,"RETAINED_"+label+"_LOG_ENTRY_REVIEW")
def check_retained_fpm_log():
    check_retained_log(FPMLOG,("master.log","slow.log","access.log"),"FPM")
def check_retained_gateway_log():
    check_retained_log(GWLOG,("bootstrap.log","error.log"),"GATEWAY")
check_retained_fpm_log()
check_retained_gateway_log()
emit("RETAINED_FPM_LOG_DIRECTORY=VALIDATED")
emit("RETAINED_GATEWAY_LOG_DIRECTORY=VALIDATED")
gate(all(os.access(p,os.X_OK) for p in (NG,PHP,FPM)),"RUNTIME_BINARY")
gate(subprocess.check_output(["id","-u","www"]).strip()==b"1000","SHARED_UID_DRIFT")
gate(subprocess.check_output(["id","-g","www"]).strip()==b"1000","SHARED_GID_DRIFT")
gate(pathlib.Path("/proc/sys/kernel/yama/ptrace_scope").is_file() and int(pathlib.Path("/proc/sys/kernel/yama/ptrace_scope").read_text())>=1,"EDGE_TOKEN_PROCESS_ISOLATION_UNAVAILABLE")
# Private logs and exact rollback copies, never print credentials or token.
REC=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase5c4c3-",dir="/var/backups"))
emit("RECOVERY_DIRECTORY="+str(REC))
LOG=REC/"operator.log"
def run(args,code,timeout=60,input=None,cwd=None,ok=(0,)):
    try:
        r=subprocess.run([str(a) for a in args],input=input,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout,cwd=cwd)
    except (OSError,subprocess.TimeoutExpired):
        raise Block(code)
    with LOG.open("ab") as f:
        f.write(("\n["+code+"] rc="+str(r.returncode)+"\n").encode())
        f.write(r.stdout);f.write(r.stderr)
    gate(r.returncode in ok,code)
    return r.stdout
def result(args,timeout=10):
    return subprocess.run([str(a) for a in args],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,timeout=timeout).returncode
def sc(*args,code="SYSTEMD",timeout=60): return run(["systemctl",*args],code,timeout)
def nginx_test(): run([NG,"-t"],"PUBLIC_NGINX_SYNTAX")
def nginx_workers():
    # Select the shared master from its actual pid file, not all nginx instances.
    pid=int(pathlib.Path("/www/server/nginx/logs/nginx.pid").read_text().strip())
    gate(pid>1 and pathlib.Path("/proc",str(pid),"comm").read_text().strip()=="nginx","SHARED_NGINX_MASTER")
    workers={}
    for p in pathlib.Path("/proc").iterdir():
        if not p.name.isdigit(): continue
        try:
            st=(p/"stat").read_text().rsplit(")",1)[1].split()
            if int(st[1])==pid:workers[int(p.name)]=st[19]
        except (FileNotFoundError,ProcessLookupError,PermissionError,IndexError,ValueError):continue
    return pid,workers
def wait_old(workers):
    end=time.monotonic()+90
    while time.monotonic()<end:
        alive=[]
        for p,t in workers.items():
            try:
                a=pathlib.Path("/proc",str(p),"stat").read_text().rsplit(")",1)[1].split()
                if a[19]==t and a[0]!="Z":alive.append(p)
            except FileNotFoundError:pass
        if not alive:return
        time.sleep(.5)
    raise Block("OLD_EDGE_WORKERS_NOT_DRAINED")
def reload_edge(wait=True):
    pid,workers=nginx_workers()
    nginx_test()
    run([NG,"-s","reload"],"PUBLIC_NGINX_GRACEFUL_RELOAD")
    if wait:wait_old(workers)
    gate(nginx_workers()[0]==pid,"UNEXPECTED_SHARED_NGINX_RESTART")
def wait_site_php():
    # Called only after existing site routing/scheduler have been quiesced;
    # shared FPM remains available for unrelated sites. Require consecutive
    # clean observations; never signal shared workers or relax on error.
    consecutive=0
    deadline=time.monotonic()+90
    while time.monotonic()<deadline:
        try:
            blocked,idle,probe,queued=classify_site_php()
        except StatusSampleUnavailable as exc:
            emit("DRAIN_SAMPLE_UNAVAILABLE="+str(exc))
            consecutive=0
            time.sleep(1)
            continue
        emit("DRAIN_SAMPLE_BLOCKED="+str(len(blocked))+";QUEUE="+str(queued))
        if not blocked and queued==0:
            consecutive+=1
            if consecutive>=3:
                emit("SHARED_FPM_SITE_DRAIN=PASS")
                return
        else:consecutive=0
        time.sleep(1)
    raise Block("SITE_PHP_DRAIN_NOT_ESTABLISHED")
# Only ordinary volatile Laravel state may differ from the accepted plan.
# No blanket exception for storage, public uploads, .env, keys, or executable
# bootstrap/cache and application source. Accepted runtime roots stay in place.
VOLATILE_ROOTS=("storage/framework/cache","storage/framework/sessions","storage/framework/views","storage/logs")
def volatile_descendant(rel):
    return any(rel.startswith(root+"/") for root in VOLATILE_ROOTS)
def validate_metadata(label):
    # Restart the whole validation, not just enumeration, if an approved
    # live-runtime descendant vanishes. Never skip a path or waive xattrs.
    # After maintenance, any disappearance is a quiescence failure.
    gate(label in ("live","quiescent"),"METADATA_VALIDATION_LABEL")
    for attempt in range(8 if label=="live" else 1):
        try:
            return validate_metadata_once(label)
        except FileNotFoundError as exc:
            rel=None
            if exc.filename:
                try:rel=pathlib.Path(os.fsdecode(exc.filename)).relative_to(S).as_posix()
                except (ValueError,TypeError):pass
            approved=rel is not None and volatile_descendant(rel) and ".." not in pathlib.PurePosixPath(rel).parts
            with (REC/"metadata-scan-races.jsonl").open("a") as audit:
                audit.write(json.dumps({"phase":label,"attempt":attempt+1,"path":rel,"approved_runtime":approved})+"\n")
            gate(approved,"NONVOLATILE_OR_UNKNOWN_PATH_DISAPPEARED")
            gate(label=="live","QUIESCENT_SITE_METADATA_UNSTABLE")
            emit("LIVE_METADATA_RETRY="+str(attempt+1))
            if attempt==7:raise Block("LIVE_RUNTIME_SCAN_RACE")
            time.sleep(.1)
    raise Block("METADATA_VALIDATION_NOT_ESTABLISHED")
def validate_metadata_once(label):
    cur=walk(inspect_xattrs=True)
    expected={row["path"]:row for row in plan["rows"]}
    added=sorted(set(cur)-set(expected))
    missing=sorted(set(expected)-set(cur))
    changed=sorted(rel for rel in set(cur)&set(expected) if cur[rel]!=expected[rel]["old"]+[expected[rel]["inode"],expected[rel]["device"],expected[rel]["kind"],expected[rel]["links"]])
    bad=[]
    for rel in added+missing:
        if not volatile_descendant(rel):bad.append(rel)
    for rel in changed:
        old=expected[rel]
        oldmeta=old["old"]+[old["inode"],old["device"],old["kind"],old["links"]]
        if rel in VOLATILE_ROOTS and cur[rel][:6]==oldmeta[:6] and cur[rel][5]==stat.S_IFDIR:continue
        if not volatile_descendant(rel):bad.append(rel)
    # Exact paths are retained privately; emit counts only, not customer names.
    audit={"added":added,"missing":missing,"changed":changed,"unapproved":sorted(set(bad))}
    (REC/("metadata-drift-"+label+".json")).write_text(json.dumps(audit,indent=2)+"\n")
    emit("METADATA_"+label.upper()+"_ADDED="+str(len(added)))
    emit("METADATA_"+label.upper()+"_MISSING="+str(len(missing)))
    emit("METADATA_"+label.upper()+"_CHANGED="+str(len(changed)))
    emit("METADATA_"+label.upper()+"_UNAPPROVED="+str(len(set(bad))))
    gate(not bad,"NONVOLATILE_SITE_PATH_OR_METADATA_DRIFT")
    rows=[]
    for rel,meta in cur.items():
        p=S/safe_rel(rel)
        if volatile_descendant(rel):
            uid,gid,mode,inode,dev,kind,links=meta
            gate(uid in (0,1000) and gid in (0,1000) and dev==cur["."][4],"VOLATILE_OWNER_OR_DEVICE")
            gate(kind in (stat.S_IFDIR,stat.S_IFREG) and (kind==stat.S_IFDIR or links==1),"VOLATILE_UNSAFE_TYPE_OR_LINK")
            gate(not mode&0o7022,"VOLATILE_UNSAFE_MODE")
            # No new executable files or permission expansions. Existing
            # compiled views are regular PHP cache artifacts, not app source.
            gate(kind==stat.S_IFDIR or not mode&0o111 or (rel in expected and meta==expected[rel]["old"]+[expected[rel]["inode"],expected[rel]["device"],expected[rel]["kind"],expected[rel]["links"]]),"VOLATILE_EXECUTABLE_DRIFT")
            newmode=0o700 if kind==stat.S_IFDIR or mode&0o100 else 0o600
            rows.append({"path":rel,"old":meta[:3],"new":[U,U,newmode],"class":"private-runtime"})
        else:
            row=expected[rel]
            if meta[5]==stat.S_IFLNK:gate(rel=="public/storage" and os.readlink(p)==str(S/"storage/app/public"),"PUBLIC_LINK_DRIFT")
            rows.append(row)
    return cur,rows
def cron_text():
    return run(["crontab","-u","root","-l"],"READ_ROOT_CRONTAB")
def cron_site_line(raw):
    lines=raw.splitlines(keepends=True)
    hit=[i for i,x in enumerate(lines) if str(S).encode() in x and not x.lstrip().startswith(b"#")]
    gate(len(hit)==1,"SCHEDULER_REFERENCE_DRIFT")
    return lines,hit[0]
def cron_install(raw):
    run(["crontab","-u","root","-"],"SITE_CRON_UPDATE",input=raw)
    gate(cron_text()==raw,"SITE_CRON_READBACK")
def code_origin(path):
    return run(["curl","--noproxy","*","-ksS","--connect-timeout","5","--max-time","25","--resolve","bambodia.com:443:127.0.0.1","-o","/dev/null","-w","%{http_code}","https://bambodia.com"+path],"LOCAL_ORIGIN_HTTP",30).decode()
# Use the existing public health routes without credentials or real mutation.
PATHS=("/", "/.well-known/oauth-authorization-server", "/.well-known/oauth-protected-resource")
def origin(expected):
    codes=[code_origin(p) for p in PATHS]
    gate(codes==expected,"ORIGIN_HTTP_STATUS_MISMATCH")
    emit("ORIGIN_HTTP="+",".join(codes))
def access(user,args,expect):
    gate((result(local_user(user,args))==0)==expect,"IDENTITY_ACCESS_BOUNDARY")
def socketmeta(path,uid,gid,mode):
    st=pathlib.Path(path).lstat()
    gate(stat.S_ISSOCK(st.st_mode) and [st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode)]==[uid,gid,mode],"SOCKET_MODE_OR_OWNER")
def disabled_gate_report(user):
    php=r'''
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config("invoice_lifecycle");
$yes=["issuance_enabled","billing_identity_approved","numbering_reconciled","mcp_read_enabled"];
$no=["native_issuance_enabled","void_enabled","pdf_multilingual_enabled","pdf_recovery_enabled","pdf_worker_enabled","pdf_enabled","delivery_worker_enabled","delivery_enabled","mcp_write_enabled"];
foreach($yes as $k) if(($c[$k]??null)!==true) exit(41);
foreach($no as $k) if(($c[$k]??null)!==false) exit(42);
$db=\Illuminate\Support\Facades\DB::connection();
if($db->getDriverName()!=="mysql" || $db->selectOne("SELECT DATABASE() AS db")->db!==$db->getDatabaseName()) exit(43);
echo "IDENTITY_GATE_SHA256=".hash("sha256",$db->getDatabaseName())."\n";
'''
    out=run(local_user(user,[PHP,"-r",php]),"EFFECTIVE_DISABLED_GATES",60,cwd=S)
    m=re.search(rb"IDENTITY_GATE_SHA256=([a-f0-9]{64})",out)
    gate(m is not None,"GATE_REPORT_MISSING");return m.group(1)
# Validate actual PHP location shape; no blind rewrite of unknown server logic.
old_include=N.read_text()
clean=re.sub(r"(?m)^[ \t]*#[^\n]*","",old_include).strip()
m=re.fullmatch(r"location\s+~\s+\[\^/\]\\\.php\(/\|\$\)\s*\{\s*(.*?)\s*\}",clean,re.S)
gate(m is not None,"FASTCGI_LOCATION_SHAPE_REVIEW")
directives=[" ".join(x.split()) for x in m.group(1).split(";") if x.strip()]
allowed={"try_files $uri =404","fastcgi_pass unix:/tmp/php-cgi-85.sock","fastcgi_index index.php","include fastcgi.conf","include fastcgi_params","include pathinfo.conf","include enable-php-pathinfo.conf"}
gate(set(directives)<=allowed and directives.count("fastcgi_pass unix:/tmp/php-cgi-85.sock")==1,"FASTCGI_DIRECTIVE_REVIEW")
gate(all(p.relative_to(S/"public").as_posix()=="index.php" for p in (S/"public").rglob("*.php")),"ADDITIONAL_PUBLIC_PHP_ENTRYPOINT")
original_vhost=V.read_bytes()
vtext=original_vhost.decode()
gate(not re.search(r"(?m)^\s*error_page\s+[^;]*\b503\b",vtext),"SITE_MAINTENANCE_ERROR_PAGE_REVIEW")
maint,n=re.subn(r"(?m)^([ \t]*server\s*\{)",lambda m:m.group(1)+"\n    return 503;",vtext)
gate(n>=1,"SERVER_BLOCK_REVIEW")
candidate=exact_replace(vtext,r"^([ \t]*)include[ \t]+enable-php-85\.conf[ \t]*;[ \t]*$",lambda m:m.group(1)+"include "+str(EDGE)+";","VHOST_INCLUDE_DRIFT")
candidate=re.sub(r"(?m)^([ \t]*)fastcgi_intercept_errors([ \t]+(?:on|off)[ \t]*;)",r"\1proxy_intercept_errors\2",candidate)
gate("fastcgi_pass" not in re.sub(r"(?m)^\s*#[^\n]*","",candidate),"ADDITIONAL_FASTCGI_ROUTE_REVIEW")
allconfig=run([NG,"-T"],"EFFECTIVE_PUBLIC_NGINX_CONFIGURATION",30).decode(errors="replace")
gate(allconfig.count(str(S))==vtext.count(str(S)),"ADDITIONAL_SITE_NGINX_REFERENCE")
gate(not re.search(r"(?m)^\s*error_log\s+[^;]*\bdebug\s*;",allconfig),"DEBUG_LOG_SECRET_RISK")
# The existing public edge is the authoritative HTTP body-size boundary.
# Its http/server/location directives and includes are retained unchanged.
# Do not infer a site-specific ceiling from other vhosts in nginx -T.
# The token-authenticated, permission-restricted Unix gateway does not impose
# a second conflicting body limit; PHP retains its existing upload settings.
gate(re.findall(r"(?m)^[ \t]*client_max_body_size[ \t]+[^;\n]+;",candidate)==re.findall(r"(?m)^[ \t]*client_max_body_size[ \t]+[^;\n]+;",vtext),"SITE_UPLOAD_DIRECTIVE_DRIFT")
gate("client_max_body_size" not in (A/"edge-http-proxy.conf").read_text(),"EDGE_UPLOAD_OVERRIDE")
emit("PUBLIC_EDGE_UPLOAD_POLICY=PRESERVED")
emit("PRIVATE_GATEWAY_BODY_LIMIT=DELEGATED_TO_AUTHENTICATED_EDGE")
# Detect processes with the shared UID and effective ptrace privilege (no command lines printed).
for p in pathlib.Path("/proc").iterdir():
    if not p.name.isdigit():continue
    try:
        st=(p/"status").read_text()
        uid=re.search(r"(?m)^Uid:\s+\d+\s+(\d+)",st)
        cap=re.search(r"(?m)^CapEff:\s+([0-9a-fA-F]+)",st)
        if uid and cap and int(uid.group(1))==1000:gate(not int(cap.group(1),16)&(1<<19),"SHARED_PTRACE_CAPABILITY")
    except (FileNotFoundError,ProcessLookupError,PermissionError):pass
before_codes=[code_origin(p) for p in PATHS]
gate(before_codes==["200","200","200"],"BASELINE_ORIGIN_NOT_HEALTHY")
old_cron=cron_text()
old_lines,idx=cron_site_line(old_cron)
staged_lines,staged_idx=cron_site_line((B/"root-crontab.original").read_bytes())
new_lines,new_idx=cron_site_line((A/"root-crontab.candidate").read_bytes())
gate(old_lines[idx]==staged_lines[staged_idx],"CRON_LINE_DRIFT")
gate(re.sub(rb"\b((?:runuser|sudo)\s+-u\s+)www(?=\s|$)",rb"\1bambodia-invoice",old_lines[idx],count=1)==new_lines[new_idx],"CRON_CANDIDATE_DRIFT")
pause_lines=list(old_lines);pause_lines[idx]=b"# BAMBODIA_PHASE5C4C3_PAUSED "+old_lines[idx]
paused=b"".join(pause_lines)
future_lines=list(old_lines);future_lines[idx]=new_lines[new_idx]
future=b"".join(future_lines)
db_seal=disabled_gate_report("www")
baseline,migration_rows=validate_metadata("live")
gate(sha(S/".env")==ENV_HASH,"ENVIRONMENT_DRIFT")
# Store exact old metadata, vhost and cron plus affected source and config backups.
for name,data in {"metadata.json":json.dumps(baseline).encode(),"vhost.original":original_vhost,"cron.original":old_cron,"cron.paused":paused,"cron.candidate":future,"wrapper.original":WPATH.read_bytes(),"env.original":(S/".env").read_bytes(),"php-fpm.original":F.read_bytes(),"fastcgi.original":N.read_bytes()}.items():
    (REC/name).write_bytes(data)
vmeta=metadata(V); wmeta=metadata(WPATH)
(REC/"replacement-metadata.json").write_text(json.dumps({"vhost":vmeta,"wrapper":wmeta}))
seal={p.name:sha(p) for p in REC.iterdir() if p.is_file() and p!=LOG}
(REC/"rollback-sha256.json").write_text(json.dumps(seal,indent=2)+"\n")
gate(all(sha(REC/n)==h for n,h in seal.items()),"ROLLBACK_SEAL")
emit("ROLLBACK_SHA256="+sha(REC/"rollback-sha256.json"))
print_fpm_snapshot()
emit("PRECONDITIONS_AND_BASELINE=PASS")
# Generate private gateway secret; never place it in arguments, public files or logs visible to other users.
token=secrets.token_hex(32)
gw=build_gateway(token)
edge=(A/"edge-http-proxy.conf").read_text().replace("/run/bambodia-http-gateway/http.sock",HTTP)
edge=edge.replace('proxy_set_header Host $host;','proxy_set_header Host $host;\n    proxy_set_header X-Bambodia-Edge-Token "'+token+'";\n    proxy_set_header X-Bambodia-Edge-Scheme $scheme;\n    proxy_set_header X-Bambodia-Edge-Server-Port $server_port;\n    proxy_read_timeout 600s;\n    proxy_send_timeout 600s;')
if "try_files $uri =404" in directives:edge=edge.replace("    proxy_pass","    try_files $uri =404;\n    proxy_pass",1)
gwunit=(A/"bambodia-http-gateway.service").read_text()
gwunit=gwunit.replace("StateDirectory=bambodia-http-gateway\nStateDirectoryMode=0750\n","")
gwunit=gwunit.replace("ExecStart=/www/server/nginx/sbin/nginx","ExecStartPre=/usr/bin/install -d -o root -g www -m 0710 /run/bambodia-http-gateway/edge\nExecStart=/www/server/nginx/sbin/nginx -e /var/log/bambodia-http-gateway/bootstrap.log -p /var/lib/bambodia-http-gateway/")
gwunit=gwunit.replace("ExecStartPost=/usr/bin/chown www:www /run/bambodia-http-gateway/http.sock","ExecStartPost=/bin/sh -c 'i=0; while [ \"$$i\" -lt 50 ]; do [ -S "+HTTP+" ] && exit 0; i=$$((i+1)); sleep .1; done; exit 1'\nExecStartPost=/usr/bin/chown www:www "+HTTP)
gwunit=gwunit.replace("ExecStartPost=/usr/bin/chmod 0600 /run/bambodia-http-gateway/http.sock","ExecStartPost=/usr/bin/chmod 0600 "+HTTP)
# Root-managed deployment, with automatic rollback while safe.
created=[]; installed_units=[]; started_units=[]; enabled_units=[]; accounts=[]; metadata_started=False; cron_state=old_cron; vhost_state=original_vhost; opened=False
def record(label): (REC/"state").write_text(label+"\n");emit(label)
def put(p,data,uid=0,gid=0,mode=0o600):
    gate(noentry(p),"DESTINATION_COLLISION")
    atomic(p,data,uid,gid,mode)
    created.append(p)
def mkdir(p,uid=0,gid=0,mode=0o700):
    gate(noentry(p),"DIRECTORY_COLLISION")
    p.mkdir(mode=mode)
    os.chown(p,uid,gid);os.chmod(p,mode);created.append(p)
def set_vhost(data):
    global vhost_state
    gate(V.read_bytes()==vhost_state,"VHOST_CONCURRENT_CHANGE")
    atomic(V,data,*vmeta[:3]);vhost_state=data
def set_cron(data):
    global cron_state
    gate(cron_text()==cron_state,"CRON_CONCURRENT_CHANGE")
    cron_install(data);cron_state=data
def authenticated_gateway(path):
    # curl config over stdin avoids exposing token in process args.
    cfg=('header = "X-Bambodia-Edge-Token: '+token+'"\n'
         'header = "X-Bambodia-Edge-Scheme: https"\n'
         'header = "X-Bambodia-Edge-Server-Port: 443"\n'
         'header = "X-Bambodia-Edge-IP: 127.0.0.1"\n'
         'header = "X-Bambodia-Edge-Port: 443"\n').encode()
    return run(["curl","--config","-","--noproxy","*","-sS","--unix-socket",HTTP,"--max-time","25","-o","/dev/null","-w","%{http_code}","http://bambodia.com"+path],"PRIVATE_GATEWAY_HTTP",30,input=cfg).decode()
def rollback():
    # If public routing was opened, re-quiesce before reverting ownership.
    if opened:
        set_vhost(maint.encode());reload_edge();origin(["503"]*3)
    if cron_state!=old_cron and cron_state!=paused:set_cron(paused)
    for name in reversed(enabled_units):
        sc("disable",name,code="ROLLBACK_DISABLE_NEW_SERVICE")
    for name in reversed(started_units):
        sc("stop",name,code="ROLLBACK_STOP_NEW_SERVICE",timeout=60)
    if metadata_started:
        wait_site_php()
        # Keep data created by normal requests or bootstrap; revert safe new runtime metadata only.
        current=walk()
        extra=set(current)-set(baseline)
        for rel in extra:
            if rel==str(CLIENT.relative_to(S)) or rel==str(DISK.relative_to(S)):continue
            gate(not rel.startswith("storage/app/private/invoice-pdfs/"),"ROLLBACK_NEW_INVOICE_DATA_RETAINED")
            gate(rel.startswith("storage/") or rel.startswith("bootstrap/cache/"),"ROLLBACK_NEW_NONRUNTIME_PATH")
            p=S/safe_rel(rel);st=p.lstat()
            gate(not p.is_symlink() and (p.is_dir() or (p.is_file() and st.st_nlink==1)),"ROLLBACK_NEW_UNSAFE_PATH")
            if st.st_uid==U:restore_mode(p,1000,1000,stat.S_IMODE(st.st_mode))
        gate(WPATH.is_file() and not WPATH.is_symlink(),"ROLLBACK_WRAPPER_PATH")
        if blob(WPATH)=="b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc":atomic(WPATH,(REC/"wrapper.original").read_bytes(),*wmeta[:3])
        else:gate(WPATH.read_bytes()==(REC/"wrapper.original").read_bytes(),"ROLLBACK_WRAPPER_DRIFT")
        if CLIENT in created and CLIENT.is_file():
            gate(blob(CLIENT)=="03b52818d35c5d88e3377d1744b57ba9c58878b8","ROLLBACK_CLIENT_DRIFT")
            CLIENT.unlink();created.remove(CLIENT)
        if DISK in created:
            gate(DISK.is_dir() and not any(DISK.iterdir()),"ROLLBACK_NONEMPTY_INVOICE_STORAGE")
            DISK.rmdir();created.remove(DISK)
        for rel,meta in sorted(baseline.items(),key=lambda x:x[0].count("/"),reverse=True):
            p=S/safe_rel(rel)
            if noentry(p):
                gate(rel.startswith("storage/") or rel.startswith("bootstrap/cache/"),"ROLLBACK_MISSING_APPLICATION_PATH")
                continue
            now=metadata(p)
            gate(now[5]==meta[5] and (now[3:5]==meta[3:5] or rel==str(WPATH.relative_to(S)) or rel.startswith("storage/") or rel.startswith("bootstrap/cache/")),"ROLLBACK_METADATA_IDENTITY_DRIFT")
            restore_mode(p,*meta[:3])
    # Revert only owned changes, retain runtime logs and locked identities for inspection.
    for p in reversed(created):
        if p in (DISK,CLIENT):continue
        if p.is_file() and not p.is_symlink():p.unlink()
        elif p.is_dir():
            try:p.rmdir()
            except OSError:pass
    sc("daemon-reload",code="ROLLBACK_DAEMON_RELOAD")
    if vhost_state!=original_vhost:set_vhost(original_vhost);reload_edge()
    if cron_state!=old_cron:set_cron(old_cron)
    origin(before_codes)
    gate(sha(S/".env")==ENV_HASH,"ROLLBACK_ENVIRONMENT_DRIFT")
    record("ROLLBACK=PASS")
    if accounts:emit("LOCKED_NEW_IDENTITIES_RETAINED_FOR_REVIEW=YES")
def interrupted(*_):raise Block("OPERATOR_INTERRUPTED")
signal.signal(signal.SIGTERM,interrupted);signal.signal(signal.SIGINT,interrupted)
try:
    # Accounts and isolated service configs are new only. No existing site changes yet.
    for name,ident in (("bambodia-invoice",U),("bambodia-gateway",G)):
        check_account(name,ident)
        accounts.append(name)
    mkdir(CFG)
    mkdir(pathlib.Path("/var/lib/bambodia-http-gateway"),0,G,0o750)
    for n in ("client","fastcgi","proxy","scgi","uwsgi"):mkdir(pathlib.Path("/var/lib/bambodia-http-gateway")/n,G,G,0o700)
    # Keep the exact residual FPM logs from the prior failed syntax test.
    check_retained_fpm_log()
    if noentry(FPMLOG):mkdir(FPMLOG,0,0,0o750)
    # Nginx opens its prefix error log before reading the explicit error_log.
    mkdir(pathlib.Path("/var/lib/bambodia-http-gateway/logs"),0,0,0o750)
    check_retained_gateway_log()
    if noentry(GWLOG):mkdir(GWLOG,0,0,0o750)
    put(CFG/"php-fpm.conf",(A/"php-fpm.conf").read_bytes())
    put(CFG/"http-gateway.conf",gw.encode())
    put(EDGE,edge.encode())
    for name in SERVICES:
        data=gwunit.encode() if name=="bambodia-http-gateway.service" else (A/name).read_bytes()
        put(UNIT/name,data,0,0,0o644);installed_units.append(name)
    put(R/"production-worker.php",(A/"production-worker.php").read_bytes(),0,U,0o440)
    access("www",["test","-r",str(EDGE)],False)
    access("www",["test","-r",str(CFG/"http-gateway.conf")],False)
    access("bambodia-invoice",["test","-r",str(EDGE)],False)
    run([FPM,"--test","--fpm-config",str(CFG/"php-fpm.conf")],"DEDICATED_FPM_SYNTAX")
    # nginx -t opens the PID and binds the Unix socket. Prepare both parents
    # exactly as the service does, then remove only verified inactive artifacts.
    mkdir(GWRUN,0,0,0o755)
    test_edge=GWRUN/"edge"
    mkdir(test_edge,0,1000,0o710)
    test_pid=GWRUN/"nginx.pid"
    try:
        run([NG,"-t","-e","/var/log/bambodia-http-gateway/bootstrap.log","-p","/var/lib/bambodia-http-gateway/","-c",str(CFG/"http-gateway.conf")],"DEDICATED_GATEWAY_SYNTAX")
    finally:
        remove_test_socket(pathlib.Path(HTTP))
        remove_empty_test_pid(test_pid)
        gate(not any(test_edge.iterdir()),"GATEWAY_TEST_EDGE_UNEXPECTED")
        test_edge.rmdir();created.remove(test_edge)
        gate(not any(GWRUN.iterdir()),"GATEWAY_TEST_RUNTIME_UNEXPECTED")
        GWRUN.rmdir()
        created.remove(GWRUN)
    emit("DEDICATED_GATEWAY_SYNTAX=PASS")
    emit("GATEWAY_TEST_RUNTIME_CLEANUP=PASS")
    run(["systemd-analyze","verify",*[str(UNIT/n) for n in SERVICES]],"DEDICATED_UNIT_SYNTAX")
    sc("daemon-reload",code="DEDICATED_DAEMON_RELOAD")
    record("DEDICATED_CONFIGURATION_VALIDATION=PASS")
    set_cron(paused)
    set_vhost(maint.encode());reload_edge();origin(["503"]*3)
    emit("SITE_PHP_DRAIN_BEGIN=YES")
    wait_site_php()
    record("SITE_WRITERS_QUIESCENT=PASS")
    # Reconcile only allowed runtime churn after draining writers. Capture the
    # actual quiescent metadata before the first ownership change.
    gate(all(sha(REC/n)==h for n,h in seal.items()),"QUIESCENT_ROLLBACK_SEAL_DRIFT")
    fresh,fresh_rows=validate_metadata("quiescent")
    gate(walk()==fresh,"QUIESCENT_SITE_METADATA_UNSTABLE")
    (REC/"metadata.quiescent.json").write_text(json.dumps(fresh)+"\n")
    (REC/"migration.quiescent.json").write_text(json.dumps(fresh_rows)+"\n")
    fresh_seal=dict(seal)
    for name in ("metadata.quiescent.json","migration.quiescent.json"):
        fresh_seal[name]=sha(REC/name)
    (REC/"rollback-quiescent-sha256.json").write_text(json.dumps(fresh_seal,indent=2)+"\n")
    gate(all(sha(REC/n)==h for n,h in fresh_seal.items()),"QUIESCENT_ROLLBACK_SEAL")
    baseline,migration_rows=fresh,fresh_rows
    emit("QUIESCENT_ROLLBACK_SHA256="+sha(REC/"rollback-quiescent-sha256.json"))
    emit("QUIESCENT_MIGRATION_ENTRIES="+str(len(migration_rows)))
    gate(walk()==baseline,"QUIESCENT_SITE_METADATA_UNSTABLE")
    metadata_started=True
    for row in migration_rows:
        p=S/safe_rel(row["path"])
        uid,gid,mode=row["new"]
        restore_mode(p,uid,gid,mode if mode is not None else row["old"][2])
    for row in migration_rows:
        meta=metadata(S/safe_rel(row["path"]))
        uid,gid,mode=row["new"]
        gate(meta[:2]==[uid,gid] and (mode is None or meta[2]==mode),"OWNERSHIP_READBACK")
    atomic(WPATH,(A/"MultilingualInvoicePdfRenderer.php").read_bytes(),0,U,0o640)
    put(CLIENT,(A/"InvoicePdfSocketClient.php").read_bytes(),0,U,0o640)
    mkdir(DISK,U,U,0o700)
    access("www",["test","-r",str(S/".env")],False)
    access("www",["test","-r",str(S/"storage/oauth-private.key")],False)
    access("www",["test","-w",str(S)],False)
    access("www",["test","-w",str(S/"app")],False)
    access("www",["test","-x",str(DISK)],False)
    access("bambodia-invoice",["test","-r",str(S/".env")],True)
    access("bambodia-invoice",["test","-w",str(S/".env")],False)
    access("bambodia-invoice",["test","-w",str(DISK)],True)
    access("bambodia-invoice",["test","-w","/var/run/docker.sock"],False)
    access("bambodia-gateway",["test","-r",str(S/".env")],False)
    gate(disabled_gate_report("bambodia-invoice")==db_seal,"DATABASE_OR_GATE_CONTEXT_DRIFT")
    record("APPLICATION_IDENTITY_AND_PRIVATE_STORAGE=PASS")
    started_units.append("bambodia-php-fpm.service")
    sc("start","bambodia-php-fpm.service",code="DEDICATED_FPM_START")
    for _ in range(50):
        if pathlib.Path(FAST).is_socket():break
        time.sleep(.1)
    socketmeta(FAST,G,G,0o600)
    started_units.append("bambodia-http-gateway.service")
    sc("start","bambodia-http-gateway.service",code="DEDICATED_GATEWAY_START")
    socketmeta(HTTP,1000,1000,0o600)
    access("www",["test","-w",FAST],False)
    access("bambodia-gateway",["test","-w",FAST],True)
    probe="import socket,sys; s=socket.socket(socket.AF_UNIX); s.settimeout(2); s.connect(sys.argv[1]); s.close()"
    gate(result(local_user("www",["python3","-I","-c",probe,FAST]))!=0,"SHARED_FASTCGI_CONNECTION_NOT_DENIED")
    # HTTP-only gateway rejects requests without the secret even from the shared UID.
    deny=run(local_user("www",["curl","--noproxy","*","-sS","--unix-socket",HTTP,"--max-time","10","-o","/dev/null","-w","%{http_code}","http://bambodia.com/"]),"UNAUTHENTICATED_GATEWAY_TEST").decode()
    gate(deny=="403","GATEWAY_AUTHENTICATION_FAILURE")
    gate([authenticated_gateway(p) for p in PATHS]==before_codes,"PRIVATE_GATEWAY_ORIGIN_MISMATCH")
    record("GATEWAY_AND_FASTCGI_BOUNDARY=PASS")
    out=run(local_user("bambodia-invoice",[PHP,str(R/"production-worker.php"),"--check"]),"PRODUCTION_WORKER_COMPOSITION",60,cwd=S)
    for marker in (b"WORKER_COMPOSITION=PASS",b"PDF_ENABLED=NO",b"WORKER_GATE=NO",b"OUTBOX_NOT_PROCESSED=YES"):
        gate(marker in out,"DISABLED_WORKER_CHECK")
    started_units.append("bambodia-invoice-worker.service")
    sc("start","bambodia-invoice-worker.service",code="DISABLED_WORKER_SERVICE",timeout=160)
    gate(sc("show","bambodia-invoice-worker.service","-p","Result","--value",code="DISABLED_WORKER_RESULT").strip()==b"success","DISABLED_WORKER_RESULT")
    gate(result(["systemctl","is-active","--quiet","bambodia-invoice-worker.timer"])!=0,"WORKER_TIMER_ACTIVE")
    record("DISABLED_WORKER_INSTALLATION=PASS")
    # Route live site only after private HTTP and worker checks. Keep scheduled job paused until successful public health.
    set_vhost(candidate.encode());opened=True;reload_edge();origin(before_codes)
    gate(code_origin("/bambodia-phase5c4c3-nonexistent.php")=="404","UNEXPECTED_PHP_ROUTE")
    gate(sha(S/".env")==ENV_HASH and sha(F)==plan["config_sources"][str(F)] and sha(N)==plan["config_sources"][str(N)],"SHARED_CONFIGURATION_OR_ENV_DRIFT")
    enabled_units.extend(["bambodia-php-fpm.service","bambodia-http-gateway.service"])
    sc("enable",*enabled_units,code="SITE_SERVICES_BOOT_ENABLEMENT")
    set_cron(future)
    record("SCHEDULER_TRANSITION=PASS")
    record("PHASE5C4C3_INSTALLATION=PASS")
    emit("INVOICE_FEATURE_FLAGS_CHANGED=0")
    emit("INVOICE_OUTBOX_WORKER_TIMER=DISABLED")
    emit("RENDERER_UNCHANGED=YES")
    emit("DATABASE_MIGRATIONS=0")
    emit("REAL_INVOICE_OPERATIONS=0")
    emit("POST_INSTALL_CONNECTED_49_TOOL_VERIFICATION=REQUIRED")
except BaseException as exc:
    emit("INSTALLATION_BLOCKER="+(str(exc) if isinstance(exc,Block) else type(exc).__name__))
    report_exception_location(exc)
    try:rollback()
    except BaseException as e:
        emit("ROLLBACK=MANUAL_REVIEW_REQUIRED")
        emit("ROLLBACK_BLOCKER="+(str(e) if isinstance(e,Block) else type(e).__name__))
        report_exception_location(e)
        emit("KEEP_SITE_QUIESCENT_AND_USE_PRIVATE_RECOVERY_DIRECTORY")
    sys.exit(1)
