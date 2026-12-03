#!/usr/bin/python3
"""Prepare only: stage exact candidate and rollback sources outside live root."""
import hashlib,json,os,pathlib,pwd,stat,subprocess,tempfile
os.umask(0o077)
M=json.loads("{\"phase\":\"6A.6\",\"authorization\":\"PREPARE_ONLY\",\"candidate\":\"2803b8c2f565bef8898fd5eccb69a564eb2ca766\",\"closure\":\"05acea39174fb7090bf87f13cb0f60eab5e7940f\",\"reference_root\":\"/www/wwwroot/bambodia-staging-qa\",\"accepted_baseline\":{\"registry_commit\":\"c30f3ccda8ce30c84a1fb76927bfc87220b93497\",\"source_manifest_sha256\":\"5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0\",\"overlay_archive_sha256\":\"9312258e413ef3d39b64275bbe79634e06d33561d13dc1a54f0c1de2a15a0ee1\",\"env_sha256\":\"c5228ddf4ad1e07ddf05e4403975b0e5c7372c4ac8a431181ce02f9c27f516bf\",\"recovery_root\":\"/var/backups/bambodia-phase5c5c-767kzbyo\",\"recovery_seal_file\":\"rollback-sha256.json\",\"recovery_seal_sha256\":\"65d4e3e48b9d7c6379803025389832f089d9b76bf2f98fa84b8f28ede6f7cca4\"},\"acceptance\":{\"tests\":8,\"assertions\":1528,\"record_blob\":\"03f7e3457b2a700ed5f68d6cf384ed3875b889ca\",\"operator_blob\":\"560cea690d0f718dac98922d35648b45263c46d8\",\"rerun\":false},\"files\":[{\"path\":\"app/Http/Controllers/Api/BambodiaMcpController.php\",\"before\":\"99b3d158d9686ae22dc836c907a63e87ae4f2530\",\"after\":\"15271472a445485626c7803dc4984afe357e74e7\",\"action\":\"replace\"},{\"path\":\"app/Support/Mcp/OperationalReviewQueueReader.php\",\"before\":null,\"after\":\"d6aea18ad7f640dbcc10e24ec5d84333210f697b\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/OperationalReviewQueueTools.php\",\"before\":null,\"after\":\"89ea02c0ba66b63d508a1152212d398f3e6c9756\",\"action\":\"add\"},{\"path\":\"config/mcp_operational_read.php\",\"before\":null,\"after\":\"ce37fa2d7bf49343d0c50e7cfc29a41e3a78f86a\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/OperationalSupportReader.php\",\"before\":null,\"after\":\"9b6744864db70b12eaabd0d167186b8ebb6dcfa4\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/OperationalSupportTools.php\",\"before\":null,\"after\":\"580866be1d9ef373b3fbdbf950e39e2149251d97\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/OperationalInvoicePdfStatusReader.php\",\"before\":null,\"after\":\"9d3fccb80193f66332e7787267e523729420684b\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/OperationalInvoicePdfStatusTools.php\",\"before\":null,\"after\":\"b40d490583de50e3eff7f4ea64ec697f396926ed\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/ProjectReadTools.php\",\"before\":\"84036ebe85a7c906911a343720dc8b5e43b6e1b2\",\"after\":\"ee697971f1b22ce22d16ea4194698bf85cecd1d5\",\"action\":\"replace\"},{\"path\":\"app/Support/Mcp/OperationalContractReader.php\",\"before\":null,\"after\":\"0cf08057a72907133e9b0ce1f8d10ce91a22473c\",\"action\":\"add\"},{\"path\":\"app/Support/Mcp/OperationalContractTools.php\",\"before\":null,\"after\":\"ce17151c6b8d72fca184f3f1edae5fe36efd87df\",\"action\":\"add\"}],\"unchanged_dependency_pins\":{\"app/Models/MarketplaceInvoiceDocument.php\":\"90d0f561435a817ff12553acba9f2df1f3e02ab4\",\"app/Models/MarketplaceInvoiceNumberReservation.php\":\"85c6148f94ab807d251458e317c43aeb2767e3b2\",\"app/Models/MarketplaceInvoiceOutbox.php\":\"30b8c67fd7271ebc76cbb9881a3587202bdc0e0e\",\"app/Models/MarketplaceInvoiceSnapshot.php\":\"5ec390825d8b8a5361e23220e07fc832b5247a4d\",\"app/Models/MarketplaceInvoiceVoid.php\":\"8a15171804f557bc06acf7a28a57f6ede15bc212\",\"app/Policies/MarketplaceInvoicePolicy.php\":\"c1b79b339e4556e8721e748ebfc90335f66ebb1f\",\"app/Support/Invoices/InvoiceDeliveryCopy.php\":\"b87ed4a830c3039de2e0a750a56a67b77cc30bce\",\"app/Support/Invoices/InvoiceDeliveryService.php\":\"0acdea1c637faaceaabaa387bf07347a6cab5f54\",\"app/Support/Invoices/InvoiceDraftService.php\":\"278224028cddcc47f3bbf0e3a38fa5c167b8c0bf\",\"app/Support/Invoices/InvoiceLifecycleService.php\":\"cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96\",\"app/Support/Invoices/InvoiceNumberAllocator.php\":\"d9a3e504ad376b051453938cb124ca4c69da4d8f\",\"app/Support/Invoices/InvoicePdfRecovery.php\":\"2fe53e836ec6a58e9b8217971752024f598328c0\",\"app/Support/Invoices/InvoicePdfRenderer.php\":\"b48135b6c27ea8b5d2ecb021ea9febb60c33f002\",\"app/Support/Invoices/InvoicePdfService.php\":\"34ced056f8389e41eb4b997dd635ed9b74320903\",\"app/Support/Invoices/InvoicePdfStorage.php\":\"8d5ea133e51fcfedac9d55434c0e5076305e42cc\",\"app/Support/Invoices/InvoiceSourceState.php\":\"9497145a212181a4df8dd60939e8fb58ed0a7289\",\"app/Support/Invoices/InvoiceVoidService.php\":\"c6832a16e630a4c6b4fcd4e41567955b3115cf7c\",\"app/Support/Invoices/IssuedInvoiceDocumentReader.php\":\"87c40423651383004773946a5ef04aac0b438ca5\",\"app/Support/Invoices/MultilingualInvoicePdfRenderer.php\":\"b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc\",\"app/Support/Mcp/InvoiceLifecycleTools.php\":\"48709f9e0c25cac320f264344c539e35bc064bd2\",\"config/filesystems.php\":\"ae19314af819979153f836fbd482c535bba527de\",\"config/invoice_lifecycle.php\":\"4ec7e3abf85bf458378d2dbb63e3abd592a7a72d\",\"database/migrations/2026_11_29_120000_create_invoice_lifecycle_foundation.php\":\"35b6df2e55c08c78785c36e3f50d9ce48f3e1d00\",\"app/Models/AuditEvent.php\":\"3eef90aaa2799efffc52557af2dcb2aac662dd85\",\"app/Http/Controllers/FreelanceContractController.php\":\"01c304256c8bcf180a1d339f651bee8de63e8574\",\"app/Support/Mcp/ContractMilestoneWriteTools.php\":\"ba007af69a4a578130f5bdf6ba5bc151783dd351\",\"app/Support/Contracts/DraftMilestoneService.php\":\"b792b431388858518f250cc66bc1a79f9f92d75d\",\"config/mcp_contract_drafts.php\":\"7586add724fc88ce8d0199ceac5a8d80d2f9e5a8\",\"app/Support/Invoices/InvoicePdfSocketClient.php\":\"03b52818d35c5d88e3377d1744b57ba9c58878b8\",\"app/Support/Mcp/OperationalReadTools.php\":\"040bd589cf03c6d6c2d51a2fc42e9fd334ff1311\",\"app/Models/SupportTicket.php\":\"e8b91d13886eb836c4d7359c686aec469166580a\",\"app/Support/SupportTicketContext.php\":\"983da9ff97c14a4e9d972b5c9d8c0b8ff1f6bded\",\"app/Models/FreelanceContract.php\":\"6e58d86ec6dcfa115b3f0c023d9d6f116f118cb0\",\"app/Models/ContractMilestone.php\":\"3351f305333862f00d9959600c2ee9922e821f2b\",\"app/Support/Mcp/ProjectStateVersion.php\":\"40159625dff463d6911e9f61cfe542dd61b05497\",\"app/Support/BuilderContent.php\":\"705758e2af57922623c25b8294b8ce5c8352c614\"},\"gate\":{\"file\":\"config/mcp_operational_read.php\",\"key\":\"MCP_OPERATIONAL_READ_ENABLED\",\"default\":false,\"activation_authorized\":false},\"counts\":{\"replace\":2,\"add\":9,\"total\":11},\"excluded\":[\"routes\",\"migrations\",\"vendor\",\"composer files\",\"tests\",\"documentation\",\"historical overlays\",\"environment\",\"services\",\"renderer\",\"storage\"],\"live_preflight\":\"PENDING\",\"deployment_authorized\":false}")
S=pathlib.Path(M["reference_root"])
def need(ok,msg):
    if not ok: raise SystemExit(msg)
def sha(raw): return hashlib.sha256(raw).hexdigest()
def blob(raw): return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def safe(p):
    st=p.lstat()
    need(p.resolve()==p and stat.S_ISREG(st.st_mode) and st.st_nlink==1 and st.st_uid==0 and not stat.S_IMODE(st.st_mode)&0o022,"UNSAFE_FILE="+str(p))
    return st
def read(p):
    safe(p);return p.read_bytes()
def absent(p): return not os.path.lexists(p)
def main():
    need(os.geteuid()==0 and os.environ.get("SUDO_USER") not in (None,"root"),"RUN_FROM_OPERATOR_WITH_SUDO")
    u=pwd.getpwnam(os.environ["SUDO_USER"])
    need(S.is_dir() and S.resolve()==S,"SITE_ROOT_DRIFT")
    b=M["accepted_baseline"];env=S/".env";st=safe(env)
    need((st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))==(0,62000,0o640),"ENV_METADATA_DRIFT")
    need(sha(read(env))==b["env_sha256"],"ENV_HASH_DRIFT_REVIEW_REQUIRED")
    need(absent(S/"bootstrap/cache/config.php"),"CONFIG_CACHE_PRESENT_REVIEW_REQUIRED")
    print("ACCEPTED_ENVIRONMENT_AND_CONFIG_CACHE=PASS",flush=True)
    recovery=pathlib.Path(b["recovery_root"])
    need(recovery.resolve()==recovery and recovery.stat().st_uid==0 and stat.S_IMODE(recovery.stat().st_mode)==0o700,"RECOVERY_ROOT_DRIFT")
    seal=read(recovery/b["recovery_seal_file"])
    need(sha(seal)==b["recovery_seal_sha256"],"PRIOR_RECOVERY_SEAL_DRIFT")
    sealed=json.loads(seal)
    need(set(sealed)=={"env.original","activation-state.json"},"PRIOR_RECOVERY_CONTENT_DRIFT")
    for name,h in sealed.items(): need(sha(read(recovery/name))==h,"PRIOR_RECOVERY_MEMBER_DRIFT")
    print("PRIOR_PHASE5C5C_RECOVERY_SEAL=PASS",flush=True)
    for path,h in M["unchanged_dependency_pins"].items():
        need(blob(read(S/path))==h,"UNCHANGED_DEPENDENCY_DRIFT="+path)
    print("UNCHANGED_DEPENDENCY_PINS="+str(len(M["unchanged_dependency_pins"]))+"/PASS",flush=True)
    before={}
    for f in M["files"]:
        p=S/f["path"];need(p.parent.is_dir() and p.parent.resolve()==p.parent,"UNSAFE_DESTINATION_PARENT="+f["path"])
        if f["before"] is None:
            need(absent(p),"EXPECTED_NEW_PATH_ALREADY_EXISTS="+f["path"])
        else:
            st=safe(p);raw=p.read_bytes()
            need(blob(raw)==f["before"],"LIVE_SOURCE_DRIFT="+f["path"])
            need(not os.listxattr(p,follow_symlinks=False),"LIVE_SOURCE_XATTR_REVIEW_REQUIRED="+f["path"])
            before[f["path"]]=(raw,{"uid":st.st_uid,"gid":st.st_gid,"mode":stat.S_IMODE(st.st_mode),"mtime_ns":st.st_mtime_ns,"git_blob":f["before"]})
    print("LIVE_MINIMAL_MANIFEST_BEFORE_11=PASS",flush=True)
    stage=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase6a6-preparation-",dir="/var/tmp"))
    print("PRIVATE_PREPARATION_DIRECTORY="+str(stage),flush=True)
    for f in M["files"]:
        path=f["path"];url="https://raw.githubusercontent.com/bambodia168-sys/bambodialaravel/"+M["candidate"]+"/"+path
        raw=subprocess.check_output(["runuser","-u",u.pw_name,"--","env","-i","PATH=/usr/bin:/bin","curl","-q","-fLsS","--proto","=https","--proto-redir","=https","--retry","3","--max-time","60","--max-filesize","1048576",url],cwd="/var/tmp")
        need(blob(raw)==f["after"],"CANDIDATE_SOURCE_DRIFT="+path)
        dst=stage/"candidate"/path;dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(raw)
        need(subprocess.run(["/www/server/php/85/bin/php","-n","-l",str(dst)],stdout=subprocess.DEVNULL).returncode==0,"PHP_SYNTAX_FAILED="+path)
    print("STAGED_CANDIDATE_11_AND_PHP_SYNTAX=PASS",flush=True)
    for path,(raw,meta) in before.items():
        p=stage/"rollback"/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    rollback={"replace":{p:m for p,(raw,m) in before.items()},"remove_only_if_exact_candidate_blob":{f["path"]:f["after"] for f in M["files"] if f["before"] is None},"environment_sha256":b["env_sha256"],"prior_recovery":b["recovery_root"],"authorization":"PREPARE_ONLY"}
    (stage/"rollback-plan.json").write_text(json.dumps(rollback,indent=2)+"\n")
    (stage/"release-manifest.json").write_text(json.dumps(M,indent=2)+"\n")
    for f in M["files"]:
        p=S/f["path"]
        need(absent(p) if f["before"] is None else blob(read(p))==f["before"],"LIVE_STATE_CHANGED_DURING_PREPARATION="+f["path"])
    need(sha(read(env))==b["env_sha256"],"ENV_CHANGED_DURING_PREPARATION")
    digests={p.relative_to(stage).as_posix():sha(p.read_bytes()) for p in sorted(stage.rglob("*")) if p.is_file()}
    seal=stage/"package-sha256.json";seal.write_text(json.dumps(digests,indent=2,sort_keys=True)+"\n")
    for name,h in digests.items():need(sha((stage/name).read_bytes())==h,"PACKAGE_SEAL_DRIFT")
    print("SCOPED_ROLLBACK_REPLACE_2_REMOVE_9=PASS",flush=True)
    print("PREPARATION_SEAL_SHA256="+sha(seal.read_bytes()),flush=True)
    print("PRIOR_1528_ASSERTIONS_RERUN=NO")
    print("PRODUCTION_APPLICATION_CHANGES=0")
    print("PRODUCTION_DATABASE_CONNECTIONS=0")
    print("PRODUCTION_SETTINGS_CHANGES=0")
    print("PHASE6A6_SOURCE_PREPARATION=PASS")
    print("DEPLOYMENT_AUTHORIZED=NO")
if __name__=="__main__": main()
