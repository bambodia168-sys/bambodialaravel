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
