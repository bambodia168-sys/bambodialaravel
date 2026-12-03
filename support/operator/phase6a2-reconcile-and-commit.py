#!/usr/bin/python3
"""Import accepted source and the two-location MCP integration into an isolated Git repository only."""
import argparse,hashlib,json,os,pathlib,subprocess,tempfile,zipfile,stat
os.umask(0o077)
REPO="https://github.com/bambodia168-sys/bambodialaravel.git"
BRANCH="feature/mcp-phase6a-operational-read-20261203"
ARCHIVE_SHA="9312258e413ef3d39b64275bbe79634e06d33561d13dc1a54f0c1de2a15a0ee1"
CONTROLLER="app/Http/Controllers/Api/BambodiaMcpController.php"
AGGREGATE="app/Support/Mcp/OperationalReadTools.php"
NEW_CONTROLLER="6118b33efa9011ad4ba9e05e5feb79c65d1b49eb"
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
def need(ok,msg):
    if not ok: raise SystemExit(msg)
def blob(raw):
    return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--archive",required=True)
    parser.add_argument("--parent",required=True)
    parser.add_argument("--push",action="store_true")
    args=parser.parse_args()
    need(os.geteuid()!=0,"RUN_AS_NORMAL_OPERATOR_NOT_ROOT")
    import re
    need(re.fullmatch("[a-f0-9]{40}",args.parent) is not None,"INVALID_PARENT")
    archive=pathlib.Path(args.archive)
    need(archive.is_file() and not archive.is_symlink(),"ARCHIVE_MISSING")
    need(hashlib.sha256(archive.read_bytes()).hexdigest()==ARCHIVE_SHA,"ARCHIVE_SHA_DRIFT")
    with zipfile.ZipFile(archive) as z:
        need(len(z.namelist())==31 and set(z.namelist())==set(PINS)|{"source-manifest.json"},"ARCHIVE_MEMBERS_DRIFT")
        need(json.loads(z.read("source-manifest.json"))["git_blobs"]==PINS,"MANIFEST_DRIFT")
        data={}
        for rel,h in PINS.items():
            info=z.getinfo(rel)
            need(info.file_size<=4*1024*1024,"OVERSIZE_SOURCE")
            data[rel]=z.read(rel)
            need(blob(data[rel])==h,"SOURCE_DRIFT="+rel)
    print("ARCHIVE_AND_30_SOURCE_PINS=PASS",flush=True)
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase6a2-git-",dir="/var/tmp"))
    print("ISOLATED_GIT_WORKSPACE="+str(work),flush=True)
    env=os.environ.copy()
    for key in list(env):
        if key.startswith("GIT_"): del env[key]
    env["GIT_TERMINAL_PROMPT"]="0"
    env["GIT_CONFIG_NOSYSTEM"]="1"
    # Keep normal operator's existing credential helper. No token extraction or printing.
    gitbase=["git","-c","core.hooksPath=/dev/null","-c","commit.gpgsign=false"]
    def git(*args,input=None):
        r=subprocess.run([*gitbase,*args],cwd=work,env=env,input=input,stdout=subprocess.PIPE,stderr=subprocess.PIPE)
        if r.returncode:
            print("GIT_OPERATION_FAILED="+args[0],flush=True)
            raise SystemExit(r.returncode)
        return r.stdout
    git("init","--bare")
    git("remote","add","origin",REPO)
    git("fetch","--depth=1","origin","refs/heads/"+BRANCH)
    need(git("rev-parse","FETCH_HEAD").decode().strip()==args.parent,"REMOTE_BRANCH_DRIFT")
    # Only use the reviewed correction commit as the parent. Check exact old aggregate and new files.
    need(blob(git("show",args.parent+":"+AGGREGATE))=="040bd589cf03c6d6c2d51a2fc42e9fd334ff1311","AGGREGATE_ADAPTER_DRIFT")
    newfiles=["app/Support/Mcp/OperationalReviewQueueTools.php","app/Support/Mcp/OperationalReviewQueueReader.php","config/mcp_operational_read.php","tests/Feature/OperationalReviewQueueReaderTest.php"]
    lint=work/"lint"
    lint.mkdir(mode=0o700)
    def syntax(rel,raw):
        p=lint/("check-"+hashlib.sha256(rel.encode()).hexdigest()+".php")
        p.write_bytes(raw)
        r=subprocess.run(["/www/server/php/85/bin/php","-n","-l",str(p)],stdout=subprocess.PIPE,stderr=subprocess.PIPE)
        need(r.returncode==0,"PHP_SYNTAX_FAILED="+rel)
    for rel,raw in data.items():syntax(rel,raw)
    for rel in newfiles:syntax(rel,git("show",args.parent+":"+rel))
    print("PHP_SOURCE_SYNTAX=PASS",flush=True)
    git("read-tree",args.parent)
    def stage(rel,raw):
        h=git("hash-object","-w","--stdin",input=raw).decode().strip()
        need(h==blob(raw),"GIT_BLOB_DRIFT="+rel)
        git("update-index","--add","--cacheinfo","100644,"+h+","+rel)
    for rel,raw in data.items():stage(rel,raw)
    tree=git("write-tree").decode().strip()
    base=git("-c","user.name=Bambodia Source Reconciliation","-c","user.email=bambodia-source@users.noreply.github.com","commit-tree",tree,"-p",args.parent,"-m","Reconcile exact accepted 30-file application overlay for Phase 6A.2").decode().strip()
    for rel,h in PINS.items():need(git("rev-parse",base+":"+rel).decode().strip()==h,"RECONCILED_BLOB_DRIFT="+rel)
    print("RECONCILED_SOURCE_COMMIT="+base,flush=True)
    raw=data[CONTROLLER]
    a=b"""                'tools/list' => ['tools' => $this->authorizeDefinitions($this->definitions(
                    config('mcp.production_writes_enabled', false)
                ))],"""
    b=b"""                'tools/list' => ['tools' => $this->authorizeDefinitions([
                    ...$this->definitions(config('mcp.production_writes_enabled', false)),
                    ...\\App\\Support\\Mcp\\OperationalReviewQueueTools::definitions($owner, $token->allows('mcp.read')),
                ])],"""
    need(raw.count(a)==1,"LIST_ANCHOR_DRIFT")
    patched=raw.replace(a,b)
    a=b"        $data = match ($name) {\n"
    b=a+b"""            'bambodia_review_queue_list',
            'bambodia_review_queue_get' => app(\\App\\Support\\Mcp\\OperationalReviewQueueTools::class)->call($name, $args, $owner, $token->allows('mcp.read')),
"""
    need(patched.count(a)==1,"DISPATCH_ANCHOR_DRIFT")
    patched=patched.replace(a,b)
    need(blob(patched)==NEW_CONTROLLER,"PATCHED_CONTROLLER_HASH_DRIFT")
    syntax(CONTROLLER,patched)
    git("read-tree",base)
    stage(CONTROLLER,patched)
    tree=git("write-tree").decode().strip()
    candidate=git("-c","user.name=Bambodia Source Reconciliation","-c","user.email=bambodia-source@users.noreply.github.com","commit-tree",tree,"-p",base,"-m","Integrate two additive operational review READ definitions and dispatch").decode().strip()
    need(git("diff-tree","--no-commit-id","--name-only","-r",base,candidate).decode().splitlines()==[CONTROLLER],"INTEGRATION_SCOPE_DRIFT")
    need(git("rev-parse",candidate+":"+CONTROLLER).decode().strip()==NEW_CONTROLLER,"CANDIDATE_BLOB_DRIFT")
    print("CANDIDATE_CONTROLLER_BLOB="+NEW_CONTROLLER)
    print("CANDIDATE_COMMIT="+candidate)
    print("CONTROLLER_INTEGRATION_SCOPE=PASS")
    if args.push:
        # Normal fast-forward push only. Never force, merge or deploy.
        git("push","origin",candidate+":refs/heads/"+BRANCH)
        print("DEDICATED_BRANCH_PUSH=PASS")
    else:print("DEDICATED_BRANCH_PUSH=NOT_REQUESTED")
    print("PHPUNIT_AND_AUTHENTICATED_REGISTRY_TESTS=PENDING")
    print("PRODUCTION_APPLICATION_CHANGES=0")
    print("DATABASE_CONNECTIONS=0")
    print("NO_MERGE_DEPLOY_OR_WRITE_CALLS=YES")
if __name__=="__main__":main()
