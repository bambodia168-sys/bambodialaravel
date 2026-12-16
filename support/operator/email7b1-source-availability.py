#!/usr/bin/env python3
"""Reconciliation evidence only. No upload, application bootstrap, or production writes."""
import base64, hashlib, json, os, re, stat, subprocess, tempfile
from pathlib import Path, PurePosixPath

REPO="bambodia168-sys/bambodialaravel"
SITE=Path("/www/wwwroot/bambodia-staging-qa")
REVIEW=Path("/var/tmp/bambodia-email7b1-review-6cz0y893")
REVIEW_SHA="ff100bd7cf850b5927a8c05350d7a148e158ff71bdb63717044888dd07471e36"
RECORD_BLOB="9846bce8f2432e3faac2a1364668376c9430d7c8"
HEX=re.compile(r"^[a-f0-9]{40}$")
MAX=16*1024*1024
def need(ok,msg):
    if not ok: raise SystemExit("BLOCKED: "+msg)
def blob(b): return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def read_safe(root, rel):
    p=PurePosixPath(rel)
    need(not p.is_absolute() and str(p)==rel and all(not x.startswith(".") for x in p.parts) and "\\" not in rel,"unsafe relative path")
    need(root.resolve()==root,"unsafe root")
    cur=root
    for part in p.parts:
        cur=cur/part
        st=cur.lstat()
        need(not stat.S_ISLNK(st.st_mode),"symlink "+rel)
    need(stat.S_ISREG(st.st_mode) and st.st_size<=MAX,"file type/size "+rel)
    with os.fdopen(os.open(cur,os.O_RDONLY|os.O_NOFOLLOW),"rb") as f:
        before=os.fstat(f.fileno())
        need((before.st_dev,before.st_ino,before.st_size,before.st_mtime_ns)==(st.st_dev,st.st_ino,st.st_size,st.st_mtime_ns),"changed "+rel)
        data=f.read(MAX+1)
        after=os.fstat(f.fileno())
    need(len(data)==st.st_size and (before.st_size,before.st_mtime_ns,before.st_ctime_ns)==(after.st_size,after.st_mtime_ns,after.st_ctime_ns),"changed "+rel)
    return data
def remote(sha):
    need(HEX.fullmatch(sha),"invalid blob")
    result=subprocess.run(["gh","api",f"repos/{REPO}/git/blobs/{sha}"],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=60)
    if result.returncode:
        if b"HTTP 404" in result.stderr:
            return None
        raise SystemExit("BLOCKED: GitHub lookup error (not confirmed 404): "+sha)
    x=json.loads(result.stdout)
    need(x.get("sha")==sha and x.get("encoding")=="base64","invalid remote object")
    data=base64.b64decode(x["content"])
    need(blob(data)==sha,"remote hash mismatch")
    return data

need(os.geteuid()==0,"sudo required")
need(SITE.is_dir() and SITE.resolve()==SITE,"site root")
if Path("/root/bambodia-github-auth/gh").is_dir(): os.environ["GH_CONFIG_DIR"]="/root/bambodia-github-auth/gh"
os.environ.update(GH_PAGER="cat",GH_PROMPT_DISABLED="1",GIT_OPTIONAL_LOCKS="0")
raw=read_safe(REVIEW,"review.json")
need(hashlib.sha256(raw).hexdigest()==REVIEW_SHA,"review index drift")
review=json.loads(raw)
rec=remote(RECORD_BLOB)
need(rec is not None,"record unavailable")
record=json.loads(rec)
rows=record["rows"]
need(record["reviewIndexSha256"]==REVIEW_SHA and len(rows)==110 and len({r["sha"] for r in rows})==102,"record scope")
review_rows={r["path"]:r for r in review["rows"]}
extras={r["path"]:r for r in review["extra_source"]}
need(len(review_rows)==73 and len(extras)==48,"review scope")
cache={}
missing=[]
available=[]
out=Path(tempfile.mkdtemp(prefix="bambodia-email7b1-source-review-",dir="/var/tmp"))
os.chmod(out,0o700)
def save(name,data):
    fd=os.open(out/name,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    with os.fdopen(fd,"wb") as f: f.write(data)
for i,r in enumerate(rows,1):
    p=r["path"]; sha=r["sha"]
    need(p.startswith(("app/","bootstrap/","config/","database/migrations/","public/css/","resources/","routes/")) or p=="composer.json","unexpected source path")
    if r["kind"]=="overlay":
        v=review_rows.get(p,{})
        need(v.get("category")=="PRIVATE_DIFF_READY" and v.get("live_blob")==sha and v.get("patch")==r["patch"],"overlay index mismatch "+p)
        patch=read_safe(REVIEW,r["patch"])
        need(hashlib.sha256(patch).hexdigest()==v["patch_sha256"],"patch drift "+p)
    else:
        need(extras.get(p,{}).get("blob")==sha,"extra source index mismatch "+p)
    live=read_safe(SITE,p)
    need(blob(live)==sha,"source drift "+p)
    if sha not in cache:
        cache[sha]=remote(sha) is not None
    if cache[sha]:
        available.append(r)
        print("GITHUB_EXACT|"+p+"|"+sha,flush=True)
    else:
        name=f"{i:03d}.patch" if r["kind"]=="overlay" else f"{i:03d}.source.txt"
        # Local-only review material. Never print, transmit, or commit contents.
        payload=patch if r["kind"]=="overlay" else live
        save(name,payload)
        missing.append(dict(r,review_file=name,review_sha256=hashlib.sha256(payload).hexdigest()))
        print("LOCAL_REVIEW_REQUIRED|"+p+"|"+sha+"|"+name,flush=True)
need(len(available)+len(missing)==110 and len(cache)==102,"incomplete availability")
summary={"review_index_sha256":REVIEW_SHA,"record_blob":RECORD_BLOB,"available":available,"missing":missing,"unique_available":sum(cache.values()),"unique_missing":len(cache)-sum(cache.values()),"scope":"110 pinned paths only; local files require manual inspection before any sharing; no source upload"}
save("source-review.json",(json.dumps(summary,indent=2,sort_keys=True)+"\n").encode())
print("GITHUB_EXACT_PATHS="+str(len(available)))
print("LOCAL_REVIEW_PATHS="+str(len(missing)))
print("UNIQUE_BLOBS_CHECKED=102")
print("PRIVATE_REVIEW_DIRECTORY="+str(out))
print("PRIVATE_REVIEW_INDEX_SHA256="+hashlib.sha256((out/"source-review.json").read_bytes()).hexdigest())
print("PRODUCTION_WRITES=NONE; DB_ACCESSED=NO; SOURCE_UPLOADED=NO; MERGE=NONE; DEPLOY=NONE")
print("EMAIL7B1_SOURCE_AVAILABILITY=PASS")
