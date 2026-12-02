#!/usr/bin/python3
"""Stage exact reviewed sources and private rollback material. Never apply."""
import os,pathlib,json,hashlib,stat,subprocess,shutil,tempfile,re,sys,ast
os.umask(0o077)
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
P=pathlib.Path("/var/tmp/bambodia-phase5c4c-plan.kiv73mff")
V=pathlib.Path("/www/server/panel/vhost/nginx/bambodia.com.conf")
N=pathlib.Path("/www/server/nginx/conf/enable-php-85.conf")
F=pathlib.Path("/www/server/php/85/etc/php-fpm.conf")
C=pathlib.Path("/var/spool/cron/crontabs/root")
R=pathlib.Path("/opt/bambodia-invoice-renderer")
def gate(ok,code):
    if not ok: raise SystemExit("BLOCKER="+code)
def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()
def blob(p): return subprocess.check_output(["git","hash-object","--no-filters",str(p)]).decode().strip()
def write(p,b): p.write_bytes(b if isinstance(b,bytes) else b.encode())
gate(os.geteuid()==0,"ROOT_REQUIRED")
gate(len(sys.argv)==2 and re.fullmatch("[0-9a-f]{40}",sys.argv[1]),"PINNED_COMMIT_REQUIRED")
commit=sys.argv[1]
gate(P.resolve()==P and P.stat().st_uid==0 and stat.S_IMODE(P.stat().st_mode)==0o700,"PLAN_DIRECTORY")
gate(sha(P/"plan-sha256.json")=="fc7507d2a31933102310bb8bc0b0e1e03c10687b2021b69b03b4704217dc5449","PLAN_SEAL")
manifest=json.loads((P/"plan-sha256.json").read_text())
for name,digest in manifest.items():
    gate(pathlib.Path(name).name==name,"PLAN_ENTRY")
    p=P/name
    gate(p.is_file() and not p.is_symlink() and sha(p)==digest,"PLAN_FILE_DRIFT")
plan=json.loads((P/"identity-plan.json").read_text())
gate(plan["source"]==str(S) and len(plan["rows"])==38312 and not plan["review"],"ACCEPTED_PLAN_SHAPE")
for name,digest in plan["config_sources"].items():
    p=pathlib.Path(name)
    gate(p in [F,N,V] and p.is_file() and not p.is_symlink() and sha(p)==digest,"CONFIG_DRIFT")
gate(sha(S/".env")=="aa9364d6cf131fa115354965d5a16eef7f3f20f9938dc05f02c1a8b27d5d63a1","ENV_DRIFT")
gate(blob(R/"socket-broker.py")=="55dfa0c515e69c01375f926f9de8dfa952cc040d","BROKER_DRIFT")
gate(blob(R/"runtime-directory.sh")=="477974cc0f9e10a7e46c883f7e8b93769ce3c5be","HELPER_DRIFT")
gate(blob(pathlib.Path("/etc/systemd/system/bambodia-invoice-renderer.service"))=="5a6e225bf883c5e823b3735bf345e6b38bb88a5a","RENDERER_UNIT_DRIFT")
gate(subprocess.check_output(["systemctl","is-active","bambodia-invoice-renderer.service"]).strip()==b"active","RENDERER_INACTIVE")
for i in ("62000","62001","bambodia-invoice","bambodia-gateway"):
    for db in ("passwd","group"):
        gate(subprocess.run(["getent",db,i],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==2,"IDENTITY_COLLISION")
print("ACCEPTED_PLAN_AND_RENDERER=PASS",flush=True)
W=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase5c4c2-stage.",dir="/var/tmp"))
print("STAGE_DIRECTORY="+str(W),flush=True)
B=W/"rollback";B.mkdir(mode=0o700)
A=W/"candidate";A.mkdir(mode=0o700)
# Original root-only config/cron copies, plus exact ownership plan. Not a full recovery backup.
for name,p in {"php-fpm.original":F,"fastcgi.original":N,"vhost.original":V,"root-crontab.original":C,"env.original":S/".env",
               "renderer-wrapper.original":S/"app/Support/Invoices/MultilingualInvoicePdfRenderer.php",
               "identity-plan.original.json":P/"identity-plan.json"}.items():
    gate(p.is_file() and not p.is_symlink(),"UNSAFE_BACKUP_SOURCE")
    shutil.copyfile(p,B/name)
    os.chmod(B/name,0o600)
# Preserve original line and full crontab privately; no cron alteration.
cron=C.read_text().splitlines(keepends=True)
matches=[i for i,l in enumerate(cron) if str(S) in l and not l.lstrip().startswith("#")]
gate(len(matches)==1,"SCHEDULE_REFERENCE_COUNT")
idx=matches[0]; line=cron[idx]
gate(re.search(r"\bartisan\s+schedule:run(?:\s|$)",line) is not None,"SCHEDULE_COMMAND_DRIFT")
# Only recognize explicit runuser -u NAME -- or sudo -u NAME --. Other forms require private review.
m=list(re.finditer(r"\b(?:runuser|sudo)\s+-u\s+([A-Za-z0-9_-]+)(?=\s|$)",line))
if len(m)==1:
    name=m[0].group(1)
    print("SCHEDULER_USER="+name if name in ("www","root","bambodia-invoice","1000") else "SCHEDULER_USER=OTHER")
    gate(name in ("www","1000"),"SCHEDULER_IDENTITY_REVIEW")
    new=line[:m[0].start(1)]+"bambodia-invoice"+line[m[0].end(1):]
    cron[idx]=new
    write(A/"root-crontab.candidate","".join(cron))
    print("SCHEDULER_CANDIDATE=PREPARED")
else:
    print("SCHEDULER_CANDIDATE=PRIVATE_REVIEW_REQUIRED")
# Generate fixed gateway-owned FPM socket, preserve other accepted FPM settings.
f=(P/"php-fpm.conf").read_text()
def replace_one(s,pat,r):
    n,c=re.subn(pat,lambda _:r,s,flags=re.M)
    gate(c==1,"CANDIDATE_SETTING_DRIFT")
    return n
f=replace_one(f,r"^[ \t]*listen\.owner\s*=\s*www[ \t]*$","listen.owner = bambodia-gateway")
f=replace_one(f,r"^[ \t]*listen\.group\s*=\s*www[ \t]*$","listen.group = bambodia-gateway")
# Front controller is fixed by gateway, no user-controlled PHP_VALUE. Limit PHP script suffix.
pat=r"^[ \t]*security\.limit_extensions\s*=[^\n]+$"
if re.search(pat,f,re.M):
    f=replace_one(f,pat,"security.limit_extensions = .php")
else:
    f+="\nsecurity.limit_extensions = .php\n"
write(A/"php-fpm.conf",f)
# Summarize active extra config keys, not sensitive values.
keys=[]
for l in f.splitlines():
    x=re.match(r"^\s*((?:php_admin_(?:value|flag)|php_(?:value|flag)|env)\[[^\]]+\]|(?:error_log|slowlog|access\.log|chdir|chroot|prefix|listen\.allowed_clients|clear_env|request_terminate_timeout|request_slowlog_timeout))\s*=",l)
    if x:keys.append(x.group(1))
print("FPM_EXTRA_KEYS="+",".join(sorted(set(keys))))
# Existing include and vhost remain private. Show directive classes, not values.
for label,p in [("FASTCGI_INCLUDE",N),("VHOST",V)]:
    s=p.read_text()
    keys=sorted(set(re.findall(r"^[ \t]*([a-zA-Z_][a-zA-Z0-9_]*)[ \t]+",s,re.M)))
    print(label+"_DIRECTIVE_CLASSES="+",".join(keys))
print("FASTCGI_SHARED_UID_ACCESS_DESIGN=HTTP_GATEWAY")
# Stage pinned repository payloads. No host service installation.
pins={"app/Support/Invoices/MultilingualInvoicePdfRenderer.php":"b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc","app/Support/Invoices/InvoicePdfSocketClient.php":"03b52818d35c5d88e3377d1744b57ba9c58878b8","support/invoice-pdf-v2/production/production-worker.php":"62e50203da2f30aa8887aa676b6e9dda8d23fd4d","support/invoice-pdf-v2/production/bambodia-invoice-worker.service":"562c62bd5b9807161833485746263cb7cb7c46bb","support/invoice-pdf-v2/production/bambodia-invoice-worker.timer":"72f3e1bb910bcee058efb0951de6ba4871cf9e89","support/invoice-pdf-v2/production/bambodia-php-fpm.service":"c2e41fa2b1045d3ec73f3f161e47e30ea7e2ceb5","support/invoice-pdf-v2/production/renderer-restart.conf":"f7e514d496d27d3789884e3ae5014c151e1d7746","support/invoice-pdf-v2/production/http-gateway.conf":"25ad26f36dd00c08d58bad1bfe313080333e1d1b","support/invoice-pdf-v2/production/edge-http-proxy.conf":"5098a38f9e6df5f9c80b73e49049039342f5e70c","support/invoice-pdf-v2/production/bambodia-http-gateway.service":"988b950fe6ffa85d760a7e4efe9d629a4d71f5cb"}
for path,expected in pins.items():
    dest=A/pathlib.Path(path).name
    subprocess.run(["curl","-fLsS","--retry","3",f"https://raw.githubusercontent.com/bambodia168-sys/bambodialaravel/{commit}/{path}","-o",str(dest)],check=True)
    gate(blob(dest)==expected,"PINNED_CANDIDATE_DRIFT")
    if dest.suffix==".php":
        subprocess.run(["/www/server/php/85/bin/php","-l",str(dest)],check=True)
# Existing source metadata may drift in an active site; measure rather than change it.
counts={"same":0,"changed":0,"missing":0}
for row in plan["rows"]:
    p=S/row["path"]
    try: st=p.lstat()
    except FileNotFoundError: counts["missing"]+=1;continue
    now=[st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode)]
    if now==row["old"] and st.st_ino==row["inode"] and st.st_dev==row["device"] and stat.S_IFMT(st.st_mode)==row["kind"]:
        counts["same"]+=1
    else: counts["changed"]+=1
print("METADATA_ORIGINAL_MATCH="+str(counts["same"]))
print("METADATA_CHANGED="+str(counts["changed"]))
print("METADATA_MISSING="+str(counts["missing"]))
# Candidate remains non-applying. Store seals for files copied/generated, no secrets in output.
seal={str(p.relative_to(W)):sha(p) for p in sorted(W.rglob("*")) if p.is_file()}
write(W/"stage-sha256.json",json.dumps(seal,indent=2)+"\n")
print("STAGE_SHA256="+sha(W/"stage-sha256.json"))
print("ROLLBACK_CONFIGURATION_COPIES=SEALED")
print("ROLLBACK_FRESH_QUIESCENT_METADATA_REQUIRED=YES")
print("GATEWAY_HEADER_AND_ROUTING_REVIEW_REQUIRED=YES")
print("PHASE5C4C2_STAGE=PREPARED")
print("PRODUCTION_CHANGES=0")
