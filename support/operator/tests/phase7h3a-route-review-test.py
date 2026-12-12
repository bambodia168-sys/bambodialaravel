import pathlib,importlib.util
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a-route-review.py");r=load("phase7h3-log-review.py");c=load("phase7h3a-native-remediation-check.py")
raw=b"""# configuration file /etc/nginx/nginx.conf:
error_log /private/error crit;
http {
 log_format bambodia_smm_safe '$request_method $status';
 server {
  server_name bambodia.com;
  access_log /private/normal combined if=$bambodia_smm_log_normal;
  access_log /private/safe bambodia_smm_safe if=$bambodia_smm_log_safe;
  location = /mcp { rewrite ^ /index.php last; }
  location / { try_files $uri /index.php; }
  location ~ \\.php$ { access_log off; }
 }
}
"""
d=m.route_inventory(r,c,raw)
assert d["server_count"]==1 and d["safe_format_risks"]==[]
assert d["scopes"][1]["selector"]["matches"]==["MCP"] and len(d["scopes"][1]["access"])==2
assert d["scopes"][1]["routing"][0]["index_target"]
assert d["scopes"][-1]["access"]==[{"off":True}] and d["scopes"][-1]["error_levels"]==["crit"]
assert m.selector(["location","~","(?unsupported)"])["unknown"]
assert "/private/" not in str(d)
print("ROUTE_SCOPE_INHERITANCE_INTERNAL_REWRITE_AND_REDACTION=PASS")
