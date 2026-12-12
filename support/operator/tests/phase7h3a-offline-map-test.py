import pathlib,importlib.util,shutil,json
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a-offline-map.py");r=load("phase7h3-log-review.py");n=load("phase7h3a-native-map.py")
fixture=r"""# configuration file /etc/nginx/nginx.conf:
http {
 map $http_referer $bambodia_smm_callback_referrer {
    default 0;
    "~*/callback(?:\?|$)" 1;
 }
 map $request_uri $bambodia_smm_callback_request {
    default 0;
    "~^/callback(?:\?|$)" 1;
 }
 map "$bambodia_smm_callback_referrer:$bambodia_smm_callback_request" $bambodia_smm_log_normal {
    default 1;
    "0:1" 0;
    "1:0" 0;
    "1:1" 0;
 }
 map $bambodia_smm_log_normal $bambodia_smm_log_safe {
    default 0;
    0 1;
 }
}
"""
raw=n.extracts(r,fixture);maps=m.parse_maps(r,raw);assert len(maps)==4
php=shutil.which("php");assert php
cases=m.cases(n)+[{"host":"bambodia.com","case":"callback","uri":"/callback?fixture=marker","referer":"","referrer_case":"absent"},{"host":"bambodia.com","case":"callback_referrer","uri":"/","referer":"https://bambodia.com/CALLBACK?fixture=marker","referrer_case":"callback"}]
out=m.evaluate(php,maps,cases)["results"]
assert len(out)==38
assert all(x["normal"]==1 and x["safe"]==0 for x in out if x["case"]=="mcp")
assert all(x["normal"]==0 and x["safe"]==1 for x in out if x["case"].startswith("callback"))
print("OFFLINE_FOUR_MAP_PCRE_AND_CALLBACK_CONTROLS=PASS")
expanded=fixture.replace('/callback(?:','/(?:callback|mcp|dashboard/social-media/mcp-approval)(?:').replace(r'(?:\?|$)',r'(?:/|\?|$)')
# The prior callback-only fixture fails coverage; expanded rules protect all sensitive paths.
out=m.evaluate(php,m.parse_maps(r,n.extracts(r,expanded)),m.cases(n))["results"]
assert all(x["normal"]==0 and x["safe"]==1 for x in out if x["case"] not in ("ordinary","home"))
assert any(x["normal"]==1 for x in out if x["case"]=="home")
print("OFFLINE_SENSITIVE_PATH_COVERAGE_REGRESSION=PASS")
for bad in (fixture.replace("$http_referer $bambodia_smm_callback_referrer","$http_host $bambodia_smm_callback_referrer"),fixture.replace("default 0;","default 2;",1)):
    try:m.parse_maps(r,n.extracts(r,bad))
    except SystemExit:pass
    else:raise AssertionError("unsupported map accepted")
assert m.nginx_decode(r'\?')==r'\?'
assert m.nginx_decode(r'\\')=="\\"
print("OFFLINE_MAP_FAIL_CLOSED=PASS")

# Exercise the exact gateway fingerprint helper on Python 3.10.
import tempfile,hashlib,os,sys
with tempfile.TemporaryDirectory() as td:
    path=pathlib.Path(td)/"fixture.bin"
    for payload in (b"",b"gateway-fixture",bytes(range(256))*8193):
        path.write_bytes(payload)
        assert m.stream_sha256(path)==hashlib.sha256(payload).hexdigest()
    link=pathlib.Path(td)/"exe-link"
    link.symlink_to(path)
    assert m.stream_sha256(link)==hashlib.sha256(payload).hexdigest()
assert m.stream_sha256(pathlib.Path("/proc/self/exe"))==hashlib.sha256(pathlib.Path("/proc/self/exe").read_bytes()).hexdigest()
assert sys.version_info[:2]>=(3,10)
print("STREAMING_SHA256_AND_PROC_EXECUTABLE=5/5_PASS")
print("PYTHON_COMPATIBILITY="+str(sys.version_info.major)+"."+str(sys.version_info.minor))
