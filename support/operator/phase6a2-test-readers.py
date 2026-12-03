#!/usr/bin/python3
"""Phase 6A.2 targeted synthetic SQLite acceptance. No live bootstrap or database."""
import hashlib,json,os,pathlib,pwd,re,shutil,stat,subprocess,tempfile,zipfile
os.umask(0o077)
STAGE=pathlib.Path("/var/tmp/bambodia-phase4f7a-review.oMzjSQ8L")
MANIFEST="5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0"
ARCHIVE=pathlib.Path("/var/tmp/bambodia-phase6a-source-80xbycq3.zip")
ARCHIVE_SHA="9312258e413ef3d39b64275bbe79634e06d33561d13dc1a54f0c1de2a15a0ee1"
GIT=pathlib.Path("/var/tmp/bambodia-phase6a2-git-sca1kve_")
BASE_CANDIDATE="4eef4764100c9cf83307fbf17f750fdd89c1c342"
CANDIDATE="f47bd92a1f094b5fa03ff3103a7800c0181eb7e9"
CORRECTED={"app/Support/Mcp/OperationalReviewQueueReader.php","tests/Feature/OperationalReviewQueueReaderTest.php"}
PHP="/www/server/php/85/bin/php"
PINS={
    "app/Models/MarketplaceInvoiceDocument.php": "90d0f561435a817ff12553acba9f2df1f3e02ab4",
    "app/Models/MarketplaceInvoiceNumberReservation.php": "85c6148f94ab807d251458e317c43aeb2767e3b2",
    "app/Models/MarketplaceInvoiceOutbox.php": "30b8c67fd7271ebc76cbb9881a3587202bdc0e0e",
    "app/Models/MarketplaceInvoiceSnapshot.php": "5ec390825d8b8a5361e23220e07fc832b5247a4d",
    "app/Models/MarketplaceInvoiceVoid.php": "8a15171804f557bc06acf7a28a57f6ede15bc212",
    "app/Policies/MarketplaceInvoicePolicy.php": "c1b79b339e4556e8721e748ebfc90335f66ebb1f",
    "app/Support/Invoices/InvoiceDeliveryCopy.php": "b87ed4a830c3039de2e0a750a56a67b77cc30bce",
    "app/Support/Invoices/InvoiceDeliveryService.php": "0acdea1c637faaceaabaa387bf07347a6cab5f54",
    "app/Support/Invoices/InvoiceDraftService.php": "278224028cddcc47f3bbf0e3a38fa5c167b8c0bf",
    "app/Support/Invoices/InvoiceLifecycleService.php": "cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96",
    "app/Support/Invoices/InvoiceNumberAllocator.php": "d9a3e504ad376b051453938cb124ca4c69da4d8f",
    "app/Support/Invoices/InvoicePdfRecovery.php": "2fe53e836ec6a58e9b8217971752024f598328c0",
    "app/Support/Invoices/InvoicePdfRenderer.php": "b48135b6c27ea8b5d2ecb021ea9febb60c33f002",
    "app/Support/Invoices/InvoicePdfService.php": "34ced056f8389e41eb4b997dd635ed9b74320903",
    "app/Support/Invoices/InvoicePdfStorage.php": "8d5ea133e51fcfedac9d55434c0e5076305e42cc",
    "app/Support/Invoices/InvoiceSourceState.php": "9497145a212181a4df8dd60939e8fb58ed0a7289",
    "app/Support/Invoices/InvoiceVoidService.php": "c6832a16e630a4c6b4fcd4e41567955b3115cf7c",
    "app/Support/Invoices/IssuedInvoiceDocumentReader.php": "87c40423651383004773946a5ef04aac0b438ca5",
    "app/Support/Invoices/MultilingualInvoicePdfRenderer.php": "b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc",
    "app/Support/Mcp/InvoiceLifecycleTools.php": "48709f9e0c25cac320f264344c539e35bc064bd2",
    "config/filesystems.php": "ae19314af819979153f836fbd482c535bba527de",
    "config/invoice_lifecycle.php": "4ec7e3abf85bf458378d2dbb63e3abd592a7a72d",
    "database/migrations/2026_11_29_120000_create_invoice_lifecycle_foundation.php": "35b6df2e55c08c78785c36e3f50d9ce48f3e1d00",
    "app/Http/Controllers/Api/BambodiaMcpController.php": "99b3d158d9686ae22dc836c907a63e87ae4f2530",
    "app/Models/AuditEvent.php": "3eef90aaa2799efffc52557af2dcb2aac662dd85",
    "app/Http/Controllers/FreelanceContractController.php": "01c304256c8bcf180a1d339f651bee8de63e8574",
    "app/Support/Mcp/ContractMilestoneWriteTools.php": "ba007af69a4a578130f5bdf6ba5bc151783dd351",
    "app/Support/Contracts/DraftMilestoneService.php": "b792b431388858518f250cc66bc1a79f9f92d75d",
    "config/mcp_contract_drafts.php": "7586add724fc88ce8d0199ceac5a8d80d2f9e5a8",
    "app/Support/Invoices/InvoicePdfSocketClient.php": "03b52818d35c5d88e3377d1744b57ba9c58878b8"
}
NEW={
    "app/Http/Controllers/Api/BambodiaMcpController.php": "6118b33efa9011ad4ba9e05e5feb79c65d1b49eb",
    "app/Support/Mcp/OperationalReadTools.php": "040bd589cf03c6d6c2d51a2fc42e9fd334ff1311",
    "app/Support/Mcp/OperationalReviewQueueReader.php": "d6aea18ad7f640dbcc10e24ec5d84333210f697b",
    "app/Support/Mcp/OperationalReviewQueueTools.php": "89ea02c0ba66b63d508a1152212d398f3e6c9756",
    "config/mcp_operational_read.php": "ce37fa2d7bf49343d0c50e7cfc29a41e3a78f86a",
    "tests/Feature/OperationalReviewQueueReaderTest.php": "97bde24369397c6fe2d1d93548b0e1c7a01a9f74"
}
def need(ok,msg):
    if not ok:raise SystemExit(msg)
def blob(raw):
    return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def regular(p):
    return p.is_file() and not p.is_symlink() and p.resolve()==p
def main():
    need(os.geteuid()==0 and os.environ.get("SUDO_USER") not in (None,"root"),"RUN_FROM_OPERATOR_WITH_SUDO")
    user=pwd.getpwnam(os.environ["SUDO_USER"])
    m=STAGE/"manifest.sha256"
    need(regular(m) and hashlib.sha256(m.read_bytes()).hexdigest()==MANIFEST,"SEALED_MANIFEST_DRIFT")
    entries={}
    for line in m.read_text().splitlines():
        match=re.fullmatch(r"([a-f0-9]{64})  ((?:source|candidate|verified)/[^\r\n]+)",line)
        need(match is not None,"MANIFEST_ENTRY_UNEXPECTED")
        h,name=match.groups()
        parts=pathlib.PurePosixPath(name).parts
        need(".." not in parts and name not in entries,"MANIFEST_PATH_UNSAFE")
        entries[name]=h
    need(len(entries)==713,"MANIFEST_COUNT_DRIFT")
    actual=[]
    for sub in ("source","candidate","verified"):
        root=STAGE/sub
        need(root.is_dir() and root.resolve()==root,"UNSAFE_SEALED_ROOT")
        for p in root.rglob("*"):
            need(not p.is_symlink() and (p.is_dir() or p.is_file()),"UNSAFE_SEALED_ENTRY")
            if p.is_file():actual.append(p.relative_to(STAGE).as_posix())
    need(set(actual)==set(entries),"SEALED_FILESET_DRIFT")
    for name,h in entries.items():
        need(hashlib.sha256((STAGE/name).read_bytes()).hexdigest()==h,"SEALED_SOURCE_DRIFT="+name)
    print("SEALED_SOURCE_713=PASS",flush=True)
    need(regular(ARCHIVE) and hashlib.sha256(ARCHIVE.read_bytes()).hexdigest()==ARCHIVE_SHA,"ARCHIVE_DRIFT")
    with zipfile.ZipFile(ARCHIVE) as z:
        need(len(z.namelist())==31 and set(z.namelist())==set(PINS)|{"source-manifest.json"},"ARCHIVE_MEMBERS_DRIFT")
        need(json.loads(z.read("source-manifest.json"))["git_blobs"]==PINS,"ARCHIVE_MANIFEST_DRIFT")
        overlay={rel:z.read(rel) for rel in PINS}
        for rel,raw in overlay.items():need(blob(raw)==PINS[rel],"OVERLAY_DRIFT="+rel)
    print("ACCEPTED_OVERLAY_30=PASS",flush=True)
    need(GIT.is_dir() and GIT.resolve()==GIT,"ISOLATED_GIT_MISSING")
    git=["runuser","-u",user.pw_name,"--","env","-i","PATH=/usr/bin:/bin","HOME="+user.pw_dir,"git","--git-dir="+str(GIT)]
    candidate={}
    for rel,h in NEW.items():
        if rel in CORRECTED:
            # Only the two changed sources are fetched from the immutable new
            # commit; existing local Git objects remain untouched.
            url="https://raw.githubusercontent.com/bambodia168-sys/bambodialaravel/"+CANDIDATE+"/"+rel
            raw=subprocess.check_output(["runuser","-u",user.pw_name,"--","env","-i","PATH=/usr/bin:/bin","curl","-q","-fLsS","--proto","=https","--proto-redir","=https","--retry","3","--max-time","60","--max-filesize","1048576",url],cwd="/var/tmp")
        else:
            raw=subprocess.check_output([*git,"show",BASE_CANDIDATE+":"+rel],cwd="/var/tmp")
        need(blob(raw)==h,"CANDIDATE_DRIFT="+rel)
        candidate[rel]=raw
    print("CANDIDATE_6_SOURCE_PINS=PASS",flush=True)
    print("CORRECTED_CANDIDATE="+CANDIDATE,flush=True)
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase6a2-test-",dir="/var/tmp"))
    app=work/"app"
    print("ISOLATED_TEST_WORKSPACE="+str(work),flush=True)
    try:
        shutil.copytree(STAGE/"source",app,symlinks=False)
        for rel,raw in {**overlay,**candidate}.items():
            p=app/rel;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
        # Never carry an environment file, cached configuration, or secrets into the test.
        need(not any(p.name==".env" or p.name.startswith(".env.") and p.name!=".env.example" or p.name in ("oauth-private.key","oauth-public.key","auth.json") for p in app.rglob("*")),"UNEXPECTED_PRIVATE_CONFIGURATION")
        need(not (app/"vendor").exists(),"UNEXPECTED_VENDOR_IN_SEALED_SOURCE")
        for p in (app/"bootstrap/cache").glob("*.php"):p.unlink()
        for rel in ("bootstrap/cache","storage/framework/cache/data","storage/framework/sessions","storage/framework/views","storage/logs"):
            (app/rel).mkdir(parents=True,exist_ok=True)
        need(regular(app/"composer.json") and regular(app/"composer.lock"),"LOCKED_COMPOSER_SOURCE_MISSING")
        composerhash=hashlib.sha256((app/"composer.json").read_bytes()).hexdigest()
        lockhash=hashlib.sha256((app/"composer.lock").read_bytes()).hexdigest()
        composer_spec=json.loads((app/"composer.json").read_bytes())
        locked=json.loads((app/"composer.lock").read_bytes())
        need("phpunit/phpunit" in composer_spec.get("require-dev",{}),"SEALED_COMPOSER_PHPUNIT_DEV_REQUIREMENT_MISSING")
        phpunit_lock=[p for p in locked.get("packages-dev",[]) if p.get("name")=="phpunit/phpunit"]
        need(len(phpunit_lock)==1,"SEALED_LOCK_PHPUNIT_DEV_PACKAGE_MISSING")
        version=phpunit_lock[0].get("version","")
        need(re.fullmatch(r"v?\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?",version) is not None,"UNEXPECTED_LOCKED_PHPUNIT_VERSION")
        print("LOCKED_PHPUNIT_VERSION="+version,flush=True)
        for rel in candidate:
            need(subprocess.run([PHP,"-n","-l",str(app/rel)],stdout=subprocess.DEVNULL).returncode==0,"PHP_LINT_FAILED="+rel)
        print("CANDIDATE_SYNTAX=PASS",flush=True)
        # Match the host-accepted Phase 5B.2D/5C.3C Composer entry and include path.
        composer=pathlib.Path("/usr/bin/composer")
        need(regular(composer),"COMPOSER_PHP_ENTRY_MISSING")
        need(re.search(rb"(?:\A|\n)<\?php\b",composer.read_bytes()[:1024]) is not None,"COMPOSER_NOT_PHP")
        print("COMPOSER_PHP_ENTRY=PASS",flush=True)
        home=work/"home";home.mkdir()
        for p in [work,*work.rglob("*")]:
            os.chown(p,user.pw_uid,user.pw_gid)
            if p.is_dir():p.chmod(0o700)
        env=["env","-i","PATH=/www/server/php/85/bin:/usr/local/bin:/usr/bin:/bin","HOME="+str(home),"COMPOSER_HOME="+str(home/"composer"),"COMPOSER_NO_INTERACTION=1","COMPOSER_NO_DEV=0","APP_ENV=testing","DB_CONNECTION=sqlite","DB_DATABASE=:memory:","DB_URL=","CACHE_STORE=array","SESSION_DRIVER=array","QUEUE_CONNECTION=sync","MAIL_MAILER=array","LOG_CHANNEL=stderr","APP_KEY=base64:"+__import__("base64").b64encode(os.urandom(32)).decode()]
        run=["runuser","-u",user.pw_name,"--",*env]
        composer_cmd=[*run,PHP,"-d","include_path=/usr/share/php:.",str(composer)]
        version_log=work/"composer-version.log"
        with version_log.open("wb") as out:
            rc=subprocess.run([*composer_cmd,"--version","--no-ansi"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        print("COMPOSER_VERSION_EXIT_CODE="+str(rc),flush=True)
        banner=re.search(r"(?m)^Composer (?:version )?(\d+\.\d+\.\d+)\b",version_log.read_text(errors="replace"))
        need(rc==0 and banner is not None,"COMPOSER_EXECUTION_NOT_CONFIRMED; PRIVATE_LOG="+str(version_log))
        print("COMPOSER_RUNTIME_VERSION="+banner.group(1),flush=True)
        print("COMPOSER_EXECUTION=PASS",flush=True)
        log=work/"composer.log"
        with log.open("wb") as out:
            rc=subprocess.run([*composer_cmd,"install","--working-dir="+str(app),"--no-scripts","--no-plugins","--prefer-dist","--no-progress","--no-interaction","--no-ansi"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        need(rc==0,"LOCKED_DEPENDENCY_INSTALL_FAILED; PRIVATE_LOG="+str(log))
        need(hashlib.sha256((app/"composer.json").read_bytes()).hexdigest()==composerhash,"COMPOSER_SPEC_CHANGED")
        need(hashlib.sha256((app/"composer.lock").read_bytes()).hexdigest()==lockhash,"LOCKFILE_CHANGED")
        installed_file=app/"vendor/composer/installed.json"
        need(regular(installed_file),"COMPOSER_INSTALLED_METADATA_MISSING; PRIVATE_LOG="+str(log))
        installed=json.loads(installed_file.read_bytes())
        need(isinstance(installed,dict) and installed.get("dev") is True,"COMPOSER_DEV_INSTALL_NOT_CONFIRMED; PRIVATE_LOG="+str(log))
        package=[p for p in installed.get("packages",[]) if p.get("name")=="phpunit/phpunit"]
        need(len(package)==1 and package[0].get("version")==version,"LOCKED_PHPUNIT_NOT_INSTALLED; PRIVATE_LOG="+str(log))
        need((app/"vendor/bin/phpunit").is_file() and regular(app/"vendor/autoload.php"),"PHPUNIT_BINARY_OR_AUTOLOAD_MISSING; PRIVATE_LOG="+str(log))
        print("LOCKED_DEPENDENCIES=PASS",flush=True)
        print("LOCKED_PHPUNIT_INSTALLED=PASS",flush=True)
        # Prove actual executable availability with the same isolated test environment.
        v_log=work/"phpunit-version.log"
        with v_log.open("wb") as out:
            rc=subprocess.run(["unshare","--net","--pid","--fork","--kill-child",*run,PHP,str(app/"vendor/bin/phpunit"),"--version"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        need(rc==0 and re.search(r"(?m)^PHPUnit "+re.escape(version.lstrip("v"))+r"\b",v_log.read_text(errors="replace")) is not None,"PHPUNIT_VERSION_CHECK_FAILED; PRIVATE_LOG="+str(v_log))
        print("PHPUNIT_RUNTIME_VERSION=PASS",flush=True)
        log=work/"phpunit.log"
        # No network; no live DB credentials; test itself asserts in-memory SQLite.
        with log.open("wb") as out:
            rc=subprocess.run(["unshare","--net","--pid","--fork","--kill-child",*run,PHP,str(app/"vendor/bin/phpunit"),"--colors=never","--configuration",str(app/"phpunit.xml"),str(app/"tests/Feature/OperationalReviewQueueReaderTest.php")],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        print("PHPUNIT_EXIT_CODE="+str(rc))
        for line in log.read_text(errors="replace").splitlines():
            if re.fullmatch(r"(?:OK \(\d+ tests?, \d+ assertions?\)|Tests: \d+.*|PHPUnit [0-9.]+.*|FAILURES!|ERRORS!)",line):
                print(line)
        need(rc==0,"TARGETED_TEST_FAILED; PRIVATE_LOG="+str(log))
        need(re.search(r"OK \(4 tests, \d+ assertions\)",log.read_text(errors="replace")) is not None,"EXPECTED_FOUR_TEST_SUCCESS_MARKER_MISSING")
        print("PHASE6A2_TARGETED_READER_TESTS=PASS")
        print("AUTHENTICATED_53_TOOL_REGISTRY_ACCEPTANCE=PENDING")
        print("PRODUCTION_APPLICATION_CHANGES=0")
        print("PRODUCTION_DATABASE_CONNECTIONS=0")
        print("NO_MERGE_DEPLOY_OR_WRITE_CALLS=YES")
    finally:
        # Keep only private diagnostic logs and remove disposable source/dependencies.
        shutil.rmtree(app,ignore_errors=True)
        shutil.rmtree(work/"home",ignore_errors=True)
        os.chown(work,0,0);work.chmod(0o700)
if __name__=="__main__":main()
