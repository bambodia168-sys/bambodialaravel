#!/usr/bin/env python3
"""Evaluate sealed production maps in a separate native nginx with synthetic Unix-socket HTTP."""
import os,sys,re,json,pathlib,hashlib,stat,types,subprocess,fcntl,tempfile,socket,time,signal
PREP=pathlib.Path("/var/backups/bambodia-phase7h3-preparation-oui0vtdo")
PREP_SHA="e3cf8a413be7dbe4b2f938d80b4b2686d578e093b76de60ad83c6e5add9ef7f3"
REVIEW=pathlib.Path("/var/backups/bambodia-phase7h3-log-review-l4d_8g2q")
REVIEW_SHA="69dd5fb22148bc9a1ffc58ba5f6599516d7761cb7733eba427703335d1688aeb"
REHEARSAL=pathlib.Path("/var/backups/bambodia-phase7h3a-rehearsal-8axicr7a")
REHEARSAL_SHA="87a4d129e5361b4d46e5496284a5a220e6341a8e7ee2c5933ce2eeb7532925b0"
REVIEW_BLOB="a670b2976515d6d76c30c809166eaee7e45751bf"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
TARGETS=("$bambodia_smm_log_normal","$bambodia_smm_log_safe")
CASES=[
 ("mcp","POST","/mcp"),("mcp_query","POST","/mcp?fixture=marker"),
 ("mcp_slash","POST","/mcp/"),("approval","GET","/dashboard/social-media/mcp-approval"),
 ("review","POST","/dashboard/social-media/mcp-approval/review"),
 ("approve","POST","/dashboard/social-media/mcp-approval/approve"),
 ("approval_query","GET","/dashboard/social-media/mcp-approval?fixture=marker"),
 ("ordinary","GET","/dashboard/social-media"),("home","GET","/")]
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def load(path,expected):
    b=pathlib.Path(path).read_bytes();need(blob(b)==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned_helper");exec(compile(b,path,"exec"),m.__dict__);return m
def sealed(dep,root,name,expected):
    st=root.lstat();need(root.resolve()==root and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o700,"SEALED_ROOT")
    b,st=dep.read(root/name);need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(b)==expected,"SEALED_REPORT")
    return json.loads(b)
def safe_variable(var):
    return var if re.fullmatch(r"\$[A-Za-z_][A-Za-z0-9_]{0,100}",var) else "REDACTED"
def variables(expr):
    return {"$"+(a or b) for a,b in re.findall(r"\$(?:\{([A-Za-z_][A-Za-z0-9_]*)\}|([A-Za-z_][A-Za-z0-9_]*))",expr)}
NATIVE_REQUEST_VARS={"$host","$http_host","$server_name","$request_uri","$uri","$request_method",
    "$scheme","$https","$args","$is_args","$request","$request_length","$content_type","$content_length",
    "$remote_addr","$remote_port","$server_addr","$server_port","$server_protocol"}
def native_request_var(var):
    return var in NATIVE_REQUEST_VARS or re.fullmatch(r"\$(?:http_|arg_|cookie_)[A-Za-z0-9_]{1,90}",var) is not None
def dependency_stop(owner,var,reason,declared):
    print("MAP_DEPENDENCY_DIAGNOSTIC="+json.dumps({"map":safe_variable(owner),"variable":safe_variable(var),
          "reason":reason,"declarations":declared.get(var,[])},separators=(",",":")),flush=True)
    raise SystemExit("STOP=MAP_SOURCE_VARIABLE_REVIEW")
def extracts(review,text):
    parts=re.split(r"(?m)^# configuration file ([^\n]+):[ \t]*\r?$",text)
    found={};declared={}
    for file,nodes in review.parse(None,text).items():
        for n in review.all_nodes(nodes):
            a=n["args"]
            if not a:continue
            var=None
            if a[0]=="map" and len(a)==3:var=a[2]
            elif a[0] in ("set","set_by_lua","set_by_lua_block","set_by_lua_file","js_set","auth_request_set") and len(a)>=2:var=a[1]
            elif a[0]=="geo" and len(a)>=2:var=a[-1]
            if var and safe_variable(var)!="REDACTED":
                declared.setdefault(var,[]).append({"kind":a[0],"file_id":sha(file.encode())[:12],"line":n["line"]})
    for file,source in zip(parts[1::2],parts[2::2]):
        source=source.removeprefix("\r\n").removeprefix("\n")
        lines=source.splitlines(keepends=True)
        pending=[];stack=[]
        for kind,tok,line in review.lex(source,file):
            if kind=="word":pending.append((tok,line))
            elif kind=="{":
                args=[v for v,_ in pending];start=pending[0][1] if pending else line
                stack.append((args,start,line));pending=[]
            elif kind==";":pending=[]
            elif kind=="lua":continue
            elif kind=="}":
                need(bool(stack),"MAP_SCAN_BLOCK_BALANCE")
                args,start,opening=stack.pop();pending=[]
                if len(args)==3 and args[0]=="map":
                    var=args[2]
                    # Copy exact source, not reconstructed strings or regex patterns.
                    # Reject line-shared blocks and any include/nested directive.
                    raw="".join(lines[start-1:line])
                    if not re.match(r"^\s*map\s",raw) or not re.search(r"\}\s*(?:#[^\n]*)?\s*$",raw):
                        continue
                    tokens=list(review.lex(raw,file))
                    structure=[k for k,_,_ in tokens if k in ("{","}")]
                    if structure!=["{","}"] or any(k=="lua" for k,_,_ in tokens):continue
                    rows=[];row=[];inside=False
                    for k,v,_ in tokens:
                        if k=="{":inside=True;continue
                        if k=="}":inside=False;continue
                        if not inside:continue
                        if k=="word":row.append(v)
                        elif k==";":rows.append(row);row=[]
                    if row or not rows or any(len(r)!=2 or r[0] in ("include","hostnames","volatile") for r in rows):continue
                    need(var not in found,"DUPLICATE_MAP_OUTPUT")
                    found[var]=(args[1],raw,rows)
        need(not stack,"MAP_SCAN_BLOCK_BALANCE")
    selected=[];seen=set();visiting=set()
    def visit(var):
        if var in seen:return
        need(var not in visiting,"MAP_DEPENDENCY_CYCLE")
        if var not in found:dependency_stop(var,var,"TARGET_MAP_NOT_EXTRACTABLE",declared)
        visiting.add(var)
        source,raw,rows=found[var]
        deps=variables(source)
        for row in rows:
            if row[1].startswith("$"):
                refs=variables(row[1])
                need(bool(refs) and re.fullmatch(r"\$(?:\{[A-Za-z_][A-Za-z0-9_]*\}|[A-Za-z_][A-Za-z0-9_]*)",row[1]) is not None,"MAP_RESULT_EXPRESSION_REVIEW")
                deps.update(refs)
            else:need(row[1] in ("0","1"),"NON_BOOLEAN_MAP_RESULT")
        for dep in sorted(deps):
            if dep in found:visit(dep)
            elif dep in declared:dependency_stop(var,dep,"DECLARED_BUT_NOT_EXTRACTABLE",declared)
            elif not native_request_var(dep):dependency_stop(var,dep,"UNRECOGNIZED_NATIVE_OR_CUSTOM_VARIABLE",declared)
        print("MAP_DEPENDENCIES="+json.dumps({"map":safe_variable(var),"variables":[safe_variable(x) for x in sorted(deps)]},separators=(",",":")),flush=True)
        visiting.remove(var);seen.add(var);selected.append(raw)
    for var in TARGETS:visit(var)
    return selected
def isolated_config(root,maps):
    # No production includes, upstreams, Lua, credentials, external sockets or real application.
    path=str(root)
    return "pid "+path+"/nginx.pid;\nerror_log "+path+"/error.log crit;\nlock_file "+path+"/nginx.lock;\nevents { worker_connections 32; }\nhttp {\naccess_log off;\n" + "".join(" "+k+" "+path+"/"+k+";\n" for k in ("client_body_temp_path","proxy_temp_path","fastcgi_temp_path","uwsgi_temp_path","scgi_temp_path"))+"\n".join(maps)+"\nserver { listen unix:"+path+"/test.sock; server_name bambodia.com www.bambodia.com; location / { return 200 \"$bambodia_smm_log_normal|$bambodia_smm_log_safe\"; } }\n}\n"
def request(sock,method,path,host,referer=""):
    body=b"fixture-body" if method=="POST" else b""
    msg=(method+" "+path+" HTTP/1.1\r\nHost: "+host+"\r\nConnection: close\r\nAuthorization: Bearer synthetic-marker\r\nCookie: fixture=synthetic-marker\r\nX-Forwarded-Proto: https\r\n"+("Referer: "+referer+"\r\n" if referer else "")+"Content-Length: "+str(len(body))+"\r\n\r\n").encode()+body
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(4);s.connect(str(sock));s.sendall(msg)
        data=b""
        while len(data)<16384:
            b=s.recv(4096)
            if not b:break
            data+=b
    header,sep,body=data.partition(b"\r\n\r\n")
    need(sep and header.startswith(b"HTTP/1.1 200 ") and body in (b"0|1",b"1|0",b"0|0",b"1|1"),"NATIVE_MAP_RESPONSE_REVIEW")
    return {"normal":int(chr(body[0])),"safe":int(chr(body[2]))}
def clear_test_socket(root):
    # Some builds may leave a Unix socket after nginx -t. Only remove a socket
    # in our new private directory, after the test process has exited.
    path=root/"test.sock"
    if not os.path.lexists(path):return False
    need(root.resolve()==root and stat.S_IMODE(root.stat().st_mode)==0o700,"ISOLATED_SOCKET_PARENT")
    st=path.lstat()
    need(stat.S_ISSOCK(st.st_mode) and st.st_uid==os.geteuid(),"UNEXPECTED_TEST_SOCKET_ARTIFACT")
    path.unlink()
    return True
def startup_diagnostic(root,rc):
    # Read only private synthetic instance logs, bounded, never raw stderr.
    chunks=[]
    for name in ("startup.log","error.log","foreground.stderr","config-test.stderr"):
        p=root/name
        try:
            st=p.lstat()
            if not stat.S_ISREG(st.st_mode) or st.st_uid!=os.geteuid():continue
            with p.open("rb") as f:
                f.seek(max(0,st.st_size-65536))
                chunks.append(f.read(65536))
        except OSError:continue
    data=b"\n".join(chunks).lower()
    patterns={
        "ADDRESS_IN_USE":rb"address already in use|bind\(\).{0,180}\(98:",
        "PERMISSION_DENIED":rb"permission denied|operation not permitted",
        "FILE_OR_DIRECTORY_MISSING":rb"no such file or directory",
        "SOCKET_BIND":rb"bind\(\)|listen\(\)",
        "SHARED_MEMORY":rb"shared memory|shmget|shmat|mmap\(\)",
        "MODULE_INITIALIZATION":rb"init_module|init_process|module.*(?:failed|error)|lua.*(?:failed|error)",
        "EVENT_INITIALIZATION":rb"event.*(?:failed|error)|epoll.*failed|io_setup.*failed",
        "RESOURCE_LIMIT":rb"too many open files|resource temporarily unavailable|cannot allocate memory",
        "PROCESS_ID_OR_LOCK":rb"(?:pid|lock).{0,120}(?:failed|error)",
        "CONFIGURATION":rb"unknown directive|invalid number of arguments|directive is not allowed|configuration file.*test failed",
        "EMERGENCY":rb"\[emerg\]","ALERT":rb"\[alert\]"
    }
    kinds=[k for k,v in patterns.items() if re.search(v,data)]
    errnos=sorted({int(x) for x in re.findall(rb"\(([0-9]{1,3}): [^)\r\n]{1,120}\)",data)})[:12]
    return {"exit_code":rc,"categories":kinds,"errno":errnos,"private_diagnostic_bytes":len(data)}
def native(nginx,maps):
    with tempfile.TemporaryDirectory(prefix="b7h3a-map-",dir="/var/tmp") as d:
        root=pathlib.Path(d);conf=root/"nginx.conf";conf.write_text(isolated_config(root,maps))
        args=[nginx,"-p",str(root)+"/","-c",str(conf),"-e",str(root/"startup.log"),"-g","daemon off; master_process off;"]
        # Real nginx in a fresh network namespace. Only a temporary Unix socket is reachable.
        prefix=["unshare","--net","--mount","--propagation","private","--"]
        p=subprocess.run(prefix+args+["-t"],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=15)
        if p.returncode:
            msg=p.stderr.decode("utf-8","replace")
            m=re.search(r'unknown "([A-Za-z_][A-Za-z0-9_]{0,100})" variable',msg)
            if m:print("NATIVE_UNKNOWN_VARIABLE="+safe_variable("$"+m.group(1)),flush=True)
            need(False,"ISOLATED_NATIVE_CONFIG_TEST_RC_"+str(p.returncode))
        print("ISOLATED_NATIVE_CONFIG_TEST=PASS",flush=True)
        print("ISOLATED_CONFIG_TEST_SOCKET_CLEANUP="+("REMOVED" if clear_test_socket(root) else "NOT_NEEDED"),flush=True)
        # The config test may leave a private pid artifact too. The live
        # instance is never addressed by pid, socket, signal or config path.
        pidfile=root/"nginx.pid"
        if os.path.lexists(pidfile):
            st=pidfile.lstat();need(stat.S_ISREG(st.st_mode) and st.st_uid==os.geteuid(),"UNEXPECTED_TEST_PID_ARTIFACT")
            pidfile.unlink()
        with (root/"foreground.stderr").open("wb") as err:
            p=subprocess.Popen(prefix+args,stdout=subprocess.DEVNULL,stderr=err,start_new_session=True)
            try:
                sock=root/"test.sock"
                for _ in range(200):
                    rc=p.poll()
                    if rc is not None:
                        print("ISOLATED_NATIVE_STARTUP_DIAGNOSTIC="+json.dumps(startup_diagnostic(root,rc),separators=(",",":")),flush=True)
                        raise SystemExit("STOP=ISOLATED_NATIVE_PROCESS_EXIT")
                    if sock.exists():
                        # Socket creation alone is not evidence that the process
                        # is still alive and listening.
                        try:
                            with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as ready:
                                ready.settimeout(.15);ready.connect(str(sock))
                            break
                        except (OSError,TimeoutError):pass
                    time.sleep(.03)
                else:
                    print("ISOLATED_NATIVE_STARTUP_DIAGNOSTIC="+json.dumps(startup_diagnostic(root,p.poll()),separators=(",",":")),flush=True)
                    raise SystemExit("STOP=ISOLATED_NATIVE_SOCKET_TIMEOUT")
                print("ISOLATED_NATIVE_SOCKET_READY=PASS",flush=True)
                return [{"host":host,"case":name,"referrer_case":refcase,**request(sock,method,path,host,ref)} for host in ("bambodia.com","www.bambodia.com") for name,method,path in CASES for refcase,ref in (("absent",""),("approval","https://"+host+"/dashboard/social-media/mcp-approval?fixture=marker"))]
            finally:
                if p.poll() is None:
                    os.killpg(p.pid,signal.SIGTERM)
                    try:p.wait(timeout=5)
                    except subprocess.TimeoutExpired:os.killpg(p.pid,signal.SIGKILL);p.wait()
def main():
    need(os.geteuid()==0 and len(sys.argv)==4,"ROOT_AND_PINNED_HELPERS")
    os.umask(0o077);review=load(sys.argv[1],REVIEW_BLOB);dep=load(sys.argv[2],DEPLOY_BLOB);prep=load(sys.argv[3],PREP_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        record=sealed(dep,PREP,"preparation.json",PREP_SHA)
        prior=sealed(dep,REVIEW,"review.json",REVIEW_SHA)
        rehearsal=sealed(dep,REHEARSAL,"receipt.json",REHEARSAL_SHA)
        need(prior["preparation_sha256"]==PREP_SHA and rehearsal["preparation_sha256"]==PREP_SHA and rehearsal["live_activation"] is False and rehearsal["staged"]==60,"EVIDENCE_CONTEXT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        need(prep.verify_installed(dep,json.loads(inv))==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"],"BASELINE_ENV_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        data,_=dep.run([nginx,"-T"],"NGINX_MAP_SOURCE")
        need(sha(data)==prior["nginx_config_sha256"]==record["logging"]["nginx_config_sha256"],"NGINX_CONFIG_DRIFT")
        maps=extracts(review,data.decode("utf-8","replace"))
        results=native(nginx,maps)
        gateway=dep.SERVICES[1];pid=int(dep.prop(gateway,"MainPID"))
        exe=pathlib.Path(os.readlink("/proc/"+str(pid)+"/exe"))
        # Hash executable only, never argv/env contents or existing log entries.
        with exe.open("rb") as f:exe_sha=hashlib.file_digest(f,"sha256").hexdigest()
        cmd=pathlib.Path("/proc",str(pid),"cmdline").read_bytes()
        need(sha(cmd)==prior["gateway"]["cmdline_sha256"],"GATEWAY_CMDLINE_DRIFT")
        args=cmd.split(b"\0")
        flags={"explicit_debug":any(re.search(rb"(?:^|[=-])debug(?:$|[=])",a,re.I) for a in args),
               "explicit_access_log_option":any(re.search(rb"access[-_]log",a,re.I) for a in args)}
        again,_=dep.run([nginx,"-T"],"NGINX_MAP_RECHECK")
        need(again==data and dep.read(dep.SITE/".env")[0]==env and int(dep.prop(gateway,"MainPID"))==pid,"CONCURRENT_DRIFT")
        sensitive=[x for x in results if x["case"] not in ("ordinary","home")]
        map_pass=all(x["normal"]==0 and x["safe"]==1 for x in sensitive)
        receipt={"review_sha256":REVIEW_SHA,"rehearsal_sha256":REHEARSAL_SHA,"map_sha256":[sha(x.encode()) for x in maps],"synthetic_native_results":results,
                 "all_sensitive_map_cases_protected":map_pass,"gateway_executable_sha256":exe_sha,"gateway_argv_indicators":flags,"gateway_logging":"REVIEW_REQUIRED",
                 "effective_route_logging":"REVIEW_REQUIRED","context":"SYNTHETIC_HTTP_UNIX_SOCKET_NOT_EFFECTIVE_HTTPS_OR_GATEWAY","live_activation":False}
        dest=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a-native-map-",dir="/var/backups"))
        b=dep.canonical(receipt)+b"\n";dep.private_save(dest,"receipt.json",b);dep.fsync_dir(dest)
        print("SEALED_REHEARSAL_AND_LOG_REVIEW=PASS")
        print("NATIVE_ISOLATED_MAP_BLOCKS="+str(len(maps)))
        for row in results:print("NATIVE_MAP_CASE="+json.dumps(row,separators=(",",":")))
        print("SENSITIVE_CONDITIONAL_MAPS="+("PASS" if map_pass else "REMEDIATION_REQUIRED"))
        print("GATEWAY_EXECUTABLE_SHA256="+exe_sha)
        print("GATEWAY_ARGV_INDICATORS="+json.dumps(flags,separators=(",",":")))
        print("EFFECTIVE_ROUTE_AND_GATEWAY_LOGGING=REVIEW_REQUIRED")
        print("NATIVE_MAP_REPORT="+str(dest));print("NATIVE_MAP_REPORT_SHA256="+sha(b))
        print("NO_LIVE_HTTP; NO_LIVE_FILE_CHANGES; NO_ACTIVATION")
if __name__=="__main__":main()
