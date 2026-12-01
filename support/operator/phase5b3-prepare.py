#!/usr/bin/env python3
"""Derive a disposable, milestone-only HTTP acceptance package from sealed inputs."""
import hashlib
import importlib.util
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

sys.dont_write_bytecode=True
REPO="bambodia168-sys/bambodialaravel"
PR="75c52ec511eaefbebd912925ebf5d405a6ed35f6"
STAGE=Path("/var/tmp/bambodia-phase4f7a-review.oMzjSQ8L")
OLD=Path("/var/tmp/bambodia-phase4f8a-package.QHwwaxY5")
MANIFEST="5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0"
CONTROLLER="app/Http/Controllers/Api/BambodiaMcpController.php"
AUDIT="app/Models/AuditEvent.php"
NATIVE="app/Http/Controllers/FreelanceContractController.php"
FILES={
    NATIVE: "01c304256c8bcf180a1d339f651bee8de63e8574",
    "app/Support/Mcp/ContractMilestoneWriteTools.php":"ba007af69a4a578130f5bdf6ba5bc151783dd351",
    "app/Support/Contracts/DraftMilestoneService.php":"b792b431388858518f250cc66bc1a79f9f92d75d",
    "config/mcp_contract_drafts.php":"7586add724fc88ce8d0199ceac5a8d80d2f9e5a8",
}
PINS={
    "bambodia-phase4f8a-isolated-http.sh":"78bec8d5c6af7a5e011f7f42586aacbb78b00662",
    "BambodiaPhase4F8AHttpConcurrency.php":"a6ebea12375872d2a8bb7316cc66058028a4b663",
    "bambodia-phase4f8a-curl-check.php":"2b73864366b7ee30df24f617e4a9477f63fa4cdf",
    "bambodia-phase4f8a-http-router.php":"ba0780f9b82671c6b35f9ca5a5de49f0347fe44b",
    "bambodia-phase4f8a-http-diagnostics.php":"d398a384edf331c58fb928531d1a6abc6e51cefd",
    "bambodia-phase4f8a-generate.py":"cdc9bde1eaa4bae7b2ef0d29da510d7a11c9db4b",
}
MARKERS="PHASE5B3_REGISTRIES_45_47_49_51 PHASE5B3_INDEPENDENT_GATES PHASE5B3_UPDATE_REPLAY_LOCK_AUDIT PHASE5B3_DELETE_REPLAY_LOCK_AUDIT PHASE5B3_SCOPE_OWNER_STATE_BUDGET PHASE5B3_PROTECTED_COMMERCE_NOTIFICATIONS PHASE5B3_REVOKED_REPLAY_DENIED"
def need(ok,msg):
    if not ok:raise SystemExit("PHASE5B3_BLOCKED="+msg)
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def checked(p,expected):
    need(p.is_file() and not p.is_symlink(),"UNSAFE_"+str(p))
    b=p.read_bytes();need(blob(b)==expected,"BLOB_DRIFT_"+str(p));return b
def change(b,a,c):
    need(b.count(a)==1,"ANCHOR_DRIFT_"+repr(a[:100]))
    out=b.replace(a,c,1)
    need(out.count(c)==1 and out.replace(c,a,1)==b,"NON_REVERSIBLE_CHANGE")
    return out
def put(p,b):
    p.parent.mkdir(parents=True,exist_ok=True)
    with p.open("xb") as f:f.write(b)
    p.chmod(0o600)
def download(path,expected):
    b=subprocess.check_output(["curl","-fLsS","--retry","3","--connect-timeout","15","--max-time","120",
        "https://raw.githubusercontent.com/"+REPO+"/"+PR+"/"+path])
    need(blob(b)==expected,"PR_BLOB_DRIFT_"+path)
    return b
def load(p,name):
    spec=importlib.util.spec_from_file_location(name,p)
    m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
def audit(b):
    events=[b"contract.milestone.updated",b"mcp.phase5a.contract_milestone_update",b"mcp.phase5a.contract_milestone_delete"]
    anchor=b"        'contract.milestone.removed',\n"
    for event in events:need(b.count(b"'"+event+b"'")==0,"AUDIT_EVENT_ALREADY_PRESENT")
    return change(b,anchor,anchor+b"".join(b"        '"+e+b"',\n" for e in events))
def main():
    need(os.geteuid()==0 and len(sys.argv)==2,"ROOT_AND_TEST_FRAGMENT_REQUIRED")
    os.umask(0o077)
    for p in (STAGE,OLD):
        need(p.is_dir() and not p.is_symlink() and p.stat().st_uid==0 and p.stat().st_mode&0o777==0o700,"UNSAFE_INPUT")
    manifest=STAGE/"manifest.sha256"
    need(not manifest.is_symlink() and hashlib.sha256(manifest.read_bytes()).hexdigest()==MANIFEST,"MANIFEST_DRIFT")
    need(len(manifest.read_bytes().splitlines())==713,"MANIFEST_COUNT")
    actual=[]
    for name in ("source","candidate","verified"):
        root=STAGE/name
        need(root.is_dir() and not root.is_symlink(),"STAGE_DIRECTORY")
        for p in root.rglob("*"):
            need(not p.is_symlink() and (p.is_file() or p.is_dir()),"STAGE_UNSAFE_ENTRY")
            if p.is_file():actual.append(p.relative_to(STAGE).as_posix())
    records=manifest.read_text().splitlines()
    need(all(re.fullmatch(r"[0-9a-f]{64}  (?:source|candidate|verified)/[^\n]+",v) for v in records),"MANIFEST_FORMAT")
    need(sorted(v[66:] for v in records)==sorted(actual),"MANIFEST_FILE_SET_DRIFT")
    subprocess.run(["sha256sum","--check","--strict","--status","manifest.sha256"],cwd=STAGE,check=True)
    originals={n:checked(OLD/"support/operator"/n,h) for n,h in PINS.items()}
    base=checked(STAGE/"source"/CONTROLLER,"97996e712c04b1cabe2647aecedd56e64f5dcd8c")
    accepted=checked(STAGE/"candidate"/CONTROLLER,"ac5287b70324c7489118e673e2bd423321ae482f")
    a45=checked(STAGE/"source"/AUDIT,"39b2103391358fcb8bf03af677beb08840fb3cab")
    a49=checked(STAGE/"candidate"/AUDIT,"0810fe806acb82e010994eeb76f95c8103281c5c")
    checked(STAGE/"source"/NATIVE,"33155fc623509db1bc83cd23c327392d24b9ec63")
    for path in FILES:
        if path!=NATIVE:need(not (STAGE/"source"/path).exists(),"UNEXPECTED_EXISTING_"+path)
    pkg=Path(tempfile.mkdtemp(prefix="bambodia-phase4f8a-package.",dir="/var/tmp"))
    print("PACKAGE="+str(pkg),flush=True)
    scripts=pkg/"registry"
    for p in (STAGE/"verified").glob("bambodia-mcp-stage-*.py"):
        put(scripts/p.name,p.read_bytes())
    stage_name="bambodia-mcp-stage-phase5a2-milestones.py"
    put(scripts/stage_name,download("support/"+stage_name,"14d154baa7460ef9b3c4cabeddeb53dd7d0e205c"))
    m=load(scripts/stage_name,"milestone")
    l=load(scripts/"bambodia-mcp-stage-invoice-lifecycle.py","lifecycle")
    need(l.stage(base)==accepted,"ACCEPTED_49_REPRODUCTION")
    c47=m.stage(base)
    old_w,old_s=m.OLD_WRITES,m.OLD_SECURITY
    m.OLD_WRITES=old_w[:-2]+b","+m.names(l.WRITE)+b"];"
    m.OLD_SECURITY=old_s.removesuffix(b"        ];")+b"            "+m.names(l.WRITE)+b",\n        ];"
    c51=m.stage(accepted)
    m.OLD_WRITES,m.OLD_SECURITY=old_w,old_s
    overlay={CONTROLLER:c51,AUDIT:audit(a49),**{p:download(p,h) for p,h in FILES.items()}}
    put(pkg/"independent47"/CONTROLLER,c47);put(pkg/"independent47"/AUDIT,audit(a45))
    for p,b in overlay.items():put(pkg/"overlay"/p,b);print("OVERLAY_BLOB="+blob(b)+" "+p)
    print("CONTROLLER_47_BLOB="+blob(c47));print("AUDIT_47_BLOB="+blob(audit(a45)))
    print("ACCEPTED_49_REPRODUCTION=PASS")
    trait="BambodiaPhase4F8AHttpConcurrency.php";router="bambodia-phase4f8a-http-router.php";op="bambodia-phase4f8a-isolated-http.sh"
    fragment=checked(Path(sys.argv[1]),"aa80ca5e8f698f3a2aaaa88861b2928541efaa1e")
    need(fragment.startswith(b"    private function phase5b3Rows()") and fragment.endswith(b"\n"),"INVALID_TEST_FRAGMENT")
    # Append new test method inside the accepted trait, leaving invoice methods intact.
    original=originals[trait];need(original.endswith(b"}\n"),"TRAIT_END")
    originals[trait]=original[:-2]+b"\n"+fragment+b"}\n"
    originals[router]=change(originals[router],b"\\Illuminate\\Support\\Facades\\Http::preventStrayRequests();",
        b"config(['mcp_contract_drafts.milestone_writes_enabled'=>true]);\n\\Illuminate\\Support\\Facades\\Http::preventStrayRequests();")
    operator=originals[op]
    for key,name in (("TRAIT_BLOB",trait),("ROUTER_BLOB",router)):
        operator=change(operator,(key+"="+PINS[name]).encode(),(key+"="+blob(originals[name])).encode())
    pin_anchor=b'  check_blob "$pkg/support/operator/bambodia-phase4f8a-generate.py" "$GENERATOR_BLOB"\n'
    pin_lines=b"".join(('  check_blob "$pkg/overlay/'+p+'" '+blob(b)+'\n').encode() for p,b in overlay.items())
    operator=change(operator,pin_anchor,pin_anchor+pin_lines)
    install_anchor=b'  install -o "$uid" -g "$uid" -m 600 "$pkg/support/operator/BambodiaPhase4F8AHttpConcurrency.php"'
    install_lines=b"".join(('  install -d -o "$uid" -g "$uid" -m 700 "$run/'+str(Path(p).parent)+'"\n'
        '  install -o "$uid" -g "$uid" -m 600 "$pkg/overlay/'+p+'" "$run/'+p+'"\n'
        '  "$PHP" -l "$run/'+p+'"\n').encode() for p in overlay)
    operator=change(operator,install_anchor,install_lines+install_anchor)
    operator=change(operator,b"--filter=test_actual_concurrent_http_bearer_lifecycle",b"--filter=test_phase5b3_actual_bearer_milestone_writes")
    old_markers=b"HTTP_BEARER_REGISTRY_49 HTTP_BEARER_ISSUE_SAME_REQUEST HTTP_BEARER_ISSUE_DISTINCT_REQUEST HTTP_BEARER_VOID_SAME_REQUEST HTTP_BEARER_VOID_DISTINCT_REQUEST HTTP_BEARER_SCOPE_PARTICIPANT_STALE HTTP_BEARER_ATOMIC_AUDIT HTTP_BEARER_REVOKED_REPLAY_DENIED HTTP_BEARER_PROTECTED_COMMERCE"
    operator=change(operator,old_markers,MARKERS.encode())
    operator=change(operator,b'echo "PHASE4F8A_HTTP_BEARER_ACCEPTANCE=PASS"',b'echo "PHASE5B3_HTTP_BEARER_ACCEPTANCE=PASS"')
    operator=change(operator,b'echo "HTTP_BEARER_CONCURRENT_LOCK_WAITS=4/4"',b'echo "PHASE5B3_CONCURRENT_LOCK_WAITS=2/2"')
    originals[op]=operator
    for n,b in originals.items():put(pkg/"support/operator"/n,b)
    subprocess.run(["bash","-n",str(pkg/"support/operator"/op)],check=True)
    php="/www/server/php/85/bin/php"
    for p in [*pkg.glob("overlay/**/*.php"),*pkg.glob("independent47/**/*.php"),*pkg.glob("support/operator/*.php")]:
        subprocess.run([php,"-l",str(p)],check=True)
    print("PHASE5B3_PACKAGE_PREPARED=PASS")
    print("PRODUCTION_FILES_MODIFIED=0")
    print("RUN_OPERATOR="+str(pkg/"support/operator"/op))
if __name__=="__main__":main()
