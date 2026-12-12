#!/usr/bin/env python3
"""New operator tests only, isolated synthetic data and temporary files."""
import importlib.util, pathlib, tempfile, os, json, subprocess
root=pathlib.Path(__file__).resolve().parents[3]
spec=importlib.util.spec_from_file_location("deploy",root/"support/operator/phase7h2-deploy.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
assert len(m.FILES)==16 and len(m.MIGRATIONS)==3 and len(m.REPLACE)==2
assert m.blob((root/"support/operator/phase7h2-deployment-probe.php").read_bytes())==m.PROBE_BLOB
for rel,h in m.FILES.items():assert m.blob((root/rel).read_bytes())==h,rel
def denied(fn):
    try:fn()
    except SystemExit:return
    raise AssertionError("expected rejection")
m.privileges(["GRANT ALL PRIVILEGES ON "+chr(96)+"fixture"+chr(96)+".* TO 'fixture'@'localhost'"],"fixture")
m.privileges(["GRANT CREATE, ALTER, INDEX, SELECT, REFERENCES, INSERT ON fixture.* TO 'fixture'@'localhost'"],"fixture")
denied(lambda:m.privileges(["GRANT SELECT, INSERT ON fixture.* TO 'fixture'@'localhost'"],"fixture"))
denied(lambda:m.privileges(["GRANT ALL PRIVILEGES ON other.* TO 'fixture'@'localhost'"],"fixture"))
denied(lambda:m.privileges(["GRANT CREATE, ALTER, INDEX, SELECT, INSERT ON fixture.* TO 'fixture'@'localhost'"],"fixture"))
print("PRIVILEGE_BOUNDARIES=5/5_PASS")
# Use a root-owned private fixture, not the real production paths.
assert os.geteuid()==0
with tempfile.TemporaryDirectory(prefix="phase7h2-ci-",dir="/var/backups") as td:
    p=pathlib.Path(td)/"fixture.php"
    m.atomic(p,b"before",0,0,0o600,False)
    assert p.read_bytes()==b"before"
    try:m.atomic(p,b"unexpected",0,0,0o600,False)
    except FileExistsError:pass
    else:raise AssertionError("overwrote existing addition")
    assert p.read_bytes()==b"before"
    m.atomic(p,b"after",0,0,0o600,True)
    assert p.read_bytes()==b"after"
    m.atomic(p,b"before",0,0,0o600,True)
    assert p.read_bytes()==b"before"
    assert not list(pathlib.Path(td).glob(".phase7h2-*"))
print("ATOMIC_INSTALL_AND_RECOVERY=PASS")
php=(root/"support/operator/phase7h2-deployment-probe.php").read_text()
assert php.count("$migrator->run(")==1 and "$migrator->run([$full],['step'=>true]);" in php
assert php.index("SET SESSION TRANSACTION READ WRITE")>php.index("repositoryExists()")
assert "Http::assertNothingSent" not in php
assert "Social media tool is unavailable or not authorized" in php
assert "PHASE7H_MIGRATION" in php and "array_key_exists($path,$allowedMigrations)" in php
print("EXACT_RELEASE_MANIFEST_AND_PROBE=PASS")
