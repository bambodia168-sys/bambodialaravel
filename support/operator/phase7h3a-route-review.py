#!/usr/bin/env python3
"""Focused sealed route logging review; no apply mode, reload or live requests."""
import os,sys,json,pathlib,re,hashlib,fcntl,tempfile,subprocess
CHECK_BLOB="22e070410146ece74e9ef665b67860ce71732532"
NATIVE_BLOB="6990b946ca4af8cb5e0efd93b91c135fcabd929e"
OFFLINE_BLOB="54c203cc38e2c974c5bb3a2ecf7b4be2137ac555"
REVIEW_BLOB="a670b2976515d6d76c30c809166eaee7e45751bf"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
REPORT=pathlib.Path("/var/backups/bambodia-phase7h3a-native-remediation-ylof1pzq")
REPORT_SHA="e94e65cf85b5aec4841e2afe2cbcd591d00827005a7fc881c1af21290529f3cf"
GATEWAY_DUMP_SHA="9d9ca703df6e089e89ae1c5fa88744290ff22941ab4e7c78a10ab6950eea6743"
PATHS={"/mcp":"MCP","/mcp/":"MCP_SLASH","/dashboard/social-media/mcp-approval":"APPROVAL","/dashboard/social-media/mcp-approval/review":"REVIEW","/dashboard/social-media/mcp-approval/approve":"APPROVE","/index.php":"INDEX","/":"HOME"}
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def load(path,expected):
    import types
    b=pathlib.Path(path).read_bytes()
    need(hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned");exec(compile(b,path,"exec"),m.__dict__);return m
def severity(a):
    for v in a[2:]:
        if v in ("debug","info","notice","warn","error","crit","alert","emerg"):return v
    return "error"
def selector(a):
    if len(a)==2:
        mod="named" if a[1].startswith("@") else "prefix";v=a[1]
    elif len(a)==3 and a[1] in ("=","^~","~","~*"):mod,v=a[1:]
    else:return {"modifier":"unknown","matches":[],"unknown":True}
    matched=[];unknown=False
    for p,label in PATHS.items():
        if mod=="named":continue
        if mod=="=":yes=p==v
        elif mod in ("prefix","^~"):yes=p.startswith(v)
        else:
            # Only a conservative common regex subset; no guessing PCRE semantics.
            if len(v)>200 or "(?" in v or re.search(r"\\[^.\/?dDsSwW]",v):
                unknown=True;continue
            try:yes=re.search(v,p,re.I if mod=="~*" else 0) is not None
            except re.error:unknown=True;continue
        if yes:matched.append(label)
    return {"modifier":mod,"selector_sha256":sha(v.encode()),"matches":matched,"unknown":unknown}
def access(n,formats):
    a=n["args"]
    if a[1:]==["off"]:return {"off":True}
    fmt=a[2] if len(a)>2 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",a[2]) else "combined"
    conditions=[x[3:] for x in a[1:] if x.startswith("if=")]
    return {"off":False,"format":fmt,"risks":formats.get(fmt,["UNKNOWN_FORMAT"]),
      "conditions":[x if x in ("$bambodia_smm_log_normal","$bambodia_smm_log_safe") else "OTHER_CONDITION" for x in conditions]}
def route_inventory(review,check,raw,gateway=False):
    files=review.parse(None,raw.decode("utf-8"))
    root=next(iter(files))
    tree=list(review.flatten(files,root,files[root],(root,)))
    formats=check.inventory(review,raw)["formats"]
    scopes=[]
    def walk(node,scope,inherited_access,inherited_error):
        children=node["children"] or []
        own=[access(n,formats) for n in children if n["args"][0]=="access_log"]
        errors=[severity(n["args"]) for n in children if n["args"][0]=="error_log"]
        effective=own if own else inherited_access
        effective_error=errors if errors else inherited_error
        item={"scope":scope,"file_id":sha(node["file"].encode())[:12],"line":node["line"],
              "access_origin":"LOCAL" if own else "INHERITED","access":effective,
              "error_origin":"LOCAL" if errors else "INHERITED","error_levels":effective_error,
              "routing":[],"unresolved_includes":sum(n["args"]==["unresolved_include"] for n in children)}
        if node["args"][0]=="location":item["selector"]=selector(node["args"])
        for n in children:
            a=n["args"];kind=a[0]
            if kind in ("rewrite","try_files","error_page","proxy_pass","fastcgi_pass","return","auth_request","mirror","log_subrequest","rewrite_log","embedded_lua_review"):
                row={"kind":kind,"line":n["line"],"file_id":sha(n["file"].encode())[:12]}
                if kind in ("rewrite","try_files","error_page","return"):
                    row["index_target"]=any("/index.php" in v for v in a[1:])
                    row["named_target"]=any(v.startswith("@") for v in a[1:])
                    row["redirect_or_dynamic_review"]=True
                if kind=="embedded_lua_review":row["indicators"]=n["indicators"]
                item["routing"].append(row)
        scopes.append(item)
        for idx,n in enumerate(children):
            if n["children"] is not None and n["args"][0] in ("location","if","limit_except"):
                walk(n,scope+"/"+n["args"][0].upper()+"_"+str(idx),effective,effective_error)
    servers=0
    for http in tree:
        if http["args"]!=["http"]:continue
        children=http["children"] or []
        acc=[access(n,formats) for n in children if n["args"][0]=="access_log"] or [{"off":False,"format":"combined","risks":["REQUEST_LINE","REFERRER"],"conditions":[]}]
        errs=[severity(n["args"]) for n in children if n["args"][0]=="error_log"]
        if not errs:errs=[severity(n["args"]) for n in tree if n["args"][0]=="error_log"] or ["error"]
        for n in children:
            if n["args"]!=["server"]:continue
            names=[v for child in n["children"] or [] if child["args"][0]=="server_name" for v in child["args"][1:]]
            if not gateway and not {"bambodia.com","www.bambodia.com"}&set(names):continue
            servers+=1;walk(n,"SERVER_"+str(servers),acc,errs)
    need(servers>0,"TARGET_SERVER_NOT_IDENTIFIED")
    return {"server_count":servers,"scopes":scopes,"unresolved_includes_total":sum(n["args"]==["unresolved_include"] for n in review.all_nodes(tree)),
            "safe_format_risks":formats.get("bambodia_smm_safe",["NOT_PRESENT"]),
            "interpretation":"STATIC_SCOPE_INHERITANCE_AND_POSSIBLE_MATCHES_NOT_RUNTIME_ROUTE_SELECTION"}
def main():
    need(os.geteuid()==0 and len(sys.argv)==6,"ROOT_AND_FIVE_PINNED_HELPERS")
    os.umask(0o077)
    check=load(sys.argv[1],CHECK_BLOB);native=load(sys.argv[2],NATIVE_BLOB);offline=load(sys.argv[3],OFFLINE_BLOB);review=load(sys.argv[4],REVIEW_BLOB);dep=load(sys.argv[5],DEPLOY_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        receipt=native.sealed(dep,REPORT,"receipt.json",REPORT_SHA)
        pkg=native.sealed(dep,check.PACKAGE,"manifest.json",check.PACKAGE_SHA)
        record=native.sealed(dep,native.PREP,"preparation.json",native.PREP_SHA)
        need(receipt["package_sha256"]==check.PACKAGE_SHA and receipt["exact_one_file_delta"] is True and receipt["live_activation"] is False,"NATIVE_ACCEPTANCE_CONTEXT")
        need(pkg["status"]=="PREPARED_ONLY" and len(pkg["files"])==1,"PACKAGE_CONTEXT")
        target=pathlib.Path(pkg["files"][0]["path"])
        old=dep.read(check.PACKAGE/"original-0.conf")[0];new=dep.read(check.PACKAGE/"candidate-0.conf")[0]
        need(sha(old)==check.ORIGINAL_SHA and sha(new)==check.CANDIDATE_SHA and dep.read(target)[0]==old,"MAP_FILE_DRIFT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"],"ENV_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        before,_=dep.run([nginx,"-T"],"SEALED_PUBLIC_CONFIG")
        need(sha(before)==receipt["before_dump_sha256"],"PUBLIC_CONFIG_DRIFT")
        head,sections=check.dump_sections(before);key=os.fsencode(target)
        need(key in sections and sections[key].count(old)==1,"SEALED_DUMP_TARGET")
        sections[key]=sections[key].replace(old,new,1)
        candidate=head+b"".join(b"# configuration file "+k+b":\n"+v for k,v in sections.items())
        need(sha(candidate)==receipt["candidate_dump_sha256"],"CANDIDATE_DUMP_RECONSTRUCTION")
        front=route_inventory(review,check,candidate)
        pid=int(dep.prop(dep.SERVICES[1],"MainPID"));need(pid>1,"GATEWAY_PID")
        exe=pathlib.Path("/proc",str(pid),"exe");need(offline.stream_sha256(exe)==check.GATEWAY_SHA,"GATEWAY_BINARY_DRIFT")
        args,diag=check.gateway_exec(dep);need(args is not None,"GATEWAY_EXECSTART_DRIFT")
        need(offline.stream_sha256(pathlib.Path(args["executable"]))==check.GATEWAY_SHA,"GATEWAY_UNIT_BINARY_DRIFT")
        gateway,_=dep.run([str(exe),*args["options"],"-e","stderr","-T"],"SEALED_GATEWAY_CONFIG",90)
        need(sha(gateway)==GATEWAY_DUMP_SHA==receipt["gateway"]["dump_sha256"],"GATEWAY_CONFIG_DRIFT")
        back=route_inventory(review,check,gateway,True)
        need(int(dep.prop(dep.SERVICES[1],"MainPID"))==pid and dep.read(target)[0]==old and dep.read(dep.SITE/".env")[0]==env,"LIVE_DRIFT")
        report={"status":"STATIC_ROUTE_REVIEW_ONLY","native_acceptance_sha256":REPORT_SHA,"package_sha256":check.PACKAGE_SHA,
                "front":front,"gateway":back,"live_activation":False,"live_logging_change":False}
        dest=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a-route-review-",dir="/var/backups"))
        raw=dep.canonical(report)+b"\n";dep.private_save(dest,"receipt.json",raw);dep.fsync_dir(dest)
        print("SEALED_NATIVE_ACCEPTANCE_AND_CANDIDATE=PASS")
        for label,inventory in (("PUBLIC_PROXY",front),("GATEWAY",back)):
            print(label+"_SUMMARY="+json.dumps({k:v for k,v in inventory.items() if k!="scopes"},separators=(",",":")))
            for row in inventory["scopes"]:print(label+"_SCOPE="+json.dumps(row,separators=(",",":")))
        print("ROUTE_REVIEW="+str(dest));print("ROUTE_REVIEW_SHA256="+sha(raw))
        print("LIVE_CONFIG_AND_ENV_UNCHANGED=PASS")
        print("NO_RELOAD; NO_LIVE_HTTP; NO_LOG_CONTENT_READ; NO_ACTIVATION")
if __name__=="__main__":main()
