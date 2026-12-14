#!/usr/bin/env python3
"""Phase 7G.3 source-only review. No Laravel bootstrap, database or HTTP access."""
import hashlib,json,os,pathlib,stat,subprocess,sys
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
REPORT=pathlib.Path("/var/tmp/bambodia-phase7g2-6nink7jh.json")
REPORT_SHA="a6ab8b8946f0d2df83a36bd8be42629e7b9c6377cb980d377e9c587b17cf87df"
REGISTRY_SHA="e0bfff70316cef32707a47a1f6ac6f196d538fa765fd1e2c19291e9243e4158a"
SOURCES={
 "app/Http/Middleware/AuthenticateMcpToken.php":"c731855e282fa2768a5e7f63b7ef2647732ee4d3c3306d56752f0bbd1fae0798",
 "app/Http/Middleware/EnsureActiveAccount.php":"3fd404726781bebf06b449adef086a8d243639f51a0e5b90ff699fc83dbbe124",
 "app/Http/Middleware/EnsureMcpOAuthConsentAdmin.php":"79fa03188a876bc0b1016e2e87881473feee2ef4c0013c2b9be377aab9431227",
 "app/Http/Middleware/RequireMcpOAuthResource.php":"b4c5cad253dc3026bc54a2607846cd729e2dcf8b307b02c17f07eb260a71654d",
 "app/Support/Mcp/McpAccessGrant.php":"4545540b59bd1cd5c31c416462448cfd40a063d55c26acd653deb1cd89de3647",
 "app/Support/Mcp/McpResource.php":"0d1e2c087c6bc4686086a578c6b6b6accaf7cb765bc08ed4647e0ce0e9ea3310",
}
LEXER=r'''
$allowed=[
'mcp:use','mcp.read','mcp.write','bambodia_api_owner','bambodia_api_token',
'mcp.production_enabled','mcp.production_writes_enabled','mcp_operational_read.enabled',
'super_admin','admin','active','suspended','revoked','expired','authorization','Authorization',
'Bearer','bearer','access_token','token_hash','client_id','user_id','owner_id','scopes','scope',
'revoked_at','expires_at','account_status','role','resource','audience','issuer','iss','aud','sub',
'GET','POST','tools/list','tools/call','method','params','name','arguments','sha256',
'Cache-Control','no-store','WWW-Authenticate','invalid_token','insufficient_scope',
'https://bambodia.com','https://bambodia.com/mcp','/mcp','mcp','true','false','read','write',
'jsonrpc','2.0','id','error','code','message','result'
];
$source=stream_get_contents(STDIN);
$tokens=token_get_all($source,TOKEN_PARSE);
foreach($tokens as $t){
    if(is_string($t)){echo $t;continue;}
    [$id,$v]=$t;
    if(in_array($id,[T_COMMENT,T_DOC_COMMENT],true)){
        echo '/* comment omitted */'.str_repeat("\n",substr_count($v,"\n"));
    }elseif($id===T_CONSTANT_ENCAPSED_STRING){
        $plain=substr($v,1,-1);
        echo in_array($plain,$allowed,true)?$v:"'[REDACTED_LITERAL]'".str_repeat("\n",substr_count($v,"\n"));
    }elseif(in_array($id,[T_ENCAPSED_AND_WHITESPACE,T_INLINE_HTML,T_START_HEREDOC,T_END_HEREDOC],true)){
        echo '[REDACTED_TEXT]'.str_repeat("\n",substr_count($v,"\n"));
    }elseif(in_array($id,[T_LNUMBER,T_DNUMBER],true)&&!preg_match('/^(0|1|2|3|4|5|10|15|30|60|100|200|201|202|400|401|403|404|409|419|422|429|500|503|3600|86400)$/D',$v)){
        echo '[REDACTED_NUMBER]';
    }else echo $v;
}
'''
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def read(p):
    need(p.resolve()==p,"UNSAFE_PATH")
    with os.fdopen(os.open(p,os.O_RDONLY|os.O_NOFOLLOW),"rb") as f:
        st=os.fstat(f.fileno())
        need(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and not st.st_mode&0o022,"UNSAFE_FILE")
        need(st.st_size<=2_000_000,"FILE_TOO_LARGE")
        return f.read()
def redact(data,php):
    p=subprocess.run([php,"-d","display_errors=0","-d","log_errors=0","-r",LEXER],input=data,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=15)
    need(p.returncode==0,"TOKENIZER_FAILED")
    return p.stdout.decode("utf-8")
def main():
    need(os.geteuid()==0,"ROOT_REQUIRED")
    st=REPORT.lstat()
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600,"REPORT_PERMISSIONS")
    raw=read(REPORT)
    need(sha(raw)==REPORT_SHA,"REPORT_FINGERPRINT")
    r=json.loads(raw)
    need(r["registry_count"]==57 and r["ordered_registry_sha256"]==REGISTRY_SHA and
         r["repository_controller_match"] is True and r["historical_route_match"] is True,"REPORT_CONTEXT")
    expected={v["path"]:v["sha256"] for v in r["runtime"]["sources"].values()}
    need(all(expected.get(k)==v for k,v in SOURCES.items()),"REPORT_SOURCE_DRIFT")
    rendered=[]
    for rel,h in SOURCES.items():
        p=SITE/rel
        data=read(p)
        need(sha(data)==h,"SOURCE_DRIFT:"+rel)
        rendered.append((rel,h,redact(data,PHP)))
    for rel,h,_ in rendered:need(sha(read(SITE/rel))==h,"CONCURRENT_SOURCE_DRIFT:"+rel)
    need(sha(read(REPORT))==REPORT_SHA,"CONCURRENT_REPORT_DRIFT")
    print("REPORT_FINGERPRINT=PASS")
    print("AUTH_SOURCE_FINGERPRINTS=6/6_PASS")
    print("STATIC_REDACTED_REVIEW_ONLY=YES")
    for rel,h,source in rendered:
        print("\n=== "+rel+" SHA256="+h+" ===")
        print(source)
    print("\nNO_APPLICATION_BOOTSTRAP; NO_DATABASE_OR_HTTP; NO_SOURCE_CHANGES")
    print("AUTHORIZATION_SEMANTIC_REVIEW=PENDING")
if __name__=="__main__":
    if sys.argv[1:]==["--self-test"]:
        # Synthetic source only; no production access.
        sample=b"<?php /* fixture-secret-comment */ $scope='mcp.read'; $secret='fixture-secret-literal'; $n=918273645; $s=\"fixture-secret-interpolation $scope\";"
        out=redact(sample,"php")
        assert "fixture-secret" not in out and "918273645" not in out and "'mcp.read'" in out
        print("REDACTION_FIXTURE=PASS")
    else:
        need(len(sys.argv)==1,"INVALID_ARGUMENTS")
        main()
