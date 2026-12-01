#!/usr/bin/env python3
"""Prepare-only; never bootstrap Laravel, execute a live FPM script or write to live paths."""
import os,sys,re,stat,pathlib,hashlib,json,subprocess,shutil,glob
P=pathlib.Path
HERE=P(__file__).resolve().parent
SITE=P("/www/wwwroot/bambodia-staging-qa")
REL=P("/var/tmp/bambodia-phase5b4-release.yb3g0spp")
REC=P("/var/backups/bambodia-phase5b4c-recovery.9z2swyqj")
PHP="/www/server/php/85/bin/php"
class Blocked(Exception):pass
def need(ok,k):
    if not ok:raise Blocked(k)
def out(k,v):print(k+"="+str(v),flush=True)
def sha(p):
    h=hashlib.sha256()
    with p.open("rb") as f:
        for b in iter(lambda:f.read(1048576),b""):h.update(b)
    return h.hexdigest()
def blob(p):
    b=p.read_bytes();return hashlib.sha1(b"blob "+str(len(b)).encode()+b"\0"+b).hexdigest()
def checked(p,pin):
    need(p.is_file() and p.resolve()==p and blob(p)==pin,"PIN_DRIFT_"+p.name.upper().replace(".","_"))
def seal(root,filename,pin):
    need(root.is_dir() and root.resolve()==root and root.stat().st_uid==0 and stat.S_IMODE(root.stat().st_mode)==0o700,"PACKAGE_PATH")
    need(sha(root/filename)==pin,"PACKAGE_SEAL_DRIFT")
    subprocess.run(["sha256sum","--strict","--check","--status",filename],cwd=root,check=True,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
def main():
    need(os.geteuid()==0 and len(sys.argv)==1,"ROOT_REQUIRED")
    os.umask(0o077)
    need(HERE.stat().st_uid==0 and stat.S_IMODE(HERE.stat().st_mode)==0o700,"PRIVATE_WORK_REQUIRED")
    seal(REL,"package.sha256","aee4bef97c06de9c665e641f98b4ed1a76178eaae67211d3c4f54138aaef645d")
    seal(REC,"manifest.sha256","e1a96768a7e156d0ddeba5bdef834c48d4dd9240352f2771a0377a5d99221947")
    out("ACCEPTED_PACKAGE_SEALS","PASS")
    checked(HERE/"render.py","e6587b17190c1387185d4b8d20189d0352394612")
    checked(HERE/"prepare-ci.sh","db147e465264a1c4d6b90c2a602d4899dba4853e")
    renderer=REL/"candidate/app/Support/Invoices/InvoicePdfRenderer.php"
    checked(renderer,"b48135b6c27ea8b5d2ecb021ea9febb60c33f002")
    live=SITE/"routes/console.php"
    need(live.is_file() and live.resolve()==live,"CONSOLE_PATH")
    src=live.read_bytes();before=blob(live)
    worker=(HERE/"pdf-worker.fragment.php").read_bytes()
    out("CONSOLE_BASELINE_BLOB",before)
    # Only exact matching command, or an absent command with no other
    # reference, can be reconciled automatically. Never replace whole live file.
    if worker.strip() in src:
        occurrences=src.count(b"invoices:render-pdf")
        out("CONSOLE_WORKER_STATUS","EXACT_PRESENT" if occurrences==1 else "REVIEW_DUPLICATE_OR_REFERENCE")
    elif b"invoices:render-pdf" in src:
        out("CONSOLE_WORKER_STATUS","REVIEW_EXISTING_IMPLEMENTATION")
    elif not src.lstrip().startswith(b"<?php") or b"?>" in src:
        out("CONSOLE_WORKER_STATUS","REVIEW_PHP_STRUCTURE")
    elif not re.search(rb"(?m)^use Illuminate\\Support\\Facades\\Artisan;\s*$",src):
        out("CONSOLE_WORKER_STATUS","REVIEW_ARTISAN_IMPORT")
    else:
        candidate=HERE/"console.candidate.php"
        with candidate.open("xb") as f:f.write(src+b"\n\n"+worker)
        need(subprocess.run([PHP,"-l",str(candidate)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==0,"CONSOLE_CANDIDATE_LINT")
        out("CONSOLE_WORKER_STATUS","APPEND_CANDIDATE_PREPARED")
        out("CONSOLE_CANDIDATE_BLOB",blob(candidate))
        out("CONSOLE_CANDIDATE_LINT","PASS")
    need(blob(live)==before,"LIVE_CONSOLE_DRIFT")
    # Pure ASCII renderer test, no application bootstrap, database, or invoice creation.
    # Run PHP on the sealed class and a constant synthetic snapshot only.
    php=r"""require $argv[1];
$d=['template_version'=>'invoice-v1','tax_invoice'=>false,'invoice_number'=>'inv-8361925047','currency'=>'USD','subtotal'=>'45.00','total'=>'45.00','issuer'=>['display_name'=>'Example Creator'],'recipient'=>['display_name'=>'Example Customer'],'order_reference'=>'1000000001','issued_at'=>'2026-11-29T05:00:00+00:00','due_on'=>null,'items'=>[['quantity'=>1,'line_total'=>'45.00','description'=>'Synthetic sealed invoice item']]];
echo (new \App\Support\Invoices\InvoicePdfRenderer)->render($d);"""
    args=[PHP,"-d","display_errors=0","-d","log_errors=0","-r",php,str(renderer)]
    env={"PATH":"/usr/bin:/bin","LANG":"C.UTF-8","TZ":"UTC"}
    a=subprocess.check_output(args,env=env,stderr=subprocess.DEVNULL,timeout=15)
    b=subprocess.check_output(args,env=env,stderr=subprocess.DEVNULL,timeout=15)
    need(a==b and a.startswith(b"%PDF-1.4") and a.rstrip().endswith(b"%%EOF") and len(a)<=131072,"SYNTHETIC_V1_BYTES")
    pdf=HERE/"synthetic-original-v1.pdf"
    with pdf.open("xb") as f:f.write(a)
    out("SYNTHETIC_V1_BYTES_AND_REPLAY","PASS")
    if shutil.which("pdftotext") and shutil.which("pdfinfo"):
        info=subprocess.check_output(["pdfinfo",str(pdf)],stderr=subprocess.DEVNULL,env=env).decode()
        txt=subprocess.check_output(["pdftotext","-layout",str(pdf),"-"],stderr=subprocess.DEVNULL,env=env).decode()
        need(re.search(r"(?m)^Pages:\s+1\s*$",info) and all(s in txt for s in ["inv-8361925047","Example Creator","Example Customer","45.00","NOT A TAX INVOICE"]),"SYNTHETIC_V1_PARSE")
        out("SYNTHETIC_V1_PARSER","PASS")
    else:out("SYNTHETIC_V1_PARSER","NOT_AVAILABLE")
    # Do not run the CI installer or import unverified native libraries.
    release=P("/etc/os-release").read_text()
    codename=re.search(r"(?m)^VERSION_CODENAME=(?:\"([a-z]+)\"|([a-z]+))$",release)
    out("HOST_DISTRIBUTION_CODENAME",next((x for x in codename.groups() if x),"UNKNOWN") if codename else "UNKNOWN")
    out("NOBLE_CI_PROVISIONER_EXECUTED","NO")
    bundle=P("/opt/bambodia-invoice-pdf-v2")
    out("PDF_RUNTIME_ROOT","PRESENT" if bundle.is_dir() else "ABSENT")
    out("PDF_RUNTIME_NATIVE_VERSION_ACCEPTANCE","PENDING_ISOLATED_NOBLE")
    # Read configuration bytes, never dump contents, never execute FPM.
    # Review all discovered PHP 8.5 pool/include files and site .user.ini.
    confroot=P("/www/server/php/85/etc")
    roots=[confroot/"php-fpm.conf",confroot/"php.ini",SITE/".user.ini",SITE/"public/.user.ini"]
    roots += sorted(confroot.glob("php-fpm.d/*.conf"))
    seen=set();inputs=[];unresolved=0
    while roots:
        p=roots.pop()
        if p in seen or not p.exists():continue
        seen.add(p)
        if not p.is_file() or p.resolve()!=p:unresolved+=1;continue
        inputs.append(p)
        if p.is_relative_to(confroot) and p.suffix==".conf":
            for line in p.read_text(errors="replace").splitlines():
                m=re.match(r"^\s*include\s*=\s*(.*?)\s*$",line)
                if not m:continue
                pattern=m[1].strip('"').strip("'")
                if not pattern.startswith("/"):pattern=str(confroot/pattern)
                if not pattern.startswith(str(confroot)+"/") or ".." in P(pattern).parts or "$" in pattern:unresolved+=1;continue
                matches=glob.glob(pattern)
                if not matches:unresolved+=1
                roots.extend(P(x) for x in matches)
    counts={"OPEN_BASEDIR":0,"DB_ENV":0,"PHP_ADMIN_OVERRIDE":0,"CHROOT":0,"OPCACHE":0,"DISABLE_FUNCTIONS":0}
    outside=0;ambiguous=0
    pdfroot=SITE/"storage/app/private/invoice-pdfs"
    for p in inputs:
        for line in p.read_text(errors="replace").splitlines():
            line=line.strip()
            if not line or line.startswith((";","#")):continue
            if re.match(r"(?i)^env\[\s*(DB_|MCP_|INVOICES_)",line):counts["DB_ENV"]+=1
            if re.match(r"(?i)^php_admin_(?:value|flag)\[",line):counts["PHP_ADMIN_OVERRIDE"]+=1
            if re.match(r"(?i)^chroot\s*=",line):counts["CHROOT"]+=1
            if re.match(r"(?i)^(?:php_(?:admin_)?(?:value|flag)\[)?opcache\.",line):counts["OPCACHE"]+=1
            if re.match(r"(?i)^(?:php_(?:admin_)?value\[)?disable_functions",line):counts["DISABLE_FUNCTIONS"]+=1
            m=re.match(r"(?i)^(?:php_(?:admin_)?value\[)?open_basedir\]?\s*=\s*(.*)$",line)
            if m:
                counts["OPEN_BASEDIR"]+=1
                value=m[1].split(";",1)[0].strip().strip('"').strip("'")
                if not value or value.lower()=="none":continue
                entries=value.split(":")
                if any(not x.startswith("/") or "$" in x for x in entries):ambiguous+=1;continue
                if not any(pdfroot.is_relative_to(P(x).resolve()) for x in entries):outside+=1
    out("PHP_CONFIG_FILES_INSPECTED",len(inputs))
    out("PHP_CONFIG_INCLUDE_REVIEW_REQUIRED",unresolved)
    for k,v in counts.items():out("PHP_CONFIG_"+k+"_DIRECTIVES",v)
    out("PDF_OPEN_BASEDIR_EXCLUDING_PATH_DIRECTIVES",outside)
    out("PDF_OPEN_BASEDIR_AMBIGUOUS_DIRECTIVES",ambiguous)
    out("FPM_EFFECTIVE_REQUEST_PARITY","NOT_VERIFIED_STATIC_CAPTURE_ONLY")
    out("ACTUAL_PRIVATE_PDF_WRITE","NOT_TESTED")
    out("SYNTHETIC_VOID_PDF","PENDING_ISOLATED_NOBLE")
    out("PRODUCTION_FILES_MODIFIED",0)
    out("PRODUCTION_DATABASE_WRITES",0)
    out("PRODUCTION_DEPENDENCIES_INSTALLED",0)
    out("PRODUCTION_DEPLOYMENT","NOT_AUTHORIZED")
    out("PHASE5B5A_HOST_PREPARATION","COMPLETE")
if __name__=="__main__":
    try:main()
    except Blocked as e:out("PHASE5B5A_BLOCKED",str(e));sys.exit(1)
    except Exception as e:out("PHASE5B5A_BLOCKED","UNEXPECTED_"+type(e).__name__);sys.exit(1)
