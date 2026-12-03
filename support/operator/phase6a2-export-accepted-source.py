#!/usr/bin/python3
"""Source-only export of accepted live overlays; no app bootstrap or database."""
import hashlib,json,os,pathlib,pwd,stat,tempfile,zipfile
os.umask(0o077)
SITE=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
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
def blob(data):
    return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def main():
    if os.geteuid()!=0 or not os.environ.get("SUDO_USER") or os.environ["SUDO_USER"]=="root":
        raise SystemExit("Run using sudo from your normal operator account.")
    owner=pwd.getpwnam(os.environ["SUDO_USER"])
    data={}
    for rel,expected in PINS.items():
        p=SITE/rel
        st=p.lstat()
        if p.resolve()!=p or not stat.S_ISREG(st.st_mode) or st.st_uid!=0 or st.st_mode&0o022 or st.st_size>4*1024*1024:
            raise SystemExit("UNSAFE_SOURCE="+rel)
        raw=p.read_bytes()
        if blob(raw)!=expected:
            raise SystemExit("SOURCE_DRIFT="+rel+" ACTUAL="+blob(raw))
        data[rel]=raw
        print("PASS "+rel,flush=True)
    fd,name=tempfile.mkstemp(prefix="bambodia-phase6a-source-",suffix=".zip",dir="/var/tmp")
    try:
        with os.fdopen(fd,"wb") as out:
            with zipfile.ZipFile(out,"w",compression=zipfile.ZIP_DEFLATED) as z:
                for rel,raw in data.items():z.writestr(rel,raw)
                z.writestr("source-manifest.json",json.dumps({"scope":"accepted application source only","base":"c30f3ccda8ce30c84a1fb76927bfc87220b93497","git_blobs":PINS},indent=2)+"\n")
            out.flush();os.fsync(out.fileno())
            os.fchown(out.fileno(),owner.pw_uid,owner.pw_gid)
            os.fchmod(out.fileno(),0o600)
        print("VERIFIED_SOURCE_FILES="+str(len(data)))
        print("SOURCE_ARCHIVE="+name)
        print("SOURCE_ARCHIVE_SHA256="+hashlib.sha256(pathlib.Path(name).read_bytes()).hexdigest())
        print("PRODUCTION_APPLICATION_CHANGES=0")
        print("DATABASE_CONNECTIONS=0")
        print("NO_ENV_KEYS_LOGS_OR_DATABASE_EXPORT=YES")
    except BaseException:
        pathlib.Path(name).unlink(missing_ok=True);raise
if __name__=="__main__":main()
