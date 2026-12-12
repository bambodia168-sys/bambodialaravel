import pathlib,importlib.util,shutil
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a-log-remediation-prepare.py");o=load("phase7h3a-offline-map.py");r=load("phase7h3-log-review.py");n=load("phase7h3a-native-map.py")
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
raw=n.extracts(r,fixture);changes,after=m.candidates(o,r,raw)
assert len(changes)==2 and raw[-2:]==after[-2:]
php=shutil.which("php");assert php
model=m.verify_model(o,n,php,r,raw,after)
assert model["cases"]==52 and model["baseline_uncovered"]==28 and model["protected_cases"]+model["unchanged_controls"]==52
control=[{"host":"bambodia.com","case":"callback","uri":"/callback?fixture=marker","referer":"","referrer_case":"absent"}]
assert o.evaluate(php,o.parse_maps(r,raw),control)==o.evaluate(php,o.parse_maps(r,after),control)
print("ADDITIVE_MAP_REMEDIATION_AND_CALLBACK_PRESERVATION=PASS")
assert m.gateway_args('{ path=/usr/sbin/nginx ; argv[]=/usr/sbin/nginx -c /etc/bambodia/gateway.conf -g daemon off; ; ignore_errors=no ; }')["config"]=="/etc/bambodia/gateway.conf"
assert m.gateway_args('{ path=/usr/sbin/nginx ; argv[]=/usr/sbin/nginx -s reload ; ignore_errors=no ; }') is None
assert m.gateway_args('{ path=/usr/sbin/nginx ; argv[]=/usr/sbin/nginx -c /etc/bambodia/gateway.conf -g include /secret; ; ignore_errors=no ; }') is None
print("GATEWAY_ARGUMENT_ALLOWLIST=3/3_PASS")
