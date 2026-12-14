import pathlib,importlib.util,tempfile,types,os,json
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3c-activate.py");p=load("phase7h3-prepare.py")
original=b"APP_DEBUG=false\n"+b"".join(k.encode()+b"=false\n" for k in m.FLAGS)
a,prior,new,stages=m.stage_transition(p,original,{"stages":p.plan(original)})
assert new==prior.replace(b"PREVIEW_ENABLED=false",b"PREVIEW_ENABLED=true").replace(b"APPROVAL_ENABLED=false",b"APPROVAL_ENABLED=true")
_,prior2,new2,_=m.stage_transition(p,b"APP_DEBUG=false\n",{"stages":p.plan(b"APP_DEBUG=false\n")})
assert new2==prior2+b"MCP_SOCIAL_PREVIEW_ENABLED=true\nMCP_SOCIAL_APPROVAL_ENABLED=true\n"
print("EXACT_STAGE_C_TWO_FLAG_TRANSITION=PASS")
with tempfile.TemporaryDirectory() as td:
    target=pathlib.Path(td)/".env";target.write_bytes(prior);meta=m.metadata(target.stat())
    def atomic(path,b,uid,gid,mode,replace):
        tmp=path.with_suffix(".tmp");tmp.write_bytes(b);os.chmod(tmp,mode);os.replace(tmp,path)
    dep=types.SimpleNamespace(read=lambda p:(p.read_bytes(),p.stat()),atomic=atomic)
    journal=[];calls=[]
    def validate(stage):
        assert target.read_bytes()==(new if stage else prior);calls.append(stage);return 63 if stage else 62
    assert m.transaction(dep,target,prior,new,meta,validate,journal.append)==63
    target.write_bytes(prior);calls.clear()
    def failure(stage):
        validate(stage)
        if stage:raise SystemExit("STOP=FIXTURE")
        return 62
    try:m.transaction(dep,target,prior,new,meta,failure,journal.append)
    except SystemExit as e:assert str(e)=="STOP=ACTIVATION_REVERTED"
    else:raise AssertionError("rollback missing")
    assert calls==[True,False] and target.read_bytes()==prior
    def drift(stage):
        target.write_bytes(b"external change");raise SystemExit("STOP=DRIFT")
    try:m.transaction(dep,target,prior,new,meta,drift,journal.append)
    except SystemExit as e:assert str(e)=="STOP=ROLLBACK_REQUIRES_OPERATOR"
    else:raise AssertionError("drift ignored")
    assert target.read_bytes()==b"external change"
print("ATOMIC_STAGE_C_ROLLBACK_TO_62_AND_DRIFT=PASS")
canon=lambda v:json.dumps(v,sort_keys=True,separators=(",",":")).encode()
base=[{"name":"legacy_"+str(i)} for i in range(57)]
reads=[{"name":"read_"+str(i)} for i in range(3)]
drafts=[]
for i,n in enumerate(m.DRAFT_NAMES):
    schemes=[{"type":"oauth2","scopes":["mcp:use","mcp.write"]}]
    drafts.append({"name":n,"securitySchemes":schemes,"_meta":{"securitySchemes":schemes},"annotations":{"readOnlyHint":False,"openWorldHint":False},"inputSchema":{"additionalProperties":False,"required":["body","idempotency_key"]+(["post_id","version"] if i else [])}})
scheme=[{"type":"oauth2","scopes":["mcp:use"]}]
preview=[{"name":m.PREVIEW_NAME,"securitySchemes":scheme,"_meta":{"securitySchemes":scheme},"annotations":{"readOnlyHint":True,"destructiveHint":False,"openWorldHint":False},"inputSchema":{"additionalProperties":False,"oneOf":[{"required":["items"]},{"required":["change"]}]}}]
dep=types.SimpleNamespace(REGISTRY_SHA=m.sha(canon(base)),canonical=canon)
rehearse=types.SimpleNamespace(READ_NAMES=[x["name"] for x in reads])
report={"ordered_names":[x["name"] for x in base],"runtime":{"mcp_route":{},"resolved_middleware":[],"database_identity_sha256":"db"}}
accepted={k:[] for k in ("tables","ledger","native_routes","approval_routes")}
receipt={"new_definition_sha256":m.sha(canon(reads))}
stage_b={"draft_definition_sha256":m.sha(canon(drafts))}
out={**accepted,"definitions":base,"expected_stage_a":reads,"expected_stage_b":drafts,"expected_stage_c":preview,"listed":base+reads+drafts+preview,"read_grant_list":base+reads+preview,"disabled_denied":4,"draft_acceptance":{"read_grant_denied":2,"write_grant_validates":2},"mcp_route":{},"resolved_middleware":[],"database_identity_sha256":"db","read_acceptance":{"destinations":"PASS","posts":"PASS","post_get":"OWNED_RECORD_PASS"},"preview_acceptance":{"validation":2,"positive":"OWNED_DRAFT_PREVIEW_PASS"},"approval_acceptance":{"anonymous_denied":True,"owner_gate":True,"no_session_denied":True,"confirmation_password_required":True}}
m.validate_out(dep,rehearse,out,report,accepted,receipt,stage_b,True)
for key,val in [("read_grant_list",base+reads+drafts+preview),("disabled_denied",3),("preview_acceptance",{"validation":1,"positive":"OWNED_DRAFT_PREVIEW_PASS"}),("approval_acceptance",{"anonymous_denied":True,"owner_gate":True,"no_session_denied":False,"confirmation_password_required":True}),("listed",base+reads+drafts)]:
    try:m.validate_out(dep,rehearse,{**out,key:val},report,accepted,receipt,stage_b,True)
    except SystemExit:pass
    else:raise AssertionError("invalid boundary accepted "+key)
m.validate_out(dep,rehearse,{**out,"listed":base+reads+drafts,"read_grant_list":base+reads,"disabled_denied":5,"preview_acceptance":{"validation":0,"positive":"NOT_RUN_STAGE_B"},"approval_acceptance":{"anonymous_denied":True,"owner_gate":False,"no_session_denied":False,"confirmation_password_required":False}},report,accepted,receipt,stage_b,False)
print("WRITE_63_READ_61_APPROVAL_AND_FOUR_DENIAL_BOUNDARIES=PASS")
