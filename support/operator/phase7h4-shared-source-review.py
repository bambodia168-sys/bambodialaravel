#!/usr/bin/env python3
"""Bounded static shared-source review. No production bootstrap, writes or upload."""
import pathlib,sys,os,hashlib,subprocess,json,re,difflib,types,fcntl
REPO="bambodia168-sys/bambodialaravel"
BASE="08c9530e8e001eeead7ebce53a8b1a6c4c2da99e"
HISTORY="bd8542f633186cdf523966ac11560abdf6c5a36a"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
FILES={
"app/Providers/AppServiceProvider.php":("40120b21988c7d554a4d65231cd26a62707e3046","95ba8d275e6e62ac97f855984740c769483d79ee"),
"bootstrap/app.php":("07e661cb5b51c2522c59fe3fbcfe8054ccbfc0de","14aedbbf00c32635335e173f1ea35685a9a422c4"),
"routes/console.php":("2a4a7abb9c50fb0c9110d68a30f208e9a2c47cd7","7ac28717e0189fb1b7c23f09c649af63733e2c4b"),
"routes/web.php":("fb8cb1ec8dc79d19fd76206915a69f727f7e0f88","5cf334b1e336e056fd6de97870484ecf2c8b036c")}
SAFE=set("mcp mcp.auth mcp:use mcp.write mcp.read auth api web passport super_admin active oauth oauth.authorize auth.oauth.authorize /mcp /oauth/authorize /oauth/token /.well-known/oauth-protected-resource /.well-known/oauth-authorization-server /developer/mcp-connection /developer/oauth-connections developer.mcp.index developer.oauth.index developer.oauth.revoke social-media:publish-due Asia/Phnom_Penh GET POST DELETE true false".split())
LEXER=r'''
$out=[];
foreach(token_get_all(stream_get_contents(STDIN), TOKEN_PARSE) as $t){
    $out[]=is_array($t)?[token_name($t[0]),$t[1]]:['PUNCT',$t];
}
echo json_encode($out,JSON_THROW_ON_ERROR);
'''
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def run(args,data=None):
    p=subprocess.run(args,input=data,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=60)
    need(p.returncode==0,"READ_ONLY_COMMAND_FAILED")
    return p.stdout
def api(path,raw=False):
    return run(["gh","api"]+(["-H","Accept: application/vnd.github.raw+json"] if raw else [])+["repos/"+REPO+"/"+path])
def tree(ref):
    c=json.loads(api("git/commits/"+ref));need(c["sha"]==ref,"COMMIT_PIN")
    t=json.loads(api("git/trees/"+c["tree"]["sha"]+"?recursive=1"))
    need(t["sha"]==c["tree"]["sha"] and t["truncated"] is False,"INCOMPLETE_TREE")
    return {v["path"]:v["sha"] for v in t["tree"] if v["type"]=="blob" and v["mode"] in ("100644","100755")}
def tokens(dep,raw):
    return json.loads(run([dep.PHP,"-d","display_errors=0","-d","log_errors=0","-r",LEXER],raw))
def redact(ts,public,labels):
    out=[]
    def opaque(kind,value):
        k=(kind,value)
        if k not in labels:labels[k]=len(labels)+1
        return "["+kind+"_"+str(labels[k])+"]"+"\n"*value.count("\n")
    for kind,value in ts:
        if kind in ("T_COMMENT","T_DOC_COMMENT"):out.append(" "+"\n"*value.count("\n"))
        elif kind=="T_WHITESPACE":out.append(value if re.fullmatch(r"[ \t\r\n]*",value) else opaque("SPACE",value))
        elif kind=="T_CONSTANT_ENCAPSED_STRING":
            out.append(value if value in {"'"+s+"'" for s in SAFE}|{'"'+s+'"' for s in SAFE} else opaque("LITERAL",value))
        elif kind in ("T_ENCAPSED_AND_WHITESPACE","T_INLINE_HTML","T_START_HEREDOC","T_END_HEREDOC","T_LNUMBER","T_DNUMBER"):
            out.append(opaque("VALUE",value))
        elif kind in ("T_STRING","T_VARIABLE","T_NAME_FULLY_QUALIFIED","T_NAME_QUALIFIED","T_NAME_RELATIVE","T_STRING_VARNAME"):
            out.append(value if (kind,value) in public and re.fullmatch(r"[A-Za-z_$\\][A-Za-z0-9_$\\]{0,180}",value) else opaque("IDENTIFIER",value))
        elif kind=="PUNCT":
            out.append(value if len(value)==1 and value in "(){}[];:,.?+-*/%&|^~!<>=\\$@\"'" else opaque("TOKEN",value))
        elif kind=="T_OPEN_TAG":out.append("<?php\n" if "\n" in value else "<?php ")
        elif kind=="T_CLOSE_TAG":out.append("?>")
        elif (kind,value) in public and re.fullmatch(r"[A-Za-z_]{1,32}|[?:+\-*/%&|^~!<>=.]{1,4}",value):out.append(value)
        else:out.append(opaque("TOKEN",value))
    return "".join(out).splitlines()
def dependency(p):
    if p in ("composer.json","composer.lock","app/Models/User.php","config/passport.php","config/mcp.php"):return True
    if not re.fullmatch(r"(?:app/Http/Controllers|resources/views|database/migrations|app/Console/Commands)/[A-Za-z0-9_./-]+\.php",p):return False
    return ".." not in pathlib.PurePosixPath(p).parts and bool(re.search(r"oauth|passport|mcp",p,re.I))
def main():
    need(os.geteuid()==0 and len(sys.argv)==2,"ROOT_AND_PINNED_HELPER_REQUIRED")
    b=pathlib.Path(sys.argv[1]).read_bytes();need(blob(b)==DEPLOY_BLOB,"HELPER_FINGERPRINT")
    dep=types.ModuleType("pinned");exec(compile(b,sys.argv[1],"exec"),dep.__dict__)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        current=tree(BASE);historic=tree(HISTORY)
        for path,(expected,prior) in FILES.items():
            live,_=dep.read(dep.SITE/path);need(blob(live)==expected and current.get(path)==prior,"SHARED_SOURCE_DRIFT:"+path)
            old=api("contents/"+path+"?ref="+BASE,True);need(blob(old)==prior,"BASE_SOURCE_PIN")
            earlier=api("contents/"+path+"?ref="+HISTORY,True);need(blob(earlier)==historic.get(path),"HISTORY_SOURCE_PIN")
            before=tokens(dep,old);after=tokens(dep,live);historical=tokens(dep,earlier)
            public={(k,v) for k,v in before+historical};labels={}
            delta=list(difflib.unified_diff(redact(before,public,labels),redact(after,public,labels),"accepted-repository/"+path,"redacted-live/"+path,n=2,lineterm=""))
            print("REDACTED_DIFF_BEGIN="+path)
            print("\n".join(delta[:220]))
            print("REDACTED_DIFF_LINES="+str(len(delta))+"; TRUNCATED="+str(len(delta)>220).lower())
            print("REDACTED_DIFF_END="+path)
        print("SHARED_SOURCE_PINS=4/4_PASS; STATIC_TOKENIZATION=PASS")
        paths=sorted({p for p in set(current)|set(historic) if dependency(p)}|{"composer.json","composer.lock","app/Models/User.php"})
        for p in paths:
            f=dep.SITE/p
            actual=blob(dep.read(f)[0]) if f.exists() else "-"
            if actual!=current.get(p,"-"):
                print("DEPENDENCY="+p+" LIVE="+actual+" REPO="+current.get(p,"-")+" HISTORICAL="+historic.get(p,"-"))
        for tag,raw in (("LIVE",dep.read(dep.SITE/"composer.json")[0]),("REPO",api("contents/composer.json?ref="+BASE,True))):
            version=json.loads(raw).get("require",{}).get("laravel/passport")
            print(tag+"_PASSPORT_REQUIREMENT="+("PRESENT" if isinstance(version,str) and version else "ABSENT"))
        lock_path=dep.SITE/"composer.lock"
        if lock_path.exists():
            versions=[p.get("version") for p in json.loads(dep.read(lock_path)[0]).get("packages",[]) if p.get("name")=="laravel/passport"]
            print("LIVE_PASSPORT_LOCK="+(versions[0] if len(versions)==1 and re.fullmatch(r"v?[0-9]+(?:\.[0-9]+){1,3}",versions[0] or "") else "UNCONFIRMED"))
        print("BOUNDED_DEPENDENCY_PATHS="+str(len(paths)))
        print("REDACTED_STATIC_REVIEW_ONLY; NO_RAW_SOURCE_UPLOAD; NO_ENV_VALUES; NO_DB; NO_PRODUCTION_WRITES; NO_MERGE")
if __name__=="__main__":main()
