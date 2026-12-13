#!/usr/bin/env python3
"""Phase 7H.4 bounded static reconciliation. No writes to production, DB/bootstrap, provider calls or source upload."""
import os,sys,json,pathlib,hashlib,stat,subprocess,fcntl,re,types
REPO="bambodia168-sys/bambodialaravel"
HEAD="08c9530e8e001eeead7ebce53a8b1a6c4c2da99e"
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
ROOT=pathlib.Path("/var/backups")
STAGES=[
("a","bambodia-phase7h3a2-activation-sngfu19j","receipt-60.json","4010cc5e2711f3f081c55c9c1fb75b08fbe411a49812b2df7efbb23d0870b45c",60),
("b","bambodia-phase7h3b-activation-t05y5q57","receipt-62.json","a21e05ae30167adeb944470b1e8f435a642872f715c1605ebbe96e5d7ab6c163",62),
("c","bambodia-phase7h3c-activation-xpuclt4f","receipt-63.json","1558c368602126df047352bd46847d6ab2b7a66eebd07df37fc61ca79a46ba28",63),
("d","bambodia-phase7h3d-activation-1s1cpboc","receipt-65.json","763cb6950c6f0d85366c63be6a32ffd0bf8a33fac48d898a07dfd9b8e6945a42",65),
("e","bambodia-phase7h3e-activation-_a4n38l6","receipt-67.json","7b9bbe0eaf20ba6dcda38a831391a400a9bce804e91f8eba289c621c6950e208",67)]
PREPARATION="bambodia-phase7h3-preparation-oui0vtdo"
PREPARATION_SHA="e3cf8a413be7dbe4b2f938d80b4b2686d578e093b76de60ad83c6e5add9ef7f3"
LOGGING="bambodia-phase7h3a1-logging-9qen33l2"
LOGGING_SHA="b8b58430b9f9df80aff40bf4b91a727dbf20b7ffac57f87170392709f084b777"
LOGGING_PACKAGE="bambodia-phase7h3a-log-remediation-pnqbkrcq"
LOGGING_PACKAGE_SHA="1b272f643f27f9179d68dc708f3ee658e0a9da338d01b4b97da947f03f2b761d"
LOGGING_FILE_SHA="c876ddcfe7ea8160dd7a8d31e32f42e7a562e62fe41377ce831ec5b002250ded"
EXTRA=["app/Support/Mcp/BambodiaTools.php","app/Http/Middleware/AuthenticateMcpToken.php","app/Http/Middleware/EnsureMcpOAuthConsentAdmin.php","app/Http/Middleware/RequireMcpOAuthResource.php","app/Support/Mcp/McpAccessGrant.php","app/Support/Mcp/McpResource.php"]
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def load(path,expected):
    b=pathlib.Path(path).read_bytes();need(blob(b)==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned");exec(compile(b,str(path),"exec"),m.__dict__);return m
def sealed(dep,directory,name,digest):
    p=ROOT/directory
    need(p.resolve()==p and p.stat().st_uid==0 and stat.S_IMODE(p.stat().st_mode)==0o700,"SEALED_DIRECTORY")
    b,st=dep.read(p/name)
    need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(b)==digest,"SEALED_EVIDENCE_DRIFT")
    return json.loads(b)
def github(endpoint):
    # Existing operator GH authentication; only Git tree metadata fetched.
    r=subprocess.run(["gh","api",endpoint],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=60)
    need(r.returncode==0,"GITHUB_METADATA_UNAVAILABLE")
    return json.loads(r.stdout)
def repository_tree():
    c=github("repos/"+REPO+"/git/commits/"+HEAD)
    need(c["sha"]==HEAD and re.fullmatch("[a-f0-9]{40}",c["tree"]["sha"]),"PINNED_COMMIT_TREE")
    t=github("repos/"+REPO+"/git/trees/"+c["tree"]["sha"]+"?recursive=1")
    need(t["sha"]==c["tree"]["sha"] and t["truncated"] is False,"INCOMPLETE_REPOSITORY_TREE")
    return {v["path"]:v["sha"] for v in t["tree"] if v["type"]=="blob" and v["mode"] in ("100644","100755")}
def allowed(p):
    return bool(re.fullmatch(r"(?:app|config|routes|bootstrap|database/migrations|resources/views)/[A-Za-z0-9_./-]+\.php",p)) and ".." not in pathlib.PurePosixPath(p).parts and not p.startswith("bootstrap/cache/")
def compare(path,actual,tree):
    return "MISSING" if path not in tree else "MATCH" if actual==tree[path] else "DIFFERENT"
def main():
    need(os.geteuid()==0 and len(sys.argv)==3,"ROOT_AND_PINNED_HELPERS_REQUIRED")
    dep=load(sys.argv[1],DEPLOY_BLOB);prep=load(sys.argv[2],PREP_BLOB)
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        tree=repository_tree()
        report_bytes,st=dep.read(dep.REPORT)
        need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(report_bytes)==dep.REPORT_SHA,"SEALED_INVENTORY_DRIFT")
        report=json.loads(report_bytes)
        record=sealed(dep,PREPARATION,"preparation.json",PREPARATION_SHA)
        receipts=[]
        for stage,directory,name,digest,total in STAGES:
            r=sealed(dep,directory,name,digest)
            need(r["registry_count"]==total and r["schema_ledger_routes_unchanged"] is True and r["provider_http_attempts"]==0 and r["logging_installation_sha256"]==LOGGING_SHA,"STAGE_RECEIPT_CONTEXT")
            receipts.append(r)
        final=receipts[-1]
        need(final["status"]=="LIVE_LOCAL_CHANGE_ACCEPTANCE_PENDING_CONNECTED" and final["read_grant_count"]==61 and final["enabled_flags"]==list(prep.KEYS) and final["hidden_dispatch_denied"]==0 and final["stage_d_receipt_sha256"]==STAGES[-2][3],"FINAL_RECEIPT_CONTEXT")
        original,st=dep.read(ROOT/PREPARATION/"env.original")
        need(st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(original)==record["baseline_env_sha256"]==report["fingerprints"][".env"],"BASELINE_ENV_SEAL")
        expected=prep.stage_bytes(original,list(prep.FLAGS))
        live,st=dep.read(SITE/".env")
        meta=record["env_metadata"]
        need((st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))==(meta["uid"],meta["gid"],meta["mode"]) and not os.listxattr(SITE/".env",follow_symlinks=False),"ENV_METADATA_DRIFT")
        need(live==expected and sha(live)==final["active_env_sha256"] and dep.read(ROOT/STAGES[-1][1]/"env.stage-e")[0]==live,"FINAL_ENV_DRIFT")
        del original,expected,live
        log=sealed(dep,LOGGING,"receipt.json",LOGGING_SHA)
        package=sealed(dep,LOGGING_PACKAGE,"manifest.json",LOGGING_PACKAGE_SHA)
        need(log["status"]=="LOGGING_INSTALLATION_ACCEPTED" and log["package_sha256"]==LOGGING_PACKAGE_SHA and len(package["files"])==1,"LOGGING_CONTEXT")
        p=pathlib.Path(package["files"][0]["path"])
        need(sha(str(p).encode())[:12]=="8f4d918ec49b" and sha(dep.read(p)[0])==LOGGING_FILE_SHA,"LOGGING_FILE_DRIFT")
        protected={p:h for p,h in report["fingerprints"].items() if allowed(p)}
        for v in report["runtime"]["sources"].values():
            p=v["path"]
            if allowed(p):
                need(p not in protected or protected[p]==v["sha256"],"INVENTORY_HASH_CONFLICT")
                protected[p]=v["sha256"]
        paths=sorted(set(protected)|set(dep.FILES)|set(EXTRA))
        rows=[];live_drift=[];release_fail=[]
        for p in paths:
            need(allowed(p),"UNEXPECTED_SOURCE_PATH")
            file=SITE/p
            if not file.exists():
                live_drift.append(p)
                if p in dep.FILES:release_fail.append(p)
                continue
            raw,_=dep.read(file);actual=blob(raw)
            if p in dep.FILES:
                if actual!=dep.FILES[p] or tree.get(p)!=dep.FILES[p]:release_fail.append(p)
            elif p in protected and sha(raw)!=protected[p]:live_drift.append(p)
            rows.append((p,actual,tree.get(p,"-"),compare(p,actual,tree)))
        print("SEALED_ACTIVATION_RECEIPTS=5/5_PASS")
        print("SEVEN_LIVE_FLAGS_AND_ENV_SEAL=PASS")
        print("ACCEPTED_LOGGING_FILE_FINGERPRINT=PASS")
        print("DEPLOYED_RELEASE_PIN_MATCH="+str(len(dep.FILES)-len(release_fail))+"/"+str(len(dep.FILES)))
        for p in release_fail:print("RELEASE_DRIFT="+p)
        for p in live_drift:print("LIVE_PROTECTED_DRIFT="+p)
        for p,actual,repo,status in rows:
            if status!="MATCH":print("REPO_"+status+"="+p+" LIVE_BLOB="+actual+" REPO_BLOB="+repo)
        counts={k:sum(r[3]==k for r in rows) for k in ("MATCH","MISSING","DIFFERENT")}
        print("BOUNDED_SOURCE_INVENTORY="+json.dumps(counts,separators=(",",":")))
        print("LIVE_PROTECTED_DRIFT_COUNT="+str(len(live_drift)))
        print("NO_SOURCE_CONTENTS_EXPORTED; NO_ENV_VALUES_EXPORTED; NO_DB; NO_PRODUCTION_WRITES; NO_MERGE")
        need(not release_fail and not live_drift,"PRODUCTION_DRIFT_REVIEW_REQUIRED")
        print("REPOSITORY_RECONCILIATION="+("REVIEW_REQUIRED" if counts["MISSING"] or counts["DIFFERENT"] else "BOUNDED_MATCH"))
if __name__=="__main__":main()
