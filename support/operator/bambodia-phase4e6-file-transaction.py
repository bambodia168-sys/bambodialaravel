#!/usr/bin/env python3
"""Exact-manifest code transaction; no database or service actions."""
import argparse, hashlib, json, os, pathlib, re, stat, tempfile
LIVE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
STAGE=pathlib.Path("/var/tmp/bambodia-phase4e6-review.c95j8u1o")
STAGE_SHA="84ff6b23fb598eb712684e08a4224757892460d9d14a5bfa89112f4bdaa535d9"
PINS={"app/Http/Controllers/Api/BambodiaMcpController.php":["a302fa364f1f52b6320b77688b7595b91894ca13","97996e712c04b1cabe2647aecedd56e64f5dcd8c"],"app/Http/Controllers/MarketplaceInvoiceController.php":[None,"2bf546984470f632737f7466ab6808206bc77060"],"app/Models/AuditEvent.php":["430b4d81e53934a78b3c0ed74a087a36a0376566","39b2103391358fcb8bf03af677beb08840fb3cab"],"app/Models/MarketplaceInvoice.php":[None,"a791525667e3ab195c62bce7e42a29817680a678"],"app/Models/MarketplaceInvoiceItem.php":[None,"629bb895e6d970b5bee54cbc472d7b86f3f071ad"],"app/Policies/MarketplaceInvoicePolicy.php":[None,"3f16123ee1794933dbca1a7ada4a54fb2e052fad"],"app/Support/Invoices/InvoiceDraftService.php":[None,"86e043a56bf764952f7d6cf1988b3b7088fc3b09"],"app/Support/Invoices/InvoiceMoney.php":[None,"d393ddf8dc7f2a471a3404022dc8e98118447da6"],"app/Support/Mcp/InvoiceReadTools.php":[None,"3a1830746923cc7a78a20970143a57ec87119e05"],"app/Support/Mcp/InvoiceWriteTools.php":[None,"259f8cfe1c60d261584199cf6483c57fa5636ccc"],"config/invoices.php":[None,"7f86f47b819152e628ee999ad88dd3efe54d70d5"],"database/migrations/2026_11_28_120000_create_marketplace_invoice_foundation.php":[None,"c70ab314663276fa5a715513f7576068835461df"],"public/css/native-invoices.css":[None,"570a170475b0b7c4dd75705e327499e0df352e79"],"public/js/creator-studio-analytics.js":["ac2c82e555319ee89fd0e12845944fdf9558a6c9","bc3f55e18987564b278516bb9de6dc54e401d964"],"resources/views/account/studio.blade.php":["eab0ca6accc64a81b88df708ba312c62814a4344","df8ac3b1bf234dd5b0fc2954ddde3e3444464df4"],"resources/views/invoices/index.blade.php":[None,"275096c75a9c38fc43669427e69a33b42c7dff14"],"resources/views/invoices/preview.blade.php":[None,"56260e9f8b9269e02d1759c038de5d4299b6e589"],"resources/views/invoices/show.blade.php":[None,"98fe06f3ab2b736d5bd50bf46b892ee2abae0054"],"resources/views/layouts/workspace.blade.php":["378f2411d646bce1a9c1c227109627fd9d7ac58f","f357adb0b0ccb6e824614b9e195d5b7df6502601"],"routes/web.php":["375dc03d5d0cca5e4e584f997501d5b528bca29a","d622b26ff1dffaee4620f1c3ed59432d4d5384f3"]}
MIGRATION="database/migrations/2026_11_28_120000_create_marketplace_invoice_foundation.php"

def need(ok,label):
    if not ok: raise RuntimeError(label)
def sha(data): return hashlib.sha256(data).hexdigest()
def blob(data): return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def safe(root,rel):
    p=pathlib.PurePosixPath(rel)
    need(not p.is_absolute() and p.parts and ".." not in p.parts,"UNSAFE_PATH")
    cur=root
    for part in p.parts:
        cur=cur/part
        need(not cur.is_symlink(),"SYMLINK:"+rel)
    return cur
def read(p):
    need(p.is_file() and not p.is_symlink() and p.stat().st_nlink==1,"UNSAFE_FILE:"+str(p))
    return p.read_bytes()
def check_manifest(root,manifest,expected=None):
    data=read(manifest)
    if expected: need(sha(data)==expected,"MANIFEST_PIN")
    seen=set()
    for line in data.decode().splitlines():
        m=re.fullmatch(r"([a-f0-9]{64})  (.+)",line)
        need(m and m[2] not in seen,"MANIFEST_FORMAT")
        seen.add(m[2]);need(sha(read(safe(root,m[2])))==m[1],"MANIFEST_CONTENT:"+m[2])
    return seen
def stage_records(stage,expected=PINS,pin=STAGE_SHA):
    need(stage.resolve()==stage and stage.is_dir(),"STAGE_IDENTITY")
    if pin: need(stage.stat().st_uid==0 and stat.S_IMODE(stage.stat().st_mode)==0o700,"STAGE_MODE")
    names=check_manifest(stage,stage/"manifest.sha256",pin)
    need(not any(p.is_symlink() for p in stage.rglob("*")),"STAGE_SYMLINK")
    need(names=={"release.json"}|{"candidate/"+p for p in expected}|{"baseline/"+p for p,(b,a) in expected.items() if b is not None},"STAGE_FILE_SET")
    need({str(p.relative_to(stage)) for p in stage.rglob("*") if p.is_file()}==names|{"manifest.sha256"},"EXTRA_STAGE_FILES")
    m=json.loads(read(stage/"release.json"))
    need(m["flags"]=={"INVOICES_ENABLED":False,"INVOICES_DRAFT_WRITES_ENABLED":False},"FLAGS")
    need(len(m["files"])==len(expected) and {x["path"]:[x["before_blob"],x["after_blob"]] for x in m["files"]}==expected,"EXACT_PINS")
    for p,(before,after) in expected.items():
        need(blob(read(safe(stage,"candidate/"+p)))==after,"CANDIDATE:"+p)
        if before is not None: need(blob(read(safe(stage,"baseline/"+p)))==before,"BASELINE:"+p)
    return expected

def state(root,p,pins):
    target=safe(root,p)
    if not target.exists(): return "absent"
    got=blob(read(target)); before,after=pins[p]
    if got==before: return "baseline"
    if got==after: return "candidate"
    raise RuntimeError("UNKNOWN_LIVE_BYTES:"+p)
def verify(root,pins,phase):
    need(root.is_dir() and root.resolve()==root,"ROOT_IDENTITY")
    for p,(before,after) in pins.items():
        need(state(root,p,pins)==("candidate" if phase=="candidate" else "baseline" if before else "absent"),"UNEXPECTED_STATE:"+p)
def metadata(p):
    s=p.stat()
    need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and not s.st_mode&0o7000,"UNSAFE_METADATA")
    need(not os.listxattr(p),"EXTENDED_ATTRIBUTES_REVIEW:"+str(p))
    return [s.st_uid,s.st_gid,stat.S_IMODE(s.st_mode)]
def sync_dir(p):
    fd=os.open(p,os.O_RDONLY|os.O_DIRECTORY)
    try: os.fsync(fd)
    finally: os.close(fd)
def atomic(target,data,meta):
    fd,name=tempfile.mkstemp(prefix=".phase4e6-",dir=target.parent)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data); f.flush()
            if os.geteuid()==0: os.fchown(f.fileno(),meta[0],meta[1])
            os.fchmod(f.fileno(),meta[2]);os.fsync(f.fileno())
        os.replace(name,target);sync_dir(target.parent)
    finally:
        if os.path.exists(name): os.unlink(name)
def save_journal(journal,data):
    atomic(journal/"state.json",(json.dumps(data,sort_keys=True)+"\n").encode(),[os.geteuid(),os.getegid(),0o600])
def prepare(root,journal,pins):
    verify(root,pins,"baseline")
    need(not journal.exists() and not journal.is_symlink(),"JOURNAL_EXISTS")
    journal.mkdir(mode=0o700)
    record={"root":str(root),"files":{},"created_dirs":[],"phase":"prepared"}
    for p,(before,after) in pins.items():
        target=safe(root,p)
        if before:
            record["files"][p]=metadata(target)
        else:
            parent=target.parent
            while not parent.exists(): parent=parent.parent
            need(parent.is_dir(),"PARENT_TYPE")
            need("system.posix_acl_default" not in os.listxattr(parent),"DEFAULT_ACL_REVIEW:"+p)
            st=parent.stat(); record["files"][p]=[st.st_uid,st.st_gid,0o644]
    save_journal(journal,record)
    return record
def load_journal(root,journal,pins):
    need(journal.resolve()==journal and journal.is_dir() and stat.S_IMODE(journal.stat().st_mode)==0o700 and journal.stat().st_uid==os.geteuid(),"JOURNAL_IDENTITY")
    r=json.loads(read(journal/"state.json"))
    need(r["root"]==str(root) and set(r["files"])==set(pins),"JOURNAL_SCOPE")
    return r
def apply(root,stage,journal,pins,fail_after=None):
    r=prepare(root,journal,pins)
    r["phase"]="applying";save_journal(journal,r)
    order=sorted(pins,key=lambda p:(pins[p][0] is not None,p))
    for i,p in enumerate(order):
        target=safe(root,p);before,after=pins[p]
        need(state(root,p,pins)==("baseline" if before else "absent"),"PRE_APPLY_DRIFT:"+p)
        missing=[];cur=target.parent
        while not cur.exists(): missing.append(cur);cur=cur.parent
        for d in reversed(missing):
            r["created_dirs"].append(str(d.relative_to(root)));save_journal(journal,r)
            st=d.parent.stat(); d.mkdir(mode=0o755)
            if os.geteuid()==0: os.chown(d,st.st_uid,st.st_gid)
            os.chmod(d,0o755);sync_dir(d.parent)
        atomic(target,read(safe(stage,"candidate/"+p)),r["files"][p])
        need(state(root,p,pins)=="candidate" and metadata(target)==r["files"][p],"POST_APPLY_DRIFT:"+p)
        if fail_after==i+1: raise RuntimeError("INJECTED_INTERRUPTION")
    verify(root,pins,"candidate")
    r["phase"]="code_installed";save_journal(journal,r)
def rollback(root,stage,journal,pins):
    r=load_journal(root,journal,pins)
    # Inspect every path before mutating any; unknown bytes are never overwritten.
    for p,(before,after) in pins.items():
        st=state(root,p,pins)
        need(st in (("baseline","candidate") if before else ("absent","candidate")),"ROLLBACK_STATE:"+p)
        if st!="absent": need(metadata(safe(root,p))==r["files"][p],"ROLLBACK_METADATA:"+p)
    r["phase"]="rolling_back";save_journal(journal,r)
    order=sorted(pins,key=lambda p:(pins[p][0] is None,p))
    for p in order:
        target=safe(root,p);before,after=pins[p]
        if state(root,p,pins)=="candidate":
            if before: atomic(target,read(safe(stage,"baseline/"+p)),r["files"][p])
            else: target.unlink();sync_dir(target.parent)
    for rel in reversed(r["created_dirs"]):
        d=safe(root,rel)
        if d.is_dir() and not any(d.iterdir()): d.rmdir();sync_dir(d.parent)
    verify(root,pins,"baseline")
    r["phase"]="code_rolled_back";save_journal(journal,r)
def fixture(stage,root,pins):
    for p,(b,a) in pins.items():
        if b:
            target=safe(root,p);target.parent.mkdir(parents=True,exist_ok=True)
            target.write_bytes(read(safe(stage,"baseline/"+p)));target.chmod(0o640)
    (root/"unrelated.txt").write_text("preserve")
def exercise(stage,pins):
    with tempfile.TemporaryDirectory(prefix="phase4e6-file-rehearsal-") as tmp:
        base=pathlib.Path(tmp);root=base/"site";root.mkdir();fixture(stage,root,pins)
        apply(root,stage,base/"journal",pins);rollback(root,stage,base/"journal",pins)
        need((root/"unrelated.txt").read_text()=="preserve","UNRELATED_FILE")
        for i in range(1,len(pins)+1):
            journal=base/("interrupt-"+str(i))
            try: apply(root,stage,journal,pins,fail_after=i)
            except RuntimeError as e: need(str(e)=="INJECTED_INTERRUPTION","UNEXPECTED_FAILURE")
            else: raise RuntimeError("INJECTION_NOT_TRIGGERED")
            rollback(root,stage,journal,pins)
        journal=base/"drift";apply(root,stage,journal,pins)
        p=next(iter(pins));t=safe(root,p);original=t.read_bytes();t.write_bytes(b"unknown")
        try: rollback(root,stage,journal,pins)
        except RuntimeError as e: need(str(e).startswith("UNKNOWN_LIVE_BYTES"),"WRONG_DRIFT_FAILURE")
        else: raise RuntimeError("UNSAFE_ROLLBACK")
        need(t.read_bytes()==b"unknown","DRIFT_OVERWRITTEN")
        t.write_bytes(original);rollback(root,stage,journal,pins)
        # Reject a symlink at a new target, including a dangling symlink.
        p=next(p for p,(b,a) in pins.items() if b is None);t=safe(root,p);t.parent.mkdir(parents=True,exist_ok=True);t.symlink_to(base/"missing")
        try: verify(root,pins,"baseline")
        except RuntimeError as e: need(str(e).startswith("SYMLINK"),"WRONG_SYMLINK_FAILURE")
        else: raise RuntimeError("SYMLINK_ACCEPTED")
    print("FILE_TRANSACTION_REHEARSAL=PASS")
    print("INTERRUPTED_APPLY_RECOVERY="+str(len(pins))+"/"+str(len(pins)))
    print("UNKNOWN_DRIFT_AND_SYMLINK_REJECTION=PASS")
def selftest():
    with tempfile.TemporaryDirectory() as tmp:
        stage=pathlib.Path(tmp);pins={}
        for i,p in enumerate(PINS):
            before=None if PINS[p][0] is None else ("old"+str(i)).encode()
            after=("new"+str(i)).encode();pins[p]=[blob(before) if before else None,blob(after)]
            for kind,data in (("baseline",before),("candidate",after)):
                if data is not None:
                    t=stage/kind/p;t.parent.mkdir(parents=True,exist_ok=True);t.write_bytes(data)
        exercise(stage,pins)
if __name__=="__main__":
    parser=argparse.ArgumentParser()
    parser.add_argument("mode",choices=["--self-test","--rehearse","--verify-baseline"],nargs="?")
    # Explicit modes are parsed as options rather than positional flags.
    import sys
    try:
        need(len(sys.argv)==2,"USAGE")
        mode=sys.argv[1]
        if mode=="--self-test": selftest()
        elif mode=="--rehearse": exercise(STAGE,stage_records(STAGE))
        elif mode=="--verify-baseline": verify(LIVE,stage_records(STAGE),"baseline");print("RELEASE_BASELINE=PASS")
        else: raise RuntimeError("USAGE")
    except Exception as e:
        print("FILE_TRANSACTION_BLOCKED="+str(e),file=sys.stderr);sys.exit(1)
