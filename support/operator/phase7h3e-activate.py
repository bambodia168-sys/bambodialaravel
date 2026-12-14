#!/usr/bin/env python3
"""Authorized Phase 7H.3E: only the exact sealed Stage D to E dotenv transition.
Actual live dotenv is read in a private read-only application mount. No provider
requests, DB writes, cache changes, reload, deployment, migration or merge.
"""
import os,sys,json,pathlib,hashlib,stat,fcntl,tempfile,signal,time,re,copy,types
AUTH="APPLY_PHASE7H3E_CHANGE_FLAG_ONLY"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
REHEARSE_BLOB="200f20cb0f929bf9be4eb350bd0117937c8aaad0"
PROBE_BLOB="878e1547beaeaa67bf300542779d74d35fe3b547"
STAGE_D=pathlib.Path("/var/backups/bambodia-phase7h3d-activation-1s1cpboc")
STAGE_D_SHA="763cb6950c6f0d85366c63be6a32ffd0bf8a33fac48d898a07dfd9b8e6945a42"
STAGE_C=pathlib.Path("/var/backups/bambodia-phase7h3c-activation-xpuclt4f")
STAGE_C_SHA="1558c368602126df047352bd46847d6ab2b7a66eebd07df37fc61ca79a46ba28"
STAGE_B=pathlib.Path("/var/backups/bambodia-phase7h3b-activation-t05y5q57")
STAGE_B_SHA="a21e05ae30167adeb944470b1e8f435a642872f715c1605ebbe96e5d7ab6c163"
STAGE_A=pathlib.Path("/var/backups/bambodia-phase7h3a2-activation-sngfu19j")
STAGE_A_SHA="4010cc5e2711f3f081c55c9c1fb75b08fbe411a49812b2df7efbb23d0870b45c"
NATIVE_BLOB="6990b946ca4af8cb5e0efd93b91c135fcabd929e"
CHECK_BLOB="22e070410146ece74e9ef665b67860ce71732532"
OFFLINE_BLOB="54c203cc38e2c974c5bb3a2ecf7b4be2137ac555"
REHEARSAL=pathlib.Path("/var/backups/bambodia-phase7h3a-rehearsal-8axicr7a")
REHEARSAL_SHA="87a4d129e5361b4d46e5496284a5a220e6341a8e7ee2c5933ce2eeb7532925b0"
LOGGING=pathlib.Path("/var/backups/bambodia-phase7h3a1-logging-9qen33l2")
LOGGING_SHA="b8b58430b9f9df80aff40bf4b91a727dbf20b7ffac57f87170392709f084b777"
NATIVE_REPORT=pathlib.Path("/var/backups/bambodia-phase7h3a-native-remediation-ylof1pzq")
NATIVE_SHA="e94e65cf85b5aec4841e2afe2cbcd591d00827005a7fc881c1af21290529f3cf"
ROUTE_SHA="884f11df6977a63462001ca2d0aaaf32fb4db7624f7a4f9058af70d1ed81ca20"
GATEWAY_SHA="9d9ca703df6e089e89ae1c5fa88744290ff22941ab4e7c78a10ab6950eea6743"
A_FLAGS=["MCP_SOCIAL_REGISTRY_ENABLED","MCP_SOCIAL_READ_ENABLED"]
B_FLAGS=A_FLAGS+["MCP_SOCIAL_DRAFT_ENABLED"]
C_FLAGS=B_FLAGS+["MCP_SOCIAL_PREVIEW_ENABLED","MCP_SOCIAL_APPROVAL_ENABLED"]
D_FLAGS=C_FLAGS+["MCP_SOCIAL_SCHEDULE_ENABLED"]
FLAGS=D_FLAGS+["MCP_SOCIAL_CHANGE_ENABLED"]
CHANGE_NAMES=["bambodia_social_reschedule","bambodia_social_cancel_schedule"]
SCHEDULE_NAMES=["bambodia_social_schedule","bambodia_social_bulk_schedule"]
PREVIEW_NAME="bambodia_social_schedule_preview"
DRAFT_NAMES=["bambodia_social_draft_create","bambodia_social_draft_update"]
CASES={"mcp":401,"mcp_slash":401,"approval":302,"approval_review":405,"approval_approve":405,"approval_referrer_home":200,"ordinary_home":200}
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def load(p,h):
    b=pathlib.Path(p).read_bytes();need(blob(b)==h,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned");exec(compile(b,str(p),"exec"),m.__dict__);return m
def metadata(st):return st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode)
def check_logging_receipt(log,nr,check):
    need(log["status"]=="LOGGING_INSTALLATION_ACCEPTED" and log["package_sha256"]==check.PACKAGE_SHA and log["native_acceptance_sha256"]==NATIVE_SHA and log["route_review_sha256"]==ROUTE_SHA and log["public_candidate_dump_sha256"]==nr["candidate_dump_sha256"] and log["gateway_dump_sha256"]==GATEWAY_SHA,"LOGGING_RECEIPT_CONTEXT")
    need(log["social_flags_changed"] is False and log["application_changed"] is False and log["site_total_mode"]=="LOCAL_UNIX_SYSLOG_SHARED_GATE" and log["site_total_direct_sink_inspection"] is False and log["safe_correlation"]=="BOUNDED_RESPONSE_TUPLE_NOT_UNIQUE_ID","LOGGING_RECEIPT_LIMITS")
    rows=log["runtime_cases"];need(len(rows)==7 and {r["case"]:r["http_status"] for r in rows}==CASES,"LOGGING_RUNTIME_CASES")
    for r in rows:
        protected=r["case"]!="ordinary_home"
        need(r["host"]=="bambodia.com" and r["result"]=="PASS" and r["protected"] is protected and r["safe_response_tuple_matches"]==int(protected),"LOGGING_CASE_RESULT")
        need(set(r["matches"])=={"combined","bambodia_smm_safe","public_error","gateway_error"},"LOGGING_CASE_SINKS")
        for k,v in r["matches"].items():
            n=int(k=="combined" and not protected)
            need(v=={"ip_lines":n,"marker_lines":n},"LOGGING_CASE_MARKERS")
def compare_replace(dep,target,expected,new,meta):
    b,st=dep.read(target);need(b==expected and metadata(st)==meta and not os.listxattr(target,follow_symlinks=False),"ENV_COMPARE_OR_METADATA_DRIFT")
    dep.atomic(target,new,*meta,True)
    b,st=dep.read(target);need(b==new and metadata(st)==meta and not os.listxattr(target,follow_symlinks=False),"ENV_REPLACE_VERIFICATION")
def report_for_env(report,original,candidate):
    # Preserve every protection in the existing installed verifier; only reconcile
    # the exact authorized .env fingerprint, never modify the original inventory.
    need(report["fingerprints"][".env"]==sha(original),"INVENTORY_ORIGINAL_ENV")
    r=copy.deepcopy(report);r["fingerprints"][".env"]=sha(candidate);return r
def validate_out(dep,rehearse,out,report,accepted,receipt,stage_b,stage_c,stage_d,stage):
    base=out["definitions"];reads=out["expected_stage_a"];drafts=out["expected_stage_b"]
    need(len(base)==57 and [d["name"] for d in base]==report["ordered_names"] and sha(dep.canonical(base))==dep.REGISTRY_SHA,"LEGACY_DEFINITION_DRIFT")
    need([d["name"] for d in reads]==rehearse.READ_NAMES and sha(dep.canonical(reads))==receipt["new_definition_sha256"],"PRESERVED_READ_DEFINITION_DRIFT")
    need([d["name"] for d in drafts]==DRAFT_NAMES,"DRAFT_CONTRACT_NAMES")
    for d in drafts:
        need(d["securitySchemes"]==[{"type":"oauth2","scopes":["mcp:use","mcp.write"]}] and d["_meta"]=={"securitySchemes":d["securitySchemes"]},"DRAFT_SCOPE")
        need(d["annotations"]["readOnlyHint"] is False and d["annotations"]["openWorldHint"] is False and d["inputSchema"]["additionalProperties"] is False,"DRAFT_CONTRACT_BOUNDARY")
        required={"body","idempotency_key"}|({"post_id","version"} if d["name"]==DRAFT_NAMES[1] else set())
        need(set(d["inputSchema"]["required"])==required,"DRAFT_REQUIRED_FIELDS")
    need(sha(dep.canonical(drafts))==stage_b["draft_definition_sha256"],"PRESERVED_DRAFT_DEFINITION_DRIFT")
    previews=out["expected_stage_c"]
    need(len(previews)==1 and previews[0]["name"]==PREVIEW_NAME,"PREVIEW_CONTRACT_NAME")
    p=previews[0]
    need(p["securitySchemes"]==[{"type":"oauth2","scopes":["mcp:use"]}] and p["_meta"]=={"securitySchemes":p["securitySchemes"]},"PREVIEW_SCOPE")
    need(p["annotations"]["readOnlyHint"] is True and p["annotations"]["destructiveHint"] is False and p["annotations"]["openWorldHint"] is False and p["inputSchema"]["additionalProperties"] is False and p["inputSchema"]["oneOf"]==[{"required":["items"]},{"required":["change"]}],"PREVIEW_CONTRACT_BOUNDARY")
    need(sha(dep.canonical(previews))==stage_c["preview_definition_sha256"],"PRESERVED_PREVIEW_DEFINITION_DRIFT")
    schedules=out["expected_stage_d"]
    need([d["name"] for d in schedules]==SCHEDULE_NAMES,"SCHEDULE_CONTRACT_NAMES")
    for d in schedules:
        need(d["securitySchemes"]==[{"type":"oauth2","scopes":["mcp:use","mcp.write"]}] and d["_meta"]=={"securitySchemes":d["securitySchemes"]},"SCHEDULE_SCOPE")
        need(d["annotations"]["readOnlyHint"] is False and d["annotations"]["openWorldHint"] is True and d["inputSchema"]["additionalProperties"] is False,"SCHEDULE_CONTRACT_BOUNDARY")
        required={"approval_ref","idempotency_key"}|({"items"} if d["name"]==SCHEDULE_NAMES[1] else {"post_id","version","scheduled_at"})
        need(set(d["inputSchema"]["required"])==required,"SCHEDULE_REQUIRED_FIELDS")
        if d["name"]==SCHEDULE_NAMES[1]:
            items=d["inputSchema"]["properties"]["items"]
            need(items["minItems"]==2 and items["maxItems"]==30,"BULK_LIMIT")
    need(sha(dep.canonical(schedules))==stage_d["schedule_definition_sha256"],"PRESERVED_SCHEDULE_DEFINITION_DRIFT")
    changes=out["expected_stage_e"]
    need([d["name"] for d in changes]==CHANGE_NAMES,"CHANGE_CONTRACT_NAMES")
    for d in changes:
        need(d["securitySchemes"]==[{"type":"oauth2","scopes":["mcp:use","mcp.write"]}] and d["_meta"]=={"securitySchemes":d["securitySchemes"]},"CHANGE_SCOPE")
        need(d["annotations"]["readOnlyHint"] is False and d["annotations"]["destructiveHint"] is True and d["annotations"]["openWorldHint"] is True and d["inputSchema"]["additionalProperties"] is False,"CHANGE_CONTRACT_BOUNDARY")
        required={"post_id","approval_ref","idempotency_key"}|({"scheduled_at"} if d["name"]==CHANGE_NAMES[0] else set())
        need(set(d["inputSchema"]["required"])==required and set(d["inputSchema"]["properties"])==required,"CHANGE_REQUIRED_FIELDS")
    expected=base+reads+drafts+previews+schedules+(changes if stage else [])
    need(dep.canonical(out["listed"])==dep.canonical(expected) and dep.canonical(out["read_grant_list"])==dep.canonical(base+reads+previews),"STAGE_E_GRANT_REGISTRY_DRIFT")
    need(out["disabled_denied"]==(0 if stage else 2),"HIDDEN_DISPATCH")
    need(out["draft_acceptance"]=={"read_grant_denied":2,"write_grant_validates":2},"DRAFT_DISPATCH_BOUNDARY")
    need(out["preview_acceptance"]["validation"]==2 and out["preview_acceptance"]["positive"] in ("OWNED_DRAFT_PREVIEW_PASS","NO_ELIGIBLE_DRAFT_IN_BOUNDED_SAMPLE"),"PREVIEW_READ_BOUNDARY")
    need(out["approval_acceptance"]=={"anonymous_denied":True,"owner_gate":True,"no_session_denied":True,"confirmation_password_required":True},"APPROVAL_AUTHORIZATION_BOUNDARY")
    need(out["schedule_acceptance"]=={"read_grant_denied":2,"write_grant_unsupported_denied":2,"malformed_approval_denied":2,"missing_approval_denied":2},"SCHEDULE_AUTHORIZATION_AND_REFERENCE_VALIDATION")
    need(out["change_acceptance"]=={"read_grant_denied":2,"write_grant_unsupported_denied":2 if stage else 0,"malformed_approval_denied":2 if stage else 0,"missing_approval_denied":2 if stage else 0,"cancel_time_denied":1 if stage else 0,"preview_invalid_change_denied":2 if stage else 0},"CHANGE_AUTHORIZATION_AND_REFERENCE_VALIDATION")
    need(out["mcp_route"]==report["runtime"]["mcp_route"] and out["resolved_middleware"]==report["runtime"]["resolved_middleware"],"MCP_ROUTE_DRIFT")
    need(out["database_identity_sha256"]==report["runtime"]["database_identity_sha256"],"DB_IDENTITY_DRIFT")
    for k in ("tables","ledger","native_routes","approval_routes"):
        need(out[k]==accepted[k],"ACCEPTED_SCHEMA_OR_ROUTE_DRIFT:"+k)
    need(out["read_acceptance"]=={"destinations":"PASS","posts":"PASS","post_get":"OWNED_RECORD_PASS"},"PRESERVED_READ_ACCEPTANCE")
def stage_transition(prep,original,record):
    prefixes=[A_FLAGS,B_FLAGS,C_FLAGS,D_FLAGS,FLAGS]
    totals=[60,62,63,65,67]
    states=[];prev=original;old=[]
    for name,flags,total,st in zip("ABCDE",prefixes,totals,record["stages"][:5]):
        new=prep.stage_bytes(original,[k.removeprefix("MCP_SOCIAL_").removesuffix("_ENABLED") for k in flags])
        need(st["stage"]==name and st["new_flags"]==flags[len(old):] and st["enabled_flags"]==flags and st["expected_write_grant_tools"]==total and st["before_sha256"]==sha(prev) and st["after_sha256"]==sha(new),"STAGE_"+name+"_SEAL")
        states.append(new);prev=new;old=flags
    a,b,c,prior,candidate=states
    key=FLAGS[-1].encode()
    pattern=rb"(?m)^[ \t]*(?:export[ \t]+)?"+key+rb"[ \t]*=[^\n]*$"
    matches=list(re.finditer(pattern,prior));need(len(matches)<=1,"FLAG_DUPLICATE")
    if matches:
        m=matches[0];exact=prior[:m.start()]+key+b"=true"+prior[m.end():]
    else:exact=prior+(b"" if not prior or prior.endswith(b"\n") else b"\n")+key+b"=true\n"
    need(exact==candidate,"NOT_EXACT_SINGLE_FLAG_TRANSITION")
    return a,b,c,prior,candidate,record["stages"][:5]
def transaction(dep,target,original,candidate,meta,validate,journal):
    try:
        journal("ACTIVATING")
        compare_replace(dep,target,original,candidate,meta)
        journal("ACTIVATED_PENDING_VALIDATION")
        out=validate(True)
        journal("LOCAL_ACCEPTED_PENDING_CONNECTED")
        return out
    except BaseException as e:
        print("ACTIVATION_FAILURE="+(str(e) if isinstance(e,SystemExit) and re.fullmatch(r"STOP=[A-Z0-9_:+-]{1,150}",str(e)) else type(e).__name__),flush=True)
        try:
            journal("ROLLBACK_STARTED")
            current,st=dep.read(target);need(metadata(st)==meta,"ROLLBACK_METADATA_DRIFT")
            if current==candidate:compare_replace(dep,target,candidate,original,meta)
            else:need(current==original,"ROLLBACK_CONCURRENT_ENV_DRIFT")
            validate(False)
            journal("ROLLBACK_COMPLETED")
            print("AUTOMATIC_ROLLBACK=PASS; ORIGINAL_65_RESTORED",flush=True)
        except BaseException:
            try:journal("ROLLBACK_REVIEW_REQUIRED")
            except BaseException:pass
            print("AUTOMATIC_ROLLBACK=REVIEW_REQUIRED",flush=True)
            raise SystemExit("STOP=ROLLBACK_REQUIRES_OPERATOR") from None
        raise SystemExit("STOP=ACTIVATION_REVERTED") from None
def main():
    need(os.geteuid()==0 and len(sys.argv)==9 and sys.argv[1] in (AUTH,"--rollback"),"ROOT_AUTHORIZATION_AND_SEVEN_PINNED_HELPERS")
    rollback=sys.argv[1]=="--rollback";os.umask(0o077)
    prep=load(sys.argv[2],PREP_BLOB);dep=load(sys.argv[3],DEPLOY_BLOB);rehearse=load(sys.argv[4],REHEARSE_BLOB)
    native=load(sys.argv[5],NATIVE_BLOB);check=load(sys.argv[6],CHECK_BLOB);offline=load(sys.argv[7],OFFLINE_BLOB)
    probe=pathlib.Path(sys.argv[8]).read_bytes();need(blob(probe)==PROBE_BLOB and probe.startswith(b"<?php\n"),"PROBE_FINGERPRINT");php=probe[6:].decode()
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        record=native.sealed(dep,rehearse.ROOT,"preparation.json",rehearse.SEAL)
        rehearsal=native.sealed(dep,REHEARSAL,"receipt.json",REHEARSAL_SHA)
        stage_a=native.sealed(dep,STAGE_A,"receipt-60.json",STAGE_A_SHA)
        stage_b=native.sealed(dep,STAGE_B,"receipt-62.json",STAGE_B_SHA)
        stage_c=native.sealed(dep,STAGE_C,"receipt-63.json",STAGE_C_SHA)
        stage_d=native.sealed(dep,STAGE_D,"receipt-65.json",STAGE_D_SHA)
        log=native.sealed(dep,LOGGING,"receipt.json",LOGGING_SHA)
        nr=native.sealed(dep,NATIVE_REPORT,"receipt.json",NATIVE_SHA)
        pkg=native.sealed(dep,check.PACKAGE,"manifest.json",check.PACKAGE_SHA)
        check_logging_receipt(log,nr,check)
        need(record["status"]=="PREPARATION_ONLY" and record["candidate"]==dep.CANDIDATE and record["manifest_sha256"]==dep.MANIFEST_SHA,"PREPARATION_CONTEXT")
        need(rehearsal["status"]=="ISOLATED_REHEARSAL_ONLY" and rehearsal["preparation_sha256"]==rehearse.SEAL and rehearsal["before"]==57 and rehearsal["staged"]==60 and rehearsal["restored"]==57 and rehearsal["disabled_denied"]==7 and rehearsal["new_names"]==rehearse.READ_NAMES and rehearsal["live_activation"] is False and rehearsal["read_acceptance"]=={"destinations":"PASS","posts":"PASS","post_get":"OWNED_RECORD_PASS"},"REHEARSAL_CONTEXT")
        need(pkg["status"]=="PREPARED_ONLY" and len(pkg["files"])==1 and pkg["files"][0]["candidate_sha256"]==check.CANDIDATE_SHA,"LOGGING_PACKAGE_CONTEXT")
        logging_target=pathlib.Path(pkg["files"][0]["path"])
        need(sha(str(logging_target).encode())[:12]=="8f4d918ec49b" and sha(dep.read(logging_target)[0])==check.CANDIDATE_SHA,"INSTALLED_LOGGING_FILE_DRIFT")
        inv,st=dep.read(dep.REPORT);need(sha(inv)==dep.REPORT_SHA and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600,"INVENTORY_SEAL");report=json.loads(inv)
        original,st=dep.read(rehearse.ROOT/"env.original")
        need(metadata(st)==(0,0,0o600) and sha(original)==record["baseline_env_sha256"]==rehearsal["original_env_sha256"]==report["fingerprints"][".env"],"ORIGINAL_ENV_SEAL")
        a_env,b_env,c_env,prior,candidate,stages=stage_transition(prep,original,record)
        need(sha(a_env)==rehearsal["candidate_env_sha256"]==stage_a["active_env_sha256"],"STAGE_A_ACTIVE_SEAL")
        need(stage_a["status"]=="LIVE_LOCAL_READ_ACCEPTANCE_PENDING_CONNECTED" and stage_a["registry_count"]==60 and stage_a["legacy_definition_sha256"]==dep.REGISTRY_SHA and stage_a["new_definition_sha256"]==rehearsal["new_definition_sha256"] and stage_a["logging_installation_sha256"]==LOGGING_SHA and stage_a["rehearsal_sha256"]==REHEARSAL_SHA and stage_a["enabled_flags"]==A_FLAGS and stage_a["hidden_dispatch_denied"]==7 and stage_a["schema_ledger_routes_unchanged"] is True and stage_a["provider_http_attempts"]==0 and stage_a["read_acceptance"]==rehearsal["read_acceptance"],"STAGE_A_RECEIPT_CONTEXT")
        need(dep.read(STAGE_A/"env.stage-a")[0]==a_env,"STAGE_A_RECOVERY_DRIFT")
        need(stage_b["status"]=="LIVE_LOCAL_DRAFT_ACCEPTANCE_PENDING_CONNECTED" and stage_b["registry_count"]==62 and stage_b["read_grant_count"]==60 and stage_b["legacy_definition_sha256"]==dep.REGISTRY_SHA and stage_b["new_definition_sha256"]==rehearsal["new_definition_sha256"] and stage_b["active_env_sha256"]==sha(b_env) and stage_b["logging_installation_sha256"]==LOGGING_SHA and stage_b["stage_a_receipt_sha256"]==STAGE_A_SHA and stage_b["enabled_flags"]==B_FLAGS and stage_b["hidden_dispatch_denied"]==5 and stage_b["draft_acceptance"]=={"read_grant_denied":2,"write_grant_validates":2} and stage_b["schema_ledger_routes_unchanged"] is True and stage_b["provider_http_attempts"]==0,"STAGE_B_RECEIPT_CONTEXT")
        need(dep.read(STAGE_B/"env.stage-b")[0]==b_env and dep.read(STAGE_B/"env.stage-a")[0]==a_env,"STAGE_B_RECOVERY_DRIFT")
        need(stage_c["status"]=="LIVE_LOCAL_PREVIEW_APPROVAL_ACCEPTANCE_PENDING_CONNECTED" and stage_c["registry_count"]==63 and stage_c["read_grant_count"]==61 and stage_c["legacy_definition_sha256"]==dep.REGISTRY_SHA and stage_c["new_definition_sha256"]==rehearsal["new_definition_sha256"] and stage_c["draft_definition_sha256"]==stage_b["draft_definition_sha256"] and stage_c["active_env_sha256"]==sha(c_env) and stage_c["logging_installation_sha256"]==LOGGING_SHA and stage_c["stage_b_receipt_sha256"]==STAGE_B_SHA and stage_c["enabled_flags"]==C_FLAGS and stage_c["hidden_dispatch_denied"]==4 and stage_c["preview_acceptance"]=={"validation":2,"positive":"OWNED_DRAFT_PREVIEW_PASS"} and stage_c["approval_acceptance"]=={"anonymous_denied":True,"owner_gate":True,"no_session_denied":True,"confirmation_password_required":True} and stage_c["schema_ledger_routes_unchanged"] is True and stage_c["provider_http_attempts"]==0,"STAGE_C_RECEIPT_CONTEXT")
        need(dep.read(STAGE_C/"env.stage-c")[0]==c_env and dep.read(STAGE_C/"env.stage-b")[0]==b_env,"STAGE_C_RECOVERY_DRIFT")
        need(stage_d["status"]=="LIVE_LOCAL_SCHEDULE_ACCEPTANCE_PENDING_CONNECTED" and stage_d["registry_count"]==65 and stage_d["read_grant_count"]==61 and stage_d["legacy_definition_sha256"]==dep.REGISTRY_SHA and stage_d["new_definition_sha256"]==rehearsal["new_definition_sha256"] and stage_d["draft_definition_sha256"]==stage_b["draft_definition_sha256"] and stage_d["preview_definition_sha256"]==stage_c["preview_definition_sha256"] and stage_d["active_env_sha256"]==sha(prior) and stage_d["logging_installation_sha256"]==LOGGING_SHA and stage_d["stage_c_receipt_sha256"]==STAGE_C_SHA and stage_d["enabled_flags"]==D_FLAGS and stage_d["hidden_dispatch_denied"]==2 and stage_d["schedule_acceptance"]=={"read_grant_denied":2,"write_grant_unsupported_denied":2,"malformed_approval_denied":2,"missing_approval_denied":2} and stage_d["schema_ledger_routes_unchanged"] is True and stage_d["provider_http_attempts"]==0,"STAGE_D_RECEIPT_CONTEXT")
        need(dep.read(STAGE_D/"env.stage-d")[0]==prior and dep.read(STAGE_D/"env.stage-c")[0]==c_env,"STAGE_D_RECOVERY_DRIFT")
        need(prep.check_dotenv(dep,original,stages)==record["dotenv_native"],"DOTENV_SEMANTIC_DRIFT")
        accepted=json.loads(dep.read(prep.RECOVERY/"post-verification.json")[0])
        target=dep.SITE/".env";meta=tuple(record["env_metadata"][k] for k in ("uid","gid","mode"))
        dep.parent_safe(target)
        live,st=dep.read(target);need(live==(candidate if rollback else prior) and metadata(st)==meta and not os.listxattr(target,follow_symlinks=False),"LIVE_ENV_BASELINE_DRIFT")
        prior_report=report_for_env(report,original,prior)
        adjusted=report_for_env(report,original,candidate)
        need(prep.verify_installed(dep,adjusted if rollback else prior_report)==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        pid=dep.runtime()
        gateway_pid=int(dep.prop(dep.SERVICES[1],"MainPID"));need(gateway_pid>1,"GATEWAY_PID")
        gateway_exe=pathlib.Path("/proc",str(gateway_pid),"exe")
        need(offline.stream_sha256(gateway_exe)==check.GATEWAY_SHA,"GATEWAY_BINARY_DRIFT")
        args,diag=check.gateway_exec(dep);need(args is not None and offline.stream_sha256(pathlib.Path(args["executable"]))==check.GATEWAY_SHA,"GATEWAY_ARGS_DRIFT")
        nginx=dep.shutil.which("nginx") or "/www/server/nginx/sbin/nginx"
        def logging_guard():
            raw,_=dep.run([nginx,"-T"],"ACCEPTED_PUBLIC_LOGGING")
            need(sha(raw)==log["public_candidate_dump_sha256"] and sha(dep.read(logging_target)[0])==check.CANDIDATE_SHA,"PUBLIC_LOGGING_DRIFT")
            need(int(dep.prop(dep.SERVICES[1],"MainPID"))==gateway_pid and int(dep.prop(dep.SERVICES[0],"MainPID"))==pid,"SERVICE_IDENTITY_DRIFT")
            gw,_=dep.run([str(gateway_exe),*args["options"],"-e","stderr","-T"],"ACCEPTED_GATEWAY_LOGGING",90)
            need(sha(gw)==GATEWAY_SHA,"GATEWAY_LOGGING_DRIFT")
        logging_guard()
        print("SEALED_LOGGING_INSTALLATION_AND_REHEARSAL=PASS")
        print("SEALED_STAGE_D_65_TOOL_ACCEPTANCE=PASS")
        print("EXACT_STAGE_E_SINGLE_FLAG_SEMANTICS=PASS")
        print("CHANGE_APPROVAL_EXPIRY_OWNERSHIP_CLAIM_MEDIA_IDEMPOTENCY_TRANSACTION_PRIOR_EVIDENCE=PRESERVED")
        print("INSTALLED_APPLICATION_AND_PROTECTED_SOURCES=PASS")
        recovery=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3e-"+("rollback-" if rollback else "activation-"),dir="/var/backups"))
        dep.private_save(recovery,"env.stage-d",prior);dep.private_save(recovery,"env.stage-e",candidate)
        dep.private_save(recovery,"context.json",dep.canonical({"preparation_sha256":rehearse.SEAL,"rehearsal_sha256":REHEARSAL_SHA,"logging_sha256":LOGGING_SHA,"stage_a_receipt_sha256":STAGE_A_SHA,"stage_b_receipt_sha256":STAGE_B_SHA,"stage_c_receipt_sha256":STAGE_C_SHA,"stage_d_receipt_sha256":STAGE_D_SHA,"original_env_sha256":sha(prior),"candidate_env_sha256":sha(candidate),"metadata":list(meta),"enabled_flags":FLAGS,"rollback":rollback})+b"\n")
        dep.fsync_dir(recovery);dep.fsync_dir(recovery.parent)
        print("RECOVERY="+str(recovery),flush=True)
        def journal(stage):
            p=recovery/"state.json";dep.atomic(p,dep.canonical({"state":stage,"timestamp":int(time.time())})+b"\n",0,0,0o600,p.exists())
        def validate(stage):
            env=candidate if stage else prior;rr=adjusted if stage else prior_report
            b,st=dep.read(target);need(b==env and metadata(st)==meta,"LIVE_ENV_POSTCHECK")
            # No alternate dotenv overlay: this probe bootstraps the real installed
            # live dotenv inside a read-only bind mount, with read-only MySQL and HTTP fake.
            out=dep.probe("stage_e" if stage else "stage_d",report["runtime"]["database_identity_sha256"],php)
            validate_out(dep,rehearse,out,report,accepted,rehearsal,stage_b,stage_c,stage_d,stage)
            need(prep.verify_installed(dep,rr)==record["installed_schema_evidence_sha256"] and dep.runtime()==pid,"POST_ACTIVATION_SOURCE_OR_RUNTIME_DRIFT")
            logging_guard();need(dep.read(target)[0]==env,"CONCURRENT_ENV_DRIFT")
            result={"status":"LIVE_LOCAL_CHANGE_ACCEPTANCE_PENDING_CONNECTED" if stage else "ROLLBACK_65_ACCEPTED","registry_count":67 if stage else 65,"read_grant_count":61,
               "legacy_definition_sha256":dep.REGISTRY_SHA,"new_definition_sha256":rehearsal["new_definition_sha256"],
               "active_env_sha256":sha(env),"logging_installation_sha256":LOGGING_SHA,"rehearsal_sha256":REHEARSAL_SHA,
               "enabled_flags":FLAGS if stage else D_FLAGS,"hidden_dispatch_denied":out["disabled_denied"],"read_acceptance":out["read_acceptance"],"draft_acceptance":out["draft_acceptance"],"draft_definition_sha256":sha(dep.canonical(out["expected_stage_b"])),"stage_a_receipt_sha256":STAGE_A_SHA,"draft_positive_mutations":"PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY","stage_b_receipt_sha256":STAGE_B_SHA,"preview_definition_sha256":sha(dep.canonical(out["expected_stage_c"])),"preview_acceptance":out["preview_acceptance"],"approval_acceptance":out["approval_acceptance"],"password_and_expiry":"PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY","stage_c_receipt_sha256":STAGE_C_SHA,"schedule_definition_sha256":sha(dep.canonical(out["expected_stage_d"])),"schedule_acceptance":out["schedule_acceptance"],"schedule_positive_mutations":"PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY","stage_d_receipt_sha256":STAGE_D_SHA,"change_definition_sha256":sha(dep.canonical(out["expected_stage_e"])),"change_acceptance":out["change_acceptance"],"change_positive_mutations":"PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY",
               "schema_ledger_routes_unchanged":True,"provider_http_attempts":0,"connected_oauth_verified":False}
            raw=dep.canonical(result)+b"\n";dep.private_save(recovery,"receipt-"+("67" if stage else "65")+".json",raw);dep.fsync_dir(recovery)
            return result,sha(raw)
        def interrupted(sig,frame):raise SystemExit("STOP=ACTIVATION_INTERRUPTED")
        for sig in (signal.SIGTERM,signal.SIGHUP):signal.signal(sig,interrupted)
        if rollback:
            journal("AUTHORIZED_MANUAL_ROLLBACK")
            compare_replace(dep,target,candidate,prior,meta)
            result,seal=validate(False);journal("ROLLBACK_COMPLETED")
            print("MANUAL_ROLLBACK=PASS; LIVE_LOCAL_REGISTRY=65")
        else:
            result,seal=transaction(dep,target,prior,candidate,meta,validate,journal)
            print("ATOMIC_STAGE_E_ACTIVATION=PASS")
            print("LIVE_LOCAL_WRITE_GRANT_REGISTRY=67; PRESERVED_DEFINITIONS=65/65_PASS")
            print("LIVE_LOCAL_READ_GRANT_REGISTRY=61; NEW_CHANGE_DEFINITIONS=2/2_PASS")
            print("READ_ACCEPTANCE="+json.dumps(result["read_acceptance"],separators=(",",":")))
            print("DRAFT_AUTHORIZATION_AND_VALIDATION="+json.dumps(result["draft_acceptance"],separators=(",",":")))
            print("PREVIEW_ACCEPTANCE="+json.dumps(result["preview_acceptance"],separators=(",",":")))
            print("APPROVAL_AUTHORIZATION="+json.dumps(result["approval_acceptance"],separators=(",",":")))
            print("SCHEDULE_AUTHORIZATION_AND_VALIDATION="+json.dumps(result["schedule_acceptance"],separators=(",",":")))
            print("CHANGE_AUTHORIZATION_AND_VALIDATION="+json.dumps(result["change_acceptance"],separators=(",",":")))
            print("ALL_TEN_SOCIAL_TOOLS_DISCOVERABLE_FOR_WRITE_GRANT=PASS; READ_GRANT_61")
            print("CHANGE_POSITIVE_MUTATIONS=PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY; NO_REAL_CHANGES")
            print("SCHEDULE_POSITIVE_MUTATIONS=PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY; NO_REAL_SCHEDULES")
            print("PASSWORD_AND_EXPIRY=PRIOR_ACCEPTED_ISOLATED_TEST_EVIDENCE_ONLY; NO_APPROVAL_ISSUED")
            print("CONNECTED_OAUTH_ACCEPTANCE=PENDING")
        print("LOGGING_REMEDIATION_PRESERVED=PASS; SCHEMA_LEDGER_NATIVE_ROUTES_UNCHANGED=PASS")
        print("ACTIVATION_RECEIPT_SHA256="+seal)
        print("NO_REDEPLOYMENT; NO_MIGRATION; NO_PROVIDER_PUBLICATION; NO_MERGE; NO_SERVICE_RELOAD")
if __name__=="__main__":main()
