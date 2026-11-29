#!/usr/bin/env python3
"""CI-only static package consistency check, never executes host operator."""
import hashlib,re
from pathlib import Path
root=Path(__file__).resolve().parents[2]
s=(root/"support/operator/bambodia-phase4f7a-isolated-oauth.sh").read_text()
def blob(p):
    data=(root/p).read_bytes()
    return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def demand(ok,why):
    if not ok: raise ValueError(why)
for key,path in {"HARNESS_BLOB":"support/operator/BambodiaPhase4F7AIsolatedOAuthTest.php",
    "RACE_BLOB":"support/operator/bambodia-phase4f7a-adapter-races.php",
    "AUDIT_PATCH_BLOB":"support/operator/bambodia-phase4f7a-audit.py",
    "AUDIT_CANDIDATE":"app/Models/AuditEvent.php"}.items():
    demand(re.search(r"^"+key+r"=([a-f0-9]{40})$",s,re.M).group(1)==blob(path),"Pin mismatch: "+path)
files=re.findall(r"^  '([^'|]+)\|(-|[a-f0-9]{40})\|([a-f0-9]{40})'$",s,re.M)
patches=re.findall(r"^  '([^'|]+)\|([a-f0-9]{40})'$",s,re.M)
demand(len(files)==23 and len(patches)==8,"Unexpected manifest size")
for path,base,digest in files:
    demand(blob(path)==digest,"Candidate drift: "+path)
for path,digest in patches:
    demand(blob(path)==digest,"Overlay dependency drift: "+path)
demand("CONTROLLER_BLOB=97996e712c04b1cabe2647aecedd56e64f5dcd8c" in s,"Controller pin")
demand("AUDIT_LIVE=39b2103391358fcb8bf03af677beb08840fb3cab" in s,"Audit pin")
demand("PHASE4F7A_ACTUAL_OAUTH_ACCEPTANCE=PASS" in s and "HTTP_BEARER_CONCURRENCY=NOT_TESTED" in s,"Evidence boundaries")
demand("--deploy)" not in s and "--apply)" not in s,"Forbidden mode")
print("PHASE4F7A_PACKAGE_PINS=PASS")
