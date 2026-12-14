#!/usr/bin/env python3
"""Offline evaluation of the exact four production logging maps using PHP PCRE.
No isolated Nginx startup, live HTTP, log contents, service edits or activation.
"""
import os,sys,json,pathlib,re,stat,subprocess,fcntl,tempfile,hashlib
NATIVE_BLOB="6990b946ca4af8cb5e0efd93b91c135fcabd929e"
REVIEW_BLOB="a670b2976515d6d76c30c809166eaee7e45751bf"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
MAP_NAMES=["$bambodia_smm_callback_referrer","$bambodia_smm_callback_request","$bambodia_smm_log_normal","$bambodia_smm_log_safe"]
PHP_EVAL=r'''
function stop(string $code): never { echo json_encode(["error"=>$code]);exit(70); }
function expand_value(string $s,array $ctx): string {
    $out=preg_replace_callback('/\$(?:\{([A-Za-z_][A-Za-z0-9_]*)\}|([A-Za-z_][A-Za-z0-9_]*))/',function($m)use($ctx){
        $k='$'.($m[1]!==''?$m[1]:($m[2]??''));
        if(!array_key_exists($k,$ctx))stop('UNRESOLVED_EVAL_VARIABLE');
        return $ctx[$k];
    },$s);
    if($out===null)stop('EXPRESSION_EVALUATION');
    return $out;
}
function match_regex(string $key,string $value): bool {
    $icase=str_starts_with($key,'~*');
    $pattern=substr($key,$icase?2:1);
    if($pattern===''||strlen($pattern)>2048)stop('REGEX_LENGTH_REVIEW');
    foreach(['#','~','%','!','@',';','/'] as $d){
        if(!str_contains($pattern,$d)){
            $r=@preg_match($d.$pattern.$d.($icase?'i':''),$value);
            if($r===false)stop('PCRE_MATCH_REVIEW');
            return $r===1;
        }
    }
    stop('REGEX_DELIMITER_REVIEW');
}
try {
    $in=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $result=[];
    foreach($in['cases'] as $case){
        $ctx=['$request_uri'=>$case['uri'],'$http_referer'=>$case['referer']];
        foreach($in['maps'] as $map){
            $value=expand_value($map['source'],$ctx);
            $exact=null;$regex=[];$default='0';
            foreach($map['rows'] as [$key,$val]){
                if($key==='default'){$default=$val;continue;}
                if(str_starts_with($key,'~')){$regex[]=[$key,$val];continue;}
                if(strcasecmp($key,$value)===0)$exact=$val;
            }
            $choice=$exact;
            if($choice===null){
                foreach($regex as [$key,$val])if(match_regex($key,$value)){$choice=$val;break;}
            }
            $out=expand_value($choice??$default,$ctx);
            if($out!=='0'&&$out!=='1')stop('NON_BOOLEAN_MAP_RESULT');
            $ctx[$map['name']]=$out;
        }
        $result[]=['host'=>$case['host'],'case'=>$case['case'],'referrer_case'=>$case['referrer_case'],
          'normal'=>(int)$ctx['$bambodia_smm_log_normal'],'safe'=>(int)$ctx['$bambodia_smm_log_safe'],
          'callback_request'=>(int)$ctx['$bambodia_smm_callback_request'],
          'callback_referrer'=>(int)$ctx['$bambodia_smm_callback_referrer']];
    }
    echo json_encode(['pcre_version'=>PCRE_VERSION,'results'=>$result],JSON_THROW_ON_ERROR);
} catch(Throwable $e){stop('PCRE_EVALUATION_EXCEPTION');}
'''
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def stream_sha256(path):
    # Compatible with Python 3.10; hash the opened executable, not its link text.
    digest=hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda:f.read(1024*1024),b""):
            digest.update(chunk)
    return digest.hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def load(path,expected):
    import types
    b=pathlib.Path(path).read_bytes();need(blob(b)==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned_helper");exec(compile(b,path,"exec"),m.__dict__);return m
def nginx_decode(value):
    # Nginx conf tokenizer decodes only these escapes; regex escapes remain intact.
    conv={'"':'"',"'":"'","\\":"\\","t":"\t","r":"\r","n":"\n"}
    return re.sub(r'\\(["\'\\trn])',lambda m:conv[m.group(1)],value)
def parse_maps(review,raw_maps):
    result=[];seen={"$request_uri","$http_referer"}
    need(len(raw_maps)==4,"EXACT_FOUR_MAPS_REQUIRED")
    for raw in raw_maps:
        parsed=review.parse(None,"# configuration file /synthetic/maps.conf:\n"+raw)
        nodes=parsed["/synthetic/maps.conf"]
        need(len(nodes)==1 and nodes[0]["args"][0]=="map" and len(nodes[0]["args"])==3,"EXACT_SINGLE_MAP_BLOCK")
        node=nodes[0];source,name=map(nginx_decode,node["args"][1:])
        need(name in MAP_NAMES and name not in seen,"MAP_NAME_REVIEW")
        deps={"$"+(a or b) for a,b in re.findall(r"\$(?:\{([A-Za-z_][A-Za-z0-9_]*)\}|([A-Za-z_][A-Za-z0-9_]*))",source)}
        need(bool(deps) and deps<=seen,"UNSUPPORTED_OFFLINE_SOURCE_VARIABLE")
        # Only variable concatenation with simple literal separators; no captures.
        rest=re.sub(r"\$(?:\{[A-Za-z_][A-Za-z0-9_]*\}|[A-Za-z_][A-Za-z0-9_]*)","",source)
        need(re.fullmatch(r"[ \t:|,;._/-]{0,64}",rest) is not None,"SOURCE_LITERAL_REVIEW")
        rows=[];keys=set()
        for child in node["children"]:
            need(child["children"] is None and len(child["args"])==2,"MAP_ROW_REVIEW")
            key,val=map(nginx_decode,child["args"])
            need(key not in ("include","hostnames","volatile") and not key.startswith("\\") and len(key)<=2048,"MAP_KEY_REVIEW")
            # Special host masks and escaped reserved tokens are deliberately unsupported.
            need(key.startswith("~") or ("*" not in key and not key.startswith(".")),"MAP_MASK_REVIEW")
            need(val in ("0","1") or val in seen,"MAP_VALUE_REVIEW")
            identity=key if key.startswith("~") else key.lower()
            need(identity not in keys,"DUPLICATE_MAP_KEY")
            keys.add(identity);rows.append([key,val])
        need(rows and len(rows)<=128,"MAP_ROW_LIMIT")
        result.append({"name":name,"source":source,"rows":rows})
        seen.add(name)
    need(set(MAP_NAMES)<=seen and [x["name"] for x in result][-2:]==MAP_NAMES[-2:],"MAP_ORDER_REVIEW")
    return result
def cases(native):
    items=[]
    for host in ("bambodia.com","www.bambodia.com"):
        for name,method,uri in native.CASES:
            for refname,referer in (("absent",""),("approval","https://"+host+"/dashboard/social-media/mcp-approval?fixture=marker")):
                items.append({"host":host,"case":name,"uri":uri,"referrer_case":refname,"referer":referer})
    return items
def evaluate(php,maps,items):
    # No Laravel bootstrap, no live credentials, no application reads or HTTP.
    p=subprocess.run([php,"-n","-d","display_errors=0","-d","log_errors=0","-d","pcre.jit=0","-d","pcre.backtrack_limit=100000","-d","pcre.recursion_limit=1000","-r",PHP_EVAL],
      input=json.dumps({"maps":maps,"cases":items}).encode(),stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=30,
      env={"PATH":"/usr/bin:/bin","HOME":"/var/tmp"},cwd="/")
    try:out=json.loads(p.stdout)
    except ValueError:raise SystemExit("STOP=OFFLINE_PCRE_RESPONSE") from None
    if p.returncode:
        err=out.get("error","UNKNOWN")
        need(False,"OFFLINE_"+(err if isinstance(err,str) and re.fullmatch(r"[A-Z_]{1,80}",err) else "EVALUATION"))
    need(len(out["results"])==len(items) and all(x["normal"] in (0,1) and x["safe"] in (0,1) for x in out["results"]),"OFFLINE_RESULT_COUNT_OR_TYPE")
    return out
def main():
    need(os.geteuid()==0 and len(sys.argv)==5,"ROOT_AND_FOUR_PINNED_HELPERS")
    os.umask(0o077)
    native=load(sys.argv[1],NATIVE_BLOB);review=load(sys.argv[2],REVIEW_BLOB);dep=load(sys.argv[3],DEPLOY_BLOB);prep=load(sys.argv[4],PREP_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        record=native.sealed(dep,native.PREP,"preparation.json",native.PREP_SHA)
        prior=native.sealed(dep,native.REVIEW,"review.json",native.REVIEW_SHA)
        rehearsal=native.sealed(dep,native.REHEARSAL,"receipt.json",native.REHEARSAL_SHA)
        need(prior["preparation_sha256"]==native.PREP_SHA and rehearsal["preparation_sha256"]==native.PREP_SHA and rehearsal["live_activation"] is False and rehearsal["staged"]==60,"EVIDENCE_CONTEXT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        need(prep.verify_installed(dep,json.loads(inv))==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        env=dep.read(dep.SITE/".env")[0];need(sha(env)==record["baseline_env_sha256"],"BASELINE_ENV_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        data,_=dep.run([nginx,"-T"],"NGINX_MAP_SOURCE")
        need(sha(data)==prior["nginx_config_sha256"]==record["logging"]["nginx_config_sha256"],"NGINX_CONFIG_DRIFT")
        raw_maps=native.extracts(review,data.decode("utf-8","replace"))
        maps=parse_maps(review,raw_maps)
        results=evaluate(dep.PHP,maps,cases(native))
        gateway=dep.SERVICES[1];pid=int(dep.prop(gateway,"MainPID"));need(pid>1,"GATEWAY_PID")
        proc=pathlib.Path("/proc",str(pid));exe=proc/"exe"
        name=pathlib.Path(os.readlink(exe)).name.lower()
        allowed={"nginx","caddy","haproxy","unitd","frankenphp","bambodia-http-gateway","bambodia-gateway","apache2","httpd"}
        kind=name if name in allowed else "OTHER_BINARY"
        exe_sha=stream_sha256(exe)
        cmd= (proc/"cmdline").read_bytes();need(sha(cmd)==prior["gateway"]["cmdline_sha256"],"GATEWAY_CMDLINE_DRIFT")
        again,_=dep.run([nginx,"-T"],"NGINX_MAP_RECHECK")
        need(again==data and dep.read(dep.SITE/".env")[0]==env and int(dep.prop(gateway,"MainPID"))==pid,"CONCURRENT_DRIFT")
        sensitive=[x for x in results["results"] if x["case"] not in ("ordinary","home")]
        uncovered=[{"host":x["host"],"case":x["case"],"referrer_case":x["referrer_case"]} for x in sensitive if x["normal"]!=0 or x["safe"]!=1]
        receipt={"status":"OFFLINE_PCRE_MAP_REVIEW_ONLY","rehearsal_sha256":native.REHEARSAL_SHA,"review_sha256":native.REVIEW_SHA,
          "nginx_config_sha256":sha(data),"map_sha256":[sha(x.encode()) for x in raw_maps],"pcre_version":results["pcre_version"],
          "cases":results["results"],"uncovered":uncovered,"gateway_executable_kind":kind,"gateway_executable_sha256":exe_sha,
          "effective_route_and_gateway_logging":"REVIEW_REQUIRED","live_activation":False}
        dest=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a-offline-map-",dir="/var/backups"))
        b=dep.canonical(receipt)+b"\n";dep.private_save(dest,"receipt.json",b);dep.fsync_dir(dest)
        print("SEALED_REHEARSAL_AND_LOG_REVIEW=PASS")
        print("EXACT_FOUR_MAPS_PARSED=PASS")
        print("OFFLINE_PCRE_CASES="+str(len(results["results"])))
        for row in results["results"]:print("OFFLINE_MAP_CASE="+json.dumps(row,separators=(",",":")))
        print("OFFLINE_SENSITIVE_MAP_COVERAGE="+("REMEDIATION_REQUIRED" if uncovered else "MODEL_PASS_ONLY"))
        print("UNCOVERED_SENSITIVE_CASES="+str(len(uncovered)))
        print("GATEWAY_EXECUTABLE_KIND="+kind)
        print("GATEWAY_EXECUTABLE_SHA256="+exe_sha)
        print("EFFECTIVE_ROUTE_AND_GATEWAY_LOGGING=REVIEW_REQUIRED")
        print("OFFLINE_MAP_REPORT="+str(dest));print("OFFLINE_MAP_REPORT_SHA256="+sha(b))
        print("NO_NGINX_STARTUP; NO_LIVE_HTTP; NO_LIVE_FILE_CHANGES; NO_ACTIVATION")
if __name__=="__main__":main()
