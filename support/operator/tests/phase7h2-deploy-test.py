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

# Exercise the exact decoder block embedded in the probe, including both reply paths.
block=php.split("// BEGIN_RPC_WIRE_DECODER\n",1)[1].split("// END_RPC_WIRE_DECODER",1)[0]
fixture=r"""
class FixtureResponse {
    function __construct(private string $wire){}
    function getContent(){return $this->wire;}
}
function decode($response){
"""+block+r"""
}
$schema=['name'=>'fixture','inputSchema'=>['type'=>'object','properties'=>new stdClass(),'required'=>[]]];
$wire=json_encode(['result'=>['tools'=>[$schema]]],JSON_THROW_ON_ERROR);
$listed=decode(new FixtureResponse($wire))->tools;
if(json_encode($listed,JSON_THROW_ON_ERROR)!==json_encode([$schema],JSON_THROW_ON_ERROR))exit(10);
if(!($listed[0]->inputSchema->properties instanceof stdClass)||$listed[0]->inputSchema->required!==[])exit(11);
$out=decode(new FixtureResponse('{"result":{"isError":true,"content":[{"text":"Social media tool is unavailable or not authorized"}]}}'));
if(($out->isError??false)!==true||!str_contains($out->content[0]->text??'','Social media tool is unavailable or not authorized'))exit(12);
echo json_encode($listed,JSON_THROW_ON_ERROR);
"""
p=subprocess.run(["php","-r",fixture],capture_output=True,text=True,check=True)
assert json.loads(p.stdout)==[{"name":"fixture","inputSchema":{"type":"object","properties":{},"required":[]}}]
print("RPC_OBJECT_ARRAY_WIRE_PARITY=PASS")
# Keep the sealed fingerprint strict: empty object to array mutation is still rejected.
defs=[{"name":"fixture_"+str(i),"inputSchema":{"type":"object","properties":{}}} for i in range(57)]
report={"ordered_names":[d["name"] for d in defs],"definition_sha256":{d["name"]:m.sha(m.canonical(d)) for d in defs},"runtime":{"mcp_route":[],"resolved_middleware":[]}}
m.REGISTRY_SHA=m.sha(m.canonical(defs))
out={"definitions":defs,"listed":json.loads(json.dumps(defs)),"mcp_route":[],"resolved_middleware":[]}
m.verify_registry(out,report)
out["listed"][0]["inputSchema"]["properties"]=[]
denied(lambda:m.verify_registry(out,report))
print("STRICT_REGISTRY_DRIFT_REJECTION=PASS")
