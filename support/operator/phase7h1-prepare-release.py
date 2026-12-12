#!/usr/bin/env python3
"""Prepare only: never write into the site, migrate, activate or reload services."""
import hashlib,json,os,pathlib,re,stat,subprocess,tempfile,sys,shutil
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
REPORT=pathlib.Path("/var/tmp/bambodia-phase7g2-6nink7jh.json")
REPORT_SHA="a6ab8b8946f0d2df83a36bd8be42629e7b9c6377cb980d377e9c587b17cf87df"
CANDIDATE="6ab1d308888f7a58aa65ac1bb7c72cc4d4e94e72"
FILES=json.loads(r'''{"app/Http/Controllers/Api/BambodiaMcpController.php":"ecd01b74613b0e45f3a78493ab6d946f81d3f240","app/Http/Controllers/Dashboard/McpSocialApprovalController.php":"b2467100dac539f2972c81c86f549325179d26dc","app/Support/Mcp/SocialMediaDraftTools.php":"7c0d5ab23e6ca04f13a7a645c2ceccf7c2be624c","app/Support/Mcp/SocialMediaReadTools.php":"b0c580dfa9caa3ee51fcb02e36550c908b917c9b","app/Support/Mcp/SocialMediaRegistry.php":"d09caadfaadf33471dfc604a7fb2c1eeb6197d62","app/Support/Mcp/SocialMediaScheduleApproval.php":"5319650f594fd61c07cfb1593b70fdf58b59398a","app/Support/Mcp/SocialMediaScheduleChangeTools.php":"4269b846fdd1de8ea0b8e7f003c1b45433241600","app/Support/Mcp/SocialMediaSchedulePreview.php":"ca92b1f106e883aaa53fab71ba8d9945874ed789","app/Support/Mcp/SocialMediaScheduleTools.php":"6721153966bdf9fdaadbcf49d022b422f4b20c8c","app/Support/Mcp/SocialMediaToolContracts.php":"d20392737830d0f6729db2d08f0f01a84df9044a","config/mcp_social.php":"c9475bd188a2e2e7ee1edd7e746f25f71082da62","database/migrations/2026_12_11_230000_create_mcp_social_draft_operations.php":"de3fbed6420667c62d9cfc942adb79430ae942b1","database/migrations/2026_12_11_231000_create_mcp_social_schedule_approvals.php":"19bdb234d209319233c3944800093bc42a873a1b","database/migrations/2026_12_12_020000_create_mcp_social_schedule_operations.php":"2a2c8106b6a38a0b4fa7f797cb34c123bb893cd4","resources/views/dashboard/social-media/mcp-approval.blade.php":"7d44fe35ab52ce30f14c1888559f979f2b8388bb","routes/social-media.php":"45ae216c765cc12c771dfb43a0f176dace8d9ebc"}''')
REPLACE={"app/Http/Controllers/Api/BambodiaMcpController.php":"15271472a445485626c7803dc4984afe357e74e7",
         "routes/social-media.php":"1e0a01e9c57ce0bb972c5e1a03f5c838d211e75e"}
FLAGS=("REGISTRY","READ","DRAFT","PREVIEW","APPROVAL","SCHEDULE","CHANGE")
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(data):return hashlib.sha256(data).hexdigest()
def blob(data):return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def path_safe(root,rel):
    p=root/rel
    need(not pathlib.PurePosixPath(rel).is_absolute() and ".." not in pathlib.PurePosixPath(rel).parts and p.resolve()==p,"UNSAFE_PATH")
    return p
def read(path):
    need(path.resolve()==path,"UNSAFE_PATH")
    with os.fdopen(os.open(path,os.O_RDONLY|os.O_NOFOLLOW),"rb") as f:
        st=os.fstat(f.fileno())
        need(stat.S_ISREG(st.st_mode) and st.st_nlink==1 and not st.st_mode&0o022 and st.st_size<8_000_000,"UNSAFE_FILE")
        return f.read(),st
def baseline(site,report):
    checked={}
    for rel,h in REPLACE.items():
        data,st=read(path_safe(site,rel))
        need(blob(data)==h,"LOCAL_CUSTOMIZATION_RECONCILIATION_REQUIRED:"+rel)
        checked[rel]=(data,st)
    for rel in FILES.keys()-REPLACE.keys():
        p=path_safe(site,rel)
        need(not os.path.lexists(p),"NEW_PATH_ALREADY_EXISTS:"+rel)
    # These are exactly the source hashes already reviewed; no contents are emitted.
    for item in report["runtime"]["sources"].values():
        data,_=read(path_safe(site,item["path"]))
        need(sha(data)==item["sha256"],"AUTH_SOURCE_DRIFT:"+item["path"])
    # Compare sealed configuration and route source fingerprints, excluding volatile
    # cache artifacts (checked independently below) and .env (checked separately).
    for rel,h in report["fingerprints"].items():
        if rel.startswith(("config/","routes/")) or rel in ("bootstrap/app.php","bootstrap/providers.php"):
            data,_=read(path_safe(site,rel))
            need(sha(data)==h,"CONFIG_OR_ROUTE_DRIFT:"+rel)
    for p in (site/"bootstrap/cache").glob("*.php"):
        need(p.name!="config.php" and not p.name.startswith("routes-"),"CACHED_CONFIG_OR_ROUTES_REQUIRE_RECONCILIATION")
    env,_=read(path_safe(site,".env"))
    need(sha(env)==report["fingerprints"][".env"],"ENV_FINGERPRINT_DRIFT")
    # Fail closed on any non-literal disabled assignment; do not print values.
    for name in FLAGS:
        key="MCP_SOCIAL_"+name+"_ENABLED"
        matches=[l for l in env.decode("utf-8").splitlines() if re.match(r"^\s*(?:export\s+)?"+key+r"\s*=",l)]
        need(len(matches)<=1,"DUPLICATE_SOCIAL_FLAG:"+name)
        if matches:
            need(bool(re.fullmatch(r"\s*(?:export\s+)?"+key+r"\s*=\s*(?:false|\(false\)|0|\"false\"|'false')\s*(?:#.*)?",matches[0],re.I)),"SOCIAL_FLAG_NOT_EXPLICITLY_DISABLED:"+name)
        need(key not in os.environ,"SOCIAL_FLAG_PROCESS_OVERRIDE:"+name)
    return checked
def fetch(rel,expected):
    r=subprocess.run(["gh","api","-H","Accept: application/vnd.github.raw+json","repos/bambodia168-sys/bambodialaravel/contents/"+rel+"?ref="+CANDIDATE],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=45)
    need(r.returncode==0 and blob(r.stdout)==expected,"CANDIDATE_DOWNLOAD_OR_BLOB_FAILED:"+rel)
    return r.stdout
def put(root,rel,data):
    p=path_safe(root,rel);p.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
    p.write_bytes(data);p.chmod(0o600)
def main():
    need(os.geteuid()==0 and len(sys.argv)==1,"ROOT_REQUIRED")
    os.umask(0o077)
    raw,st=read(REPORT)
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(raw)==REPORT_SHA,"SEALED_REPORT_DRIFT")
    report=json.loads(raw)
    need(report["registry_count"]==57 and report["repository_controller_match"] is True and report["historical_route_match"] is True,"REPORT_CONTEXT")
    originals=baseline(SITE,report)
    print("SEALED_BASELINE_AND_TWO_REPLACEMENT_BLOBS=PASS",flush=True)
    print("NEW_PATHS_ABSENT=14/14_PASS",flush=True)
    print("SEALED_CONFIG_ROUTES_ENV_AND_AUTH_SOURCES=PASS",flush=True)
    print("DOTENV_DISABLED_OR_ABSENT=7/7_PASS; WEB_PROCESS_ENV_NOT_VERIFIED",flush=True)
    root=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h1-package-",dir="/var/tmp"))
    try:
        entries={}
        for rel,h in FILES.items():
            data=fetch(rel,h)
            put(root,"candidate/"+rel,data)
            if rel.endswith(".php") and not rel.endswith(".blade.php"):
                p=subprocess.run([PHP,"-d","display_errors=0","-l",str(root/"candidate"/rel)],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=15)
                need(p.returncode==0,"PHP_SYNTAX_FAILED:"+rel)
            entry={"blob":h,"sha256":sha(data),"kind":"migration" if rel.startswith("database/migrations/") else "application"}
            if rel in originals:
                old,oldst=originals[rel]
                put(root,"original/"+rel,old)
                entry["original"]={"blob":blob(old),"sha256":sha(old),"uid":oldst.st_uid,"gid":oldst.st_gid,"mode":stat.S_IMODE(oldst.st_mode)}
            entries[rel]=entry
        again=baseline(SITE,report)
        need(all(sha(again[k][0])==sha(v[0]) for k,v in originals.items()),"BASELINE_CHANGED_DURING_PREPARATION")
        need(sha(read(REPORT)[0])==REPORT_SHA,"REPORT_DRIFT_AFTER")
        data=json.dumps({"candidate":CANDIDATE,"inventory_report_sha256":REPORT_SHA,"files":entries,
          "status":"PREPARED_ONLY","migration_authorized":False,"activation_authorized":False},sort_keys=True,indent=2).encode()+b"\n"
        put(root,"manifest.json",data)
        print("PINNED_RELEASE_FILES=16/16_PASS")
        print("APPLICATION_FILES=13; MIGRATION_FILES=3; ALL_STAGED_ONLY")
        print("PHP_SYNTAX=PASS")
        print("ORIGINAL_REPLACEMENT_BACKUPS=2/2_PASS")
        print("PACKAGE="+str(root))
        print("MANIFEST_SHA256="+sha(data))
        print("RELEASE_PACKAGE_PREPARED=PASS")
        print("NO_LIVE_FILES_CHANGED; NO_DATABASE; NO_MIGRATION; NO_ACTIVATION; NO_DEPLOYMENT")
    except BaseException:
        shutil.rmtree(root)
        raise
if __name__=="__main__":main()
