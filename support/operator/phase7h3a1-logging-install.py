#!/usr/bin/env python3
"""Authorized Phase 7H.3A.1: one sealed Nginx map file only.
Anonymous loopback HTTPS acceptance, bounded new-log inspection, rollback.
"""
import os,sys,json,pathlib,re,hashlib,fcntl,tempfile,subprocess,signal,stat,time,socket,ssl,http.client,secrets,shlex
from datetime import datetime,timezone
AUTH="APPLY_PHASE7H3A1_ONE_MAP_FILE_ONLY_WITH_BOUNDED_CORRELATION"
SAFE_FIELDS={"time_iso8601","status","request_time","body_bytes_sent"}
PACKAGE=pathlib.Path("/var/backups/bambodia-phase7h3a-log-remediation-pnqbkrcq")
PACKAGE_SHA="1b272f643f27f9179d68dc708f3ee658e0a9da338d01b4b97da947f03f2b761d"
NATIVE_REPORT=pathlib.Path("/var/backups/bambodia-phase7h3a-native-remediation-ylof1pzq")
NATIVE_SHA="e94e65cf85b5aec4841e2afe2cbcd591d00827005a7fc881c1af21290529f3cf"
ROUTE_REPORT=pathlib.Path("/var/backups/bambodia-phase7h3a-route-review-w6df0xxy")
ROUTE_SHA="884f11df6977a63462001ca2d0aaaf32fb4db7624f7a4f9058af70d1ed81ca20"
GATEWAY_DUMP_SHA="9d9ca703df6e089e89ae1c5fa88744290ff22941ab4e7c78a10ab6950eea6743"
CHECK_BLOB="22e070410146ece74e9ef665b67860ce71732532"
NATIVE_BLOB="6990b946ca4af8cb5e0efd93b91c135fcabd929e"
OFFLINE_BLOB="54c203cc38e2c974c5bb3a2ecf7b4be2137ac555"
REVIEW_BLOB="a670b2976515d6d76c30c809166eaee7e45751bf"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
MAX_DELTA=4*1024*1024
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def load(path,expected):
    import types
    b=pathlib.Path(path).read_bytes()
    need(hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned");exec(compile(b,path,"exec"),m.__dict__);return m
def get_tree(review,raw):
    files=review.parse(None,raw.decode("utf-8"));root=next(iter(files))
    return root,list(review.flatten(files,root,files[root],(root,)))
def direct(nodes,name):return [n for n in nodes if n["args"][0]==name]
def public_server(tree):
    http=direct(tree,"http");need(len(http)==1,"PUBLIC_HTTP_SCOPE")
    servers=[]
    for n in direct(http[0]["children"],"server"):
        names={x for row in direct(n["children"],"server_name") for x in row["args"][1:]}
        if names&{"bambodia.com","www.bambodia.com"}:servers.append((n,names))
    need(len(servers)==1 and "bambodia.com" in servers[0][1],"PUBLIC_VHOST")
    return http[0],servers[0][0],servers[0][1]
def file_path(s,prefix):
    need(re.fullmatch(r"/?[A-Za-z0-9_./-]{1,500}",s) is not None and ".." not in pathlib.PurePosixPath(s).parts and s not in ("stderr","off"),"STATIC_LOG_PATH_REQUIRED")
    p=pathlib.Path(s);p=p if p.is_absolute() else prefix/p
    need(p.resolve()==p,"LOG_PATH_SYMLINK_REVIEW")
    return p
def safe_pattern(args):
    parts=args[2:]
    if parts and parts[0] in ("escape=default","escape=json","escape=none"):parts=parts[1:]
    fmt="".join(parts)
    need("\\" not in fmt and "\n" not in fmt and "\r" not in fmt and len(fmt)<=512,"SAFE_FORMAT_LITERAL_REVIEW")
    fields={"time_iso8601":rb"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})",
            "status":rb"\d{3}","request_time":rb"\d+\.\d{3}","body_bytes_sent":rb"\d+"}
    regex=rb"^";seen=set();end=0
    for match in re.finditer(r"\$(?:\{([A-Za-z0-9_]+)\}|([A-Za-z0-9_]+))",fmt):
        key=match.group(1) or match.group(2)
        need(key in fields and key not in seen,"SAFE_FORMAT_EXACT_FIELD_CONTRACT")
        regex+=re.escape(fmt[end:match.start()].encode())+b"(?P<"+key.encode()+b">"+fields[key]+b")"
        seen.add(key);end=match.end()
    need(seen==SAFE_FIELDS and fmt.count("$")==4,"SAFE_FORMAT_EXACT_FIELD_CONTRACT")
    return re.compile(regex+re.escape(fmt[end:].encode())+rb"$")
def monitor_destination(value,prefix):
    if not value.startswith("syslog:"):
        try:
            path=file_path(value,prefix)
            st=path.stat();need(stat.S_ISREG(st.st_mode),"SITE_TOTAL_NOT_REGULAR")
            return path,{"mode":"DIRECT_FILE","direct_sink_inspection":True}
        except (OSError,SystemExit):
            # A legitimate symlink can be handled only when its resolved target is
            # a regular file and all components of the resolved path are trusted.
            need(re.fullmatch(r"/?[A-Za-z0-9_./-]{1,500}",value) is not None and ".." not in pathlib.PurePosixPath(value).parts,"SITE_TOTAL_DESTINATION_UNSUPPORTED")
            p=pathlib.Path(value);p=p if p.is_absolute() else prefix/p
            need(p.is_symlink() and p.lstat().st_uid==0,"SITE_TOTAL_PATH_REVIEW")
            q=p.resolve(strict=True);st=q.stat()
            need(q.is_absolute() and stat.S_ISREG(st.st_mode) and st.st_nlink==1,"SITE_TOTAL_SYMLINK_TARGET_REVIEW")
            return q,{"mode":"DIRECT_FILE_VIA_ROOT_SYMLINK","direct_sink_inspection":True,"link":str(p),"resolved":str(q)}
    # Nginx's identical if= expression gates the monitor and combined sinks.
    # A local socket may be inventoried, never intercepted or assumed to be read.
    args=value.removeprefix("syslog:").split(",")
    servers=[v.removeprefix("server=") for v in args if v.startswith("server=")]
    need(len(servers)==1,"SITE_TOTAL_SYSLOG_SERVER_REVIEW")
    endpoint=servers[0]
    if endpoint.startswith("unix:"):
        p=pathlib.Path(endpoint.removeprefix("unix:"))
        need(p.is_absolute() and p.resolve()==p and ".." not in p.parts,"SITE_TOTAL_SOCKET_PATH_REVIEW")
        try:st=p.stat()
        except FileNotFoundError:raise SystemExit("STOP=SITE_TOTAL_MONITOR_SOCKET_MISSING") from None
        need(stat.S_ISSOCK(st.st_mode),"SITE_TOTAL_MONITOR_NOT_SOCKET")
        return None,{"mode":"LOCAL_UNIX_SYSLOG_SHARED_GATE","direct_sink_inspection":False,"socket":str(p),"identity":[st.st_dev,st.st_ino]}
    match=re.fullmatch(r"127\.0\.0\.1(?::([0-9]{1,5}))?",endpoint)
    need(match is not None,"SITE_TOTAL_NONLOCAL_OR_UNSUPPORTED_SYSLOG")
    port=int(match.group(1) or 514);need(0<port<=65535,"SITE_TOTAL_SYSLOG_PORT")
    def active():
        for line in pathlib.Path("/proc/net/udp").read_text().splitlines()[1:]:
            fields=line.split()
            if len(fields)>1 and fields[1] in (f"0100007F:{port:04X}",f"00000000:{port:04X}"):return True
        return False
    need(active(),"SITE_TOTAL_LOCAL_UDP_LISTENER_MISSING")
    return None,{"mode":"LOCAL_UDP_SYSLOG_SHARED_GATE","direct_sink_inspection":False,"port":port}
def monitor_guard(monitor):
    if monitor["mode"]=="DIRECT_FILE_VIA_ROOT_SYMLINK":
        p=pathlib.Path(monitor["link"])
        need(p.is_symlink() and p.lstat().st_uid==0 and str(p.resolve(strict=True))==monitor["resolved"],"SITE_TOTAL_SYMLINK_DRIFT")
    elif monitor["mode"]=="LOCAL_UNIX_SYSLOG_SHARED_GATE":
        p=pathlib.Path(monitor["socket"]);st=p.stat()
        need(stat.S_ISSOCK(st.st_mode) and [st.st_dev,st.st_ino]==monitor["identity"],"SITE_TOTAL_SOCKET_DRIFT")
    elif monitor["mode"]=="LOCAL_UDP_SYSLOG_SHARED_GATE":
        port=monitor["port"]
        need(any(len(line.split())>1 and line.split()[1] in (f"0100007F:{port:04X}",f"00000000:{port:04X}") for line in pathlib.Path("/proc/net/udp").read_text().splitlines()[1:]),"SITE_TOTAL_UDP_LISTENER_DRIFT")
def public_logs(review,raw,prefix):
    _,tree=get_tree(review,raw);http,server,names=public_server(tree)
    formats=direct(http["children"],"log_format")
    safe=[n for n in formats if len(n["args"])>=3 and n["args"][1]=="bambodia_smm_safe"]
    need(len(safe)==1,"SAFE_FORMAT_IDENTITY")
    pattern=safe_pattern(safe[0]["args"])
    rows=direct(server["children"],"access_log");need(len(rows)==3,"PUBLIC_ACCESS_LOG_COUNT")
    logs={};seen=set();monitor=None
    expected={"site_total":"if=$bambodia_smm_log_normal","combined":"if=$bambodia_smm_log_normal","bambodia_smm_safe":"if=$bambodia_smm_log_safe"}
    for n in rows:
        a=n["args"];need(len(a)>=4 and a[2] in expected and a[2] not in seen and expected[a[2]] in a[3:],"PUBLIC_ACCESS_LOG_CONTRACT")
        need(all(x==expected[a[2]] for x in a[3:]),"BUFFERED_OR_NONSTANDARD_ACCESS_LOG_REVIEW")
        seen.add(a[2])
        if a[2]=="site_total":
            path,monitor=monitor_destination(a[1],prefix)
            if path is not None:logs[a[2]]=path
        else:logs[a[2]]=file_path(a[1],prefix)
    need(seen==set(expected) and monitor is not None and len(set(logs.values()))==len(logs),"PUBLIC_ACCESS_LOG_PATHS")
    err=direct(server["children"],"error_log")
    need(len(err)==1 and len(err[0]["args"])>=2,"PUBLIC_ERROR_LOG_PATH")
    logs["public_error"]=file_path(err[0]["args"][1],prefix)
    return logs,names,pattern,monitor
def gateway_logs(review,raw,prefix):
    _,tree=get_tree(review,raw)
    allnodes=list(review.all_nodes(tree))
    access=direct(allnodes,"access_log");err=direct(allnodes,"error_log")
    need(len(access)==1 and access[0]["args"]==["access_log","off"] and len(err)==1,"GATEWAY_LOG_CONFIG_DRIFT")
    return file_path(err[0]["args"][1],prefix)
def build_options(nginx,dep):
    out,err=dep.run([nginx,"-V"],"PUBLIC_NGINX_BUILD")
    m=re.search(rb"configure arguments:\s*([^\r\n]+)",out+err)
    need(m is not None,"PUBLIC_NGINX_BUILD_OPTIONS")
    args=shlex.split(m.group(1).decode("utf-8"))
    options={}
    for arg in args:
        for key in ("--prefix","--conf-path","--pid-path"):
            if arg.startswith(key+"="):options[key]=arg.split("=",1)[1]
    need("--prefix" in options,"PUBLIC_NGINX_PREFIX")
    prefix=pathlib.Path(options["--prefix"])
    need(prefix.is_absolute() and prefix.resolve()==prefix,"PUBLIC_NGINX_PREFIX_REVIEW")
    return prefix,options
def proc_start(pid):
    p=pathlib.Path("/proc",str(pid),"stat").read_text()
    return p.rsplit(")",1)[1].split()[19]
def workers(pid):
    p=pathlib.Path("/proc",str(pid),"task",str(pid),"children")
    out=set()
    for child in p.read_text().split():
        try:
            q=pathlib.Path("/proc",child,"cmdline").read_bytes()
            if q.startswith(b"nginx: worker process"):out.add((int(child),proc_start(int(child))))
        except (FileNotFoundError,ProcessLookupError):continue
    return out
def has_tls_listener(pid):
    # Verify this master itself owns the wildcard or loopback HTTPS socket.
    p=pathlib.Path("/proc",str(pid));inodes=set()
    for line in (p/"net/tcp").read_text().splitlines()[1:]:
        x=line.split()
        if len(x)>9 and x[1] in ("00000000:01BB","0100007F:01BB") and x[3]=="0A":inodes.add(x[9])
    for fd in (p/"fd").iterdir():
        try:link=os.readlink(fd)
        except FileNotFoundError:continue
        if link.startswith("socket:[") and link[8:-1] in inodes:return True
    return False
def identify_master(review,dep,nginx,raw,gateway_pid):
    root,tree=get_tree(review,raw)
    prefix,opts=build_options(nginx,dep)
    pidrows=direct(tree,"pid");need(len(pidrows)<=1,"PUBLIC_PID_DIRECTIVE")
    pidpath=file_path(pidrows[0]["args"][1] if pidrows else opts.get("--pid-path","logs/nginx.pid"),prefix)
    b,st=dep.read(pidpath)
    need(st.st_uid==0 and re.fullmatch(rb"[0-9]+\s*",b) is not None,"PUBLIC_PID_FILE")
    pid=int(b);need(pid>1 and pid!=gateway_pid,"PUBLIC_MASTER_NOT_GATEWAY")
    proc=pathlib.Path("/proc",str(pid));exe=proc/"exe"
    a=os.stat(exe);z=os.stat(nginx)
    need((a.st_dev,a.st_ino)==(z.st_dev,z.st_ino),"PUBLIC_BINARY_IDENTITY")
    cmd=(proc/"cmdline").read_bytes().split(b"\0",1)[0]
    need(cmd.startswith(b"nginx: master process "),"PUBLIC_MASTER_PROCESS_TITLE")
    argv=shlex.split(cmd.decode()[len("nginx: master process "):])
    need(argv and pathlib.Path(argv[0]).name=="nginx","PUBLIC_MASTER_ARGV")
    if pathlib.Path(argv[0]).is_absolute():
        z=os.stat(argv[0]);need((a.st_dev,a.st_ino)==(z.st_dev,z.st_ino),"PUBLIC_MASTER_ARGV_BINARY")
    flags={};i=1
    while i<len(argv):
        flag=argv[i];need(flag in ("-c","-p") and flag not in flags and i+1<len(argv),"PUBLIC_MASTER_ARGUMENT_REVIEW")
        flags[flag]=argv[i+1];i+=2
    if "-p" in flags:need(pathlib.Path(flags["-p"]).resolve()==prefix,"PUBLIC_PREFIX_OVERRIDE")
    config=pathlib.Path(flags.get("-c",opts.get("--conf-path","conf/nginx.conf")))
    if not config.is_absolute():config=prefix/config
    need(config.resolve()==pathlib.Path(root).resolve(),"PUBLIC_MASTER_CONFIG_MISMATCH")
    need(has_tls_listener(pid) and bool(workers(pid)),"PUBLIC_MASTER_HTTPS_OR_WORKER_REVIEW")
    need(hasattr(os,"pidfd_open") and hasattr(signal,"pidfd_send_signal"),"PIDFD_REQUIRED")
    fd=os.pidfd_open(pid,0)
    return {"pid":pid,"start":proc_start(pid),"fd":fd,"prefix":prefix,"pidpath":pidpath,"exe_dev":a.st_dev,"exe_inode":a.st_ino}
def master_guard(dep,m):
    pid=m["pid"];a=os.stat("/proc/"+str(pid)+"/exe")
    need(proc_start(pid)==m["start"] and (a.st_dev,a.st_ino)==(m["exe_dev"],m["exe_inode"]),"PUBLIC_MASTER_CHANGED")
    need(int(dep.read(m["pidpath"])[0])==pid and has_tls_listener(pid),"PUBLIC_MASTER_LISTENER_CHANGED")
def reload_public(dep,m):
    master_guard(dep,m);old=workers(m["pid"])
    signal.pidfd_send_signal(m["fd"],signal.SIGHUP)
    deadline=time.monotonic()+25
    while time.monotonic()<deadline:
        master_guard(dep,m)
        new=workers(m["pid"])-old
        if new:
            time.sleep(.5)
            master_guard(dep,m)
            if workers(m["pid"])&new:return len(new)
        time.sleep(.25)
    raise SystemExit("STOP=PUBLIC_GRACEFUL_RELOAD_NO_NEW_WORKERS")
def snapshot(paths):
    out={}
    for name,p in paths.items():
        fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
        with os.fdopen(fd,"rb") as f:
            st=os.fstat(f.fileno())
            need(stat.S_ISREG(st.st_mode) and st.st_nlink==1,"NONREGULAR_OR_LINKED_LOG")
            out[name]=(st.st_dev,st.st_ino,st.st_size)
    need(len({x[:2] for x in out.values()})==len(out),"LOG_DESTINATION_ALIAS")
    return out
def delta(paths,before):
    out={}
    for name,p in paths.items():
        fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
        with os.fdopen(fd,"rb") as f:
            st=os.fstat(f.fileno());dev,ino,offset=before[name]
            need(stat.S_ISREG(st.st_mode) and (st.st_dev,st.st_ino)==(dev,ino) and offset<=st.st_size<=offset+MAX_DELTA,"LOG_ROTATION_OR_DELTA_LIMIT")
            f.seek(offset);out[name]=f.read(MAX_DELTA+1)
            need(len(out[name])<=MAX_DELTA,"LOG_DELTA_LIMIT")
    return out
def match_counts(buffers,ip,marker):
    # Only match this synthetic source IP or unique marker, never emit log lines.
    needle=re.compile(rb"(?<![0-9.])"+re.escape(ip.encode())+rb"(?![0-9.])")
    mb=marker.encode();return {k:{"ip_lines":sum(bool(needle.search(l)) for l in v.splitlines()),"marker_lines":sum(mb in l for l in v.splitlines())} for k,v in buffers.items()}
def tuple_count(buffer,pattern,response):
    count=0
    for line in buffer.splitlines():
        m=pattern.fullmatch(line)
        need(m is not None,"SAFE_LOG_LINE_FORMAT_OR_PARTIAL_WRITE")
        try:
            stamp=datetime.fromisoformat(m["time_iso8601"].decode().replace("Z","+00:00")).timestamp()
            duration=float(m["request_time"]);status=int(m["status"]);length=int(m["body_bytes_sent"])
        except (ValueError,OverflowError):raise SystemExit("STOP=SAFE_LOG_FIELD_PARSE") from None
        if (response["started"]-1<=stamp<=response["ended"]+1.5 and
            0<=duration<=response["elapsed"]+1 and status==response["status"] and length==response["body_bytes"]):
            count+=1
    return count
def verdict(counts,sensitive,tuple_matches):
    normal=[counts[x] for x in ("site_total","combined") if x in counts]
    safe=counts["bambodia_smm_safe"]
    errors=[v for k,v in counts.items() if k.endswith("_error")]
    if any(x["marker_lines"] or x["ip_lines"] for x in errors):return "ERROR_LOG_CORRELATION"
    if sensitive:
        if any(x["marker_lines"] or x["ip_lines"] for x in normal) or safe["marker_lines"]:return "SENSITIVE_NORMAL_OR_MARKER"
        if tuple_matches>1:return "AMBIGUOUS_SAFE_RESPONSE_TUPLE"
        return "PASS" if tuple_matches==1 else "PENDING"
    if tuple_matches or safe["ip_lines"] or safe["marker_lines"]:return "ORDINARY_SAFE_LOG_UNEXPECTED"
    return "PASS" if all(x["marker_lines"]==1 for x in normal) else "PENDING"
def https_request(host,ip,uri,method,marker,referrer=False):
    # HTTP/1.0 close framing avoids chunked transfer and permits exact response body count.
    # TLS validates host/cert; no real credentials, no redirect following.
    body=b'{"jsonrpc":"2.0","id":1,"method":"tools/list"}' if method=="POST" else b""
    ref="https://"+host+("/dashboard/social-media/mcp-approval?fixture=" if referrer else "/?fixture=")+marker
    msg=(method+" "+uri+("?fixture="+marker)+" HTTP/1.0\r\nHost: "+host+"\r\nConnection: close\r\nAccept-Encoding: identity\r\nUser-Agent: Bambodia-Logging-Acceptance\r\nReferer: "+ref+"\r\nCookie: b7h_fixture="+marker+"\r\nContent-Type: application/json\r\nContent-Length: "+str(len(body))+"\r\n\r\n").encode()+body
    with socket.create_connection(("127.0.0.1",443),timeout=10,source_address=(ip,0)) as sock:
        with ssl.create_default_context().wrap_socket(sock,server_hostname=host) as tls:
            tls.settimeout(12);started=time.time();start_mono=time.monotonic();tls.sendall(msg)
            response=http.client.HTTPResponse(tls);response.begin()
            need(not response.chunked,"RESPONSE_TRANSFER_FRAMING_REVIEW")
            data=response.read(2*1024*1024+1)
            need(len(data)<=2*1024*1024 and response.length in (None,0),"SYNTHETIC_RESPONSE_LIMIT_OR_TRUNCATED")
            # Close the stream before sampling logs.
            response.close()
            return {"status":response.status,"body_bytes":len(data),"started":started,"ended":time.time(),"elapsed":time.monotonic()-start_mono}
def test_case(paths,pattern,monitor,host,name,uri,method,sensitive,referrer=False):
    ip="127.77."+str(secrets.randbelow(250)+2)+"."+str(secrets.randbelow(250)+2)
    marker="b7h3a1-"+secrets.token_hex(16)
    monitor_guard(monitor);before=snapshot(paths)
    response=https_request(host,ip,uri,method,marker,referrer);status=response["status"]
    need((200<=status<500) and status not in (408,429),"SYNTHETIC_HTTP_STATUS_"+str(status))
    if name.startswith("approval") and name!="approval_referrer_home":
        need(status in (301,302,303,307,308,401,403,404,405),"DISABLED_APPROVAL_HTTP_STATUS")
    deadline=time.monotonic()+8;first_pass=None
    while True:
        buffers=delta(paths,before);counts=match_counts(buffers,ip,marker)
        matches=tuple_count(buffers["bambodia_smm_safe"],pattern,response)
        result=verdict(counts,sensitive,matches)
        need(result in ("PASS","PENDING"),"RUNTIME_LOGGING_"+result)
        if result=="PASS":
            if first_pass is None:first_pass=time.monotonic()
            if time.monotonic()-first_pass>=.6:break
        else:first_pass=None
        need(time.monotonic()<deadline,"RUNTIME_LOG_CORRELATION_TIMEOUT")
        time.sleep(.2)
    monitor_guard(monitor)
    row={"host":host,"case":name,"http_status":status,"protected":sensitive,"matches":counts,"safe_response_tuple_matches":matches,
         "correlation":"BOUNDED_RESPONSE_TUPLE_NOT_UNIQUE_ID","site_total_evidence":"DIRECT_FILE" if monitor["direct_sink_inspection"] else "SHARED_GATE_STATIC_PLUS_COMBINED_RUNTIME","result":"PASS"}
    print("RUNTIME_LOG_CASE="+json.dumps(row,separators=(",",":")),flush=True)
    return row
def metadata(st):return (st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))
def compare_replace(dep,target,expected,replacement,meta):
    data,st=dep.read(target)
    need(data==expected and metadata(st)==meta and not os.listxattr(target,follow_symlinks=False),"ATOMIC_COMPARE_OR_METADATA_DRIFT")
    dep.atomic(target,replacement,*meta,True)
    data,st=dep.read(target)
    need(data==replacement and metadata(st)==meta,"ATOMIC_REPLACEMENT_VERIFICATION")
def transact(dep,target,old,new,meta,validate,reload,accept,journal):
    attempted_reload=False
    try:
        journal("INSTALLING")
        compare_replace(dep,target,old,new,meta)
        journal("INSTALLED")
        validate(True)
        journal("RELOADING")
        attempted_reload=True
        reload()
        journal("RELOADED")
        result=accept()
        journal("ACCEPTED")
        return result
    except BaseException as failure:
        print("INSTALLATION_FAILURE="+(str(failure) if isinstance(failure,SystemExit) and re.fullmatch(r"STOP=[A-Z0-9_:+-]{1,150}",str(failure)) else type(failure).__name__),flush=True)
        journal("ROLLBACK_STARTED")
        try:
            current,st=dep.read(target)
            need(metadata(st)==meta,"ROLLBACK_METADATA_DRIFT")
            if current==new:compare_replace(dep,target,new,old,meta)
            else:need(current==old,"ROLLBACK_CONCURRENT_FILE_DRIFT")
            validate(False)
            if attempted_reload:reload()
            journal("ROLLBACK_COMPLETED")
            print("AUTOMATIC_ROLLBACK=PASS; ORIGINAL_CONFIG_RESTORED",flush=True)
        except BaseException as rollback:
            journal("ROLLBACK_REVIEW_REQUIRED")
            print("AUTOMATIC_ROLLBACK=REVIEW_REQUIRED; KEEP_SOCIAL_FLAGS_OFF",flush=True)
            raise SystemExit("STOP=ROLLBACK_REQUIRES_OPERATOR") from None
        raise SystemExit("STOP=INSTALLATION_REVERTED") from None
def main():
    need(os.geteuid()==0 and len(sys.argv)==8 and sys.argv[1]==AUTH,"EXPLICIT_INSTALL_AUTHORIZATION_REQUIRED")
    os.umask(0o077)
    check=load(sys.argv[2],CHECK_BLOB);native=load(sys.argv[3],NATIVE_BLOB);offline=load(sys.argv[4],OFFLINE_BLOB);review=load(sys.argv[5],REVIEW_BLOB);dep=load(sys.argv[6],DEPLOY_BLOB);prep=load(sys.argv[7],PREP_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        pkg=native.sealed(dep,PACKAGE,"manifest.json",PACKAGE_SHA)
        nr=native.sealed(dep,NATIVE_REPORT,"receipt.json",NATIVE_SHA)
        rr=native.sealed(dep,ROUTE_REPORT,"receipt.json",ROUTE_SHA)
        record=native.sealed(dep,native.PREP,"preparation.json",native.PREP_SHA)
        need(pkg["status"]=="PREPARED_ONLY" and len(pkg["files"])==1 and pkg["model"]=={"cases":52,"protected_cases":40,"unchanged_controls":12,"baseline_uncovered":28},"PACKAGE_CONTEXT")
        need(nr["package_sha256"]==PACKAGE_SHA and nr["exact_one_file_delta"] is True and nr["live_activation"] is False and rr["native_acceptance_sha256"]==NATIVE_SHA and rr["package_sha256"]==PACKAGE_SHA and rr["live_logging_change"] is False,"ACCEPTANCE_CONTEXT")
        member=pkg["files"][0];target=pathlib.Path(member["path"]);meta=(member["uid"],member["gid"],member["mode"])
        need(target.is_absolute() and sha(str(target).encode())[:12]=="8f4d918ec49b" and meta==(0,0,0o644),"EXACT_MAP_MEMBER")
        old,st=dep.read(PACKAGE/"original-0.conf");new,st2=dep.read(PACKAGE/"candidate-0.conf")
        need(metadata(st)==metadata(st2)==(0,0,0o600) and sha(old)==check.ORIGINAL_SHA==member["original_sha256"] and sha(new)==check.CANDIDATE_SHA==member["candidate_sha256"],"SEALED_CONFIG_MEMBERS")
        dep.parent_safe(target);live,st=dep.read(target);need(live==old and metadata(st)==meta and not os.listxattr(target,follow_symlinks=False),"LIVE_ORIGINAL_DRIFT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        inventory=json.loads(inv)
        need(prep.verify_installed(dep,inventory)==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"],"ENV_BASELINE_DRIFT")
        fpm=dep.runtime()
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        before,_=dep.run([nginx,"-T"],"PUBLIC_CONFIG_BASELINE")
        need(sha(before)==nr["before_dump_sha256"]==pkg["nginx_config_sha256"],"PUBLIC_BASELINE_DRIFT")
        gateway_pid=int(dep.prop(dep.SERVICES[1],"MainPID"));need(gateway_pid>1,"GATEWAY_PID")
        gateway_exe=pathlib.Path("/proc",str(gateway_pid),"exe")
        need(offline.stream_sha256(gateway_exe)==check.GATEWAY_SHA,"GATEWAY_BINARY_DRIFT")
        args,diag=check.gateway_exec(dep);need(args is not None and args["explicit_prefix"],"GATEWAY_ARGS_DRIFT")
        need(offline.stream_sha256(pathlib.Path(args["executable"]))==check.GATEWAY_SHA,"GATEWAY_UNIT_BINARY_DRIFT")
        gateway,_=dep.run([str(gateway_exe),*args["options"],"-e","stderr","-T"],"GATEWAY_CONFIG_BASELINE",90)
        need(sha(gateway)==GATEWAY_DUMP_SHA==nr["gateway"]["dump_sha256"],"GATEWAY_CONFIG_DRIFT")
        gateway_prefix=pathlib.Path(args["options"][args["options"].index("-p")+1])
        m=identify_master(review,dep,nginx,before,gateway_pid)
        try:
            logs,names,pattern,monitor=public_logs(review,before,m["prefix"])
            print("SITE_TOTAL_VERIFICATION_MODE="+monitor["mode"],flush=True)
            print("SAFE_CORRELATION=BOUNDED_STATUS_BODY_BYTES_TIME_NOT_UNIQUE_ID",flush=True)
            if not monitor["direct_sink_inspection"]:print("SITE_TOTAL_DOWNSTREAM_CONTENTS=NOT_INSPECTED; SHARED_CONDITION_CHECKED",flush=True)
            logs["gateway_error"]=gateway_logs(review,gateway,gateway_prefix)
            snapshot(logs)
            print("SEALED_PACKAGE_NATIVE_AND_ROUTE_EVIDENCE=PASS",flush=True)
            print("PUBLIC_MASTER_AND_GATEWAY_SEPARATION=PASS; PUBLIC_PID="+str(m["pid"]),flush=True)
            print("LOG_PATH_AND_SAFE_CORRELATION_PREFLIGHT=PASS",flush=True)
            # Verify the correlation mechanism and ordinary site health before touching config.
            baseline=test_case(logs,pattern,monitor,"bambodia.com","baseline_home","/","GET",False)
            recovery=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a1-logging-",dir="/var/backups"))
            dep.private_save(recovery,"original.conf",old);dep.private_save(recovery,"candidate.conf",new)
            dep.private_save(recovery,"context.json",dep.canonical({"target":str(target),"metadata":list(meta),"package_sha256":PACKAGE_SHA,"original_sha256":sha(old),"candidate_sha256":sha(new),"public_pid":m["pid"],"public_start":m["start"]})+b"\n")
            print("RECOVERY="+str(recovery),flush=True)
            def journal(stage):
                path=recovery/"state.json";dep.atomic(path,dep.canonical({"state":stage,"timestamp":int(time.time())})+b"\n",0,0,0o600,path.exists())
            def validate(candidate):
                raw,_=dep.run([nginx,"-T"],"PUBLIC_NATIVE_CONFIG_TEST")
                need(sha(raw)==nr["candidate_dump_sha256" if candidate else "before_dump_sha256"],"PUBLIC_CONFIG_HASH_MISMATCH")
                need(dep.read(dep.SITE/".env")[0]==env and int(dep.prop(dep.SERVICES[1],"MainPID"))==gateway_pid and int(dep.prop(dep.SERVICES[0],"MainPID"))==fpm,"UNAUTHORIZED_RUNTIME_DRIFT")
                master_guard(dep,m)
            def reload():
                count=reload_public(dep,m);print("SCOPED_PUBLIC_GRACEFUL_RELOAD=PASS; NEW_WORKERS="+str(count),flush=True)
            def accept():
                tests=[]
                for host in ("bambodia.com","www.bambodia.com"):
                    if host not in names:continue
                    for name,uri,method,sensitive,ref in (
                      ("mcp","/mcp","POST",True,False),("mcp_slash","/mcp/","POST",True,False),
                      ("approval","/dashboard/social-media/mcp-approval","GET",True,False),
                      ("approval_review","/dashboard/social-media/mcp-approval/review","GET",True,False),
                      ("approval_approve","/dashboard/social-media/mcp-approval/approve","GET",True,False),
                      ("approval_referrer_home","/","GET",True,True),("ordinary_home","/","GET",False,False)):
                        tests.append(test_case(logs,pattern,monitor,host,name,uri,method,sensitive,ref))
                validate(True)
                again,_=dep.run([str(gateway_exe),*args["options"],"-e","stderr","-T"],"GATEWAY_CONFIG_RECHECK",90)
                need(sha(again)==GATEWAY_DUMP_SHA and dep.runtime()==fpm,"GATEWAY_OR_FPM_DRIFT")
                need(prep.verify_installed(dep,inventory)==record["installed_schema_evidence_sha256"],"APPLICATION_SOURCE_DRIFT")
                receipt={"status":"LOGGING_INSTALLATION_ACCEPTED","package_sha256":PACKAGE_SHA,"native_acceptance_sha256":NATIVE_SHA,"route_review_sha256":ROUTE_SHA,
                  "public_candidate_dump_sha256":nr["candidate_dump_sha256"],"gateway_dump_sha256":GATEWAY_DUMP_SHA,"public_pid":m["pid"],
                  "baseline":baseline,"runtime_cases":tests,"social_flags_changed":False,"application_changed":False,
                  "safe_correlation":"BOUNDED_RESPONSE_TUPLE_NOT_UNIQUE_ID","site_total_mode":monitor["mode"],"site_total_direct_sink_inspection":monitor["direct_sink_inspection"],
                  "limitations":["LOCAL_TLS_SYNTHETIC_REQUESTS_ONLY","SAFE_TUPLE_NOT_A_UNIQUE_IDENTIFIER","NONFILE_SITE_TOTAL_CONTENTS_NOT_INSPECTED","NO_EXTERNAL_OBSERVABILITY_PROOF","NO_UNIVERSAL_ERROR_LOG_SECRECY_CLAIM","NO_AUTHENTICATED_APPROVAL_OR_PROVIDER_OPERATION"]}
                b=dep.canonical(receipt)+b"\n";dep.private_save(recovery,"receipt.json",b);dep.fsync_dir(recovery)
                return len(tests),sha(b)
            def interrupt(signum,frame):raise SystemExit("STOP=OPERATOR_INTERRUPTED")
            signal.signal(signal.SIGTERM,interrupt);signal.signal(signal.SIGHUP,interrupt)
            validate(False)
            count,seal=transact(dep,target,old,new,meta,validate,reload,accept,journal)
            print("EXACT_ONE_MAP_FILE_INSTALLED=PASS")
            print("RUNTIME_LOGGING_ACCEPTANCE="+str(count)+"/"+str(count)+"_BOUNDED_PASS")
            print("SITE_TOTAL_DIRECT_SINK_INSPECTION="+str(monitor["direct_sink_inspection"]).upper())
            print("ALL_SEVEN_SOCIAL_MCP_FLAGS_UNCHANGED_OFF=PASS")
            print("LOGGING_INSTALLATION_RECEIPT_SHA256="+seal)
            print("NO_APP_REDEPLOYMENT; NO_MIGRATION; NO_PUBLICATION; NO_MERGE; NO_MCP_ACTIVATION")
        finally:os.close(m["fd"])
if __name__=="__main__":main()
