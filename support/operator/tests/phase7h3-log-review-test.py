import importlib.util,pathlib,json
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name
    s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
p=load("phase7h3-prepare.py");m=load("phase7h3-log-review.py")
fixture="""# configuration file /etc/nginx/nginx.conf:
http {
 map $request_uri $sensitive {
   default 0;
   ~^/mcp 1;
   ~^/dashboard/social-media/mcp-approval 1;
 }
 map $sensitive $ordinary { default 1; 1 0; }
 include /etc/nginx/sites/*.conf;
}
# configuration file /etc/nginx/sites/bambodia.conf:
server {
 server_name bambodia.com;
 access_log /private/ordinary.log combined if=$ordinary;
 access_log /private/safe.log bambodia_smm_safe if=$sensitive;
 location / { try_files $uri /index.php; }
}
# configuration file /etc/nginx/sites/other.conf:
server { server_name other.invalid; access_log /private/other.log; }
"""
r=m.summarize(p,fixture);assert r["exact_vhosts"]==1 and r["unresolved_includes"]==0
c={x["condition"]:x["synthetic_cases"] for x in r["conditions"]}
assert c["$ordinary"]["mcp"]=="0" and c["$sensitive"]["approve"]=="1" and c["$ordinary"]["ordinary"]=="1"
assert "/private/" not in json.dumps(r) and "other.invalid" not in json.dumps(r)
assert r["interpretation"]=="STATIC_CANDIDATES_ONLY_NOT_EFFECTIVE_ROUTE_PROOF"
print("FOCUSED_VHOST_INCLUDE_MAP_FIXTURE=PASS")
