#!/usr/bin/python3
"""Prepare private site-specific configuration and ownership candidates. No apply mode."""
import collections, hashlib, json, os, pathlib, re, stat, subprocess, tempfile
S=pathlib.Path("/www/wwwroot/bambodia-staging-qa")
F=pathlib.Path("/www/server/php/85/etc/php-fpm.conf")
N=pathlib.Path("/www/server/nginx/conf/enable-php-85.conf")
V=pathlib.Path("/www/server/panel/vhost/nginx/bambodia.com.conf")
E=pathlib.Path("/var/tmp/bambodia-phase5c2.KspcLp5w/evidence")
U=62000
G=62000
os.umask(0o077)
def need(ok,code):
    if not ok: raise SystemExit("BLOCKER="+code)
def digest(data): return hashlib.sha256(data).hexdigest()
def blob(path): return subprocess.check_output(["git","hash-object","--no-filters",str(path)]).decode().strip()
def text(path):
    need(path.is_file() and not path.is_symlink(),"UNSAFE_CONFIG_PATH:"+str(path))
    return path.read_text()
def one(s,pattern,repl,code):
    s,n=re.subn(pattern,lambda m:repl(m) if callable(repl) else repl,s,flags=re.M)
    need(n==1,code); return s
need(os.geteuid()==0,"ROOT_REQUIRED")
need(S.is_dir() and S.resolve()==S,"SITE_ROOT")
for cmd in (["getent","passwd","62000"],["getent","group","62000"],["getent","passwd","bambodia-invoice"],["getent","group","bambodia-invoice"]):
    need(subprocess.run(cmd,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==2,"IDENTITY_COLLISION")
need(subprocess.check_output(["systemctl","is-active","bambodia-invoice-renderer.service"]).strip()==b"active","RENDERER_INACTIVE")
need(blob(pathlib.Path("/etc/systemd/system/bambodia-invoice-renderer.service"))=="5a6e225bf883c5e823b3735bf345e6b38bb88a5a","RENDERER_UNIT_DRIFT")
need(blob(pathlib.Path("/opt/bambodia-invoice-renderer/socket-broker.py"))=="55dfa0c515e69c01375f926f9de8dfa952cc040d","BROKER_DRIFT")
need(blob(pathlib.Path("/opt/bambodia-invoice-renderer/runtime-directory.sh"))=="477974cc0f9e10a7e46c883f7e8b93769ce3c5be","RUNTIME_HELPER_DRIFT")
need(blob(S/"app/Support/Invoices/MultilingualInvoicePdfRenderer.php")=="63dc3476d6e9942efb6c28c856f921f1d6e40f2a","WRAPPER_DRIFT")
need(blob(S/"app/Support/Invoices/InvoicePdfStorage.php")=="8d5ea133e51fcfedac9d55434c0e5076305e42cc","STORAGE_DRIFT")
need(blob(S/"app/Support/Invoices/InvoicePdfService.php")=="34ced056f8389e41eb4b997dd635ed9b74320903","WORKER_DRIFT")
need(not (S/"storage/app/private/invoice-pdfs").exists(),"INVOICE_STORAGE_ALREADY_EXISTS")
need(not (S/"app/Support/Invoices/InvoicePdfSocketClient.php").exists(),"SOCKET_CLIENT_ALREADY_EXISTS")
need(not (S/".user.ini").exists() and not (S/"public/.user.ini").exists(),"SITE_INI_DRIFT")
# Private workspace only. Original config contents never printed.
W=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase5c4c-plan.",dir="/var/tmp"))
print("PLAN_DIRECTORY="+str(W),flush=True)
f=text(F); n=text(N); v=text(V)
sections=re.findall(r"^\s*\[([^\]\r\n]+)\]\s*(?:;[^\n]*)?$",f,re.M)
need(sections==["global","www"],"UNEXPECTED_FPM_SECTIONS")
need(not re.search(r"^\s*include\s*=",f,re.M),"FPM_INCLUDE_REVIEW_REQUIRED")
need(not re.search(r"^\s*listen\.acl_(?:users|groups)\s*=",f,re.M),"FPM_SOCKET_ACL_REVIEW")
need(not re.search(r"^\s*(?:chroot|chdir)\s*=",f,re.M),"FPM_CHROOT_OR_CHDIR_REVIEW")
def setting(k,old,new):
    global f
    f=one(f,r"^[ \t]*"+re.escape(k)+r"[ \t]*=[ \t]*"+re.escape(old)+r"[ \t]*(?:;[^\n]*)?$",k+" = "+new,"FPM_SETTING_DRIFT:"+k)
setting("pid","/www/server/php/85/var/run/php-fpm.pid","/run/bambodia-php-fpm/php-fpm.pid")
setting("listen","/tmp/php-cgi-85.sock","/run/bambodia-php-fpm/php.sock")
setting("user","www","bambodia-invoice")
setting("group","www","bambodia-invoice")
for key,val in {"listen.owner":"www","listen.group":"www","listen.mode":"0600","pm":"dynamic"}.items():
    setting(key,val,val)
for key,old,new in [("pm.max_children","100","12"),("pm.start_servers","10","2"),("pm.min_spare_servers","10","2"),("pm.max_spare_servers","30","4")]:
    setting(key,old,new)
# Separate process logs from the existing shared instance.
for key,filename in [("error_log","master.log"),("slowlog","slow.log"),("access.log","access.log")]:
    pat=r"^[ \t]*"+re.escape(key)+r"[ \t]*=[^\n]+$"
    matches=re.findall(pat,f,re.M)
    need(len(matches)<=1,"FPM_DUPLICATE_LOG:"+key)
    if matches: f=one(f,pat,key+" = /var/log/bambodia-php-fpm/"+filename,"FPM_LOG_REVIEW:"+key)
# Keep all other settings, including PHP admin values, unchanged.
# Review any explicit php error_log or other shared absolute runtime paths manually.
v=one(v,r"^([ \t]*)include[ \t]+enable-php-85\.conf[ \t]*;[ \t]*$",lambda m:m.group(1)+"include /www/server/nginx/conf/enable-php-bambodia-85.conf;","VHOST_INCLUDE_DRIFT")
need(re.search(r"^\s*root\s+/www/wwwroot/bambodia-staging-qa/public\s*;",v,re.M) is not None,"VHOST_ROOT_DRIFT")
n=one(n,r"^([ \t]*)fastcgi_pass[ \t]+unix:/tmp/php-cgi-85\.sock[ \t]*;[ \t]*$",lambda m:m.group(1)+"fastcgi_pass unix:/run/bambodia-php-fpm/php.sock;","FASTCGI_PASS_REVIEW")
for name,data in [("php-fpm.conf",f),("enable-php-bambodia-85.conf",n),("bambodia.com.conf",v)]:
    (W/name).write_text(data)
print("SITE_CONFIG_CANDIDATES=3",flush=True)
# Enumerate and classify metadata, without opening user data or application files.
# Plans are advisory until reviewed and sealed in a quiescent release window.
rows=[]; classes=collections.Counter(); review=[]
root_device=S.stat().st_dev
def classify(rel,st):
    mode=stat.S_IMODE(st.st_mode); d=stat.S_ISDIR(st.st_mode)
    islink=stat.S_ISLNK(st.st_mode)
    if islink:
        need(rel=="public/storage" and os.readlink(S/rel)==str(S/"storage/app/public"),"UNEXPECTED_SYMLINK")
        return "public-storage-link",0,0,None
    need(d or stat.S_ISREG(st.st_mode),"SPECIAL_FILE:"+rel)
    need(st.st_dev==root_device,"MOUNT_BOUNDARY:"+rel)
    need(d or st.st_nlink==1,"HARDLINK:"+rel)
    need(st.st_uid in (0,1000) and st.st_gid in (0,1000),"UNEXPECTED_OWNER:"+rel)
    need(not mode&0o7000,"SPECIAL_MODE:"+rel)
    need(not mode&0o022,"GROUP_OR_WORLD_WRITE:"+rel)
    if rel==".": return "site-root",0,G,0o751
    if rel in ("storage","storage/app"): return "public-traversal",U,G,0o751
    if rel in ("storage/oauth-private.key","storage/oauth-public.key",".env"):
        return "secret-readonly",0,G,0o640
    if rel==".git" or rel.startswith(".git/"):
        return "deployment-only",0,0,(0o700 if d else (0o700 if mode&0o100 else 0o600))
    if rel=="storage/app/public" or rel.startswith("storage/app/public/"):
        # Preserve existing public visibility; never broaden a private file's mode.
        if (d and mode&0o005!=0o005) or (not d and not mode&0o004):
            review.append({"path":rel,"reason":"PUBLIC_UPLOAD_VISIBILITY_REVIEW"})
        return "public-upload",U,G,mode
    if rel=="public" or rel.startswith("public/"):
        if not d and (rel.endswith(".php") or pathlib.PurePosixPath(rel).name.startswith(".")):
            return "public-script-or-dotfile",0,G,0o640
        if (d and mode&0o005!=0o005) or (not d and not mode&0o004):
            review.append({"path":rel,"reason":"PUBLIC_ASSET_VISIBILITY_REVIEW"})
        return "public-code-asset",0,0,mode
    if rel=="storage" or rel.startswith("storage/") or rel=="bootstrap/cache" or rel.startswith("bootstrap/cache/"):
        return "private-runtime",U,G,(0o700 if d else (0o700 if mode&0o100 else 0o600))
    # All other app source, dependencies, dotfiles and deployment assets read-only.
    return "application-readonly",0,G,(0o750 if d or mode&0o100 else 0o640)
def walk(path):
    st=path.lstat(); rel=str(path.relative_to(S)) or "."
    cls,uid,gid,mode=classify(rel,st)
    oldmode=stat.S_IMODE(st.st_mode)
    attrs=os.listxattr(path,follow_symlinks=False)
    if attrs: review.append({"path":rel,"reason":"XATTR_OR_ACL_REVIEW","attribute_names":attrs})
    rows.append({"path":rel,"inode":st.st_ino,"device":st.st_dev,"kind":stat.S_IFMT(st.st_mode),
                 "old":[st.st_uid,st.st_gid,oldmode],"new":[uid,gid,mode],"class":cls,
                 "links":st.st_nlink,"xattrs":attrs})
    classes[cls]+=1
    if stat.S_ISDIR(st.st_mode):
        for child in sorted(path.iterdir(),key=lambda p:p.name): walk(child)
walk(S)
# Existing cron lines remain private; exact task changes require owner inspection.
cron=[]
for folder in ("/var/spool/cron/crontabs","/www/server/cron","/etc/cron.d","/etc/systemd/system"):
    p=pathlib.Path(folder)
    if not p.is_dir(): continue
    for q in p.rglob("*"):
        if q.is_symlink() or not q.is_file(): continue
        if q.stat().st_size>2_000_000: continue
        raw=q.read_bytes()
        matches=[i for i,line in enumerate(raw.splitlines(),1) if str(S).encode() in line or b"bambodia.com" in line]
        if matches: cron.append({"path":str(q),"sha256":digest(raw),"matching_lines":matches})
# Actual effective config may contain secrets; store only fingerprints and counts.
plan={"phase":"5C.4C.1","apply_authorized":False,"source":str(S),"uid":U,"gid":G,
      "config_sources":{str(x):digest(x.read_bytes()) for x in (F,N,V)},
      "rows":rows,"review":review,"task_references":cron,
      "new_invoice_directory":{"path":"storage/app/private/invoice-pdfs","uid":U,"gid":G,"mode":448},
      "limits":{"fpm_max_children":12,"fpm_start_servers":2,"fpm_min_spare_servers":2,"fpm_max_spare_servers":4}}
(W/"identity-plan.json").write_text(json.dumps(plan,ensure_ascii=False,indent=2)+"\n")
(W/"task-references.json").write_text(json.dumps(cron,indent=2)+"\n")
print("METADATA_ENTRIES="+str(len(rows)))
for cls,count in sorted(classes.items()):print("CLASS_"+cls.upper().replace("-","_")+"="+str(count))
print("PRIVATE_REVIEW_ITEMS="+str(len(review)))
for reason,count in sorted(collections.Counter(x["reason"] for x in review).items()):print(reason+"="+str(count))
print("SITE_TASK_REFERENCE_FILES="+str(len(cron)))
for item in cron:
    print("TASK_FILE="+item["path"]+" MATCH_COUNT="+str(len(item["matching_lines"])))
# Save actual review evidence in a private bundle (synthetic only).
expected={"packages.tsv":"2ffa5f8e3aec2caa2c6fe3f2ed1126180e72b112f03e010fd51c908d6ea92cf6","fonts.json":"b7800fb3075b6cc8b07a76fad7a134f2285aecfccad81ca4a10d9855b793e2fd","pdf-sha256.json":"53d43e8112bb6425cb2becea6aaa5e41ac3ef72ef9497c0d35c5e91b5857c4a2"}
for name,h in expected.items():need(digest((E/name).read_bytes())==h,"EVIDENCE_DRIFT:"+name)
pdfs=json.loads((E/"pdf-sha256.json").read_text())
names=[lang+"-"+kind+".pdf" for lang in ("en","km","zh","th") for kind in ("original","void")]
need(set(pdfs)==set(names),"PDF_MANIFEST_DRIFT")
import zipfile
bundle=W/"synthetic-pdf-review.zip"
with zipfile.ZipFile(bundle,"w",compression=zipfile.ZIP_DEFLATED) as z:
    for name in names:
        data=(E/name).read_bytes()
        need(digest(data)==pdfs[name],"PDF_ARTIFACT_DRIFT:"+name)
        z.writestr(name,data)
    for name in expected:z.writestr(name,(E/name).read_bytes())
print("SYNTHETIC_PDF_ARTIFACTS=8/8")
print("REVIEW_BUNDLE="+str(bundle))
manifest={p.name:digest(p.read_bytes()) for p in sorted(W.iterdir()) if p.is_file()}
(W/"plan-sha256.json").write_text(json.dumps(manifest,indent=2)+"\n")
print("PLAN_SHA256="+digest((W/"plan-sha256.json").read_bytes()))
print("PHASE5C4C1_PLAN=PREPARED")
print("PRODUCTION_CHANGES=0")
