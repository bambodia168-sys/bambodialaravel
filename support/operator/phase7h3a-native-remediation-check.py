#!/usr/bin/env python3
"""Validate the sealed staged map file in a private mount, inspect gateway config.
No live configuration replacement, reload, live HTTP, log content or activation.
"""
import os,sys,json,pathlib,re,stat,fcntl,tempfile,hashlib,subprocess,types
PACKAGE=pathlib.Path("/var/backups/bambodia-phase7h3a-log-remediation-pnqbkrcq")
PACKAGE_SHA="1b272f643f27f9179d68dc708f3ee658e0a9da338d01b4b97da947f03f2b761d"
ORIGINAL_SHA="68d0f18f2589a6186188cc57a0c28bed7280e0551cc721eaf03ab5c397f6bcd9"
CANDIDATE_SHA="c876ddcfe7ea8160dd7a8d31e32f42e7a562e62fe41377ce831ec5b002250ded"
GATEWAY_SHA="7b7ed047fcacb48e3c8821821b11311f6a5c5d08c8826146fcf8a676d3f7e2e4"
OFFLINE_SHA="db94b469325314fad2eb1d625d3cd354b0bf692bc2200da30b6756f7103bb253"
NATIVE_BLOB="6990b946ca4af8cb5e0efd93b91c135fcabd929e"
OFFLINE_BLOB="54c203cc38e2c974c5bb3a2ecf7b4be2137ac555"
REVIEW_BLOB="a670b2976515d6d76c30c809166eaee7e45751bf"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
UNIT_PATH="/org/freedesktop/systemd1/unit/bambodia_2dhttp_2dgateway_2eservice"
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def load(path,expected):
    b=pathlib.Path(path).read_bytes()
    need(hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned");exec(compile(b,path,"exec"),m.__dict__);return m
def parse_execstart(value):
    # Structured systemd D-Bus property, not the ambiguous text display.
    if not isinstance(value,dict) or value.get("type")!="a(sasbttttuii)":return None
    rows=value.get("data")
    if not isinstance(rows,list):return None
    # busctl versions can wrap the array as the sole top-level result.
    if len(rows)==1 and isinstance(rows[0],list) and len(rows[0])==1 and isinstance(rows[0][0],list):rows=rows[0]
    if len(rows)!=1 or not isinstance(rows[0],list) or len(rows[0])!=10:return None
    row=rows[0];exe,argv=row[:2]
    if not isinstance(exe,str) or not isinstance(argv,list) or not argv or not all(isinstance(x,str) for x in argv):return None
    if not exe.startswith("/") or pathlib.Path(exe).name!="nginx" or pathlib.Path(argv[0]).name!="nginx":return None
    opts=[];seen=set();i=1
    while i<len(argv):
        flag=argv[i]
        if flag=="-q":
            i+=1;continue
        if flag not in ("-c","-p","-g","-e") or flag in seen or i+1>=len(argv):return None
        seen.add(flag);v=argv[i+1]
        if flag=="-g":
            if not re.fullmatch(r"(?:\s*(?:daemon|master_process)\s+(?:on|off)\s*;\s*)+",v):return None
            opts.extend([flag,v])
        elif flag=="-e":
            # Capture diagnostics in stderr instead of the configured error destination.
            if v!="stderr" and not re.fullmatch(r"/[A-Za-z0-9_./-]+",v):return None
        else:
            if not re.fullmatch(r"/[A-Za-z0-9_./-]{1,400}",v) or ".." in pathlib.PurePosixPath(v).parts:return None
            opts.extend([flag,v])
        i+=2
    return {"executable":exe,"options":opts,"explicit_config":"-c" in seen,"explicit_prefix":"-p" in seen}
def gateway_exec(dep):
    p=subprocess.run(["busctl","--json=short","get-property","org.freedesktop.systemd1",UNIT_PATH,
       "org.freedesktop.systemd1.Service","ExecStart"],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=15)
    if p.returncode:return None,{"status":"DBUS_EXECSTART_UNAVAILABLE","exit_code":p.returncode}
    try:v=json.loads(p.stdout)
    except ValueError:return None,{"status":"DBUS_JSON_UNAVAILABLE"}
    args=parse_execstart(v)
    if args is None:
        # Report option types only, never full argv or global directive values.
        data=v.get("data",[]) if isinstance(v,dict) else []
        flags=[]
        def walk(x):
            if isinstance(x,list):
                for z in x:walk(z)
            elif isinstance(x,str) and re.fullmatch(r"-[A-Za-z]{1,3}",x):flags.append(x)
        walk(data)
        return None,{"status":"EXECSTART_SHAPE_REVIEW_REQUIRED","option_flags":sorted(set(flags))}
    return args,{"status":"STRUCTURED_EXECSTART_IDENTIFIED","explicit_config":args["explicit_config"],"explicit_prefix":args["explicit_prefix"]}
def dump_sections(raw):
    parts=re.split(rb"(?m)^# configuration file ([^\r\n]+):[ \t]*\r?\n",raw)
    need(len(parts)>=3 and len(parts)%2==1,"NATIVE_DUMP_SECTION_FORMAT")
    d={}
    for name,content in zip(parts[1::2],parts[2::2]):
        need(name not in d,"DUPLICATE_NATIVE_DUMP_FILE")
        d[name]=content
    return parts[0],d
def exact_dump_delta(before,after,target,old,new):
    head,a=dump_sections(before);head2,b=dump_sections(after)
    need(head==head2 and list(a)==list(b),"CANDIDATE_DUMP_MEMBERSHIP_DRIFT")
    key=os.fsencode(target)
    need(key in a and a[key].count(old)==1,"CANDIDATE_DUMP_ORIGINAL_MISMATCH")
    need(b[key]==a[key].replace(old,new,1),"CANDIDATE_DUMP_FILE_DELTA")
    need(all(a[k]==b[k] for k in a if k!=key),"UNRELATED_NGINX_DUMP_CHANGE")
    return len(a)
def overlay_test(nginx,target,staged):
    launcher="""set -Eeuo pipefail
mount --bind "$1" "$2"
mount -o remount,bind,ro "$2"
case ",$(findmnt -n -o OPTIONS --target "$2")," in *,ro,*) ;; *) exit 60 ;; esac
shift 2
exec "$@" -T
"""
    # Only the staged file is mounted over the live path inside a private namespace.
    # nginx -T is a config test, not a service start. It can open referenced log files.
    p=subprocess.run(["unshare","--mount","--propagation","private","--","/bin/bash","-c",launcher,
      "phase7h3a",str(staged),str(target),nginx],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=90)
    need(p.returncode==0,"NATIVE_CANDIDATE_CONFIG_TEST_RC_"+str(p.returncode))
    return p.stdout
def inventory(review,raw):
    files=review.parse(None,raw.decode("utf-8","replace"))
    rows=[];formats={"combined":["REQUEST_LINE","REFERRER"]}
    safe_vars={"remote_addr","remote_port","server_addr","server_port","time_local","time_iso8601","msec","request_method","status",
               "body_bytes_sent","bytes_sent","request_length","request_time","upstream_response_time","upstream_status","connection",
               "connection_requests","server_protocol","scheme","host","server_name","request_id","pipe"}
    for file,nodes in files.items():
        for n in review.all_nodes(nodes):
            a=n["args"]
            if not a:continue
            if a[0]=="log_format" and len(a)>=3 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",a[1]):
                names={x or y for x,y in re.findall(r"\$(?:\{([A-Za-z0-9_]+)\}|([A-Za-z0-9_]+))"," ".join(a[2:]))}
                risk=[]
                if names&{"request","request_uri","uri","document_uri"}:risk.append("REQUEST_OR_PATH")
                if any(x in ("args","query_string","is_args") or x.startswith("arg_") for x in names):risk.append("QUERY")
                if any(x.startswith("request_body") for x in names):risk.append("REQUEST_BODY")
                if any(x.startswith(("http_","cookie_","sent_http_","upstream_http_")) for x in names):risk.append("HEADER_OR_COOKIE")
                if names-safe_vars and not risk:risk.append("NON_ALLOWLIST_VARIABLE")
                formats[a[1]]=risk
            elif a[0] in ("access_log","error_log","rewrite_log","log_subrequest","debug_connection","proxy_pass","fastcgi_pass","embedded_lua_review","auth_request","mirror"):
                row={"kind":a[0],"file_id":sha(file.encode())[:12],"line":n["line"]}
                if a[0]=="access_log":
                    row["off"]=a[1:]==["off"]
                    row["format"]=a[2] if len(a)>2 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",a[2]) else "combined"
                    row["conditional"]=any(x.startswith("if=") for x in a[1:])
                elif a[0]=="error_log":row["debug"]="debug" in a[1:]
                rows.append(row)
    for row in rows:
        if row["kind"]=="access_log" and not row["off"]:row["risks"]=formats.get(row["format"],["UNKNOWN_FORMAT"])
    return {"file_count":len(files),"formats":formats,"directives":rows,"interpretation":"STATIC_DIRECTIVES_NOT_EFFECTIVE_ROUTE_PROOF"}
def main():
    need(os.geteuid()==0 and len(sys.argv)==6,"ROOT_AND_FIVE_PINNED_HELPERS")
    os.umask(0o077)
    native=load(sys.argv[1],NATIVE_BLOB);offline=load(sys.argv[2],OFFLINE_BLOB);review=load(sys.argv[3],REVIEW_BLOB);dep=load(sys.argv[4],DEPLOY_BLOB);prep=load(sys.argv[5],PREP_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        manifest=native.sealed(dep,PACKAGE,"manifest.json",PACKAGE_SHA)
        record=native.sealed(dep,native.PREP,"preparation.json",native.PREP_SHA)
        need(manifest["status"]=="PREPARED_ONLY" and manifest["offline_report_sha256"]==OFFLINE_SHA and manifest["logging_change_authorized"] is False and manifest["live_activation"] is False,"PACKAGE_CONTEXT")
        need(manifest["model"]=={"cases":52,"protected_cases":40,"unchanged_controls":12,"baseline_uncovered":28} and len(manifest["files"])==1,"ACCEPTED_MODEL_CONTEXT")
        member=manifest["files"][0];target=pathlib.Path(member["path"])
        need(target.is_absolute() and sha(str(target).encode())[:12]=="8f4d918ec49b","EXACT_MAP_PATH")
        old,st=dep.read(PACKAGE/"original-0.conf");new,st2=dep.read(PACKAGE/"candidate-0.conf")
        need(all(s.st_uid==0 and stat.S_IMODE(s.st_mode)==0o600 for s in (st,st2)),"PRIVATE_MEMBER_PERMISSIONS")
        need(sha(old)==ORIGINAL_SHA==member["original_sha256"] and sha(new)==CANDIDATE_SHA==member["candidate_sha256"],"MEMBER_SEAL")
        live,meta=dep.read(target)
        need(live==old and (meta.st_uid,meta.st_gid,stat.S_IMODE(meta.st_mode))==(member["uid"],member["gid"],member["mode"]),"LIVE_MAP_FILE_DRIFT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        need(prep.verify_installed(dep,json.loads(inv))==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"],"BASELINE_ENV_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        before,_=dep.run([nginx,"-T"],"NGINX_BASELINE")
        need(sha(before)==manifest["nginx_config_sha256"]==record["logging"]["nginx_config_sha256"],"NGINX_CONFIG_DRIFT")
        after=overlay_test(nginx,target,PACKAGE/"candidate-0.conf")
        count=exact_dump_delta(before,after,target,old,new)
        print("SEALED_REMEDIATION_PACKAGE=PASS")
        print("NATIVE_CANDIDATE_CONFIG_TEST=PASS")
        print("EXACT_ONE_FILE_DUMP_DELTA=PASS; CONFIG_FILES="+str(count))
        # Identify the actual service argv without parsing systemctl's display string.
        pid=int(dep.prop(dep.SERVICES[1],"MainPID"));need(pid>1,"GATEWAY_PID")
        proc=pathlib.Path("/proc",str(pid));exe=proc/"exe"
        need(offline.stream_sha256(exe)==GATEWAY_SHA,"GATEWAY_BINARY_DRIFT")
        args,gw=gateway_exec(dep)
        if args is not None:
            need(offline.stream_sha256(pathlib.Path(args["executable"]))==GATEWAY_SHA,"GATEWAY_UNIT_EXECUTABLE_DRIFT")
            p=subprocess.run([str(exe),*args["options"],"-e","stderr","-T"],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=90)
            if p.returncode:gw.update({"status":"GATEWAY_NATIVE_CONFIG_TEST_FAILED","exit_code":p.returncode})
            else:
                gw.update({"status":"GATEWAY_NATIVE_CONFIG_DUMP_IDENTIFIED","dump_sha256":sha(p.stdout),"inventory":inventory(review,p.stdout)})
        need(int(dep.prop(dep.SERVICES[1],"MainPID"))==pid,"GATEWAY_CHANGED")
        again,_=dep.run([nginx,"-T"],"NGINX_BASELINE_RECHECK")
        need(again==before and dep.read(target)[0]==old and dep.read(dep.SITE/".env")[0]==env,"LIVE_BASELINE_CHANGED")
        receipt={"status":"NATIVE_CANDIDATE_VALIDATED_ONLY","package_sha256":PACKAGE_SHA,"before_dump_sha256":sha(before),"candidate_dump_sha256":sha(after),
          "original_sha256":ORIGINAL_SHA,"candidate_sha256":CANDIDATE_SHA,"exact_one_file_delta":True,"gateway":gw,"effective_route_logging":"REVIEW_REQUIRED",
          "live_activation":False,"live_change_authorized":False}
        dest=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a-native-remediation-",dir="/var/backups"))
        b=dep.canonical(receipt)+b"\n";dep.private_save(dest,"receipt.json",b);dep.fsync_dir(dest)
        print("GATEWAY_CONFIG_REVIEW="+json.dumps(gw,separators=(",",":")))
        print("LIVE_NGINX_CONFIG_AND_ENV_UNCHANGED=PASS")
        print("NATIVE_REMEDIATION_REPORT="+str(dest));print("NATIVE_REMEDIATION_REPORT_SHA256="+sha(b))
        print("EFFECTIVE_ROUTE_LOGGING=REVIEW_REQUIRED")
        print("NO_LIVE_CONFIG_REPLACEMENT; NO_RELOAD; NO_ACTIVATION")
if __name__=="__main__":main()
