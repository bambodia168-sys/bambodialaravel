#!/usr/bin/env python3
"""Stage two independent milestone WRITE tools on the historical 45-tool controller.
No live installation, no invoice lifecycle activation, no source pin override.
"""
import argparse
import importlib.util
from pathlib import Path
import re
import subprocess
import tempfile

ROOT = Path(__file__).parent
spec = importlib.util.spec_from_file_location("project_write", ROOT / "bambodia-mcp-stage-project-write.py")
prior = importlib.util.module_from_spec(spec)
spec.loader.exec_module(prior)
EXPECTED = "97996e712c04b1cabe2647aecedd56e64f5dcd8c"
NAMES = ("bambodia_contract_milestone_update", "bambodia_contract_milestone_delete")
INVOICE_READ = ("bambodia_invoices_list", "bambodia_invoice_get", "bambodia_invoices_summary", "bambodia_invoice_source_preview")
INVOICE_WRITE = ("bambodia_invoice_draft_create", "bambodia_invoice_draft_update", "bambodia_invoice_draft_discard")
names = prior.names
blob = prior.commerce.blob
WRITES38 = prior.OLD_WRITES[:-2] + b"," + names(prior.NAMES) + b"];"
SECURITY38 = prior.OLD_SECURITY.removesuffix(b"        ];") + b"            " + names(prior.NAMES) + b",\n        ];"
OLD_WRITES = WRITES38[:-2] + b"," + names(INVOICE_WRITE) + b"];"
OLD_SECURITY = SECURITY38.removesuffix(b"        ];") + b"            " + names(INVOICE_WRITE) + b",\n        ];"

def dispatch(ns, klass, write):
    scopes = b"$token->allows('mcp.read')" + (b", $token->allows('mcp.write')" if write else b"")
    return b"            " + b",\n            ".join(b"'" + n.encode() + b"'" for n in ns) + b" => app(\\App\\Support\\Mcp\\" + klass + b"::class)->call($name, $args, $owner, " + scopes + b"),\n"

def definition(klass, write):
    arg = b"(bool) config('mcp.production_writes_enabled', false)" if write else b""
    return b"        $base = [...$base, ...\\App\\Support\\Mcp\\" + klass + b"::definitions(" + arg + b")];\n"

READ_DISPATCH = dispatch(INVOICE_READ, b"InvoiceReadTools", False)
WRITE_DISPATCH = dispatch(INVOICE_WRITE, b"InvoiceWriteTools", True)
READ_DEFINITION = definition(b"InvoiceReadTools", False)
WRITE_DEFINITION = definition(b"InvoiceWriteTools", True)
ADD_DISPATCH = dispatch(NAMES, b"ContractMilestoneWriteTools", True)
ADD_DEFINITION = definition(b"ContractMilestoneWriteTools", True)

def stage(source):
    anchors = (READ_DISPATCH, READ_DEFINITION, WRITE_DISPATCH, WRITE_DEFINITION,
               OLD_WRITES, OLD_SECURITY, prior.DISPATCH, prior.DEFINITION, prior.phase3.GATE)
    for anchor in anchors:
        if source.count(anchor) != 1:
            raise ValueError("Unique approved 45-tool registry and authorization anchors required")
    for name in NAMES:
        if re.search(rb"['\"]" + name.encode() + rb"['\"]", source):
            raise ValueError("Already integrated")
    changes = [
        (WRITE_DISPATCH, ADD_DISPATCH + WRITE_DISPATCH),
        (WRITE_DEFINITION, ADD_DEFINITION + WRITE_DEFINITION),
        (OLD_WRITES, OLD_WRITES[:-2] + b"," + names(NAMES) + b"];"),
        (OLD_SECURITY, OLD_SECURITY.removesuffix(b"        ];") + b"            " + names(NAMES) + b",\n        ];"),
    ]
    result = source
    for old, new in changes:
        result = result.replace(old, new, 1)
    for name in NAMES:
        if result.count(b"'" + name.encode() + b"'") != 3:
            raise ValueError("Missing dispatch or authorization")
    restored = result
    for old, new in reversed(changes):
        if restored.count(new) != 1:
            raise ValueError("Ambiguous candidate")
        restored = restored.replace(new, old, 1)
    if restored != source:
        raise ValueError("Unrelated source bytes changed")
    return result

def self_test():
    source = (ROOT / "bambodia-mcp-phase3-controller-fixture.php").read_bytes()
    source = prior.stage(prior.project.stage(prior.commerce.stage(prior.phase3.stage(source))))
    anchor = prior.commerce.DISPATCH
    source = source.replace(anchor, READ_DISPATCH + WRITE_DISPATCH + anchor, 1)
    anchor = prior.commerce.DEFINITION
    source = source.replace(anchor, READ_DEFINITION + WRITE_DEFINITION + anchor, 1)
    source = source.replace(WRITES38, OLD_WRITES, 1).replace(SECURITY38, OLD_SECURITY, 1)
    candidate = stage(source)
    for bad in (candidate, source + WRITE_DISPATCH, source.replace(OLD_SECURITY, b""), source.replace(prior.phase3.GATE, b"")):
        try:
            stage(bad)
        except ValueError:
            continue
        raise AssertionError("Unsafe stage accepted")
    with tempfile.TemporaryDirectory() as tmp:
        old, new = Path(tmp) / "before.php", Path(tmp) / "after.php"
        old.write_bytes(source)
        new.write_bytes(candidate)
        for path in (old, new):
            subprocess.run(["php", "-l", str(path)], check=True)
        subprocess.run(["php", str(ROOT / "bambodia-mcp-phase5a2-registry-harness.php"), str(old), str(new)], check=True)
    print("PHASE5A2_SYNTHETIC_REGISTRY=PASS")

def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument("--source", type=Path)
    p.add_argument("--output", type=Path)
    p.add_argument("--self-test", action="store_true")
    a = p.parse_args()
    if a.self_test:
        self_test()
        return
    if not a.source or not a.output or a.source.is_symlink() or not a.source.is_file() or a.output.exists() or a.output.is_symlink() or a.source.resolve() == a.output.resolve():
        p.error("Require a regular source file and separate new staging output")
    source = a.source.read_bytes()
    if blob(source) != EXPECTED:
        p.error("Exact historically approved 45-tool controller required; reconcile actual source before staging")
    candidate = stage(source)
    with a.output.open("xb") as f:
        f.write(candidate)
    print("SOURCE_BLOB=" + blob(source))
    print("CANDIDATE_BLOB=" + blob(candidate))
    print("PRODUCTION_FILES_MODIFIED=0")

if __name__ == "__main__":
    main()
