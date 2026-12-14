import pathlib,importlib.util,json,types
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name
    s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a-rehearse.py");prep=load("phase7h3-prepare.py")
dep=types.SimpleNamespace(canonical=prep.canon)
base=[{"name":"legacy_"+str(i),"inputSchema":{"properties":{}}} for i in range(57)]
dep.REGISTRY_SHA=m.sha(dep.canonical(base))
extra=[{"name":n,"securitySchemes":[{"type":"oauth2","scopes":["mcp:use"]}],"annotations":{"readOnlyHint":True,"destructiveHint":False}} for n in m.READ_NAMES]
for d in extra:d["_meta"]={"securitySchemes":d["securitySchemes"]}
report={"ordered_names":[d["name"] for d in base],"runtime":{"mcp_route":[],"resolved_middleware":[]}}
def fixture(stage):
    expected=base+(extra if stage else [])
    return json.loads(json.dumps({"definitions":base,"listed":expected,"read_grant_list":expected,"expected_stage_a":extra,"disabled_denied":7 if stage else 10,"mcp_route":[],"resolved_middleware":[],"read_acceptance":{"destinations":"PASS","posts":"PASS","post_get":"OWNED_RECORD_PASS"}}))
for stage in (False,True,False):m.verify_registry(dep,fixture(stage),report,stage)
def deny(out):
    try:m.verify_registry(dep,out,report,True)
    except SystemExit:return
    raise AssertionError("unsafe registry accepted")
out=fixture(True);out["listed"][0]["inputSchema"]["properties"]=[];deny(out)
out=fixture(True);out["read_grant_list"].pop();deny(out)
out=fixture(True);out["disabled_denied"]=6;deny(out)
out=fixture(True);out["expected_stage_a"][0]["securitySchemes"][0]["scopes"].append("mcp.write");deny(out)
print("STAGE_A_EXACT_REGISTRY_AND_DENIAL_GATES=PASS")
php=(root/"support/operator/phase7h3a-read-probe.php").read_bytes()
assert m.blob(php)==m.PROBE_BLOB and b"TRANSACTION READ WRITE" not in php and b"$migrator->run" not in php
assert b"SET SESSION TRANSACTION READ ONLY" in php and b"Http::preventStrayRequests" in php
assert b"new \\App\\Support\\Mcp\\McpAccessGrant($mayWrite)" in php
assert b"READ ONLY" in php and b"Social media tool is unavailable or not authorized" in php
print("READ_ONLY_PROBE_BOUNDARIES=PASS")
raw=b"APP_NAME=fixture\nMCP_SOCIAL_REGISTRY_ENABLED=false\nMCP_SOCIAL_READ_ENABLED=false\n"
stage=prep.stage_bytes(raw,["REGISTRY","READ"])
assert stage.replace(b"=true",b"=false")==raw and prep.stage_bytes(raw,[])==raw
assert prep.plan(raw)[0]["after_sha256"]==m.sha(stage)
print("STAGE_A_ROLLBACK_BYTES=PASS")
