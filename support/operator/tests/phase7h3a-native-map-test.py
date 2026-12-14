import pathlib,importlib.util,shutil,tempfile
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a-native-map.py");r=load("phase7h3-log-review.py")
fixture="""# configuration file /etc/nginx/nginx.conf:
http {
 map "$host:$request_uri" $bambodia_smm_log_normal {
    default 1;
    "~^bambodia[.]com:/mcp(?:/|[?]|$)" 0;
    "~^bambodia[.]com:/dashboard/social-media/mcp-approval(?:/|[?]|$)" 0;
 }
 map $bambodia_smm_log_normal $bambodia_smm_log_safe {
    default 0;
    0 1;
 }
}
"""
maps=m.extracts(r,fixture);assert len(maps)==2 and '"$host:$request_uri"' in maps[0]
assert "include " not in m.isolated_config(pathlib.Path("/var/tmp/test"),maps)
for bad in (fixture.replace("default 1;","include /private/file;"),fixture.replace("default 1;","default secret;")):
    try:m.extracts(r,bad)
    except SystemExit:pass
    else:raise AssertionError("unsafe map accepted")
print("EXACT_MAP_EXTRACTION_AND_DEPENDENCIES=PASS")
# Native process test in isolated network namespace where supported.
nginx=shutil.which("nginx")
if nginx:
    results=m.native(nginx,maps)
    cases={(x["host"],x["case"]):(x["normal"],x["safe"]) for x in results}
    assert cases[("bambodia.com","mcp")]==(0,1) and cases[("bambodia.com","approve")]==(0,1)
    assert cases[("bambodia.com","home")]==(1,0)
    assert cases[("www.bambodia.com","mcp")]==(1,0)
    print("NATIVE_NGINX_SYNTHETIC_MAP_FIXTURE=PASS")

# Native header variables and braced dependency references.
f2=fixture.replace('"$host:$request_uri"','"$http_host:$request_uri:$http_referer"').replace('(?:/|[?]|$)','(?:/|[?]|:|$)').replace('map $bambodia_smm_log_normal $bambodia_smm_log_safe','map "$'+'{bambodia_smm_log_normal}" $bambodia_smm_log_safe')
assert len(m.extracts(r,f2))==2
assert m.native_request_var("$http_referer") and m.native_request_var("$request") and m.native_request_var("$arg_fixture")
assert not m.native_request_var("$custom_unresolved")
import contextlib,io
for bad,reason in [(fixture.replace("$host:$request_uri","$custom_unresolved:$request_uri"),"UNRECOGNIZED_NATIVE_OR_CUSTOM_VARIABLE"),
                   (fixture.replace("http {","http {\n set $custom_unresolved secret-placeholder;").replace("$host:$request_uri","$custom_unresolved:$request_uri"),"DECLARED_BUT_NOT_EXTRACTABLE")]:
    out=io.StringIO()
    try:
        with contextlib.redirect_stdout(out):m.extracts(r,bad)
    except SystemExit as e:assert str(e)=="STOP=MAP_SOURCE_VARIABLE_REVIEW"
    else:raise AssertionError("unknown variable silently substituted")
    assert reason in out.getvalue() and "$custom_unresolved" in out.getvalue() and "secret-placeholder" not in out.getvalue()
print("MAP_VARIABLE_DEPENDENCY_DIAGNOSTICS=2/2_PASS")
if nginx:
    cases=m.native(nginx,m.extracts(r,f2))
    assert len(cases)==36
    assert all(x["normal"]==0 and x["safe"]==1 for x in cases if x["host"]=="bambodia.com" and x["case"]=="mcp")
    print("NATIVE_HEADER_AND_REFERRER_MAP_FIXTURE=PASS")

# An nginx configuration test can leave a Unix socket on some builds.
import socket,os,json
with tempfile.TemporaryDirectory(prefix="b7h3a-fixture-") as td:
    p=pathlib.Path(td)
    assert not m.clear_test_socket(p)
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as sock:
        sock.bind(str(p/"test.sock"))
    assert m.clear_test_socket(p) and not (p/"test.sock").exists()
    (p/"test.sock").write_text("do not remove")
    try:m.clear_test_socket(p)
    except SystemExit as e:assert str(e)=="STOP=UNEXPECTED_TEST_SOCKET_ARTIFACT"
    else:raise AssertionError("non-socket artifact removed")
    assert (p/"test.sock").read_text()=="do not remove"
    (p/"foreground.stderr").write_text('nginx: [emerg] bind() to unix:/private/secret-placeholder failed (98: Address already in use)')
    (p/"error.log").write_text('nginx: [alert] init_process module failed (13: Permission denied)')
    diagnostic=m.startup_diagnostic(p,1)
    assert diagnostic["exit_code"]==1 and diagnostic["errno"]==[13,98]
    assert {"ADDRESS_IN_USE","PERMISSION_DENIED","SOCKET_BIND","MODULE_INITIALIZATION"}<=set(diagnostic["categories"])
    assert "secret-placeholder" not in json.dumps(diagnostic) and "/private/" not in json.dumps(diagnostic)
print("ISOLATED_SOCKET_ARTIFACT_AND_STARTUP_REDACTION=PASS")
