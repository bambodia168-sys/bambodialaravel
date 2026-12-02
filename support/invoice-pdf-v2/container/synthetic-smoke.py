#!/usr/bin/python3
"""Synthetic only. No Laravel bootstrap, credentials, application volumes or DB."""
import copy, hashlib, json, pathlib, re, subprocess, sys, uuid

image, output = sys.argv[1:]
if not re.fullmatch(r"sha256:[0-9a-f]{64}", image):
    raise SystemExit("Require immutable local image ID")
out = pathlib.Path(output)
out.mkdir(mode=0o700, exist_ok=False)
opts = ["docker", "run", "--rm", "--pull=never", "--network=none",
        "--read-only", "--cap-drop=ALL", "--security-opt=no-new-privileges",
        "--user=65532:65532", "--memory=1g", "--memory-swap=1g", "--cpus=1",
        "--pids-limit=64", "--tmpfs=/tmp:rw,noexec,nosuid,nodev,size=32m",
        "--log-driver=none", "-i"]
def run(args, data=b""):
    name = "bambodia-synthetic-" + uuid.uuid4().hex
    try:
        return subprocess.run(opts + ["--name", name] + args, input=data,
            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=30)
    except subprocess.TimeoutExpired:
        subprocess.run(["docker","rm","-f",name], stdout=subprocess.DEVNULL,
                       stderr=subprocess.DEVNULL, timeout=20)
        raise RuntimeError("synthetic container timeout")
def require(ok, code):
    if not ok:
        raise RuntimeError(code)
def capture(args, path):
    result = run(["--entrypoint","/bin/cat",image] + args)
    require(result.returncode == 0, "manifest read")
    path.write_bytes(result.stdout)
capture(["/opt/bambodia-invoice-pdf-v2/packages.tsv"],out/"packages.tsv")
capture(["/opt/bambodia-invoice-pdf-v2/manifest.json"],out/"fonts.json")
base = {"template_version":"invoice-v1","tax_invoice":False,
        "invoice_number":"inv-1234567890","currency":"USD","total":"19.95",
        "subtotal":"19.95","items":[{"quantity":1,"line_total":"19.95",
        "description":"Synthetic service"}],"issuer":{"display_name":"Example Seller"},
        "recipient":{"display_name":"Example Buyer"},"order_reference":"1234567890",
        "issued_at":"2026-01-01T00:00:00+00:00","due_on":"2026-01-31"}
cases = {
    "en":("Example Seller","Example Buyer","Synthetic service","Synthetic cancellation"),
    "km":("សុភា","វិចិត្រ","សេវាកម្ម","បោះបង់"),
    "zh":("示例卖家","示例买家","数字服务","取消订单"),
    "th":("ผู้ขาย","ผู้ซื้อ","บริการดิจิทัล","ยกเลิก")
}
manifest = {}
for lang,(issuer,recipient,desc,reason) in cases.items():
    for void in (False,True):
        d = copy.deepcopy(base)
        d["issuer"]["display_name"]=issuer
        d["recipient"]["display_name"]=recipient
        d["items"][0]["description"]=desc
        if void:
            d["void"]={"reason":reason,"voided_at":"2026-01-02T00:00:00+00:00"}
        raw=json.dumps(d,ensure_ascii=False).encode()
        a,b=run([image],raw),run([image],raw)
        label=lang+("-void" if void else "-original")
        require(a.returncode==0 and b.returncode==0,label+" render failed")
        require(a.stdout==b.stdout,label+" nondeterminism")
        require(a.stdout.startswith(b"%PDF-1.4") and len(a.stdout)<=2*1024*1024,label+" invalid PDF")
        path=out/(label+".pdf")
        path.write_bytes(a.stdout)
        info=subprocess.check_output(["pdfinfo",str(path)],text=True)
        require(re.search(r"(?m)^Pages:\s+1\s*$",info),label+" page count")
        require(re.search(r"(?m)^Page size:\s+595(?:\.28)?\s+x\s+841(?:\.89)?\s+pts",info),label+" A4")
        extracted=subprocess.check_output(["pdftotext","-enc","UTF-8",str(path),"-"],text=True)
        fields=[issuer,recipient,desc,"19.95","inv-1234567890"]
        if void:
            fields += [reason,"VOID | NOT PAYABLE"]
        require(all(f in extracted for f in fields),label+" logical text")
        fonts=subprocess.check_output(["pdffonts",str(path)],text=True).splitlines()[2:]
        require(bool(fonts) and all(re.search(r"\byes\s+(?:yes|no)\s+(?:yes|no)\s+\d+\s+\d+\s*$",f) for f in fonts),label+" embedded fonts")
        manifest[path.name]=hashlib.sha256(a.stdout).hexdigest()
        print(label+"=PASS",flush=True)
bad=copy.deepcopy(base)
bad["issuer"]["display_name"]="invalid\u0001name"
for label,data in [("control",json.dumps(bad).encode()),("oversize",b"x"*16385),("invalid_json",b"{")]:
    r=run([image],data)
    require(r.returncode==1 and not r.stdout,label+" rejection")
    print(label+"_rejection=PASS",flush=True)
(out/"pdf-sha256.json").write_text(json.dumps(manifest,indent=2)+"\n")
print("SYNTHETIC_PDF_CASES=8/8")
print("DETERMINISTIC_REPLAY=8/8")
print("INVALID_INPUT_REJECTION=3/3")
print("VISUAL_REVIEW=PENDING")
print("PHASE5C2_SYNTHETIC=PASS")
