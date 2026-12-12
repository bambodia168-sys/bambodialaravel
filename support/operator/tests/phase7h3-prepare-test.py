#!/usr/bin/env python3
import importlib.util,pathlib,subprocess,base64,json
root=pathlib.Path(__file__).resolve().parents[3]
spec=importlib.util.spec_from_file_location("prep",root/"support/operator/phase7h3-prepare.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
raw=b"APP_NAME=fixture\nMCP_SOCIAL_DRAFT_ENABLED=false\n# preserve\nOTHER=keep\n"
st=m.plan(raw)
assert [r["expected_write_grant_tools"] for r in st]==[60,62,63,65,67]
assert st[0]["before_sha256"]==m.sha(raw)
assert all(st[i]["before_sha256"]==st[i-1]["after_sha256"] for i in range(1,5))
assert m.stage_bytes(raw,[])==raw
assert m.stage_bytes(raw,["DRAFT"]).replace(b"MCP_SOCIAL_DRAFT_ENABLED=true",b"MCP_SOCIAL_DRAFT_ENABLED=false")==raw
for bad in [b"MCP_SOCIAL_READ_ENABLED=true\n",b"MCP_SOCIAL_READ_ENABLED=false\nMCP_SOCIAL_READ_ENABLED=false\n",b"X=1\r\n"]:
    try:m.plan(bad)
    except SystemExit:pass
    else:raise AssertionError("accepted unsafe baseline")
print("STAGE_AND_ROLLBACK_HASH_CHAIN=PASS")
fixture="""# configuration file /etc/nginx/test.conf:
log_format safe '$uri $status';
log_format dangerous '$request $request_body $http_authorization $arg_token';
server {
 location /dashboard/social-media/mcp-approval {
  access_log off;
  error_log /some/private/path warn;
 }
 location /mcp {
  access_log /secret/path dangerous if=$flag;
 }
}
"""
r=m.nginx_audit(fixture)
assert r["formats"]["safe"]==[]
assert set(r["formats"]["dangerous"])=={"REQUEST_LINE","QUERY","REQUEST_BODY","AUTH_COOKIE_OR_HEADER"}
assert r["approval_scope_directives"]==2 and r["mcp_scope_directives"]==1
assert any(x.get("off") is True for x in r["directives"])
assert "/secret/path" not in json.dumps(r) and "$http_authorization" not in json.dumps(r)
f=m.fpm_audit("NOTICE: access.log = /private/file\nNOTICE: access.format = %r %q %{HTTP_AUTHORIZATION}e\nNOTICE: catch_workers_output = yes")
assert f["enabled_access_logs"]==1 and len(f["format_risks"][0])==2 and f["catch_workers_output_enabled"]
print("REDACTED_LOGGING_CLASSIFICATION=PASS")
if (root/"vendor/autoload.php").exists():
    payload={"original":base64.b64encode(raw).decode(),"keys":m.KEYS,"stages":[]}
    for s in st:
        flags=[k.removeprefix("MCP_SOCIAL_").removesuffix("_ENABLED") for k in s["enabled_flags"]]
        payload["stages"].append({"content":base64.b64encode(m.stage_bytes(raw,flags)).decode(),"enabled":s["enabled_flags"]})
    p=subprocess.run(["php","-r",m.DOTENV_PHP],cwd=root,input=m.canon(payload),stdout=subprocess.PIPE,stderr=subprocess.PIPE)
    assert p.returncode==0,(p.returncode,p.stderr)
    assert json.loads(p.stdout)=={"native_manager":False,"native_live":False,"native_scheduled":False,"dotenv_debug":False}
    print("REAL_DOTENV_STAGE_SEMANTICS=PASS")
