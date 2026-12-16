#!/usr/bin/env python3
"""Read-only source discrepancy evidence; private local files, no upload."""
import base64
import difflib
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import tempfile

SITE=Path("/www/wwwroot/bambodia-staging-qa")
REPO="bambodia168-sys/bambodialaravel"
REPORT=Path("/var/tmp/bambodia-email7b1-inventory-hnpinudq/inventory.json")
REPORT_SHA="af0ddd06b94ad167fe7731d14091c22bfffcf95fb3ee143ab3aada4c5b58302c"
DECISION_BLOB="22a82b05c5a95c64ecf74855749003bddca8383a"
PLATFORM="6ab1d308888f7a58aa65ac1bb7c72cc4d4e94e72"
EMAIL="c4e8b29ba7ec862c75e8ee7c3fde7103c63251bd"
COMMON="c1db97f9798cdd0e9291fb943d5a1a697c2b9f48"
HEX=re.compile(r"^[0-9a-f]{40}$")
ROOTS=("app/","bootstrap/","config/","database/","lang/","public/","resources/","routes/")
EXCLUDE=("bootstrap/cache/","public/storage/","public/uploads/","public/build/","database/seeders/fixtures/")
MAX=16*1024*1024
def need(ok,msg):
    if not ok: raise SystemExit("BLOCKED: "+msg)
def path_ok(p):
    q=PurePosixPath(p)
    return str(q)==p and not q.is_absolute() and len(q.parts)>0 and all(x not in (".","..") and not x.startswith(".") for x in q.parts) and "\\" not in p and all(ord(x)>=32 for x in p)
def permitted(p):
    return path_ok(p) and (p in ("composer.json","composer.lock","package.json","package-lock.json","artisan","vite.config.js") or p.startswith(ROOTS)) and not p.startswith(EXCLUDE)
def read_safe(root,p):
    need(path_ok(p),"unsafe path")
    need(root.resolve()==root,"unsafe root")
    current=root
    for part in PurePosixPath(p).parts:
        current=current/part
        st=current.lstat()
        need(not stat.S_ISLNK(st.st_mode),"symlink: "+p)
    need(stat.S_ISREG(st.st_mode) and st.st_size<=MAX,"nonregular or large: "+p)
    with os.fdopen(os.open(current,os.O_RDONLY|os.O_NOFOLLOW),"rb") as f:
        before=os.fstat(f.fileno())
        need((before.st_dev,before.st_ino,before.st_size,before.st_mtime_ns)==(st.st_dev,st.st_ino,st.st_size,st.st_mtime_ns),"file changed: "+p)
        b=f.read(MAX+1)
        after=os.fstat(f.fileno())
    need(len(b)==st.st_size and (before.st_mtime_ns,before.st_ctime_ns,before.st_size)==(after.st_mtime_ns,after.st_ctime_ns,after.st_size),"file changed: "+p)
    return b
def blob(b):
    return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def api(path):
    result=subprocess.run(["gh","api",path],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    need(result.returncode==0,"GitHub API failed for pinned object")
    return json.loads(result.stdout)
def get_blob(sha):
    need(bool(HEX.fullmatch(sha)),"invalid blob")
    x=api(f"repos/{REPO}/git/blobs/{sha}")
    need(x.get("sha")==sha and x.get("encoding")=="base64","unexpected blob response")
    b=base64.b64decode(x["content"])
    need(blob(b)==sha,"blob fingerprint")
    return b
def tree(commit):
    c=api(f"repos/{REPO}/git/commits/{commit}")
    need(c.get("sha")==commit,"commit pin")
    t=api(f"repos/{REPO}/git/trees/{c['tree']['sha']}?recursive=1")
    need(t.get("sha")==c["tree"]["sha"] and t.get("truncated") is False,"tree pin or truncation")
    return {x["path"] for x in t["tree"] if x["type"]!="tree"}
need(os.geteuid()==0,"run with sudo")
need(SITE.is_dir() and SITE.resolve()==SITE,"site path")
need(not (SITE/"storage/framework/down").exists(),"maintenance mode")
if Path("/root/bambodia-github-auth/gh").is_dir():
    os.environ["GH_CONFIG_DIR"]="/root/bambodia-github-auth/gh"
os.environ.update(GH_PAGER="cat",GH_PROMPT_DISABLED="1",GIT_OPTIONAL_LOCKS="0")
raw=read_safe(REPORT.parent,REPORT.name)
need(hashlib.sha256(raw).hexdigest()==REPORT_SHA,"inventory report drift")
inventory=json.loads(raw)
need(inventory["platform"]==PLATFORM and inventory["email"]==EMAIL and inventory["common"]==COMMON,"inventory context")
need(inventory["counts"]=={"ABSENT_LIVE_REVIEW":11,"EMAIL_EXACT_LIVE":64,"LIVE_OVERLAY_REVIEW":68,"MATCH_ALL":606,"PLATFORM_EXACT_LIVE":144} and inventory["runtime_paths"]==893 and all(inventory["dependency_matches"].values()),"inventory acceptance")
dec=json.loads(get_blob(DECISION_BLOB))
need(dec["reportSha256"]==REPORT_SHA and len(dec["resolved"])==70 and len(dec["unresolved"])==73,"decision scope")
source={x["path"]:x for x in inventory["rows"]}
need(len(source)==len(inventory["rows"]),"duplicate inventory path")
review=dec["unresolved"]
need(len({x["path"] for x in review})==73,"duplicate review path")
need(sum(x["category"]=="LIVE_OVERLAY_REVIEW" for x in review)==62 and sum(x["category"]=="ABSENT_LIVE_REVIEW" for x in review)==11,"review category count")
# Store source diffs locally, not in terminal output or GitHub. They can include
# private source details; administrator must inspect before sharing.
out=Path(tempfile.mkdtemp(prefix="bambodia-email7b1-review-",dir="/var/tmp"))
os.chmod(out,0o700)
def save(name,content):
    dest=out/name
    fd=os.open(dest,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    with os.fdopen(fd,"wb") as f: f.write(content)
records=[]
for i,row in enumerate(review,1):
    p=row["path"]; need(permitted(p),"path outside scope")
    original=source.get(p)
    need(original is not None and all(original[k]==row[k] for k in ("common","platform","email","live","category")),"inventory row mismatch: "+p)
    if row["category"]=="ABSENT_LIVE_REVIEW":
        need(not os.path.lexists(SITE/p),"previously absent path appeared: "+p)
        records.append({"path":p,"category":"ABSENT_LIVE_REVIEW","platform":row["platform"]})
        print("ABSENT_CONFIRMED|"+p,flush=True)
        continue
    live=read_safe(SITE,p)
    need(blob(live)==row["live"],"live drift: "+p)
    prior=row["platform"] if row["platform"]!="ABSENT" else row["email"]
    before=b"" if prior=="ABSENT" else get_blob(prior)
    try:
        old=before.decode("utf-8")
        new=live.decode("utf-8")
    except UnicodeDecodeError:
        records.append({"path":p,"category":"NON_UTF8_REVIEW","live":row["live"]})
        print("NON_UTF8_REVIEW|"+p,flush=True)
        continue
    # Always require manual review. Secret-pattern detection is not a guarantee.
    patch="".join(difflib.unified_diff(old.splitlines(keepends=True),new.splitlines(keepends=True),fromfile="platform/"+p,tofile="live/"+p,n=3))
    name=f"{i:03d}.patch"
    save(name,patch.encode())
    records.append({"path":p,"category":"PRIVATE_DIFF_READY","base_blob":prior,"live_blob":row["live"],"patch":name,"patch_sha256":hashlib.sha256(patch.encode()).hexdigest()})
    print("DIFF_READY|"+name+"|"+p+"|"+row["live"],flush=True)
# Bounded discovery of extra source code, not uploads, private storage or env.
known=tree(PLATFORM)|tree(EMAIL)|tree(COMMON)
known.update(inventory["rows"][i]["path"] for i in range(len(inventory["rows"])))
extra=[]
for relroot in ("app","bootstrap","config","database/migrations","routes","resources/views"):
    root=SITE/relroot
    if not root.exists(): continue
    need(root.resolve()==root,"unexpected source root symlink")
    for directory,dirs,files in os.walk(root,followlinks=False):
        dirs[:]=sorted(d for d in dirs if not d.startswith(".") and d!="cache" and not (Path(directory)/d).is_symlink())
        for name in sorted(files):
            if name.startswith(".") or not name.endswith(".php"): continue
            path=Path(directory)/name
            p=path.relative_to(SITE).as_posix()
            if p in known or not permitted(p): continue
            if path.is_symlink():
                extra.append({"path":p,"status":"SYMLINK_REVIEW"})
                print("EXTRA_SOURCE_SYMLINK|"+p,flush=True)
                continue
            data=read_safe(SITE,p)
            h=blob(data)
            extra.append({"path":p,"blob":h,"status":"UNTRACKED_SOURCE_REVIEW"})
            print("EXTRA_SOURCE|"+p+"|"+h,flush=True)
report={"inventory_sha256":REPORT_SHA,"decision_blob":DECISION_BLOB,"rows":records,"extra_source":extra,"scope":"private diffs for exact 62 unresolved tracked overlays, 11 absent checks, bounded extra PHP path inventory; no file upload"}
save("review.json",(json.dumps(report,indent=2,sort_keys=True)+"\n").encode())
print("REVIEW_DIRECTORY="+str(out))
print("REVIEW_INDEX_SHA256="+hashlib.sha256((out/"review.json").read_bytes()).hexdigest())
print("TRACKED_OVERLAY_REVIEW=62/62")
print("ABSENT_PATH_CHECKS=11/11")
print("EXTRA_SOURCE_PATHS="+str(len(extra)))
print("PRODUCTION_WRITES=NONE; DB_ACCESSED=NO; SOURCE_UPLOADED=NO; MERGE=NONE; DEPLOY=NONE")
print("PRIVATE_DIFF_REVIEW_REQUIRED=YES")
print("EMAIL7B1_DISCREPANCY_CAPTURE=PASS")
