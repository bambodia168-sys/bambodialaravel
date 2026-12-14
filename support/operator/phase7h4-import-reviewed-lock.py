#!/usr/bin/env python3
"""Import only reviewed Composer lock to isolated reconciliation branch. No production access."""
import base64,hashlib,json,os,pathlib,re,subprocess,sys,tarfile,urllib.parse
REPO="bambodia168-sys/bambodialaravel"
BRANCH="ops/mcp-phase7h4-reconciliation-20261213"
ARCHIVE_SHA="73728706c1acbfaf4d4b759513fa6b510ef183c0a6b6bb22e87c4305d7b3fdd9"
LOCK_BLOB="0737013512004982086e1a1bb6c42514c347430c"
MANIFEST_BLOB="3196a90bc09cb9fcb6789805dcdacbdacf1fe784"
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def blob(raw):return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def api(path,method="GET",data=None):
    args=["gh","api","--method",method,"repos/"+REPO+"/"+path]
    if data is not None:args+=["--input","-"]
    p=subprocess.run(args,input=None if data is None else json.dumps(data).encode(),stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=90)
    need(p.returncode==0,"GITHUB_API_"+method+"_FAILED")
    return json.loads(p.stdout)
def main():
    need(len(sys.argv)==4 and sys.argv[1]=="IMPORT_REVIEWED_LOCK_ONLY","EXPLICIT_IMPORT_REQUIRED")
    path=pathlib.Path(sys.argv[2]);expected=sys.argv[3]
    need(re.fullmatch("[a-f0-9]{40}",expected),"EXPECTED_HEAD")
    need(path.is_file() and not path.is_symlink() and path.stat().st_size<1000000,"ARCHIVE_PATH")
    raw=path.read_bytes();need(hashlib.sha256(raw).hexdigest()==ARCHIVE_SHA,"ARCHIVE_SEAL")
    import io
    with tarfile.open(fileobj=io.BytesIO(raw),mode="r:gz") as t:
        m=t.getmember("composer.lock");need(m.isfile() and m.size<1000000,"LOCK_MEMBER")
        lock=t.extractfile(m).read()
        m=t.getmember("composer.json");need(m.isfile(),"MANIFEST_MEMBER")
        manifest=t.extractfile(m).read()
    need(blob(lock)==LOCK_BLOB and blob(manifest)==MANIFEST_BLOB,"DEPENDENCY_FINGERPRINT")
    d=json.loads(lock);packages=d["packages"]+d["packages-dev"]
    need(len(d["packages"])==119 and len(d["packages-dev"])==33,"PACKAGE_COUNT")
    versions={p["name"]:p["version"] for p in packages}
    for name,version in {"laravel/framework":"v13.46.0","laravel/mcp":"v1.4.0","laravel/passport":"v13.12.0"}.items():
        need(versions.get(name)==version,"RUNTIME_VERSION")
    for p in packages:
        for field in ("source","dist"):
            u=urllib.parse.urlsplit(p.get(field,{}).get("url",""))
            need(u.scheme=="https" and u.hostname in ("github.com","api.github.com") and not u.username and not u.password and not u.query and not u.fragment,"UNREVIEWED_PACKAGE_URL")
    # Bounded known credential patterns, not comprehensive secret detection.
    need(not re.search(rb"-----BEGIN [A-Z ]*PRIVATE KEY-----|gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|https?://[^\s/@:]+:[^\s/@]+@",lock),"CREDENTIAL_PATTERN")
    ref=api("git/ref/heads/"+BRANCH);need(ref["object"]["sha"]==expected,"BRANCH_HEAD_DRIFT")
    c=api("git/commits/"+expected);need(c["sha"]==expected,"COMMIT_PIN")
    t=api("git/trees/"+c["tree"]["sha"]);need(t["truncated"] is False,"ROOT_TREE_INCOMPLETE")
    entries={v["path"]:v["sha"] for v in t["tree"]}
    need(entries.get("composer.json")==MANIFEST_BLOB and "composer.lock" not in entries,"MANIFEST_OR_LOCK_STATE")
    print("ARCHIVE_AND_DEPENDENCY_PINS=PASS; REVIEWED_PACKAGE_URLS=PASS",flush=True)
    b=api("git/blobs","POST",{"content":base64.b64encode(lock).decode("ascii"),"encoding":"base64"})
    need(b["sha"]==LOCK_BLOB,"GITHUB_LOCK_BLOB_MISMATCH")
    nt=api("git/trees","POST",{"base_tree":c["tree"]["sha"],"tree":[{"path":"composer.lock","mode":"100644","type":"blob","sha":LOCK_BLOB}]})
    nc=api("git/commits","POST",{"message":"Phase 7H.4: restore exact reviewed production Composer lock","tree":nt["sha"],"parents":[expected]})
    need(api("git/ref/heads/"+BRANCH)["object"]["sha"]==expected,"BRANCH_HEAD_DRIFT_BEFORE_UPDATE")
    ref=api("git/refs/heads/"+BRANCH,"PATCH",{"sha":nc["sha"],"force":False})
    need(ref["object"]["sha"]==nc["sha"],"REF_UPDATE_UNCONFIRMED")
    print("EXACT_COMPOSER_LOCK_RESTORED=PASS")
    print("INTEGRATION_CANDIDATE="+nc["sha"])
    print("CI=TARGETED_WORKFLOW_REQUIRED")
    print("NO_PRODUCTION_ACCESS; NO_DEPLOYMENT; NO_MIGRATION; NO_MERGE")
if __name__=="__main__":main()
