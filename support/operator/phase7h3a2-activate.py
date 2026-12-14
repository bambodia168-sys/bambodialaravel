#!/usr/bin/env python3
"""Authorized Phase 7H.3A.2: only the exact sealed Stage A dotenv transition.
Actual live dotenv is read in a private read-only application mount. No provider
requests, DB writes, cache changes, reload, deployment, migration or merge.
"""
import os,sys,json,pathlib,hashlib,stat,fcntl,tempfile,signal,time,re,copy,types
AUTH="APPLY_PHASE7H3A2_REGISTRY_AND_READ_ONLY"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
REHEARSE_BLOB="200f20cb0f929bf9be4eb350bd0117937c8aaad0"
PROBE_BLOB="a7fdb179e9d0bef9e421544562229fde8ad4e86c"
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
FLAGS=["MCP_SOCIAL_REGISTRY_ENABLED","MCP_SOCIAL_READ_ENABLED"]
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
def validate_out(dep,rehearse,out,report,accepted,receipt,stage):
    rehearse.verify_registry(dep,out,report,stage)
    need(sha(dep.canonical(out["expected_stage_a"]))==receipt["new_definition_sha256"],"NEW_DEFINITION_DRIFT")
    need(out["database_identity_sha256"]==report["runtime"]["database_identity_sha256"],"DB_IDENTITY_DRIFT")
    for k in ("tables","ledger","native_routes","approval_routes"):
        need(out[k]==accepted[k],"ACCEPTED_SCHEMA_OR_ROUTE_DRIFT:"+k)
    if stage:need(out["read_acceptance"]["post_get"]=="OWNED_RECORD_PASS","OWNED_READ_DETAIL_REQUIRED")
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
            print("AUTOMATIC_ROLLBACK=PASS; ORIGINAL_57_RESTORED",flush=True)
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
        candidate=prep.stage_bytes(original,["REGISTRY","READ"]);stage=record["stages"][0]
        need(stage["stage"]=="A" and stage["new_flags"]==FLAGS and stage["enabled_flags"]==FLAGS and stage["expected_write_grant_tools"]==60 and stage["before_sha256"]==sha(original) and stage["after_sha256"]==sha(candidate)==rehearsal["candidate_env_sha256"],"AUTHORIZED_STAGE_A_SEAL")
        need(prep.check_dotenv(dep,original,[stage])==record["dotenv_native"],"DOTENV_SEMANTIC_DRIFT")
        accepted=json.loads(dep.read(prep.RECOVERY/"post-verification.json")[0])
        target=dep.SITE/".env";meta=tuple(record["env_metadata"][k] for k in ("uid","gid","mode"))
        dep.parent_safe(target)
        live,st=dep.read(target);need(live==(candidate if rollback else original) and metadata(st)==meta and not os.listxattr(target,follow_symlinks=False),"LIVE_ENV_BASELINE_DRIFT")
        adjusted=report_for_env(report,original,candidate)
        need(prep.verify_installed(dep,adjusted if rollback else report)==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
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
        print("EXACT_STAGE_A_TWO_FLAG_SEMANTICS=PASS")
        print("INSTALLED_APPLICATION_AND_PROTECTED_SOURCES=PASS")
        recovery=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a2-"+("rollback-" if rollback else "activation-"),dir="/var/backups"))
        dep.private_save(recovery,"env.original",original);dep.private_save(recovery,"env.stage-a",candidate)
        dep.private_save(recovery,"context.json",dep.canonical({"preparation_sha256":rehearse.SEAL,"rehearsal_sha256":REHEARSAL_SHA,"logging_sha256":LOGGING_SHA,"original_env_sha256":sha(original),"candidate_env_sha256":sha(candidate),"metadata":list(meta),"enabled_flags":FLAGS,"rollback":rollback})+b"\n")
        dep.fsync_dir(recovery);dep.fsync_dir(recovery.parent)
        print("RECOVERY="+str(recovery),flush=True)
        def journal(stage):
            p=recovery/"state.json";dep.atomic(p,dep.canonical({"state":stage,"timestamp":int(time.time())})+b"\n",0,0,0o600,p.exists())
        def validate(stage):
            env=candidate if stage else original;rr=adjusted if stage else report
            b,st=dep.read(target);need(b==env and metadata(st)==meta,"LIVE_ENV_POSTCHECK")
            # No alternate dotenv overlay: this probe bootstraps the real installed
            # live dotenv inside a read-only bind mount, with read-only MySQL and HTTP fake.
            out=dep.probe("stage_a" if stage else "baseline",report["runtime"]["database_identity_sha256"],php)
            validate_out(dep,rehearse,out,report,accepted,rehearsal,stage)
            need(prep.verify_installed(dep,rr)==record["installed_schema_evidence_sha256"] and dep.runtime()==pid,"POST_ACTIVATION_SOURCE_OR_RUNTIME_DRIFT")
            logging_guard();need(dep.read(target)[0]==env,"CONCURRENT_ENV_DRIFT")
            result={"status":"LIVE_LOCAL_READ_ACCEPTANCE_PENDING_CONNECTED" if stage else "ROLLBACK_57_ACCEPTED","registry_count":60 if stage else 57,
               "legacy_definition_sha256":dep.REGISTRY_SHA,"new_definition_sha256":rehearsal["new_definition_sha256"],
               "active_env_sha256":sha(env),"logging_installation_sha256":LOGGING_SHA,"rehearsal_sha256":REHEARSAL_SHA,
               "enabled_flags":FLAGS if stage else [],"hidden_dispatch_denied":out["disabled_denied"],"read_acceptance":out["read_acceptance"],
               "schema_ledger_routes_unchanged":True,"provider_http_attempts":0,"connected_oauth_verified":False}
            raw=dep.canonical(result)+b"\n";dep.private_save(recovery,"receipt-"+("60" if stage else "57")+".json",raw);dep.fsync_dir(recovery)
            return result,sha(raw)
        def interrupted(sig,frame):raise SystemExit("STOP=ACTIVATION_INTERRUPTED")
        for sig in (signal.SIGTERM,signal.SIGHUP):signal.signal(sig,interrupted)
        if rollback:
            journal("AUTHORIZED_MANUAL_ROLLBACK")
            compare_replace(dep,target,candidate,original,meta)
            result,seal=validate(False);journal("ROLLBACK_COMPLETED")
            print("MANUAL_ROLLBACK=PASS; LIVE_LOCAL_REGISTRY=57")
        else:
            result,seal=transaction(dep,target,original,candidate,meta,validate,journal)
            print("ATOMIC_STAGE_A_ACTIVATION=PASS")
            print("LIVE_LOCAL_REGISTRY=60; LEGACY_DEFINITIONS=57/57_PASS")
            print("NEW_READ_DEFINITIONS=3/3_PASS; READ_AND_WRITE_GRANT_DISCOVERY=PASS")
            print("READ_ACCEPTANCE="+json.dumps(result["read_acceptance"],separators=(",",":")))
            print("HIDDEN_DISPATCH=7/7_DENIED; FIVE_OTHER_FLAGS=OFF")
            print("CONNECTED_OAUTH_ACCEPTANCE=PENDING")
        print("LOGGING_REMEDIATION_PRESERVED=PASS; SCHEMA_LEDGER_NATIVE_ROUTES_UNCHANGED=PASS")
        print("ACTIVATION_RECEIPT_SHA256="+seal)
        print("NO_REDEPLOYMENT; NO_MIGRATION; NO_PROVIDER_PUBLICATION; NO_MERGE; NO_SERVICE_RELOAD")
if __name__=="__main__":main()
