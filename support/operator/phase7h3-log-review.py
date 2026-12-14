#!/usr/bin/env python3
"""Read-only focused log routing inventory; no config edits, requests or log contents."""
import os,sys,re,json,pathlib,hashlib,stat,types,subprocess,fcntl,fnmatch,tempfile
ROOT=pathlib.Path("/var/backups/bambodia-phase7h3-preparation-oui0vtdo")
SEAL="e3cf8a413be7dbe4b2f938d80b4b2686d578e093b76de60ad83c6e5add9ef7f3"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
CASES={"mcp":"/mcp","mcp_query":"/mcp?fixture=marker","approval":"/dashboard/social-media/mcp-approval","review":"/dashboard/social-media/mcp-approval/review","approve":"/dashboard/social-media/mcp-approval/approve","approval_query":"/dashboard/social-media/mcp-approval?fixture=marker","ordinary":"/dashboard/social-media","home":"/"}
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(data):return hashlib.sha256(data).hexdigest()
def blob(data):return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def load(path,expected):
    b=pathlib.Path(path).read_bytes();need(blob(b)==expected,"HELPER_FINGERPRINT")
    mod=types.ModuleType("pinned_helper");exec(compile(b,path,"exec"),mod.__dict__);return mod
def unquote(x):
    return x[1:-1] if len(x)>=2 and x[0] in "\"'" and x[-1]==x[0] else x
def parse_stop(file,line,reason):
    print("NGINX_PARSE_DIAGNOSTIC=FILE_ID="+sha(file.encode())[:12]+" LINE="+str(line)+" REASON="+reason,flush=True)
    raise SystemExit("STOP=NGINX_BLOCK_PARSE_REVIEW")
def lua_block(head):
    return re.fullmatch(r"(?:[a-z_]+_by_lua_block|set_by_lua_block|ssl_client_hello_by_lua_block)",head or "") is not None
def lua_end(source,start,file,line):
    """Scan opaque Lua body, tracking tables, short strings and long brackets.
    No execution or semantic claims. An incomplete block stops the inventory.
    """
    i=start;depth=1;n=len(source)
    while i<n:
        ch=source[i]
        if source.startswith("--",i):
            m=re.match(r"\[(=*)\[",source[i+2:])
            if not m:
                j=source.find("\n",i+2);i=n if j<0 else j;continue
            close="]"+m.group(1)+"]"
            j=source.find(close,i+2+len(m.group()))
            if j<0:parse_stop(file,line,"LUA_UNTERMINATED_LONG_COMMENT")
            end=j+len(close);line+=source.count("\n",i,end);i=end;continue
        if ch in "\"'":
            quote=ch;i+=1
            while i<n and source[i]!=quote:
                if source[i]=="\\":
                    if i+1>=n:parse_stop(file,line,"LUA_TRAILING_ESCAPE")
                    line+=source[i+1]=="\n";i+=2
                else:
                    line+=source[i]=="\n";i+=1
            if i>=n:parse_stop(file,line,"LUA_UNTERMINATED_STRING")
            i+=1;continue
        if ch=="[":
            m=re.match(r"\[(=*)\[",source[i:])
            if m:
                close="]"+m.group(1)+"]";j=source.find(close,i+len(m.group()))
                if j<0:parse_stop(file,line,"LUA_UNTERMINATED_LONG_STRING")
                end=j+len(close);line+=source.count("\n",i,end);i=end;continue
        if ch=="{":depth+=1
        elif ch=="}":
            depth-=1
            if depth==0:return i,line
        line+=ch=="\n";i+=1
    parse_stop(file,line,"LUA_UNCLOSED_BLOCK")
def lua_indicators(body):
    # These are conservative text indicators, not a Lua semantic security analysis.
    return {"sha256":sha(body.encode()),
            "logging_indicator":bool(re.search(r"\bngx\s*\.\s*log\b|\b(?:print|io\.write)\s*\(",body)),
            "request_body_indicator":bool(re.search(r"\b(?:get_body_data|get_body_file|read_body|request_body)\b",body)),
            "header_or_variable_indicator":bool(re.search(r"\b(?:get_headers|set_header|ngx\s*\.\s*var|authorization|cookie)\b",body,re.I)),
            "external_call_indicator":bool(re.search(r"\b(?:ngx\s*\.\s*(?:socket|location)|resty\s*\.\s*http|require|dofile|loadfile)\b",body)),
            "routing_indicator":bool(re.search(r"\bngx\s*\.\s*(?:exit|exec|redirect|location|req)\b",body)),
            "review":"REQUIRED"}
def lex(source,file):
    """Typed tokens preserve variable braces and quoted/escaped delimiters."""
    i=0;line=1;n=len(source);head=None
    while i<n:
        ch=source[i]
        if ch.isspace():
            line+=ch=="\n";i+=1;continue
        if ch=="#":
            j=source.find("\n",i);i=n if j<0 else j;continue
        if ch in ";{}":
            if ch=="{" and lua_block(head):
                yield "{","{",line
                end,end_line=lua_end(source,i+1,file,line)
                yield "lua",source[i+1:end],line
                yield "}","}",end_line
                i=end+1;line=end_line;head=None;continue
            yield ch,ch,line;i+=1;head=None;continue
        at=line;buf=[];quote=None
        while i<n:
            ch=source[i]
            if ch=="\\":
                if i+1>=n:parse_stop(file,line,"TRAILING_ESCAPE")
                nxt=source[i+1];buf.extend((ch,nxt));line+=nxt=="\n";i+=2;continue
            if quote is not None:
                if ch==quote:quote=None
                else:buf.append(ch);line+=ch=="\n"
                i+=1;continue
            if ch in "\"'" and not buf:
                quote=ch;i+=1;continue
            if ch=="$" and i+1<n and source[i+1]=="{":
                m=re.match(r"\$\{[A-Za-z0-9_]+\}",source[i:])
                if not m:parse_stop(file,line,"VARIABLE_EXPRESSION_REVIEW")
                buf.append(m.group());i+=len(m.group());continue
            if ch.isspace() or ch in ";{":break
            buf.append(ch);i+=1
        if quote is not None:parse_stop(file,line,"UNTERMINATED_QUOTE")
        word="".join(buf)
        if head is None:head=word
        yield "word",word,at
def parse(prep,text):
    parts=re.split(r"(?m)^# configuration file ([^\n]+):[ \t]*\r?$",text)
    need(len(parts)>=3 and len(parts)%2==1,"NGINX_DUMP_SECTION_FORMAT")
    files={}
    for file,source in zip(parts[1::2],parts[2::2]):
        source=source.removeprefix("\r\n").removeprefix("\n")
        roots=[];stack=[roots];pending=[];last=1
        for kind,tok,line in lex(source,file):
            last=line
            if kind=="{":
                if not pending:parse_stop(file,line,"BLOCK_WITHOUT_DIRECTIVE")
                node={"args":[v for v,_ in pending],"file":file,"line":pending[0][1],"children":[]}
                stack[-1].append(node);stack.append(node["children"]);pending=[]
            elif kind=="}":
                if len(stack)<=1:parse_stop(file,line,"UNEXPECTED_CLOSE")
                if pending:parse_stop(file,line,"UNTERMINATED_DIRECTIVE")
                stack.pop()
            elif kind==";":
                if pending:stack[-1].append({"args":[v for v,_ in pending],"file":file,"line":pending[0][1],"children":None})
                pending=[]
            elif kind=="lua":
                if len(stack)<=1 or pending:parse_stop(file,line,"LUA_BLOCK_CONTEXT")
                stack[-1].append({"args":["embedded_lua_review"],"file":file,"line":line,"children":None,"indicators":lua_indicators(tok)})
            else:pending.append((tok,line))
        if len(stack)!=1:parse_stop(file,last,"UNCLOSED_BLOCK")
        if pending:parse_stop(file,pending[0][1],"TRAILING_DIRECTIVE")
        files[file]=roots
    return files
def flatten(files,root,nodes,chain=()):
    for n in nodes:
        args=n["args"]
        if args and args[0]=="include" and len(args)==2 and n["children"] is None:
            pat=args[1];pat=pat if pat.startswith("/") else str(pathlib.Path(root).parent/pat)
            matches=sorted(k for k in files if fnmatch.fnmatchcase(k,pat))
            # Includes of non-config data may not be represented. Never claim complete resolution.
            if not matches:
                yield {"args":["unresolved_include"],"file":n["file"],"line":n["line"],"children":None}
            for f in matches:
                need(f not in chain,"NGINX_INCLUDE_CYCLE")
                yield from flatten(files,root,files[f],chain+(f,))
        else:
            yield {**n,"children":None if n["children"] is None else list(flatten(files,root,n["children"],chain))}
def all_nodes(nodes):
    for n in nodes:
        yield n
        if n["children"] is not None:yield from all_nodes(n["children"])
def ident(n):return {"file_id":sha(n["file"].encode())[:12],"line":n["line"]}
def variable(x):return x if re.fullmatch(r"\$[A-Za-z_][A-Za-z0-9_]{0,90}",x) else "UNRESOLVED"
def evaluate(maps,var,uri,chain=()):
    if var=="$request_uri":return uri
    if var=="$uri":return uri.split("?",1)[0]
    if var in ("$host","$http_host","$server_name"):return "bambodia.com"
    if var in chain or var not in maps:return None
    node=maps[var];source=node["args"][1]
    val=evaluate(maps,source,uri,chain+(var,))
    if val is None:return None
    exact=[];regex=[];default=None
    for row in node["children"]:
        a=row["args"]
        if row["children"] is not None or len(a)!=2:return None
        key,result=a
        if result.startswith("$"):
            result=evaluate(maps,result,uri,chain+(var,))
        if result not in ("0","1"):return None
        if key=="default":default=result
        elif key.startswith("~"):regex.append((key,result))
        elif "*" in key or key.startswith("."):return None
        else:exact.append((key,result))
    for key,result in exact:
        if key.casefold()==val.casefold():return result
    for key,result in regex:
        pat=key[2:] if key.startswith("~*") else key[1:]
        # Conservative Python/PCRE common subset only. Unknown constructs require manual review.
        if len(pat)>400 or "(?" in pat or "\\" in pat.replace(r"\?","").replace(r"\.","").replace(r"\/",""):return None
        try:
            if re.search(pat,val,re.I if key.startswith("~*") else 0):return result
        except re.error:return None
    return default
def summarize(prep,raw):
    files=parse(prep,raw);root=next(iter(files))
    tree=list(flatten(files,root,files[root],(root,)))
    nodes=list(all_nodes(tree))
    maps={};duplicate=set()
    for n in nodes:
        a=n["args"]
        if len(a)==3 and a[0]=="map" and n["children"] is not None:
            if a[2] in maps:duplicate.add(a[2])
            maps[a[2]]=n
    for v in duplicate:maps.pop(v,None)
    servers=[]
    # Only exact server names, not unrelated vhosts; include-expanded tree.
    for n in nodes:
        if n["args"]!=["server"] or n["children"] is None:continue
        names=[v for child in n["children"] if child["args"] and child["args"][0]=="server_name" for v in child["args"][1:]]
        if "bambodia.com" in names or "www.bambodia.com" in names:servers.append(n)
    result=[];conditions=set()
    def walk(n,scope):
        for child in n["children"] or []:
            a=child["args"]
            if not a:continue
            if a[0]=="location":
                label="APPROVAL" if any("mcp-approval" in x for x in a[1:]) else "MCP" if any(re.search(r"(?:^|/)mcp(?:/|$|\$)",x) for x in a[1:]) else "GENERAL_LOCATION"
                walk(child,scope+"/"+label);continue
            if a[0] in ("access_log","error_log"):
                row={**ident(child),"scope":scope,"kind":a[0]}
                if a[0]=="access_log":
                    row["off"]=a[1:]==["off"]
                    row["format"]=a[2] if len(a)>2 and re.fullmatch(r"[A-Za-z0-9_-]{1,64}",a[2]) else "combined"
                    cond=[variable(x[3:]) for x in a[1:] if x.startswith("if=")]
                    row["conditions"]=cond;conditions.update(cond)
                else:row["debug"]="debug" in a[1:]
                result.append(row)
            elif a[0]=="embedded_lua_review":
                result.append({**ident(child),"scope":scope,"kind":"EMBEDDED_LUA_REVIEW","indicators":child["indicators"]})
            elif a[0].endswith("_by_lua_file") or a[0].endswith("_by_lua") or a[0] in ("lua_need_request_body","js_access","js_content","js_set"):
                result.append({**ident(child),"scope":scope,"kind":"SCRIPT_DIRECTIVE_REVIEW"})
            elif a[0] in ("unresolved_include","rewrite","try_files","error_page","proxy_pass","fastcgi_pass","auth_request","mirror","log_subrequest"):
                result.append({**ident(child),"scope":scope,"kind":a[0]})
            if child["children"] is not None:walk(child,scope+"/NESTED")
    for i,n in enumerate(servers,1):walk(n,"SERVER_"+str(i))
    # Record http-level access/error directives separately for inheritance review.
    for n in nodes:
        if n["args"]==["http"]:
            for child in n["children"] or []:
                a=child["args"]
                if a and a[0] in ("access_log","error_log"):
                    walk({"children":[child]},"HTTP_PARENT")
    outcomes=[]
    for v in sorted(conditions):
        n=maps.get(v)
        outcomes.append({"condition":v,"map_source":variable(n["args"][1]) if n else "UNRESOLVED",
                         "map_location":ident(n) if n else None,
                         "synthetic_cases":{k:evaluate(maps,v,u) for k,u in CASES.items()}})
    embedded=[{**ident(n),"indicators":n["indicators"]} for n in nodes if n["args"]==["embedded_lua_review"]]
    return {"exact_vhosts":len(servers),"directives":result,"conditions":outcomes,"embedded_lua_inventory":embedded,
            "unresolved_includes":sum(n["args"]==["unresolved_include"] for n in nodes),
            "interpretation":"STATIC_CANDIDATES_ONLY_NOT_EFFECTIVE_ROUTE_PROOF"}
def gateway(dep,prep):
    unit=dep.SERVICES[1];pid=int(dep.prop(unit,"MainPID"));need(pid>1,"GATEWAY_PID")
    exe=pathlib.Path(os.readlink("/proc/"+str(pid)+"/exe"))
    cwd=pathlib.Path(os.readlink("/proc/"+str(pid)+"/cwd"))
    args=pathlib.Path("/proc",str(pid),"cmdline").read_bytes().split(b"\0")
    scripts=[];seen=set()
    for arg in args:
        try:s=arg.decode()
        except UnicodeDecodeError:continue
        if not re.fullmatch(r"[A-Za-z0-9_./-]{1,400}",s) or s.startswith("-"):continue
        p=pathlib.Path(s);p=(p if p.is_absolute() else cwd/p).resolve()
        if p in seen or p==exe or not p.is_file():continue
        seen.add(p)
        if not any(p.is_relative_to(pathlib.Path(x)) for x in ("/etc/bambodia","/usr/local/bin","/usr/local/sbin","/opt",str(dep.SITE),"/srv")):continue
        try:
            b,st=dep.read(p)
            if len(b)>1_000_000 or b"\0" in b or not (b.startswith(b"#!") or p.suffix in (".py",".php",".js",".sh")):continue
            scripts.append({"path_id":sha(str(p).encode())[:12],"sha256":sha(b),"indicators":prep.source_indicators(b.decode("utf-8","replace"))})
        except (OSError,SystemExit):continue
    return {"runtime_executable_kind":"INTERPRETER" if re.search(r"python|php|node|bash|sh$",exe.name,re.I) else "BINARY_OR_OTHER",
            "cmdline_sha256":sha(b"\0".join(args)),"source_candidates":scripts,
            "runtime_behavior":"REVIEW_REQUIRED","stdout_destination":dep.prop(unit,"StandardOutput") in ("journal","journal-or-kmsg","inherit"),
            "stderr_destination":dep.prop(unit,"StandardError") in ("journal","journal-or-kmsg","inherit")}
def main():
    need(os.geteuid()==0 and len(sys.argv)==3,"ROOT_AND_TWO_HELPERS_REQUIRED")
    os.umask(0o077);prep=load(sys.argv[1],PREP_BLOB);dep=load(sys.argv[2],DEPLOY_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        st=ROOT.lstat();need(ROOT.resolve()==ROOT and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o700,"PREPARATION_ROOT")
        raw,st=dep.read(ROOT/"preparation.json");need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(raw)==SEAL,"PREPARATION_SEAL")
        record=json.loads(raw);need(record["status"]=="PREPARATION_ONLY" and record["activation_authorized"] is False,"PREPARATION_CONTEXT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"]==sha(dep.read(ROOT/"env.original")[0]),"BASELINE_ENV_DRIFT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        report=json.loads(inv);need(prep.verify_installed(dep,report)==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        data,err=dep.run([nginx,"-T"],"NGINX_FOCUSED_REVIEW")
        need(sha(data)==record["logging"]["nginx_config_sha256"],"NGINX_CONFIG_DRIFT")
        out=summarize(prep,data.decode("utf-8","replace"))
        gw=gateway(dep,prep)
        again,_=dep.run([nginx,"-T"],"NGINX_RECHECK");need(again==data,"CONCURRENT_NGINX_DRIFT")
        need(sha(dep.read(dep.SITE/".env")[0])==record["baseline_env_sha256"],"CONCURRENT_ENV_DRIFT")
        result={"preparation_sha256":SEAL,"nginx_config_sha256":sha(data),"routing":out,"gateway":gw,
                "decision":"REVIEW_REQUIRED","no_live_http":True,"no_log_contents":True}
        directory=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3-log-review-",dir="/var/backups"))
        b=prep.canon(result)+b"\n";dep.private_save(directory,"review.json",b);dep.fsync_dir(directory)
        print("SEALED_PREPARATION_AND_INSTALLED_FILES=PASS")
        print("EXACT_BAMBODIA_VHOSTS="+str(out["exact_vhosts"]))
        print("NGINX_UNRESOLVED_INCLUDES="+str(out["unresolved_includes"]))
        for row in out["directives"]:print("ROUTING_LOG_DIRECTIVE="+json.dumps(row,separators=(",",":")))
        for row in out["conditions"]:print("CONDITIONAL_MAP="+json.dumps(row,separators=(",",":")))
        print("EMBEDDED_LUA_BLOCKS="+str(len(out["embedded_lua_inventory"])))
        for row in out["embedded_lua_inventory"]:print("EMBEDDED_LUA_INDICATORS="+json.dumps(row,separators=(",",":")))
        print("GATEWAY_REVIEW="+json.dumps(gw,separators=(",",":")))
        print("LOGGING_PROTECTION=REVIEW_REQUIRED")
        print("REVIEW="+str(directory));print("REVIEW_SHA256="+sha(b))
        print("NO_LIVE_FILE_CHANGES; NO_HTTP; NO_LOG_CONTENTS; NO_ACTIVATION")
if __name__=="__main__":main()
