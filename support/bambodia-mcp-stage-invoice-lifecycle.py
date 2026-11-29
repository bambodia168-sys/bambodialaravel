#!/usr/bin/env python3
"""Stage-only additive lifecycle controller overlay; no live installation."""
import argparse
import importlib.util
from pathlib import Path
import re
import subprocess
import tempfile

ROOT=Path(__file__).parent
spec=importlib.util.spec_from_file_location("invoice_write",ROOT/"bambodia-mcp-stage-invoice-write.py")
prior=importlib.util.module_from_spec(spec);spec.loader.exec_module(prior)
EXPECTED="97996e712c04b1cabe2647aecedd56e64f5dcd8c"
READ=("bambodia_invoice_issue_preview","bambodia_invoice_document_get")
WRITE=("bambodia_invoice_issue","bambodia_invoice_void")
NAMES=READ+WRITE
CLASS=b"\\App\\Support\\Mcp\\InvoiceLifecycleTools"
OLD_WRITES=prior.OLD_WRITES[:-2]+b","+prior.prior.names(prior.NAMES)+b"];"
OLD_SECURITY=prior.OLD_SECURITY.removesuffix(b"        ];")+b"            "+prior.prior.names(prior.NAMES)+b",\n        ];"
DISPATCH=b"            "+b",\n            ".join(b"'"+n.encode()+b"'" for n in NAMES)+b" => app("+CLASS+b"::class)->call($name, $args, $owner, $token->allows('mcp.read'), $token->allows('mcp.write')),\n"
DEFINITION=b"        $base = [...$base, ..."+CLASS+b"::definitions((bool) config('mcp.production_writes_enabled', false))];\n"

def stage(source):
    for anchor in (prior.DISPATCH,prior.DEFINITION,prior.read.DISPATCH,prior.read.DEFINITION,OLD_WRITES,OLD_SECURITY):
        if source.count(anchor)!=1: raise ValueError("Unique accepted 45-tool anchors required")
    for n in NAMES:
        if re.search(rb"['\"]"+n.encode()+rb"['\"]",source): raise ValueError("Already integrated")
    changes=[(prior.DISPATCH,DISPATCH+prior.DISPATCH),(prior.DEFINITION,DEFINITION+prior.DEFINITION),
             (OLD_WRITES,OLD_WRITES[:-2]+b","+prior.prior.names(WRITE)+b"];"),
             (OLD_SECURITY,OLD_SECURITY.removesuffix(b"        ];")+b"            "+prior.prior.names(WRITE)+b",\n        ];")]
    result=source
    for old,new in changes: result=result.replace(old,new,1)
    for n in NAMES:
        if result.count(b"'"+n.encode()+b"'")!=(3 if n in WRITE else 1): raise ValueError("Missing authorization anchor")
    restored=result
    for old,new in reversed(changes):
        if restored.count(new)!=1: raise ValueError("Ambiguous change")
        restored=restored.replace(new,old,1)
    if restored!=source: raise ValueError("Unrelated bytes changed")
    return result

def self_test():
    p=prior.prior
    fixture=(ROOT/"bambodia-mcp-phase3-controller-fixture.php").read_bytes()
    base=prior.stage(prior.read.stage(p.stage(p.project.stage(p.commerce.stage(p.phase3.stage(fixture))))))
    candidate=stage(base)
    for bad in (candidate,base+prior.DISPATCH,base.replace(OLD_SECURITY,b""),base.replace(OLD_WRITES,b"")):
        try: stage(bad)
        except ValueError: continue
        raise AssertionError("Unsafe overlay accepted")
    with tempfile.TemporaryDirectory() as tmp:
        a=Path(tmp)/"before.php";b=Path(tmp)/"after.php"
        a.write_bytes(base);b.write_bytes(candidate)
        for f in (a,b): subprocess.run(["php","-l",str(f)],check=True)
        subprocess.run(["php",str(ROOT/"bambodia-mcp-phase4f7-controller-harness.php"),str(a),str(b)],check=True)
    print("MCP_LIFECYCLE_ADDITIVE_OVERLAY=PASS")

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source",type=Path);p.add_argument("--output",type=Path);p.add_argument("--self-test",action="store_true")
    a=p.parse_args()
    if a.self_test: self_test();return
    if not a.source or not a.output or a.source.is_symlink() or a.output.exists() or a.output.is_symlink() or a.source.resolve()==a.output.resolve():
        p.error("Require separate new staging output")
    source=a.source.read_bytes()
    if prior.commerce.blob(source)!=EXPECTED:p.error("Exact approved 45-tool controller required")
    result=stage(source)
    with a.output.open("xb") as f:f.write(result)
    print("SOURCE_BLOB="+prior.commerce.blob(source))
    print("CANDIDATE_BLOB="+prior.commerce.blob(result))
    print("PRODUCTION_FILES_MODIFIED=0")
if __name__=="__main__":main()
