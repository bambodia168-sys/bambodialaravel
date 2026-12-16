#!/usr/bin/env python3
"""EMAIL.7B.1: read-only, hash-only reconciliation inventory. No application bootstrap."""
import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import stat
import subprocess
import sys
import tempfile
from collections import Counter

REPO = "bambodia168-sys/bambodialaravel"
SITE = Path("/www/wwwroot/bambodia-staging-qa")
PLATFORM = "6ab1d308888f7a58aa65ac1bb7c72cc4d4e94e72"
EMAIL = "c4e8b29ba7ec862c75e8ee7c3fde7103c63251bd"
COMMON = "c1db97f9798cdd0e9291fb943d5a1a697c2b9f48"
OPERATOR = "8e8bb16503160f32fa1def0404a9e86cf4fa5354"
PINNED = {
    "app/Http/Controllers/CommerceOrderController.php": "37df5866fb9f7184c020719072b98fe699229f0c",
    "app/Http/Controllers/CommercePaymentController.php": "33b3899868023ac5e7b5875c0cad8852821f57ec",
    "app/Support/OrderPaymentEmails.php": "34ae26ccab62a88996547ee8fe889b330e16dc70",
    "app/Support/EmailTemplates.php": "5d5dd1d6f61b8c41c1c7e65f9cd37ce9a940a5d2",
    "app/Models/AccountNotification.php": "eb8dcd28bbb141dda0b789ee7c5c101c0cb15020",
    "app/Http/Controllers/Dashboard/IssuedLicenseController.php": "965d062e008b046adc47f1693bb7630d7d974a83",
    "app/Support/LicenseLifecycleEmails.php": "240871c84456e6e9c8561f386769d6f46e7217a8",
    "app/Support/ProductLicenseLifecycle.php": "860ddda189d6e83ec72ec2cd479c5d47ad600aca",
    "app/Support/ProductLicenseSupport.php": "89ea6bc8cea237e225b84d0df6373021f95ec267",
    "app/Models/MarketplaceInvoice.php": "a791525667e3ab195c62bce7e42a29817680a678",
    "app/Http/Controllers/MarketplaceInvoiceController.php": "2bf546984470f632737f7466ab6808206bc77060",
    "app/Support/Invoices/InvoiceLifecycleService.php": "cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96",
    "app/Support/Invoices/InvoiceVoidService.php": "c6832a16e630a4c6b4fcd4e41567955b3115cf7c",
    "app/Support/Invoices/InvoicePdfService.php": "34ced056f8389e41eb4b997dd635ed9b74320903",
    "app/Support/Invoices/InvoiceDeliveryCopy.php": "b87ed4a830c3039de2e0a750a56a67b77cc30bce",
    "app/Policies/MarketplaceInvoicePolicy.php": "c1b79b339e4556e8721e748ebfc90335f66ebb1f",
    "config/invoice_lifecycle.php": "4ec7e3abf85bf458378d2dbb63e3abd592a7a72d",
    "routes/web.php": "fb8cb1ec8dc79d19fd76206915a69f727f7e0f88",
    "routes/console.php": "2a4a7abb9c50fb0c9110d68a30f208e9a2c47cd7",
    "app/Http/Controllers/Dashboard/AccountVerificationController.php": "b04e9bd2f20a0d1bd8a1e7babe845f011f37659d",
    "app/Http/Controllers/Dashboard/UserManagerController.php": "d2febd585a660536d29db5c5a42ebcca26ec7774",
    "app/Support/EmailTemplateLibrary.php": "2585fc79f5ab25e44ff1d0d29fc597dde6fb1965",
    "app/Support/EmailActionLinks.php": "753008dc93627d54ec11cd3d2ea5d7123561acfd",
    "app/Support/EmailOutbox.php": "9219a15aaa834974ca078170012768be5cd07406",
    "app/Support/AccountSecurityEmails.php": "5836e6de4ae575d6fdc88b699b396b70f92fa370",
    "app/Support/AdministrativeAccountEmails.php": "91c6bb20d0b3c8993c29e0d7cdbddc3913a0239d",
    "app/Models/AuditEvent.php": "3284cdd6086884ba62eae0a230ccc14238c23173",
    "app/Http/Controllers/Auth/AuthController.php": "36267a36853a0e9fe3454632bcaae161614e0507",
    "app/Http/Controllers/Auth/TwoFactorController.php": "65a6bfc876459d34a3ca8c22d6dd674024c3e05a",
    "app/Http/Controllers/Auth/PasskeyController.php": "583acb407145ce2f56b0f161840dd7f25d498cac",
    "app/Models/SupportTicket.php": "b36dca729c7142920ce916321a87de6e07291090",
    "app/Http/Controllers/SupportController.php": "feba76d467461e8af51f22feb8408aab72921d0f",
    "app/Http/Controllers/Dashboard/SupportCenterController.php": "bce117008aeff01f7d6935642bd36353eab0adcc",
    "app/Support/SupportTransitionEmails.php": "d36974725f08131ccb63df99b55defc7a3481091",
    "app/Support/SupportConversationEmails.php": "5ccc11b8b970393b102b93c915c4d0fadcf311f8",
    "app/Support/ManualAccountReview.php": "82f0976ac1b22dcadb789d2917def56b6920f59b",
    "app/Support/IdentityReviewEmails.php": "08605583420106717655ac91dffefd87e4f28e6e",
    "app/Http/Controllers/JobBoardController.php": "b6dad867479127af8de2daf487efe4e8a12ed940",
    "app/Http/Controllers/ServiceInquiryController.php": "485fd6c170a53d9d260481cd0801e7ebe11dacc3",
    "app/Http/Controllers/ContractCommunicationController.php": "2bb41b0e0127684a8da875959420a0fd19ed98d9",
    "app/Http/Controllers/ContractMilestoneController.php": "324dd46e8a1bd07eb0edb1d9e776390d93f232c6",
    "app/Support/CollaborationEmails.php": "e0a35b67d40e4fc35e13b7fd62cb4f2ed9089a4d",
    "app/Http/Controllers/Creator/CreatorApplicationController.php": "2436fdc23dbdef079e2ac2833cdb63e927cb87ee",
    "app/Http/Controllers/Dashboard/CreatorReviewController.php": "3b4dfdf1bf254a64b023fd3fcf7bc7406124b47c",
    "app/Support/CreatorApplicationEmails.php": "c1e90fb590e80c580604bbc50dcc118fedd58608",
    "app/Http/Controllers/Dashboard/EmailTemplateController.php": "e17722beb64a554d75a053be00647d5ea78db566",
    "resources/views/dashboard/email-builder.blade.php": "19c76b0a02ce28d698d389a157288e822c8af07f",
    "app/Support/InvoiceEventEmails.php": "bdf3bb744b2a66bc3cc83a9916a6b1f7919f7463",
    "resources/views/dashboard/email-templates.blade.php": "3ba058733aeba5d599141fc3ba4544fcd0a2c4c7"
}
MCP_PINNED = {
    "app/Http/Controllers/Api/BambodiaMcpController.php": "ecd01b74613b0e45f3a78493ab6d946f81d3f240",
    "app/Http/Controllers/Dashboard/McpSocialApprovalController.php": "b2467100dac539f2972c81c86f549325179d26dc",
    "app/Support/Mcp/SocialMediaDraftTools.php": "7c0d5ab23e6ca04f13a7a645c2ceccf7c2be624c",
    "app/Support/Mcp/SocialMediaReadTools.php": "b0c580dfa9caa3ee51fcb02e36550c908b917c9b",
    "app/Support/Mcp/SocialMediaRegistry.php": "d09caadfaadf33471dfc604a7fb2c1eeb6197d62",
    "app/Support/Mcp/SocialMediaScheduleApproval.php": "5319650f594fd61c07cfb1593b70fdf58b59398a",
    "app/Support/Mcp/SocialMediaScheduleChangeTools.php": "4269b846fdd1de8ea0b8e7f003c1b45433241600",
    "app/Support/Mcp/SocialMediaSchedulePreview.php": "ca92b1f106e883aaa53fab71ba8d9945874ed789",
    "app/Support/Mcp/SocialMediaScheduleTools.php": "6721153966bdf9fdaadbcf49d022b422f4b20c8c",
    "app/Support/Mcp/SocialMediaToolContracts.php": "d20392737830d0f6729db2d08f0f01a84df9044a",
    "config/mcp_social.php": "c9475bd188a2e2e7ee1edd7e746f25f71082da62",
    "database/migrations/2026_12_11_230000_create_mcp_social_draft_operations.php": "de3fbed6420667c62d9cfc942adb79430ae942b1",
    "database/migrations/2026_12_11_231000_create_mcp_social_schedule_approvals.php": "19bdb234d209319233c3944800093bc42a873a1b",
    "database/migrations/2026_12_12_020000_create_mcp_social_schedule_operations.php": "2a2c8106b6a38a0b4fa7f797cb34c123bb893cd4",
    "resources/views/dashboard/social-media/mcp-approval.blade.php": "7d44fe35ab52ce30f14c1888559f979f2b8388bb",
    "routes/social-media.php": "45ae216c765cc12c771dfb43a0f176dace8d9ebc"
}
MCP_RECOVERY = Path("/var/backups/bambodia-phase7h2-9ftpf2xm")
UI = Path("/var/backups/bambodia-email3b-ui.ljWlISvH")
INVOICE = Path("/var/backups/bambodia-email3c.L9ls0bb6")
HEX = re.compile(r"^[0-9a-f]{40}$")
RUNTIME = ("app/", "bootstrap/", "config/", "database/", "lang/", "public/", "resources/", "routes/")
ROOT_FILES = {"artisan", "composer.json", "composer.lock", "package.json", "package-lock.json", "vite.config.js"}
EXCLUDE = ("bootstrap/cache/", "public/storage/", "public/uploads/", "public/build/", "database/seeders/fixtures/")
def require(ok, message):
    if not ok:
        raise SystemExit("BLOCKED: " + message)
def valid_path(p):
    q = PurePosixPath(p)
    return (not q.is_absolute() and len(q.parts) > 0 and str(q) == p
            and all(x not in (".", "..") and not x.startswith(".") for x in q.parts)
            and "\\" not in p and all(ord(x) >= 32 for x in p))
def runtime(p):
    return valid_path(p) and (p in ROOT_FILES or p.startswith(RUNTIME)) and not p.startswith(EXCLUDE)
def api(endpoint):
    return json.loads(subprocess.check_output(["gh", "api", endpoint], timeout=120))
def tree(commit):
    x = api(f"repos/{REPO}/git/commits/{commit}")
    require(x.get("sha") == commit, "commit pin")
    t = api(f"repos/{REPO}/git/trees/{x['tree']['sha']}?recursive=1")
    require(t.get("truncated") is False, "recursive tree truncated; no incomplete inventory")
    require(t.get("sha") == x["tree"]["sha"], "tree pin")
    rows = {}
    for item in t["tree"]:
        if item["type"] != "tree":
            require(item["path"] not in rows, "duplicate tree path")
            rows[item["path"]] = (item["sha"], item["mode"])
    return rows
def digest(path, root, algo="git"):
    # Only known tracked or exact recovery-manifest files, never follow symlinks.
    require(root.is_absolute() and root.resolve() == root, "unexpected root")
    require(path.is_relative_to(root), "outside allowed root")
    cur = root
    for part in path.relative_to(root).parts:
        cur = cur / part
        try:
            st = cur.lstat()
        except FileNotFoundError:
            return "ABSENT"
        if stat.S_ISLNK(st.st_mode):
            return "SYMLINK"
    if not stat.S_ISREG(st.st_mode):
        return "NOT_REGULAR"
    if st.st_size > 128 * 1024 * 1024:
        return "OVERSIZE"
    h = hashlib.sha1() if algo == "git" else hashlib.sha256()
    if algo == "git":
        h.update(f"blob {st.st_size}\0".encode())
    with path.open("rb") as f:
        before = os.fstat(f.fileno())
        if (before.st_dev, before.st_ino, before.st_size, before.st_mtime_ns) != (st.st_dev, st.st_ino, st.st_size, st.st_mtime_ns):
            return "CHANGED_DURING_READ"
        for chunk in iter(lambda: f.read(1024 * 1024), b""):
            h.update(chunk)
        after = os.fstat(f.fileno())
    if (before.st_size, before.st_mtime_ns, before.st_ctime_ns) != (after.st_size, after.st_mtime_ns, after.st_ctime_ns):
        return "CHANGED_DURING_READ"
    return h.hexdigest()
def manifest(root, count):
    f = root / "manifest.txt"
    require(f.is_file() and not f.is_symlink(), "missing recovery manifest: "+root.name)
    items = {}
    for line in f.read_text().splitlines():
        parts = line.split("|")
        require(len(parts) == 3, "invalid recovery manifest row")
        p, old, new = parts
        require(runtime(p) and HEX.fullmatch(new) and (old == "NEW" or HEX.fullmatch(old)) and p not in items, "invalid manifest scope")
        items[p] = (old, new)
    require(len(items) == count, "unexpected recovery manifest count")
    return items
def add_pin(p, h):
    require(runtime(p) and HEX.fullmatch(h), "invalid expected pin")
    require(PINNED.get(p, h) == h, "contradictory accepted pin: "+p)
    PINNED[p] = h

require(os.geteuid() == 0, "run with sudo")
require(SITE.is_dir() and SITE.resolve() == SITE, "site root")
require(not (SITE / "storage/framework/down").exists(), "application in maintenance")
if Path("/root/bambodia-github-auth/gh").is_dir():
    os.environ["GH_CONFIG_DIR"] = "/root/bambodia-github-auth/gh"
os.environ.update(GH_PAGER="cat", GH_PROMPT_DISABLED="1", GIT_OPTIONAL_LOCKS="0")
# No maintenance mode, DB connection, credentials extraction, or service command.
ui = manifest(UI, 20)
for path, (old, new) in ui.items():
    if path == "resources/views/dashboard/email-templates.blade.php":
        require(new == "4b69a5430b1ffd015cb3909598ed0dc49f42f9a8", "catalog historical pin")
        new = "3ba058733aeba5d599141fc3ba4544fcd0a2c4c7"
    add_pin(path, new)
native = "app/Support/Invoices/InvoiceDeliveryService.php"
inv = manifest(INVOICE, 7)
require(native in inv and inv[native][0] == "0acdea1c637faaceaabaa387bf07347a6cab5f54", "native pre-bridge pin")
require(digest(INVOICE / "original" / native, INVOICE) == inv[native][0], "native recovery original")
require(digest(INVOICE / "staged" / native, INVOICE) == inv[native][1], "native bridge staged")
add_pin(native, inv[native][1])
mcp_manifest = MCP_RECOVERY / "manifest.json"
require(digest(mcp_manifest, MCP_RECOVERY, "sha256") == "637c03d5cefee72e90a00e75ccfd0eea1db52a1700866b5bc02f65bbe403d8f2", "MCP sealed package manifest")
mcp = json.loads(mcp_manifest.read_text())
require(mcp.get("candidate") == PLATFORM and set(mcp.get("files", {})) == set(MCP_PINNED), "MCP package scope")
for p, h in MCP_PINNED.items():
    require(mcp["files"][p]["blob"] == h, "MCP package pin")
    add_pin(p, h)
deps = {}
for line in (UI / "dependencies.sha256").read_text().splitlines():
    match = re.fullmatch(r"([a-f0-9]{64}) [ *](composer\.json|composer\.lock|vendor/composer/installed\.php)", line)
    require(match is not None, "dependency manifest scope")
    deps[match[2]] = match[1]
require(set(deps) == {"composer.json","composer.lock","vendor/composer/installed.php"}, "dependency manifest coverage")
dep_results = {k: digest(SITE / k, SITE, "sha256") == v for k,v in deps.items()}
print("PINNED_SOURCE_EXPECTATIONS="+str(len(PINNED)), flush=True)
base, email, common = tree(PLATFORM), tree(EMAIL), tree(COMMON)
paths = sorted({p for p in set(base)|set(email)|set(common)|set(PINNED) if runtime(p)})
rows, counts = [], Counter()
for path in paths:
    b, e, o = (x.get(path, ("ABSENT", "")) for x in (base,email,common))
    live = digest(SITE / path, SITE)
    expected = PINNED.get(path)
    if expected and live != expected:
        category = "ACCEPTED_PIN_MISMATCH"
    elif live in ("SYMLINK","NOT_REGULAR","OVERSIZE","CHANGED_DURING_READ") or any(v[1] not in ("","100644","100755") for v in (b,e,o)):
        category = "SPECIAL_PATH_REVIEW"
    elif live == "ABSENT":
        category = "ABSENT_LIVE_REVIEW" if b[0] != "ABSENT" or e[0] != "ABSENT" else "ABSENT_ALL"
    elif live == b[0] == e[0]:
        category = "MATCH_ALL"
    elif live == e[0]:
        category = "EMAIL_EXACT_LIVE"
    elif live == b[0]:
        category = "PLATFORM_EXACT_LIVE" if e == o else "EMAIL_DELTA_NOT_LIVE_REVIEW"
    else:
        category = "LIVE_OVERLAY_REVIEW"
    counts[category] += 1
    if category not in ("MATCH_ALL","ABSENT_ALL") or expected:
        rows.append({"path":path,"common":o[0],"platform":b[0],"email":e[0],"live":live,"accepted":expected,"category":category})
# Repository-only files (tests, CI, docs etc.) are not compared to production.
repo_only = []
for path in sorted(set(base)|set(email)|set(common)):
    if runtime(path) or not (valid_path(path) or (path.startswith('.github/') and valid_path(path[len('.github/'):]))):
        continue
    b,e,o = (x.get(path, ("ABSENT","")) for x in (base,email,common))
    if e != o and e != b:
        repo_only.append({"path":path,"common":o[0],"platform":b[0],"email":e[0],"category":"BOTH_BRANCHES_CHANGED" if b != o else "EMAIL_ONLY_CHANGE"})
# All prior accepted pins must be inspected even if absent in both trees.
require(all(any(r["path"] == p for r in rows) for p in PINNED), "pin inventory coverage")
report = {"platform":PLATFORM,"email":EMAIL,"common":COMMON,"operator_reference":OPERATOR,
          "scope":"tracked runtime paths from three pinned trees plus accepted pins; no untracked files or secrets; hashes only",
          "counts":dict(counts),"runtime_paths":len(paths),"dependency_matches":dep_results,"rows":rows,"repo_only_email_deltas":repo_only,
          "candidate_status":"REVIEW_REQUIRED_NO_MERGE_OR_DEPLOY"}
report_dir = Path(tempfile.mkdtemp(prefix="bambodia-email7b1-inventory-", dir="/var/tmp"))
os.chmod(report_dir, 0o700)
out = report_dir / "inventory.json"
out.write_text(json.dumps(report, indent=2, sort_keys=True)+"\n")
os.chmod(out, 0o600)
for row in rows:
    if row["category"] not in ("MATCH_ALL","ABSENT_ALL"):
        print("SOURCE|"+ "|".join(str(row.get(k) or "-") for k in ("category","path","common","platform","email","live","accepted")))
for row in repo_only:
    print("REPOSITORY_ONLY|"+ "|".join(str(row[k]) for k in ("category","path","common","platform","email")))
print("RUNTIME_TRACKED_PATHS="+str(len(paths)))
print("INVENTORY_COUNTS="+json.dumps(dict(counts),sort_keys=True))
print("DEPENDENCIES_MATCH="+str(sum(dep_results.values()))+"/3")
print("ACCEPTED_RUNTIME_PINS="+str(len(PINNED)-counts["ACCEPTED_PIN_MISMATCH"])+"/"+str(len(PINNED)))
print("REPORT="+str(out))
print("REPORT_SHA256="+hashlib.sha256(out.read_bytes()).hexdigest())
print("PRODUCTION_WRITES=NONE; DATABASE_ACCESSED=NO; CREDENTIALS_EXTRACTED=NO; MERGE=NONE; DEPLOY=NONE")
print("CANDIDATE_REVIEW_REQUIRED=YES")
require(counts["ACCEPTED_PIN_MISMATCH"]==0 and all(dep_results.values()),"accepted source or dependency drift; inspect report")
print("EMAIL7B1_HASH_INVENTORY=PASS")
