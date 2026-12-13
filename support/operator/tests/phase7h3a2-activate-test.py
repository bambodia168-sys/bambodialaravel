import pathlib,importlib.util,tempfile,types,os,copy,hashlib
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a2-activate.py");p=load("phase7h3-prepare.py")
original=b"APP_DEBUG=false\nMCP_SOCIAL_REGISTRY_ENABLED=false\nMCP_SOCIAL_READ_ENABLED=false\nMCP_SOCIAL_DRAFT_ENABLED=false\n"
new=p.stage_bytes(original,["REGISTRY","READ"])
assert new==original.replace(b"REGISTRY_ENABLED=false",b"REGISTRY_ENABLED=true").replace(b"READ_ENABLED=false",b"READ_ENABLED=true")
report={"fingerprints":{".env":m.sha(original),"other":"preserve"},"runtime":{"other":[1,2]}}
expected=copy.deepcopy(report)
adjusted=m.report_for_env(report,original,new)
assert report==expected and adjusted["fingerprints"]=={".env":m.sha(new),"other":"preserve"}
print("ONLY_TWO_FLAGS_AND_INVENTORY_RECONCILIATION=PASS")
with tempfile.TemporaryDirectory() as td:
    target=pathlib.Path(td)/".env";target.write_bytes(original);meta=m.metadata(target.stat())
    def atomic(path,b,uid,gid,mode,replace):
        tmp=path.with_suffix(".tmp");tmp.write_bytes(b);os.chmod(tmp,mode);os.replace(tmp,path)
    dep=types.SimpleNamespace(read=lambda p:(p.read_bytes(),p.stat()),atomic=atomic)
    journal=[];calls=[]
    def validate(stage):
        assert target.read_bytes()==(new if stage else original);calls.append(stage);return 60 if stage else 57
    assert m.transaction(dep,target,original,new,meta,validate,journal.append)==60
    assert calls==[True] and target.read_bytes()==new
    target.write_bytes(original);calls.clear()
    def failure(stage):
        validate(stage)
        if stage:raise SystemExit("STOP=FIXTURE")
        return 57
    try:m.transaction(dep,target,original,new,meta,failure,journal.append)
    except SystemExit as e:assert str(e)=="STOP=ACTIVATION_REVERTED"
    else:raise AssertionError("rollback missing")
    assert calls==[True,False] and target.read_bytes()==original
    def drift(stage):
        target.write_bytes(b"external change");raise SystemExit("STOP=DRIFT")
    try:m.transaction(dep,target,original,new,meta,drift,journal.append)
    except SystemExit as e:assert str(e)=="STOP=ROLLBACK_REQUIRES_OPERATOR"
    else:raise AssertionError("drift ignored")
    assert target.read_bytes()==b"external change"
print("ATOMIC_ACTIVATION_FAILURE_ROLLBACK_AND_DRIFT_PROTECTION=PASS")
check=types.SimpleNamespace(PACKAGE_SHA="package")
nr={"candidate_dump_sha256":"candidate"}
rows=[]
for name,status in m.CASES.items():
    protect=name!="ordinary_home"
    rows.append({"case":name,"host":"bambodia.com","http_status":status,"result":"PASS","protected":protect,"safe_response_tuple_matches":int(protect),
      "matches":{k:{"ip_lines":int(k=="combined" and not protect),"marker_lines":int(k=="combined" and not protect)} for k in ("combined","bambodia_smm_safe","public_error","gateway_error")}})
receipt={"status":"LOGGING_INSTALLATION_ACCEPTED","package_sha256":"package","native_acceptance_sha256":m.NATIVE_SHA,"route_review_sha256":m.ROUTE_SHA,
 "public_candidate_dump_sha256":"candidate","gateway_dump_sha256":m.GATEWAY_SHA,"social_flags_changed":False,"application_changed":False,
 "site_total_mode":"LOCAL_UNIX_SYSLOG_SHARED_GATE","site_total_direct_sink_inspection":False,"safe_correlation":"BOUNDED_RESPONSE_TUPLE_NOT_UNIQUE_ID","runtime_cases":rows}
m.check_logging_receipt(receipt,nr,check)
receipt["runtime_cases"][0]["matches"]["combined"]["marker_lines"]=1
try:m.check_logging_receipt(receipt,nr,check)
except SystemExit:pass
else:raise AssertionError("leaked marker accepted")
print("SEALED_LOGGING_RECEIPT_LIMITS_AND_MARKER_REJECTION=PASS")
