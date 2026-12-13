import pathlib,importlib.util,tempfile,types,os,json
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3d-activate.py");p=load("phase7h3-prepare.py")
original=b"APP_DEBUG=false\n"+b"".join(k.encode()+b"=false\n" for k in m.FLAGS)
a,b,prior,new,stages=m.stage_transition(p,original,{"stages":p.plan(original)})
assert new==prior.replace(b"SCHEDULE_ENABLED=false",b"SCHEDULE_ENABLED=true")
_,_,prior2,new2,_=m.stage_transition(p,b"APP_DEBUG=false\n",{"stages":p.plan(b"APP_DEBUG=false\n")})
assert new2==prior2+b"MCP_SOCIAL_SCHEDULE_ENABLED=true\n"
print("EXACT_STAGE_D_SINGLE_FLAG_TRANSITION=PASS")
with tempfile.TemporaryDirectory() as td:
    target=pathlib.Path(td)/".env";target.write_bytes(prior);meta=m.metadata(target.stat())
    def atomic(path,b,uid,gid,mode,replace):
        tmp=path.with_suffix(".tmp");tmp.write_bytes(b);os.chmod(tmp,mode);os.replace(tmp,path)
    dep=types.SimpleNamespace(read=lambda p:(p.read_bytes(),p.stat()),atomic=atomic)
    journal=[];calls=[]
    def validate(stage):
        assert target.read_bytes()==(new if stage else prior);calls.append(stage);return 65 if stage else 63
    assert m.transaction(dep,target,prior,new,meta,validate,journal.append)==65
    target.write_bytes(prior);calls.clear()
    def failure(stage):
        validate(stage)
        if stage:raise SystemExit("STOP=FIXTURE")
        return 63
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
print("ATOMIC_STAGE_D_ROLLBACK_TO_63_AND_DRIFT=PASS")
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
stage_c={"preview_definition_sha256":m.sha(canon(preview))}
schedules=[]
for i,n in enumerate(m.SCHEDULE_NAMES):
    schemes=[{"type":"oauth2","scopes":["mcp:use","mcp.write"]}]
    schedules.append({"name":n,"securitySchemes":schemes,"_meta":{"securitySchemes":schemes},"annotations":{"readOnlyHint":False,"openWorldHint":True},"inputSchema":{"additionalProperties":False,"required":["approval_ref","idempotency_key"]+(["items"] if i else ["post_id","version","scheduled_at"]),"properties":{"items":{"minItems":2,"maxItems":30}}}})
out={**accepted,"definitions":base,"expected_stage_a":reads,"expected_stage_b":drafts,"expected_stage_c":preview,"expected_stage_d":schedules,"listed":base+reads+drafts+preview+schedules,"read_grant_list":base+reads+preview,"disabled_denied":2,"draft_acceptance":{"read_grant_denied":2,"write_grant_validates":2},"mcp_route":{},"resolved_middleware":[],"database_identity_sha256":"db","read_acceptance":{"destinations":"PASS","posts":"PASS","post_get":"OWNED_RECORD_PASS"},"preview_acceptance":{"validation":2,"positive":"OWNED_DRAFT_PREVIEW_PASS"},"approval_acceptance":{"anonymous_denied":True,"owner_gate":True,"no_session_denied":True,"confirmation_password_required":True},"schedule_acceptance":{"read_grant_denied":2,"write_grant_unsupported_denied":2,"malformed_approval_denied":2,"missing_approval_denied":2}}
m.validate_out(dep,rehearse,out,report,accepted,receipt,stage_b,stage_c,True)
for key,val in [("read_grant_list",base+reads+preview+schedules),("disabled_denied",1),("schedule_acceptance",{"read_grant_denied":2,"write_grant_unsupported_denied":2,"malformed_approval_denied":1,"missing_approval_denied":2}),("listed",base+reads+drafts+preview)]:
    try:m.validate_out(dep,rehearse,{**out,key:val},report,accepted,receipt,stage_b,stage_c,True)
    except SystemExit:pass
    else:raise AssertionError("invalid boundary accepted "+key)
m.validate_out(dep,rehearse,{**out,"listed":base+reads+drafts+preview,"disabled_denied":4,"schedule_acceptance":{"read_grant_denied":2,"write_grant_unsupported_denied":0,"malformed_approval_denied":0,"missing_approval_denied":0}},report,accepted,receipt,stage_b,stage_c,False)
print("WRITE_65_READ_61_SCHEDULE_AND_TWO_DENIAL_BOUNDARIES=PASS")
