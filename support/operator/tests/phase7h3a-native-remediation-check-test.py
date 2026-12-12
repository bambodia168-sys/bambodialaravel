import pathlib,importlib.util,json
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a-native-remediation-check.py")
r=load("phase7h3-log-review.py")
row=["/usr/sbin/nginx",["/usr/sbin/nginx","-c","/etc/bambodia/gateway.conf","-p","/etc/bambodia/","-g","daemon off;"],False,0,0,0,0,0,0,0]
v={"type":"a(sasbttttuii)","data":[row]}
assert m.parse_execstart(v)["options"]==row[1][1:]
assert m.parse_execstart({"type":v["type"],"data":[[row]]})==m.parse_execstart(v)
for argv in (["nginx","-s","reload"],["nginx","-g","include /private;"],["nginx","-c","relative.conf"]):
    bad=row.copy();bad[1]=argv
    assert m.parse_execstart({"type":v["type"],"data":[bad]}) is None
print("STRUCTURED_SYSTEMD_EXECSTART_ALLOWLIST=PASS")
before=b"# configuration file /etc/nginx/nginx.conf:\nhttp { }\n\n# configuration file /etc/nginx/map.conf:\nold\n\n"
after=before.replace(b"old\n",b"new\n")
assert m.exact_dump_delta(before,after,"/etc/nginx/map.conf",b"old\n",b"new\n")==2
for bad in (after.replace(b"http { }",b"http { changed; }"),after+b"# configuration file /extra:\nx\n"):
    try:m.exact_dump_delta(before,bad,"/etc/nginx/map.conf",b"old\n",b"new\n")
    except SystemExit:pass
    else:raise AssertionError("unrelated configuration drift accepted")
print("EXACT_NATIVE_DUMP_DELTA_AND_DRIFT_REJECTION=PASS")
dump=b"""# configuration file /etc/nginx/nginx.conf:
http {
 log_format safe '$request_method $status';
 log_format unsafe '$http_authorization $request_uri';
 server {
  access_log /private/path safe;
  location / { access_log /private/other unsafe; }
 }
}
"""
result=m.inventory(r,dump)
assert result["formats"]["safe"]==[] and "HEADER_OR_COOKIE" in result["formats"]["unsafe"]
assert "/private/" not in json.dumps(result)
print("GATEWAY_LOG_FORMAT_RISK_AND_REDACTION=PASS")
