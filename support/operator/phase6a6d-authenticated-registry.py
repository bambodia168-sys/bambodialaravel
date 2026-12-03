#!/usr/bin/python3
"""Only outstanding gate-OFF authenticated tools/list; no activation or install."""
import getpass,hashlib,json,os,pathlib,stat,subprocess,tempfile,sys
os.umask(0o077)
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
P=pathlib.Path("/var/tmp/bambodia-phase6a6-preparation-01jll16o")
READINESS=pathlib.Path("/var/tmp/bambodia-phase6a6a-readiness-osx985d2.json")
READINESS_SHA="f42ec1117a95b0d3a5f8fed53a5a5958bf289b51f29a7ce846b93192890a93fa"
SEAL="f9af23e48a111dce493b1fa9f83dca83eccd0befbca4f635f6dbe12fded9abe8"
ENVHASH="c5228ddf4ad1e07ddf05e4403975b0e5c7372c4ac8a431181ce02f9c27f516bf"
PHP="/www/server/php/85/bin/php"
EXPECTED=["bambodia_accounts_summary","bambodia_analytics","bambodia_categories","bambodia_content_metadata","bambodia_content_summary","bambodia_contract_milestone_create","bambodia_contract_milestone_delete","bambodia_contract_milestone_update","bambodia_contracts_list","bambodia_create_draft","bambodia_delete_draft","bambodia_draft_duplicate","bambodia_draft_media","bambodia_draft_preview","bambodia_draft_validate","bambodia_email_delivery_summary","bambodia_get","bambodia_invoice_document_get","bambodia_invoice_draft_create","bambodia_invoice_draft_discard","bambodia_invoice_draft_update","bambodia_invoice_get","bambodia_invoice_issue","bambodia_invoice_issue_preview","bambodia_invoice_source_preview","bambodia_invoice_void","bambodia_invoices_list","bambodia_invoices_summary","bambodia_license_get","bambodia_licenses_list","bambodia_list","bambodia_manage_site","bambodia_media_metadata","bambodia_media_search","bambodia_milestones_list","bambodia_notifications_summary","bambodia_order_get","bambodia_orders_list","bambodia_orders_summary","bambodia_overview","bambodia_receipt_get","bambodia_review_queue","bambodia_support_summary","bambodia_tracking_comment_create","bambodia_tracking_get","bambodia_tracking_list","bambodia_tracking_task_create","bambodia_tracking_task_update","bambodia_transactions_summary","bambodia_update_draft","bambodia_update_own_profile"]
WRITES=["bambodia_content_metadata","bambodia_contract_milestone_create","bambodia_contract_milestone_delete","bambodia_contract_milestone_update","bambodia_create_draft","bambodia_delete_draft","bambodia_draft_duplicate","bambodia_draft_media","bambodia_invoice_draft_create","bambodia_invoice_draft_discard","bambodia_invoice_draft_update","bambodia_invoice_issue","bambodia_invoice_void","bambodia_manage_site","bambodia_media_metadata","bambodia_tracking_comment_create","bambodia_tracking_task_create","bambodia_tracking_task_update","bambodia_update_draft","bambodia_update_own_profile"]
PHP_CHECK="\ntry {\n    require \"vendor/autoload.php\";\n    $app=require \"bootstrap/app.php\";\n    $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\n    if(!$app->environment('production')||$app->configurationIsCached())exit(40);\n    config(['cache.default'=>'array','session.driver'=>'array','logging.default'=>'stderr']);\n    $db=\\Illuminate\\Support\\Facades\\DB::connection();\n    if($db->getDriverName()!=='mysql')exit(41);\n    $pdo=$db->getPdo();$reader=$db->getReadPdo();\n    foreach($pdo===$reader?[$pdo]:[$pdo,$reader] as $conn){\n        $conn->exec('SET SESSION TRANSACTION READ ONLY');\n        if((int)$conn->query('SELECT @@session.transaction_read_only')->fetchColumn()!==1)exit(42);\n    }\n    // Refuse reconnect rather than silently obtain an unguarded connection.\n    $db->setReconnector(function(){throw new \\RuntimeException('Reconnection disabled for readiness');});\n    if(config('mcp_operational_read.enabled',false)!==false||\n       config('mcp.production_enabled')!==true||\n       config('mcp.production_writes_enabled')!==true||\n       \\App\\Support\\Mcp\\McpResource::issuer()!=='https://bambodia.com')exit(43);\n    if($db->selectOne('SELECT DATABASE() AS db')->db!==$db->getDatabaseName())exit(44);\n    $token=stream_get_contents(STDIN);\n    if(!is_string($token)||$token===''||strlen($token)>16384||preg_match('/[\\x00-\\x20\\x7f]/',$token))exit(45);\n    $req=\\Illuminate\\Http\\Request::create('https://bambodia.com/mcp','POST',[],[],[],[\n       'HTTP_AUTHORIZATION'=>'Bearer '.$token,'CONTENT_TYPE'=>'application/json',\n       'HTTP_ACCEPT'=>'application/json','REMOTE_ADDR'=>'127.0.0.1','HTTPS'=>'on','HTTP_HOST'=>'bambodia.com'],\n       json_encode(['jsonrpc'=>'2.0','id'=>'phase6a6d','method'=>'tools/list','params'=>(object)[]],JSON_THROW_ON_ERROR));\n    unset($token);\n    $res=$app->make(\\Illuminate\\Contracts\\Http\\Kernel::class)->handle($req);\n    $body=json_decode($res->getContent(),true);\n    if($res->getStatusCode()!==200||($body['jsonrpc']??null)!=='2.0'||($body['id']??null)!=='phase6a6d'||\n       isset($body['error'])||!is_array($body['result']['tools']??null)){\n       echo json_encode(['status'=>'AUTHENTICATION_OR_READ_ONLY_REQUEST_REJECTED','http_status'=>$res->getStatusCode()]);exit;\n    }\n    $grant=$req->attributes->get('bambodia_api_token');\n    $actor=$req->attributes->get('bambodia_api_owner');\n    if(!$grant instanceof \\App\\Support\\Mcp\\McpAccessGrant || !$actor || $actor->role!=='super_admin'||\n       $actor->account_status!=='active'||!$grant->allows('mcp.read')||!$grant->allows('mcp.write'))exit(46);\n    if(isset($body['result']['nextCursor']))exit(47);\n    echo json_encode(['status'=>'PASS','database_identity_sha256'=>hash('sha256',$db->getDatabaseName()),\n       'tools'=>$body['result']['tools']],JSON_THROW_ON_ERROR);\n}catch(\\Throwable $e){exit(49);}\n"
def need(ok,code):
    if not ok: raise SystemExit(code)
def sha(raw):return hashlib.sha256(raw).hexdigest()
def blob(raw):return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def safe(p):
    st=p.lstat()
    need(p.resolve()==p and stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"UNSAFE_FILE="+str(p))
    return st
def read(p):
    safe(p);return p.read_bytes()
def run(args,code,inp=None,timeout=40,cwd=None):
    try:
        r=subprocess.run(args,input=inp,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=timeout,cwd=cwd)
    except (OSError,subprocess.TimeoutExpired):raise SystemExit(code) from None
    need(r.returncode==0,code+"_RC="+str(r.returncode))
    return r.stdout
def norm(defs):
    need(isinstance(defs,list) and len(defs)==51 and all(isinstance(x,dict) and isinstance(x.get("name"),str) for x in defs),"RAW_REGISTRY_COUNT_OR_SHAPE")
    result={x["name"]:x for x in defs};need(sorted(result)==EXPECTED,"RAW_REGISTRY_NAME_DRIFT")
    for n,x in result.items():
        scopes=["mcp:use","mcp.write"] if n in WRITES else ["mcp:use"]
        need(x.get("securitySchemes")==[{"type":"oauth2","scopes":scopes}] and x.get("_meta",{}).get("securitySchemes")==x["securitySchemes"],"RAW_SECURITY_DRIFT="+n)
    return result

def pins():
    need(S.resolve()==S and P.resolve()==P,"ROOT_PATH_DRIFT")
    need(P.stat().st_uid==0 and stat.S_IMODE(P.stat().st_mode)==0o700,"PRIVATE_PACKAGE_DRIFT")
    need(sha(read(READINESS))==READINESS_SHA and stat.S_IMODE(READINESS.stat().st_mode)==0o600,"READINESS_RECORD_DRIFT")
    r=json.loads(read(READINESS))
    need(r["seal"]==SEAL and r["package"]==str(P) and r["candidate"]=="2803b8c2f565bef8898fd5eccb69a564eb2ca766" and r["decision"]=="AUTHENTICATED_BASELINE_PENDING","READINESS_CONTEXT_DRIFT")
    seal=read(P/"package-sha256.json");need(sha(seal)==SEAL,"PACKAGE_SEAL_DRIFT")
    entries=json.loads(seal);raw=read(P/"release-manifest.json")
    need(sha(raw)==entries["release-manifest.json"],"MANIFEST_DRIFT")
    m=json.loads(raw);need(m["candidate"]==r["candidate"] and m["reference_root"]==str(S) and len(m["files"])==11,"MANIFEST_CONTEXT_DRIFT")
    for f in m["files"]:
        need(blob(read(S/f["path"]))==f["after"],"INSTALLED_FILE_DRIFT="+f["path"])
    need(sha(read(S/".env"))==ENVHASH and not os.path.lexists(S/"bootstrap/cache/config.php"),"GATE_CONTEXT_DRIFT")
    return r
def main():
    need(os.geteuid()==0 and len(sys.argv)==1,"READ_ONLY_OPERATOR_NO_ARGUMENTS")
    # Abort rather than let getpass fall back to echoed stdin.
    try:
        with open("/dev/tty","rb"):pass
    except OSError:raise SystemExit("INTERACTIVE_PRIVATE_TERMINAL_REQUIRED") from None
    token=getpass.getpass("Existing authorized OAuth access token (hidden; Enter to stop): ")
    if not token:
        print("AUTHENTICATED_RAW_51=NOT_PROVIDED")
        print("ACTIVATION_AUTHORIZED=NO")
        return
    need(0<len(token)<=16384 and not any(ord(c)<=32 or ord(c)>=127 for c in token),"TOKEN_FORMAT_REJECTED")
    r=pins();expected=norm(r["raw_local"])
    try:
        report=json.loads(run(["runuser","-u","bambodia-invoice","--","env","-i","PATH=/usr/bin:/bin","HOME=/var/tmp",
            PHP,"-d","display_errors=0","-r",PHP_CHECK],"AUTHENTICATED_READ_ONLY_KERNEL",inp=token.encode(),timeout=60,cwd=S))
    finally:del token
    if report.get("status")!="PASS":
        print("AUTHENTICATED_RAW_51="+str(report.get("status","REJECTED")))
        print("HTTP_STATUS="+str(report.get("http_status","UNAVAILABLE")))
        print("ACTIVATION_AUTHORIZED=NO")
        raise SystemExit(1)
    need(report["database_identity_sha256"]==r["database_identity_sha256"],"DATABASE_IDENTITY_DRIFT")
    actual=norm(report["tools"])
    need(actual==expected,"AUTHENTICATED_RAW_SCHEMA_DRIFT")
    pins()
    proof={"phase":"6A.6D","candidate":r["candidate"],"package_seal":SEAL,"readiness_sha256":READINESS_SHA,
        "registry_sha256":sha(json.dumps(actual,sort_keys=True,separators=(",",":"),ensure_ascii=False).encode()),
        "authenticated_raw_definitions":report["tools"],"count":51,"read":31,"write":20,
        "method":"tools/list","authentication":"EXISTING_OAUTH_GRANT",
        "transport":"LARAVEL_HTTP_KERNEL_READ_ONLY_MYSQL_SESSIONS","operational_gate":"OFF",
        "activation_authorized":False}
    fd,path=tempfile.mkstemp(prefix="bambodia-phase6a6d-authenticated-",suffix=".json",dir="/var/tmp")
    with os.fdopen(fd,"wb") as f:f.write((json.dumps(proof,sort_keys=True,indent=2)+"\n").encode())
    print("AUTHENTICATED_RAW_51_IN_PROCESS_READ_ONLY=PASS")
    print("ALL_51_RAW_DEFINITIONS_UNCHANGED=PASS")
    print("AUTHENTICATED_EVIDENCE="+path)
    print("AUTHENTICATED_EVIDENCE_SHA256="+sha(read(pathlib.Path(path))))
    print("PRIOR_1528_ASSERTIONS_RERUN=NO")
    print("OPERATIONAL_READ_GATE=OFF")
    print("ACTIVATION_DECISION=READY_FOR_EXPLICIT_AUTHORIZATION_REVIEW")
    print("ACTIVATION_AUTHORIZED=NO")
if __name__=="__main__":main()
