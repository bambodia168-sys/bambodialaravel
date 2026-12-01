#!/usr/bin/env python3
"""Prepare and seal only. No database, application bootstrap, deploy or restore action."""
import base64
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import sys
import tempfile

STAGE=Path("/var/tmp/bambodia-phase4f7a-review.oMzjSQ8L")
COMBINED=Path("/var/tmp/bambodia-phase4f8a-package.edz7g0ni")
REFERENCE=Path("/www/wwwroot/bambodia-staging-qa")
PHP="/www/server/php/85/bin/php"
SEALED="5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0"
EVIDENCE=[
    ("/var/tmp/bambodia-phase4f8a-evidence.SaJwGzvK",
     "60b52eb8e69a83480d207027dc618414dc5a0c6002fff1d117c70f47664f7e95",
     "b24c6aa7cff6695ec9a1cab37e3ef1735a90bdc99a3b79b341d10c16e00a6cbd",582,1520,
     "HTTP_BEARER_REGISTRY_49 HTTP_BEARER_ISSUE_SAME_REQUEST HTTP_BEARER_ISSUE_DISTINCT_REQUEST HTTP_BEARER_VOID_SAME_REQUEST HTTP_BEARER_VOID_DISTINCT_REQUEST HTTP_BEARER_SCOPE_PARTICIPANT_STALE HTTP_BEARER_ATOMIC_AUDIT HTTP_BEARER_REVOKED_REPLAY_DENIED HTTP_BEARER_PROTECTED_COMMERCE"),
    ("/var/tmp/bambodia-phase4f8a-evidence.IDqgu3Ot",
     "b21953b9e34f4facdc21bc66a41cb46d37a114c6dd9dc3ebe2bad429cded05d3",
     "8011898476cbd6746d4b193d855c4436698e0312044a7531ecabfa97555f7924",805,988,
     "PHASE5B3_REGISTRIES_45_47_49_51 PHASE5B3_INDEPENDENT_GATES PHASE5B3_UPDATE_REPLAY_LOCK_AUDIT PHASE5B3_DELETE_REPLAY_LOCK_AUDIT PHASE5B3_SCOPE_OWNER_STATE_BUDGET PHASE5B3_PROTECTED_COMMERCE_NOTIFICATIONS PHASE5B3_REVOKED_REPLAY_DENIED"),
]
def need(ok,why):
    if not ok:raise SystemExit("PHASE5B4_BLOCKED="+why)
def digest(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def safe_dir(p,private=False):
    need(p.is_dir() and p.resolve()==p,"UNSAFE_DIRECTORY_"+str(p))
    if private:need(p.stat().st_uid==0 and stat.S_IMODE(p.stat().st_mode)==0o700,"UNSAFE_PRIVATE_DIRECTORY")
def read(p):
    need(p.is_file() and p.resolve()==p,"UNSAFE_FILE_"+str(p))
    fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    with os.fdopen(fd,"rb") as f:
        st=os.fstat(f.fileno());need(stat.S_ISREG(st.st_mode),"NOT_REGULAR")
        return f.read()
def put(p,b):
    p.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
    with p.open("xb") as f:f.write(b)
def js(p,d):put(p,(json.dumps(d,indent=2,sort_keys=True)+"\n").encode())
def checked(p,h):
    b=read(p);need(blob(b)==h,"BLOB_DRIFT_"+str(p));return b
def metadata(p):
    s=p.stat()
    need(s.st_nlink==1,"HARDLINKED_REFERENCE_"+str(p))
    return {"uid":s.st_uid,"gid":s.st_gid,"mode":stat.S_IMODE(s.st_mode),
        "mtime_ns":s.st_mtime_ns,"xattrs":{k:base64.b64encode(os.getxattr(p,k,follow_symlinks=False)).decode()
        for k in os.listxattr(p,follow_symlinks=False)}}
def main():
    need(os.geteuid()==0 and len(sys.argv)==2,"ROOT_AND_MANIFEST_REQUIRED")
    os.umask(0o077)
    for p in [STAGE,COMBINED]:safe_dir(p,True)
    safe_dir(REFERENCE)
    manifest_bytes=read(Path(sys.argv[1]).resolve())
    m=json.loads(manifest_bytes);rows=m["files"]
    need(m["authorization"]=="PREPARE_ONLY" and m["reference_root"]==str(REFERENCE),"MODE_OR_REFERENCE")
    need(m["source_manifest_sha256"]==SEALED and len(rows)==29 and len({r["path"] for r in rows})==29,"MANIFEST_SHAPE")
    need(sum(r["before"]=="-" for r in rows)==23,"ADDITION_COUNT")
    seal=read(STAGE/"manifest.sha256")
    need(digest(seal)==SEALED,"SEALED_MANIFEST_DRIFT")
    actual=[]
    for name in ("source","candidate","verified"):
        safe_dir(STAGE/name)
        for p in (STAGE/name).rglob("*"):
            need(not p.is_symlink() and (p.is_file() or p.is_dir()),"UNSAFE_SEALED_ENTRY")
            if p.is_file():actual.append(p.relative_to(STAGE).as_posix())
    lines=seal.decode().splitlines()
    need(len(lines)==713 and all(re.fullmatch(r"[a-f0-9]{64}  (source|candidate|verified)/[^\n]+",x) for x in lines),"SEALED_FORMAT")
    need(sorted(x[66:] for x in lines)==sorted(actual),"SEALED_FILE_SET")
    subprocess.run(["sha256sum","--check","--strict","--status","manifest.sha256"],cwd=STAGE,check=True)
    print("SEALED_SOURCE_713=PASS",flush=True)
    for directory,hc,ht,n,count,markers in EVIDENCE:
        p=Path(directory);safe_dir(p,True)
        c=read(p/"http-context-qa.log");t=read(p/"http-bearer-qa.log")
        need(digest(c)==hc and digest(t)==ht,"ACCEPTANCE_EVIDENCE_DRIFT")
        need(len(c.splitlines())==count and not re.search(rb"=FAIL$",c,re.M),"CONTEXT_FAILURE")
        need(("OK (1 test, "+str(n)+" assertions)").encode() in t,"ASSERTIONS_MISSING")
        need(all(t.splitlines().count((k+"=PASS").encode())==1 for k in markers.split()),"MARKER_MISSING_OR_DUPLICATE")
        need(b"HTTP_QA_UNEXPECTED_STATUS=" not in t,"UNEXPECTED_HTTP")
        print("ACCEPTED_ASSERTIONS_"+str(n)+"=PASS",flush=True)
    # This is the historical reference tree, NOT proof of the active public FPM route.
    subprocess.run(["sha256sum","--check","--strict","--status",str(STAGE/"verified/live-source.sha256")],cwd=REFERENCE,check=True)
    work=Path(tempfile.mkdtemp(prefix="bambodia-phase5b4-release.",dir="/var/tmp"))
    print("RELEASE_PACKAGE="+str(work),flush=True)
    copies=[]
    for r in rows:
        p=r["path"];rel=Path(p)
        need(not rel.is_absolute() and ".." not in rel.parts and rel.as_posix()==p,"INVALID_PATH")
        need(r["source"] in ("invoice","combined") and re.fullmatch(r"[a-f0-9]{40}",r["after"]),"INVALID_CANDIDATE")
        old=REFERENCE/rel
        need(old.resolve()==old,"REFERENCE_SYMLINK_"+p)
        candidate=(STAGE/"candidate" if r["source"]=="invoice" else COMBINED/"overlay")/rel
        data=checked(candidate,r["after"])
        if r["before"]=="-":
            need(not old.exists() and not old.is_symlink(),"UNEXPECTED_REFERENCE_ADDITION_"+p)
            need(not (STAGE/"source"/rel).exists(),"UNEXPECTED_SEALED_ADDITION_"+p)
            copies.append({"path":p,"action_before_activation":"remove newly added file only after review","before":"absent"})
        else:
            need(re.fullmatch(r"[a-f0-9]{40}",r["before"]),"INVALID_BASELINE")
            before=checked(old,r["before"])
            need(before==checked(STAGE/"source"/rel,r["before"]),"REFERENCE_MISMATCH_"+p)
            put(work/"rollback"/rel,before)
            copies.append({"path":p,"action_before_activation":"restore exact prior bytes and metadata",
                "before":r["before"],"metadata":metadata(old)})
        put(work/"candidate"/rel,data)
        subprocess.run([PHP,"-n","-l",str(work/"candidate"/rel)],check=True,stdout=subprocess.DEVNULL)
        print("VERIFIED="+p,flush=True)
    for r in rows:
        rel=Path(r["path"]);old=REFERENCE/rel
        if r["before"]=="-":need(not old.exists() and not old.is_symlink(),"REFERENCE_CHANGED")
        else:
            checked(old,r["before"])
            checked(work/"rollback"/rel,r["before"])
            need(metadata(old)==next(x["metadata"] for x in copies if x["path"]==r["path"]),"REFERENCE_METADATA_CHANGED")
        checked(work/"candidate"/rel,r["after"])
    put(work/"release-manifest.json",manifest_bytes)
    js(work/"rollback-plan.json",{"reference_only":True,"do_not_execute_after_real_mutations":True,"files":copies})
    js(work/"release-gates.json",{"active_public_runtime":"NOT_VERIFIED","database_schema":"NOT_VERIFIED",
        "database_recovery":"NOT_VERIFIED","billing_identity":"NOT_APPROVED","numbering_reconciliation":"NOT_VERIFIED",
        "tls_fpm_parity":"NOT_TESTED","in_flight_revocation":"NOT_TESTED","deployment":"NOT_AUTHORIZED"})
    records=[]
    for p in sorted(work.rglob("*")):
        if p.is_file():records.append(digest(read(p))+"  "+p.relative_to(work).as_posix()+"\n")
    put(work/"package.sha256","".join(records).encode())
    subprocess.run(["sha256sum","--check","--strict","--status","package.sha256"],cwd=work,check=True)
    print("PACKAGE_MANIFEST_SHA256="+digest(read(work/"package.sha256")))
    print("CANDIDATE_FILES=29")
    print("ROLLBACK_REFERENCE_FILES=6")
    print("REFERENCE_ABSENT_PATHS=23")
    print("CANDIDATE_PHP_SYNTAX=PASS")
    print("REFERENCE_BASELINE=PASS")
    print("PHASE5B4_PREPARATION=PASS")
    print("ACTIVE_PUBLIC_RUNTIME=NOT_VERIFIED")
    print("PRODUCTION_DATABASE_ACCESSED=NO")
    print("PRODUCTION_FILES_MODIFIED=0")
    print("PRODUCTION_DEPLOYMENT=NOT_AUTHORIZED")
if __name__=="__main__":main()
