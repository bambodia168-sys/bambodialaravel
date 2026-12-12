#!/usr/bin/env python3
"""Phase 7H.3A preparation: rehearse exact dotenv candidate in private mount only.
No apply mode exists until effective production logging acceptance is recorded.
"""
import os,sys,json,hashlib,pathlib,stat,types,subprocess,fcntl,tempfile,re
ROOT=pathlib.Path("/var/backups/bambodia-phase7h3-preparation-oui0vtdo")
SEAL="e3cf8a413be7dbe4b2f938d80b4b2686d578e093b76de60ad83c6e5add9ef7f3"
PREP_BLOB="77693332fab399bc47962fd44636b3689250c0fb"
DEPLOY_BLOB="19205c74e75c85c77f4b2914be9a645a72865f64"
PROBE_BLOB="a7fdb179e9d0bef9e421544562229fde8ad4e86c"
READ_NAMES=["bambodia_social_destinations_list","bambodia_social_posts_list","bambodia_social_post_get"]
def need(ok,code):
    if not ok:raise SystemExit("STOP="+code)
def sha(b):return hashlib.sha256(b).hexdigest()
def blob(b):return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def load(path,expected):
    b=pathlib.Path(path).read_bytes();need(blob(b)==expected,"HELPER_FINGERPRINT")
    m=types.ModuleType("pinned_helper");exec(compile(b,path,"exec"),m.__dict__);return m
def verify_registry(dep,out,report,stage):
    base=out["definitions"]
    need(len(base)==57 and [d["name"] for d in base]==report["ordered_names"] and sha(dep.canonical(base))==dep.REGISTRY_SHA,"LEGACY_REFLECTION_DRIFT")
    extra=out["expected_stage_a"]
    need([d["name"] for d in extra]==READ_NAMES,"STAGE_A_CONTRACT_NAMES")
    for d in extra:
        need(d["securitySchemes"]==[{"type":"oauth2","scopes":["mcp:use"]}] and d["_meta"]=={"securitySchemes":d["securitySchemes"]},"STAGE_A_SCOPE")
        need(d["annotations"]["readOnlyHint"] is True and d["annotations"]["destructiveHint"] is False,"STAGE_A_NOT_READ_ONLY")
    expected=base+(extra if stage else [])
    for key in ("listed","read_grant_list"):
        need(dep.canonical(out[key])==dep.canonical(expected),"REGISTRY_WIRE_DRIFT:"+key)
    need(out["disabled_denied"]==(7 if stage else 10),"HIDDEN_DISPATCH")
    need(out["mcp_route"]==report["runtime"]["mcp_route"] and out["resolved_middleware"]==report["runtime"]["resolved_middleware"],"MCP_ROUTE_DRIFT")
    if stage:
        r=out["read_acceptance"]
        need(r["destinations"]=="PASS" and r["posts"]=="PASS" and r["post_get"] in ("OWNED_RECORD_PASS","NO_OWNED_RECORD_VALIDATION_PASS"),"READ_ACCEPTANCE")
def probe(dep,php,dbhash,mode,envpath):
    launcher='''set -Eeuo pipefail
mount --bind "$1" "$1"
mount -o remount,bind,ro "$1"
mount --bind "$7" "$1/.env"
mount -o remount,bind,ro "$1/.env"
case ",$(findmnt -n -o OPTIONS --target "$1")," in *,ro,*) ;; *) exit 60 ;; esac
case ",$(findmnt -n -o OPTIONS --target "$1/.env")," in *,ro,*) ;; *) exit 61 ;; esac
cd "$1"
exec runuser -u bambodia-invoice -- env -i PATH=/usr/bin:/bin HOME=/var/tmp PHASE7H_MODE="$4" PHASE7H_DB_HASH="$5" PHASE7H_MIGRATIONS="$6" "$2" -d display_errors=0 -d log_errors=0 -r "$3"
'''
    cmd=["unshare","--mount","--propagation","private","--","/bin/bash","-c",launcher,"phase7h3a",str(dep.SITE),dep.PHP,php,mode,dbhash,json.dumps(dep.MIGRATIONS),str(envpath)]
    p=subprocess.run(cmd,cwd="/",stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=120)
    if p.returncode:
        try:
            d=json.loads(p.stdout)["exception_diagnostic"]
            if re.fullmatch(r"[A-Z_]{1,80}",d["stage"]) and type(d["line"]) is int:
                print("PROBE_STAGE="+d["stage"]+" LINE="+str(d["line"]),flush=True)
        except (ValueError,KeyError,TypeError):pass
        raise SystemExit("STOP=STAGE_A_"+mode.upper()+"_PROBE_RC_"+str(p.returncode))
    return json.loads(p.stdout)
def main():
    need(os.geteuid()==0 and len(sys.argv)==5 and sys.argv[1]=="--rehearse","REHEARSAL_ONLY_NO_APPLY")
    os.umask(0o077)
    prep=load(sys.argv[2],PREP_BLOB);dep=load(sys.argv[3],DEPLOY_BLOB)
    b=pathlib.Path(sys.argv[4]).read_bytes();need(blob(b)==PROBE_BLOB and b.startswith(b"<?php\n"),"PROBE_FINGERPRINT")
    php=b[6:].decode()
    with open("/var/lock/bambodia-phase5c4c3.lock","a+") as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        raw,st=dep.read(ROOT/"preparation.json")
        need(ROOT.resolve()==ROOT and ROOT.stat().st_uid==0 and stat.S_IMODE(ROOT.stat().st_mode)==0o700 and st.st_uid==0 and stat.S_IMODE(st.st_mode)==0o600 and sha(raw)==SEAL,"PREPARATION_SEAL")
        record=json.loads(raw)
        need(record["status"]=="PREPARATION_ONLY" and record["activation_authorized"] is False and record["candidate"]==dep.CANDIDATE,"PREPARATION_CONTEXT")
        inv=dep.read(dep.REPORT)[0];need(sha(inv)==dep.REPORT_SHA,"INVENTORY_SEAL")
        report=json.loads(inv)
        need(prep.verify_installed(dep,report)==record["installed_schema_evidence_sha256"],"INSTALLED_EVIDENCE_DRIFT")
        pid=dep.runtime()
        env,meta=dep.read(dep.SITE/".env");backup=dep.read(ROOT/"env.original")[0]
        need(env==backup and sha(env)==record["baseline_env_sha256"] and (meta.st_uid,meta.st_gid,stat.S_IMODE(meta.st_mode))==(record["env_metadata"]["uid"],record["env_metadata"]["gid"],record["env_metadata"]["mode"]),"ENV_BASELINE_DRIFT")
        need(not os.listxattr(dep.SITE/".env",follow_symlinks=False),"ENV_XATTR_REVIEW")
        candidate=prep.stage_bytes(env,["REGISTRY","READ"])
        stage=record["stages"][0]
        need(stage["stage"]=="A" and stage["new_flags"]==["MCP_SOCIAL_REGISTRY_ENABLED","MCP_SOCIAL_READ_ENABLED"] and stage["before_sha256"]==sha(env) and stage["after_sha256"]==sha(candidate),"STAGE_A_SEAL")
        need(prep.plan(env)==record["stages"],"STAGE_CHAIN_DRIFT")
        need(prep.check_dotenv(dep,env,record["stages"])==record["dotenv_native"],"DOTENV_SEMANTIC_DRIFT")
        accepted=json.loads(dep.read(prep.RECOVERY/"post-verification.json")[0])
        dbhash=report["runtime"]["database_identity_sha256"]
        with tempfile.TemporaryDirectory(prefix="bambodia-stage-a-",dir="/var/tmp") as td:
            root=pathlib.Path(td)
            # Only temporary private files: no write to production .env.
            for name,content in (("baseline.env",env),("stage-a.env",candidate)):
                dest=root/name
                dest.write_bytes(content);os.chown(dest,meta.st_uid,meta.st_gid);os.chmod(dest,stat.S_IMODE(meta.st_mode))
            first=probe(dep,php,dbhash,"baseline",root/"baseline.env")
            verify_registry(dep,first,report,False)
            staged=probe(dep,php,dbhash,"stage_a",root/"stage-a.env")
            verify_registry(dep,staged,report,True)
            restored=probe(dep,php,dbhash,"baseline",root/"baseline.env")
            verify_registry(dep,restored,report,False)
            for out in (first,staged,restored):
                need(out["database_identity_sha256"]==dbhash,"DATABASE_IDENTITY_DRIFT")
                for k in ("tables","ledger","native_routes","approval_routes"):
                    need(out[k]==accepted[k],"ACCEPTED_SCHEMA_OR_ROUTE_DRIFT:"+k)
                need(out["expected_stage_a"]==first["expected_stage_a"],"CONTRACT_DRIFT")
        need(dep.read(dep.SITE/".env")[0]==env and prep.verify_installed(dep,report)==record["installed_schema_evidence_sha256"] and dep.runtime()==pid,"LIVE_BASELINE_DRIFT")
        receipt={"status":"ISOLATED_REHEARSAL_ONLY","preparation_sha256":SEAL,"before":57,"staged":60,"restored":57,
                 "new_names":READ_NAMES,"new_definition_sha256":sha(dep.canonical(staged["expected_stage_a"])),
                 "candidate_env_sha256":sha(candidate),"original_env_sha256":sha(env),"read_acceptance":staged["read_acceptance"],
                 "disabled_denied":7,"live_activation":False,"logging_protection":"PENDING"}
        dest=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase7h3a-rehearsal-",dir="/var/backups"))
        b=dep.canonical(receipt)+b"\n";dep.private_save(dest,"receipt.json",b);dep.fsync_dir(dest)
        print("SEALED_STAGE_A_ENV=PASS")
        print("ISOLATED_REGISTRY_SEQUENCE=57_TO_60_TO_57_PASS")
        print("LEGACY_DEFINITIONS=57/57_PASS; STAGE_A_READ_DEFINITIONS=3/3_PASS")
        print("READ_AND_WRITE_GRANT_DISCOVERY=PASS; HIDDEN_DISPATCH=7/7_DENIED")
        print("STAGE_A_READ_ACCEPTANCE="+json.dumps(staged["read_acceptance"],separators=(",",":")))
        print("SCHEMA_LEDGER_AND_NATIVE_ROUTES_UNCHANGED=PASS")
        print("LIVE_ENV_UNCHANGED=PASS; LIVE_REGISTRY=57")
        print("REHEARSAL="+str(dest));print("REHEARSAL_SHA256="+sha(b))
        print("LOGGING_PROTECTION=PENDING; LIVE_ACTIVATION_NOT_EXECUTED")
        print("NO_DEPLOYMENT; NO_MIGRATION; NO_PROVIDER_PUBLICATION; NO_MERGE")
if __name__=="__main__":main()
