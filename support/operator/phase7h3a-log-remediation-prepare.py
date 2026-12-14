#!/usr/bin/env python3
"""Prepare exact logging-map remediation files privately. No apply or reload mode."""
import os,sys,json,pathlib,re,stat,fcntl,tempfile,hashlib,glob,shlex
OFFLINE_BLOB="54c203cc38e2c974c5bb3a2ecf7b4be2137ac555"
NATIVE_BLOB="6990b946ca4af8cb5e0efd93b91c135fcabd929e"
REVIEW_BLOB="a670b2976515d6d76c30c809166eaee7e45751bf"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
OFFLINE=pathlib.Path("/var/backups/bambodia-phase7h3a-offline-map-nm2ofuyj")
OFFLINE_SHA="db94b469325314fad2eb1d625d3cd354b0bf692bc2200da30b6756f7103bb253"
GATEWAY_SHA="7b7ed047fcacb48e3c8821821b11311f6a5c5d08c8826146fcf8a676d3f7e2e4"
REQUEST_ROW=r'    "~*^/(?:mcp|dashboard/social-media/mcp-approval)(?:[/?]|$)" 1;'
REFERRER_ROW=r'    "~*^https?://(?:www\.)?bambodia\.com(?::[0-9]+)?/(?:mcp|dashboard/social-media/mcp-approval)(?:[/?#]|$)" 1;'
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def load(path,expected):
    import types
    b=pathlib.Path(path).read_bytes()
    need(hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned");exec(compile(b,path,"exec"),m.__dict__);return m
def extend(raw,row):
    # Insert exactly one rule immediately after the map opening line.
    # Never replace an existing default, regex, callback rule or log format.
    lines=raw.splitlines(keepends=True)
    need(len(lines)>=3 and re.fullmatch(r"[ \t]*map[^\r\n]+\{[ \t]*(?:#[^\r\n]*)?\r?\n",lines[0]) is not None,"MAP_OPENING_LAYOUT_REVIEW")
    need(row not in raw,"RULE_ALREADY_PRESENT")
    newline="\r\n" if lines[0].endswith("\r\n") else "\n"
    proposed=lines[0]+row+newline+"".join(lines[1:])
    need(proposed.replace(row+newline,"",1)==raw,"EXISTING_RULES_CHANGED")
    return proposed
def candidates(offline,review,raw_maps):
    maps=offline.parse_maps(review,raw_maps)
    rows={"$bambodia_smm_callback_request":REQUEST_ROW,"$bambodia_smm_callback_referrer":REFERRER_ROW}
    changes=[(raw,extend(raw,rows[m["name"]])) for raw,m in zip(raw_maps,maps) if m["name"] in rows]
    need(len(changes)==2,"EXACT_TWO_MAP_CHANGES")
    after=[dict(changes).get(raw,raw) for raw in raw_maps]
    offline.parse_maps(review,after)
    return changes,after
def extra_cases():
    result=[]
    for host in ("bambodia.com","www.bambodia.com"):
        for name,uri,ref,protect in [
          ("sensitive_referrer_home","/","https://"+host+"/mcp?fixture=marker",True),
          ("sensitive_approval_referrer_home","/","https://"+host+"/dashboard/social-media/mcp-approval/review?fixture=marker",True),
          ("case_variant","/MCP?fixture=marker","",True),
          ("nested_approval","/dashboard/social-media/mcp-approval/approve/","",True),
          ("mcp_prefix_control","/mcpx","",False),
          ("approval_prefix_control","/dashboard/social-media/mcp-approval-extra","",False),
          ("external_referrer_control","/","https://example.invalid/mcp?fixture=marker",False),
          ("ordinary_control","/dashboard/social-media","",False)]:
            result.append({"host":host,"case":name,"uri":uri,"referer":ref,"referrer_case":"synthetic","protect":protect})
    return result
def verify_model(offline,native,php,review,raw,after):
    items=offline.cases(native);extras=extra_cases()
    before=offline.evaluate(php,offline.parse_maps(review,raw),items+extras)["results"]
    proposed=offline.evaluate(php,offline.parse_maps(review,after),items+extras)["results"]
    protected=0;controls=0
    for index,(old,new) in enumerate(zip(before,proposed)):
        case=items[index] if index<len(items) else extras[index-len(items)]
        wanted=(case["case"] not in ("ordinary","home") or case["referrer_case"]=="approval") if index<len(items) else case["protect"]
        # Preserve previously protected cases, and require protection for new target cases.
        if wanted:
            need((new["normal"],new["safe"])==(0,1),"CANDIDATE_SENSITIVE_CASE_UNCOVERED")
            protected+=1
        else:
            need((old["normal"],old["safe"])==(new["normal"],new["safe"]),"ORDINARY_CONTROL_CHANGED")
            controls+=1
        for key in ("callback_request","callback_referrer"):
            need(new[key]>=old[key],"EXISTING_PROTECTION_WEAKENED")
    return {"cases":len(items+extras),"protected_cases":protected,"unchanged_controls":controls,"baseline_uncovered":sum(x["normal"]!=0 or x["safe"]!=1 for x in before[:len(items)] if x["case"] not in ("ordinary","home"))}
def config_members(review,dep,dump,changes):
    files=review.parse(None,dump)
    targets={}
    for old,new in changes:
        # Match the exact previously parsed map block in its real on-disk source.
        names=[n["args"][2] for n in review.parse(None,"# configuration file /synthetic/maps.conf:\n"+old)["/synthetic/maps.conf"] if len(n["args"])==3 and n["args"][0]=="map"]
        need(len(names)==1,"MAP_NAME")
        paths=[p for p,nodes in files.items() if any(n["args"][0:1]==["map"] and len(n["args"])==3 and n["args"][2]==names[0] for n in review.all_nodes(nodes))]
        need(len(paths)==1,"MAP_FILE_NOT_UNIQUE")
        p=pathlib.Path(paths[0]);need(p.is_absolute(),"MAP_FILE_ABSOLUTE")
        if p not in targets:
            data,st=dep.read(p);need(st.st_uid==0,"MAP_FILE_OWNER")
            targets[p]=[data,data,st]
        before,cur,st=targets[p]
        ob=old.encode();nb=new.encode()
        need(cur.count(ob)==1,"EXACT_DISK_MAP_BLOCK_MISMATCH")
        targets[p][1]=cur.replace(ob,nb,1)
    return targets
def gateway_args(execstart):
    # systemd ExecStart displays argv[]=... ; ignore_errors=...
    # Accept only a direct nginx invocation with -c/-p and simple process globals.
    m=re.search(r"argv\[\]=(.+?)\s+;\s+ignore_errors=",execstart)
    if not m:return None
    raw=m.group(1)
    g=re.search(r"\s-g\s+(.+)$",raw)
    globals_arg=None
    if g:
        globals_arg=g.group(1).strip().strip("'\"")
        if not re.fullmatch(r"(?:\s*(?:daemon|master_process)\s+(?:on|off)\s*;\s*)+",globals_arg):return None
        raw=raw[:g.start()]
    try:argv=shlex.split(raw)
    except ValueError:return None
    if not argv or pathlib.Path(argv[0]).name!="nginx":return None
    opts={};i=1
    while i<len(argv):
        flag=argv[i]
        if flag not in ("-c","-p") or flag in opts or i+1>=len(argv):return None
        p=argv[i+1]
        if not re.fullmatch(r"/[A-Za-z0-9_./-]{1,400}",p) or ".." in pathlib.PurePosixPath(p).parts:return None
        opts[flag]=p;i+=2
    if "-c" not in opts:return None
    return {"executable":argv[0],"config":opts["-c"],"prefix":opts.get("-p"),"global":globals_arg}
def gateway_inventory(offline,review,dep,pid):
    # No second nginx process. Inventory directly referenced local configuration files only.
    proc=pathlib.Path("/proc",str(pid));exe=proc/"exe"
    need(offline.stream_sha256(exe)==GATEWAY_SHA,"GATEWAY_EXECUTABLE_DRIFT")
    args=gateway_args(dep.prop(dep.SERVICES[1],"ExecStart"))
    if args is None:return {"kind":"nginx","status":"EXECSTART_REVIEW_REQUIRED","config_identified":False}
    try:
        need(offline.stream_sha256(pathlib.Path(args["executable"]))==GATEWAY_SHA,"GATEWAY_UNIT_BINARY_DRIFT")
        root=pathlib.Path(args["config"]);base=pathlib.Path(args["prefix"]) if args["prefix"] else root.parent
        seen={};pending=[root];unresolved=0;directives=[]
        while pending:
            p=pending.pop()
            if p in seen:continue
            need(len(seen)<128,"GATEWAY_CONFIG_FILE_LIMIT")
            try:
                b,st=dep.read(p);need(st.st_uid==0,"GATEWAY_CONFIG_OWNER")
                seen[p]=sha(b)
                nodes=review.parse(None,"# configuration file "+str(p)+":\n"+b.decode("utf-8"))[str(p)]
            except (OSError,UnicodeError,SystemExit):
                unresolved+=1;continue
            for n in review.all_nodes(nodes):
                a=n["args"]
                if not a:continue
                if a[0]=="include" and len(a)==2:
                    pattern=a[1] if a[1].startswith("/") else str(base/a[1])
                    if "$" in pattern:unresolved+=1;continue
                    matches=sorted(glob.glob(pattern))
                    if not matches:unresolved+=1
                    pending.extend(pathlib.Path(x) for x in matches if pathlib.Path(x).is_file())
                elif a[0] in ("access_log","error_log","log_format","log_subrequest","rewrite_log","proxy_pass","fastcgi_pass","embedded_lua_review","mirror","auth_request"):
                    row={"kind":a[0],"file_id":sha(str(p).encode())[:12],"line":n["line"]}
                    if a[0]=="access_log":
                        row["off"]=a[1:]==["off"]
                        row["conditional"]=any(x.startswith("if=") for x in a[1:])
                        row["format"]=a[2] if len(a)>2 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",a[2]) else "combined"
                    elif a[0]=="log_format":
                        row["format"]=a[1] if len(a)>1 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",a[1]) else "UNKNOWN"
                        row["request_or_query_indicator"]=bool(re.search(r"\$(?:request(?:_uri|_body)?|args|arg_[A-Za-z0-9_]+)", " ".join(a[2:])))
                        row["header_or_cookie_indicator"]=bool(re.search(r"\$(?:http_|cookie_)"," ".join(a[2:])))
                    elif a[0]=="error_log":row["debug"]="debug" in a[1:]
                    directives.append(row)
        return {"kind":"nginx","status":"STATIC_CONFIG_REVIEW_REQUIRED","config_identified":True,
                "root_file_id":sha(str(root).encode())[:12],"files":[{"file_id":sha(str(p).encode())[:12],"sha256":h} for p,h in seen.items()],
                "unresolved":unresolved,"directives":directives,"relative_include_base":"EXPLICIT_PREFIX" if args["prefix"] else "ROOT_DIRECTORY_ASSUMPTION"}
    except (OSError,SystemExit):return {"kind":"nginx","status":"CONFIG_REVIEW_REQUIRED","config_identified":True}
def main():
    need(os.geteuid()==0 and len(sys.argv)==6,"ROOT_AND_FIVE_PINNED_HELPERS")
    os.umask(0o077)
    offline=load(sys.argv[1],OFFLINE_BLOB);native=load(sys.argv[2],NATIVE_BLOB);review=load(sys.argv[3],REVIEW_BLOB);dep=load(sys.argv[4],DEPLOY_BLOB);prep=load(sys.argv[5],PREP_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        old=native.sealed(dep,OFFLINE,"receipt.json",OFFLINE_SHA)
        record=native.sealed(dep,native.PREP,"preparation.json",native.PREP_SHA)
        need(old["rehearsal_sha256"]==native.REHEARSAL_SHA and old["review_sha256"]==native.REVIEW_SHA and old["live_activation"] is False and len(old["uncovered"])==28,"OFFLINE_EVIDENCE_CONTEXT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        need(prep.verify_installed(dep,json.loads(inv))==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"],"BASELINE_ENV_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        data,_=dep.run([nginx,"-T"],"NGINX_SEALED_SOURCE")
        need(sha(data)==old["nginx_config_sha256"]==record["logging"]["nginx_config_sha256"],"NGINX_CONFIG_DRIFT")
        dump=data.decode("utf-8");raw=native.extracts(review,dump)
        need([sha(x.encode()) for x in raw]==old["map_sha256"],"MAP_BLOCK_DRIFT")
        changes,after=candidates(offline,review,raw)
        model=verify_model(offline,native,dep.PHP,review,raw,after)
        need(model["baseline_uncovered"]==28,"BASELINE_COVERAGE_DRIFT")
        members=config_members(review,dep,dump,changes)
        pid=int(dep.prop(dep.SERVICES[1],"MainPID"));need(pid>1,"GATEWAY_PID")
        gateway=gateway_inventory(offline,review,dep,pid)
        need(int(dep.prop(dep.SERVICES[1],"MainPID"))==pid,"GATEWAY_CHANGED")
        again,_=dep.run([nginx,"-T"],"NGINX_SOURCE_RECHECK")
        need(again==data and dep.read(dep.SITE/".env")[0]==env,"CONCURRENT_DRIFT")
        for p,(original,_,st) in members.items():need(dep.read(p)[0]==original,"LIVE_MAP_FILE_DRIFT")
        dest=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a-log-remediation-",dir="/var/backups"))
        files=[]
        for i,(p,(original,candidate,st)) in enumerate(sorted(members.items())):
            dep.private_save(dest,"original-"+str(i)+".conf",original)
            dep.private_save(dest,"candidate-"+str(i)+".conf",candidate)
            files.append({"path":str(p),"file_id":sha(str(p).encode())[:12],"original_sha256":sha(original),"candidate_sha256":sha(candidate),"uid":st.st_uid,"gid":st.st_gid,"mode":stat.S_IMODE(st.st_mode)})
        receipt={"status":"PREPARED_ONLY","offline_report_sha256":OFFLINE_SHA,"nginx_config_sha256":sha(data),"model":model,"files":files,
                 "gateway":gateway,"live_activation":False,"logging_change_authorized":False,"effective_logging":"REVIEW_REQUIRED"}
        b=dep.canonical(receipt)+b"\n";dep.private_save(dest,"manifest.json",b);dep.fsync_dir(dest)
        print("SEALED_OFFLINE_GAP_EVIDENCE=PASS")
        print("EXISTING_CALLBACK_MAP_ROWS_PRESERVED=PASS; ADDITIVE_RULES=2")
        print("CANDIDATE_OFFLINE_MODEL="+json.dumps(model,separators=(",",":")))
        for row in files:print("STAGED_CONFIG_FILE="+json.dumps({k:v for k,v in row.items() if k!="path"},separators=(",",":")))
        print("GATEWAY_CONFIG_REVIEW="+json.dumps(gateway,separators=(",",":")))
        print("REMEDIATION_PACKAGE="+str(dest));print("REMEDIATION_MANIFEST_SHA256="+sha(b))
        print("NATIVE_CANDIDATE_SYNTAX_AND_EFFECTIVE_LOGGING=REVIEW_REQUIRED")
        print("NO_LIVE_CONFIG_CHANGES; NO_RELOAD; NO_ACTIVATION; NO_MIGRATION; NO_PUBLICATION; NO_MERGE")
if __name__=="__main__":main()
