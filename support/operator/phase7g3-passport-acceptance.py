#!/usr/bin/env python3
"""Run exact installed Passport + auth middleware with disposable RSA keys and SQLite memory."""
import hashlib,json,os,pathlib,stat,subprocess,tempfile,sys,re
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
REPORT=pathlib.Path("/var/tmp/bambodia-phase7g2-6nink7jh.json")
REPORT_SHA="a6ab8b8946f0d2df83a36bd8be42629e7b9c6377cb980d377e9c587b17cf87df"
CANDIDATE="6ab1d308888f7a58aa65ac1bb7c72cc4d4e94e72"
HARNESS_COMMIT="bec0c93614cb809746fb2da7950a84a598ec4fd6"
FILES={
"app/Http/Controllers/Api/BambodiaMcpController.php":"ecd01b74613b0e45f3a78493ab6d946f81d3f240",
"app/Support/Mcp/SocialMediaRegistry.php":"d09caadfaadf33471dfc604a7fb2c1eeb6197d62",
"app/Support/Mcp/SocialMediaToolContracts.php":"d20392737830d0f6729db2d08f0f01a84df9044a",
"app/Support/Mcp/SocialMediaReadTools.php":"b0c580dfa9caa3ee51fcb02e36550c908b917c9b",
"app/Support/Mcp/SocialMediaDraftTools.php":"7c0d5ab23e6ca04f13a7a645c2ceccf7c2be624c",
"app/Support/Mcp/SocialMediaScheduleTools.php":"6721153966bdf9fdaadbcf49d022b422f4b20c8c",
"app/Support/Mcp/SocialMediaScheduleChangeTools.php":"4269b846fdd1de8ea0b8e7f003c1b45433241600",
"config/mcp_social.php":"c9475bd188a2e2e7ee1edd7e746f25f71082da62",
}
AUTH={
 "app/Http/Middleware/AuthenticateMcpToken.php":"c731855e282fa2768a5e7f63b7ef2647732ee4d3c3306d56752f0bbd1fae0798",
 "app/Http/Middleware/EnsureActiveAccount.php":"3fd404726781bebf06b449adef086a8d243639f51a0e5b90ff699fc83dbbe124",
 "app/Http/Middleware/EnsureMcpOAuthConsentAdmin.php":"79fa03188a876bc0b1016e2e87881473feee2ef4c0013c2b9be377aab9431227",
 "app/Http/Middleware/RequireMcpOAuthResource.php":"b4c5cad253dc3026bc54a2607846cd729e2dcf8b307b02c17f07eb260a71654d",
 "app/Support/Mcp/McpAccessGrant.php":"4545540b59bd1cd5c31c416462448cfd40a063d55c26acd653deb1cd89de3647",
 "app/Support/Mcp/McpResource.php":"0d1e2c087c6bc4686086a578c6b6b6accaf7cb765bc08ed4647e0ce0e9ea3310",
 "app/Http/Controllers/Api/BambodiaMcpController.php":"3a59c6dad4c952e40416f1e5e67986d38efd53f63d9327d3eb29b3328d27f8ef",
}
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def read(p):
    need(p.resolve()==p,"UNSAFE_PATH")
    with os.fdopen(os.open(p,os.O_RDONLY|os.O_NOFOLLOW),"rb") as f:
        st=os.fstat(f.fileno())
        need(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and not st.st_mode&0o022 and st.st_size<2_000_000,"UNSAFE_FILE")
        return f.read()
def fetch(rel,commit,expected):
    p=subprocess.run(["gh","api","-H","Accept: application/vnd.github.raw+json",
       "repos/bambodia168-sys/bambodialaravel/contents/"+rel+"?ref="+commit],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=40)
    need(p.returncode==0,"PINNED_DOWNLOAD_FAILED:"+rel)
    need(blob(p.stdout)==expected,"CANDIDATE_BLOB_DRIFT:"+rel)
    return p.stdout
def write_fixture(root,rel,data):
    dest=root/rel
    dest.parent.mkdir(parents=True,exist_ok=True,mode=0o755)
    # mkdir parents may use restrictive umask; allow traversal only inside synthetic root.
    for parent in dest.parents:
        if parent==root:break
        parent.chmod(0o755)
    dest.write_bytes(data);dest.chmod(0o444)
def main():
    need(os.geteuid()==0 and len(sys.argv)==1,"ROOT_REQUIRED")
    st=REPORT.lstat()
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600,"REPORT_PERMISSIONS")
    raw=read(REPORT);need(sha(raw)==REPORT_SHA,"REPORT_DRIFT")
    report=json.loads(raw)
    need(report["registry_count"]==57 and report["repository_controller_match"] is True and report["historical_route_match"] is True,"REPORT_CONTEXT")
    expected={v["path"]:v["sha256"] for v in report["runtime"]["sources"].values()}
    need(all(expected.get(k)==v for k,v in AUTH.items()),"REPORT_SOURCE_DRIFT")
    for rel,h in AUTH.items():need(sha(read(SITE/rel))==h,"SOURCE_DRIFT:"+rel)
    print("SEALED_AUTH_AND_CONTROLLER=7/7_PASS",flush=True)
    # No production keys, environment values, database or token rows are copied.
    with tempfile.TemporaryDirectory(prefix="bambodia-phase7g3-fixture-",dir="/var/tmp") as directory:
        root=pathlib.Path(directory);root.chmod(0o755)
        for rel,h in FILES.items():write_fixture(root,rel,fetch(rel,CANDIDATE,h))
        write_fixture(root,"fixture.php",fetch("support/operator/phase7g3-passport-fixture.php",HARNESS_COMMIT,"39b2ca0b6d8083dd4e55abd9c13004c4095e21c7"))
        print("PINNED_CANDIDATE_FILES=8/8_PASS",flush=True)
        launcher='''set -Eeuo pipefail
mount --bind "$1" "$1"
mount -o remount,bind,ro "$1"
case ",$(findmnt -n -o OPTIONS --target "$1")," in
    *,ro,*) ;;
    *) exit 60 ;;
esac
cd "$2"
exec runuser -u bambodia-invoice -- env -i PATH=/usr/bin:/bin HOME=/var/tmp PHASE7G_ISOLATED=1 "$3" -d display_errors=0 -d log_errors=0 -d allow_url_fopen=0 "$2/fixture.php" "$1" "$2" production-source
'''
        p=subprocess.run(["unshare","--net","--mount","--propagation","private","--","/bin/bash","-c",launcher,"phase7g3",str(SITE),str(root),PHP],cwd="/",stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
        if p.returncode:
            # Only known safe stage/class/line fields are forwarded.
            for line in p.stderr.decode("utf-8","replace").splitlines():
                if re.fullmatch(r"FIXTURE_STAGE=[A-Z0-9_]+ TYPE=[A-Za-z_][A-Za-z0-9_\\]* LINE=[0-9]+",line):print(line,flush=True)
            raise SystemExit("STOP=ISOLATED_PASSPORT_FIXTURE_RC_"+str(p.returncode))
        expected_lines=["AUTHORIZATION_FIXTURE_CASES=23/23_PASS","PASSPORT_SIGNATURE_EXPIRY_REVOCATION=PASS","SCOPE_AND_REGISTRY_GATES=PASS","FIXTURE_DB_AND_NO_HTTP=PASS"]
        need(p.stdout.decode().splitlines()==expected_lines,"FIXTURE_OUTPUT_MISMATCH")
        need(not p.stderr,"UNEXPECTED_FIXTURE_STDERR")
        for line in expected_lines:print(line)
    for rel,h in AUTH.items():need(sha(read(SITE/rel))==h,"SOURCE_DRIFT_AFTER:"+rel)
    need(sha(read(REPORT))==REPORT_SHA,"REPORT_DRIFT_AFTER")
    print("PRIVATE_NETWORK_NAMESPACE_AND_READ_ONLY_SITE=PASS")
    print("NO_PRODUCTION_BOOTSTRAP_OR_DB; NO_REAL_CREDENTIALS; NO_DEPLOYMENT")
    print("ACTUAL_PASSPORT_AND_MIDDLEWARE_FIXTURE=PASS")
if __name__=="__main__":
    main()
