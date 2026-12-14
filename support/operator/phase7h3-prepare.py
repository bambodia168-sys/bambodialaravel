#!/usr/bin/env python3
"""Phase 7H.3 preparation only: inspect logging and seal inactive stage/rollback plan."""
import base64,hashlib,json,os,pathlib,re,stat,subprocess,sys,tempfile,fcntl,types
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
RECOVERY=pathlib.Path("/var/backups/bambodia-phase7h2-9ftpf2xm")
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
STAGES=(("A",("REGISTRY","READ"),60),("B",("DRAFT",),62),("C",("PREVIEW","APPROVAL"),63),("D",("SCHEDULE",),65),("E",("CHANGE",),67))
FLAGS=tuple(k for _,keys,_ in STAGES for k in keys)
KEYS=tuple("MCP_SOCIAL_"+k+"_ENABLED" for k in FLAGS)
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def canon(v):return json.dumps(v,sort_keys=True,separators=(",",":"),ensure_ascii=False).encode()
def stage_bytes(raw,enabled):
    # Always derive cumulative stages from the sealed original, never edit a live file.
    need(set(enabled)<=set(FLAGS),"UNKNOWN_STAGE_FLAG")
    need(b"\r" not in raw and b"\0" not in raw,"DOTENV_LINE_ENDING_REVIEW")
    for flag in FLAGS:
        key=("MCP_SOCIAL_"+flag+"_ENABLED").encode()
        pattern=rb"(?m)^[ \t]*(?:export[ \t]+)?"+key+rb"[ \t]*=[^\n]*$"
        matches=list(re.finditer(pattern,raw))
        need(len(matches)<=1,"DUPLICATE_FLAG:"+flag)
        if matches:
            need(re.fullmatch(rb"[ \t]*(?:export[ \t]+)?"+key+rb"[ \t]*=[ \t]*(?:false|\(false\)|0|\"false\"|'false')[ \t]*(?:#[^\n]*)?",matches[0].group(),re.I) is not None,"FLAG_NOT_DISABLED:"+flag)
        if flag not in enabled:continue
        if matches:
            x=matches[0]
            raw=raw[:x.start()]+key+b"=true"+raw[x.end():]
        else:
            if raw and not raw.endswith(b"\n"):raw+=b"\n"
            raw+=key+b"=true\n"
    return raw
def plan(raw):
    out=[];enabled=[];previous=sha(raw)
    for stage,add,total in STAGES:
        enabled.extend(add);candidate=stage_bytes(raw,enabled)
        out.append({"stage":stage,"new_flags":["MCP_SOCIAL_"+k+"_ENABLED" for k in add],
                    "enabled_flags":["MCP_SOCIAL_"+k+"_ENABLED" for k in enabled],
                    "expected_write_grant_tools":total,"before_sha256":previous,"after_sha256":sha(candidate)})
        previous=sha(candidate)
    return out
# Inventory only. Nginx -T prints config fragments, not a flattened effective route tree.
# Never emit directive arguments, paths to logs, header values or arbitrary config text.
def nginx_tokens(source):
    pattern=re.compile(r"""#[^\n]*|"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|\\.|[^\s;{}#"'\\]+|[;{}]""")
    line=1;last=0
    for m in pattern.finditer(source):
        line+=source.count("\n",last,m.start());token=m.group();start=line
        line+=token.count("\n");last=m.end()
        if token.startswith("#"):continue
        yield token,start
def nginx_audit(text):
    formats={"combined":["REQUEST_LINE","REFERRER"]}
    rows=[];parts=re.split(r"(?m)^# configuration file ([^\n]+):\s*$",text)
    sections=[("ROOT_DUMP",parts[0])]+list(zip(parts[1::2],parts[2::2]))
    for file,source in sections:
        file_id=sha(file.encode())[:12];stack=[];pending=[]
        for token,line in nginx_tokens(source):
            if token=="{":
                block=" ".join(x[0] for x in pending)
                low=block.lower()
                kind=("APPROVAL" if "mcp-approval" in low else "MCP" if re.search(r"(?:^|[\s/])mcp(?:[\s/]|$)",low) else "BAMBODIA_SERVER" if "bambodia.com" in low else "OTHER")
                stack.append(kind);pending=[]
            elif token=="}":
                if stack:stack.pop()
                pending=[]
            elif token==";":
                if not pending:continue
                name=pending[0][0];args=" ".join(x[0] for x in pending[1:]);at=pending[0][1]
                loc="APPROVAL" if "APPROVAL" in stack else "MCP" if "MCP" in stack else "OTHER_OR_INHERITED"
                if name=="log_format" and len(pending)>=3:
                    fmt=pending[1][0]
                    if re.fullmatch(r"[A-Za-z0-9_-]{1,64}",fmt):
                        types=[]
                        variables=set(re.findall(r"\$(?:\{([A-Za-z0-9_]+)\}|([A-Za-z0-9_]+))",args))
                        vs={a or b for a,b in variables}
                        for label,match in [
                            ("REQUEST_LINE",lambda v:v in ("request","request_uri")),
                            ("QUERY",lambda v:v in ("args","query_string","is_args") or v.startswith("arg_")),
                            ("REQUEST_BODY",lambda v:v.startswith("request_body")),
                            ("AUTH_COOKIE_OR_HEADER",lambda v:v.startswith(("http_","cookie_","sent_http_","upstream_http_")) and v not in ("http_user_agent","http_referer")),
                            ("REFERRER",lambda v:v in ("http_referer","http_referrer")),
                        ]:
                            if any(match(v) for v in vs):types.append(label)
                        formats[fmt]=types
                if name=="access_log":
                    vals=[x[0] for x in pending[1:]]
                    off=bool(vals and vals[0]=="off")
                    fmt=vals[1] if len(vals)>1 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",vals[1]) else "combined"
                    rows.append({"file_id":file_id,"line":at,"scope":loc,"kind":"ACCESS_LOG","off":off,
                                 "format":None if off else fmt,"conditional":any(v.startswith("if=") for v in vals)})
                elif name=="error_log":
                    rows.append({"file_id":file_id,"line":at,"scope":loc,"kind":"ERROR_LOG","debug":bool(re.search(r"(?:^|\s)debug(?:$|\s)",args))})
                elif name in ("mirror","auth_request","log_subrequest","debug_connection","lua_need_request_body","access_by_lua","access_by_lua_block","js_access"):
                    rows.append({"file_id":file_id,"line":at,"scope":loc,"kind":"ADDITIONAL_REVIEW_"+name.upper()})
                pending=[]
            else:pending.append((token,line))
    for row in rows:
        if row["kind"]=="ACCESS_LOG" and not row["off"]:row["risk_categories"]=formats.get(row["format"],["UNKNOWN_FORMAT"])
    return {"formats":formats,"directives":rows,"file_count":len(sections)-1,
            "approval_scope_directives":sum(r["scope"]=="APPROVAL" for r in rows),
            "mcp_scope_directives":sum(r["scope"]=="MCP" for r in rows)}
def fpm_audit(text):
    access=[];fmt=[]
    for line in text.splitlines():
        m=re.search(r"\baccess\.log\s*=\s*(.*)$",line)
        if m:access.append(m[1].strip() not in ("","undefined","(null)","no","off"))
        m=re.search(r"\baccess\.format\s*=\s*(.*)$",line)
        if m:
            val=m[1];risk=[]
            if re.search(r"%(?:q|Q|r)",val):risk.append("REQUEST_URI_OR_QUERY")
            if re.search(r"%\{[^}]+\}[eo]",val):risk.append("ENV_OR_RESPONSE_HEADER")
            fmt.append(risk)
    return {"access_log_directives":len(access),"enabled_access_logs":sum(access),"format_risks":fmt,
            "catch_workers_output_enabled":bool(re.search(r"catch_workers_output\s*=\s*(?:yes|on|1)\b",text,re.I)),
            "debug_log_level":bool(re.search(r"\blog_level\s*=\s*debug\b",text,re.I))}
def source_indicators(text):
    return {"body_or_input":bool(re.search(r"request_body|request\.body|request\.data|getContent\(|get_data\(|request\.all\(|request->all\(|request->input\(|\bitems_json\b",text,re.I)),
            "headers_or_auth":bool(re.search(r"Authorization|request\.headers|request->headers|HTTP_AUTHORIZATION|bearerToken",text,re.I)),
            "logging_calls":bool(re.search(r"\blogging\.|\blogger\b|\bLog::|\bprint\s*\(|\baccess_log\b|error_log\s*\(",text,re.I)),
            "debug_or_trace":bool(re.search(r"debug\s*=\s*True|loglevel\s*=\s*debug|traceback\.print|APP_DEBUG",text,re.I))}
def audit(dep):
    nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
    data,err=dep.run([nginx,"-T"],"NGINX_LOGGING_INVENTORY")
    nr=nginx_audit(data.decode("utf-8","replace"))
    pid=int(dep.prop(dep.SERVICES[0],"MainPID"))
    exe=os.readlink("/proc/"+str(pid)+"/exe")
    pool,perr=dep.run([exe,"-tt","-y","/etc/bambodia/php-fpm.conf"],"FPM_LOGGING_INVENTORY")
    fr=fpm_audit((pool+perr).decode("utf-8","replace"))
    # Only inspect the gateway executable/script path if it is an unambiguous local source file.
    # Never emit ExecStart or environment values.
    unit=dep.SERVICES[1]
    start=dep.prop(unit,"ExecStart")
    unit_text,_=dep.run(["systemctl","cat",unit],"GATEWAY_UNIT")
    scripts=[]
    for value in sorted(set(re.findall(r"/[A-Za-z0-9_./-]+\.(?:py|sh|php|js)",start))):
        p=pathlib.Path(value)
        if p.resolve()!=p or not p.is_file():continue
        if not any(p.is_relative_to(pathlib.Path(x)) for x in ("/etc/bambodia","/usr/local/bin","/usr/local/sbin","/opt","/www/wwwroot/bambodia-staging-qa")):continue
        b,_=dep.read(p);scripts.append({"path_id":sha(str(p).encode())[:12],"sha256":sha(b),"indicators":source_indicators(b.decode("utf-8","replace"))})
    app={}
    for rel in ("config/logging.php","bootstrap/app.php","app/Http/Controllers/Dashboard/McpSocialApprovalController.php","app/Support/Mcp/SocialMediaScheduleApproval.php","app/Http/Controllers/Api/BambodiaMcpController.php"):
        b,_=dep.read(SITE/rel);app[rel]={"sha256":sha(b),"indicators":source_indicators(b.decode("utf-8","replace"))}
    # Configuration-only evidence cannot prove include inheritance, runtime gateway behavior,
    # external proxy/observability settings or absence of sensitive material in live logs.
    return {"nginx_config_sha256":sha(data),"nginx":nr,"fpm_pool_audit_sha256":sha(pool+perr),
            "fpm":fr,"gateway_unit_sha256":sha(unit_text),"gateway_exec_sha256":sha(start.encode()),
            "gateway_sources":scripts,"app_sources":app,
            "decision":"REVIEW_REQUIRED","limitations":["NGINX_INCLUDE_AND_LOCATION_INHERITANCE","GATEWAY_RUNTIME_LOG_BEHAVIOR","APPLICATION_EXCEPTION_CONTEXT","EXTERNAL_PROXY_OR_OBSERVABILITY","NO_LIVE_LOG_CONTENT_READ"]}
DOTENV_PHP=r'''
try{
require 'vendor/autoload.php';
$data=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$old=\Dotenv\Dotenv::parse(base64_decode($data['original'],true));
$keys=$data['keys'];
$nonFlag=fn($x)=>array_diff_key($x,array_flip($keys));
$on=fn($v)=>in_array(strtolower((string)$v),['true','(true)'],true);
foreach($data['stages'] as $item){
    $parsed=\Dotenv\Dotenv::parse(base64_decode($item['content'],true));
    if($nonFlag($parsed)!==$nonFlag($old))exit(31);
    foreach($keys as $key)
        if($on($parsed[$key]??'false')!==in_array($key,$item['enabled'],true))exit(32);
}
echo json_encode(['native_manager'=>$on($old['SOCIAL_MEDIA_MANAGER_ENABLED']??'false'),
    'native_live'=>$on($old['SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED']??'false'),
    'native_scheduled'=>$on($old['SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED']??'false'),
    'dotenv_debug'=>$on($old['APP_DEBUG']??'false')],JSON_THROW_ON_ERROR);
}catch(\Throwable $e){exit(33);}
'''
def check_dotenv(dep,raw,stages):
    args={"original":base64.b64encode(raw).decode(),"keys":KEYS,"stages":[]}
    for st in stages:
        enabled=[k.removeprefix("MCP_SOCIAL_").removesuffix("_ENABLED") for k in st["enabled_flags"]]
        args["stages"].append({"content":base64.b64encode(stage_bytes(raw,enabled)).decode(),"enabled":st["enabled_flags"]})
    p=subprocess.run(["runuser","-u","bambodia-invoice","--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",dep.PHP,"-d","display_errors=0","-d","log_errors=0","-r",DOTENV_PHP],cwd=SITE,input=canon(args),stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30)
    need(p.returncode==0,"DOTENV_SEMANTIC_VALIDATION_RC_"+str(p.returncode))
    return json.loads(p.stdout)
def load_dep(path):
    data=path.read_bytes();need(blob(data)==DEPLOY_BLOB,"DEPLOY_HELPER_DRIFT")
    mod=types.ModuleType("pinned_deployment_helpers")
    exec(compile(data,str(path),"exec"),mod.__dict__)
    return mod
def verify_installed(dep,report):
    dep.manifest()
    for rel,h in dep.FILES.items():need(blob(dep.read(SITE/rel)[0])==h,"INSTALLED_FILE_DRIFT:"+rel)
    for rel,h in report["fingerprints"].items():
        if rel in dep.FILES:continue
        if rel==".env" or rel.startswith(("config/","routes/","app/Support/Mcp/","app/Http/Middleware/","app/Providers/")) or rel in ("bootstrap/app.php","bootstrap/providers.php"):
            need(sha(dep.read(SITE/rel)[0])==h,"PROTECTED_SOURCE_DRIFT:"+rel)
    for item in report["runtime"]["sources"].values():
        if item["path"] not in dep.FILES:need(sha(dep.read(SITE/item["path"])[0])==item["sha256"],"AUTH_SOURCE_DRIFT:"+item["path"])
    for p in (SITE/"bootstrap/cache").glob("*.php"):
        need(p.name!="config.php" and not p.name.startswith("routes-"),"CACHED_CONFIG_OR_ROUTES_REQUIRE_REVIEW")
    need(RECOVERY.resolve()==RECOVERY and RECOVERY.stat().st_uid==0 and stat.S_IMODE(RECOVERY.stat().st_mode)==0o700,"RECOVERY_DIRECTORY_DRIFT")
    need(sha(dep.read(RECOVERY/"manifest.json")[0])==dep.MANIFEST_SHA,"RECOVERY_MANIFEST_DRIFT")
    for i,rel in enumerate(dep.REPLACE):need(blob(dep.read(RECOVERY/("original-"+str(i)+".php"))[0])==dep.REPLACE[rel],"RECOVERY_ORIGINAL_DRIFT")
    b=dep.read(RECOVERY/"post-verification.json")[0];post=json.loads(b)
    need(len(post["tables"])==3 and all(row["exists"] is True and row["ledger_rows"]==1 and row["count"]==0 for row in post["tables"].values()),"ACCEPTED_SCHEMA_EVIDENCE_DRIFT")
    return sha(b)
def main():
    need(os.geteuid()==0 and len(sys.argv)==2,"ROOT_AND_PINNED_HELPER_REQUIRED")
    os.umask(0o077);dep=load_dep(pathlib.Path(sys.argv[1]))
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        raw,st=dep.read(dep.REPORT)
        need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(raw)==dep.REPORT_SHA,"SEALED_REPORT_DRIFT")
        report=json.loads(raw);evidence=verify_installed(dep,report)
        pid=dep.runtime()
        env,meta=dep.read(SITE/".env")
        need(sha(env)==report["fingerprints"][".env"],"DOTENV_DRIFT")
        need(not os.listxattr(SITE/".env",follow_symlinks=False),"DOTENV_XATTR_REVIEW")
        stages=plan(env);native=check_dotenv(dep,env,stages)
        print("INSTALLED_RELEASE_AND_RECOVERY=16/16_PASS",flush=True)
        print("FIVE_STAGE_DOTENV_SEMANTICS=PASS",flush=True)
        print("DOTENV_NATIVE_MANAGER="+("ON" if native["native_manager"] else "OFF"))
        print("DOTENV_NATIVE_LIVE="+("ON" if native["native_live"] else "OFF"))
        print("DOTENV_NATIVE_SCHEDULED="+("ON" if native["native_scheduled"] else "OFF"))
        print("DOTENV_APP_DEBUG="+("ON" if native["dotenv_debug"] else "OFF"))
        logging=audit(dep)
        need(verify_installed(dep,report)==evidence and int(dep.prop(dep.SERVICES[0],"MainPID"))==pid,"PREPARATION_CONCURRENT_DRIFT")
        root=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3-preparation-",dir="/var/backups"))
        dep.private_save(root,"env.original",env)
        need(sha(dep.read(root/"env.original")[0])==sha(env),"ROLLBACK_BACKUP_DRIFT")
        record={"status":"PREPARATION_ONLY","activation_authorized":False,"candidate":dep.CANDIDATE,
                "manifest_sha256":dep.MANIFEST_SHA,"installed_schema_evidence_sha256":evidence,
                "baseline_env_sha256":sha(env),"env_metadata":{"uid":meta.st_uid,"gid":meta.st_gid,"mode":stat.S_IMODE(meta.st_mode)},
                "stages":stages,"dotenv_native":native,"logging":logging,
                "rollback":"Compare exact current stage hash, restore preceding stage bytes derived from env.original, preserve original uid/gid/mode. Never roll back tables or cancel existing jobs."}
        b=canon(record)+b"\n";dep.private_save(root,"preparation.json",b)
        dep.fsync_dir(root);dep.fsync_dir(root.parent)
        print("ROLLBACK_ENV_BACKUP=PASS")
        for stage in stages:print("STAGE_"+stage["stage"]+"_EXPECTED_TOOLS="+str(stage["expected_write_grant_tools"]))
        # Output bounded diagnostic categories, not log contents or raw directives.
        for fmt,risks in sorted(logging["nginx"]["formats"].items()):print("NGINX_LOG_FORMAT="+fmt+" RISK="+(",".join(risks) or "NO_LISTED_RISK"))
        for row in logging["nginx"]["directives"][:100]:
            print("NGINX_LOG_DIRECTIVE="+json.dumps(row,separators=(",",":")))
        print("NGINX_DIRECTIVES_TOTAL="+str(len(logging["nginx"]["directives"])))
        print("FPM_LOGGING="+json.dumps(logging["fpm"],separators=(",",":")))
        print("GATEWAY_SOURCE_CANDIDATES="+str(len(logging["gateway_sources"])))
        for item in logging["gateway_sources"]:print("GATEWAY_SOURCE_INDICATORS="+json.dumps(item,separators=(",",":")))
        print("LOGGING_PROTECTION=REVIEW_REQUIRED")
        print("PREPARATION="+str(root));print("PREPARATION_SHA256="+sha(b))
        print("ACTIVATION_PLAN_PREPARED=PASS; ACTIVATION_AUTHORIZED=NO")
        print("NO_LIVE_FILE_CHANGES; NO_DB_OR_PROVIDER_REQUESTS; NO_ACTIVATION; NO_MIGRATION; NO_REDEPLOY")
if __name__=="__main__":main()
