#!/usr/bin/env python3
"""Static package checks only; actual OAuth HTTP tests require sealed host source."""
import hashlib,re,subprocess,sys,tempfile
from pathlib import Path
root=Path(__file__).resolve().parents[2]
op=root/"support/operator/bambodia-phase4f8a-isolated-http.sh"
s=op.read_text()
def blob(p):
    data=p.read_bytes()
    return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def need(ok,msg):
    if not ok:raise ValueError(msg)
for key,name in {"TRAIT_BLOB":"BambodiaPhase4F8AHttpConcurrency.php","CURL_CHECK_BLOB":"bambodia-phase4f8a-curl-check.php","ROUTER_BLOB":"bambodia-phase4f8a-http-router.php","GENERATOR_BLOB":"bambodia-phase4f8a-generate.py","HARNESS_BLOB":"BambodiaPhase4F7AIsolatedOAuthTest.php"}.items():
    need(re.search(r"^"+key+r"=([0-9a-f]{40})$",s,re.M).group(1)==blob(op.parent/name),"Pin drift: "+name)
need("APPROVED_MANIFEST=5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0" in s,"Manifest")
need("APPROVED_CONTROLLER=ac5287b70324c7489118e673e2bd423321ae482f" in s,"Controller")
need("APPROVED_AUDIT=0810fe806acb82e010994eeb76f95c8103281c5c" in s,"Audit")
need("--deploy)" not in s and "--apply)" not in s and "--net" in s and "--skip-networking" in s,"Isolation/modes")
with tempfile.TemporaryDirectory() as tmp:
    gen=op.parent/"bambodia-phase4f8a-generate.py"
    old=op.parent/"BambodiaPhase4F7AIsolatedOAuthTest.php"
    new=Path(tmp)/"derived.php"
    subprocess.run([sys.executable,str(gen),str(old),str(new)],check=True)
    subprocess.run(["php","-l",str(new)],check=True)
    again=Path(tmp)/"derived-again.php"
    replay=subprocess.run([sys.executable,str(gen),str(old),str(again)],capture_output=True,check=True)
    need(replay.stdout.strip()==b"PHASE4F8A_DERIVED_HARNESS=PASS" and again.read_bytes()==new.read_bytes(),"Nondeterministic generation")
    print("PHASE4F8A_GENERATION_DETERMINISTIC=PASS",flush=True)
    text=new.read_text()
    need("use BambodiaPhase4F8AHttpConcurrency;" in text and "$this->refreshFixtureDatabase();" not in text,"Derived test not isolated")
    need("migrate:fresh" in text,"Fixture reset missing")
    bad=Path(tmp)/"bad.php";bad.write_bytes(old.read_bytes()+b"\n")
    need(subprocess.run([sys.executable,str(gen),str(bad),str(Path(tmp)/"refused.php")],capture_output=True).returncode!=0,"Generator accepted drift")
    need(not (Path(tmp)/"refused.php").exists(),"Unexpected output")
subprocess.run(["php","-l",str(op.parent/"bambodia-phase4f8a-curl-check.php")],check=True)
result=subprocess.run(["php",str(op.parent/"bambodia-phase4f8a-curl-check.php"),"--require-both"],stdout=subprocess.PIPE,text=True)
print(result.stdout,end="",flush=True)
result.check_returncode()
for marker in ("HTTP_CURL_FAIL_CLOSED","HTTP_CURL_MODERN","HTTP_CURL_LEGACY","HTTP_CURL_NATIVE_FALSE_REFUSED","HTTP_CURL_INVALID_KEY_REFUSED","HTTP_CURL_NON_HTTP_BLOCKED","HTTP_CURL_OPTION_FAILURE_REFUSED","HTTP_CURL_COMPATIBILITY"):
    need(result.stdout.splitlines().count(marker+"=PASS")==1,"Missing or duplicate cURL marker: "+marker)
print("PHASE4F8A_PACKAGE_PINS=PASS")
