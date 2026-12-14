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

fixture2=r"""# configuration file /etc/nginx/nginx.conf:
http {
  log_format example "$remote_addr" '\t${request_method} ${uri}';
  map $request_uri $sensitive {
    default 0;
    "~^/mcp(?:/|\?|$)" 1;
    "~^/dashboard/social-media/mcp-approval(?:/|\?|$)" 1;
  }
  include /etc/nginx/sites/*.conf;
}
# configuration file /etc/nginx/sites/bambodia.conf:
server {
  server_name bambodia.com;
  set $example ${host}/test;
  set $quoted "{";
  set $escaped \};
  location ~ "^/asset/[0-9]{3}$" { return 404; }
  access_log /private/safe.log bambodia_smm_safe if=$sensitive;
  location / { try_files $uri /index.php; }
}
"""
files=m.parse(p,fixture2)
nodes=list(m.all_nodes(files["/etc/nginx/sites/bambodia.conf"]))
assert any(n["args"]==["set","$example","${host}/test"] for n in nodes)
assert any(n["args"]==["set","$quoted","{"] for n in nodes)
assert any(n["args"]==["set","$escaped",r"\}"] for n in nodes)
assert any(n["args"]==["location","~","^/asset/[0-9]{3}$"] for n in nodes)
assert m.summarize(p,fixture2)["exact_vhosts"]==1
print("NGINX_VARIABLE_QUOTED_AND_ESCAPED_BRACES=PASS")
import contextlib,io
for source,reason in [("http {\n","UNCLOSED_BLOCK"),("}\n","UNEXPECTED_CLOSE"),("http { set $x 1 }\n","UNTERMINATED_DIRECTIVE"),('set $x "secret-placeholder','UNTERMINATED_QUOTE')]:
    out=io.StringIO()
    try:
        with contextlib.redirect_stdout(out):m.parse(p,"# configuration file /private/example.conf:\n"+source)
    except SystemExit as e:assert str(e)=="STOP=NGINX_BLOCK_PARSE_REVIEW"
    else:raise AssertionError("malformed source accepted")
    assert "REASON="+reason in out.getvalue() and "secret-placeholder" not in out.getvalue() and "/private/" not in out.getvalue()
print("NGINX_PARSE_DIAGNOSTIC_REDACTION=4/4_PASS")

# Reproduce the production failure: an embedded Lua block nested in a rewrite if,
# with statements lacking semicolons, nested tables, strings and comments.
fixture3=r"""# configuration file /etc/nginx/nginx.conf:
http {
  server {
    server_name bambodia.com;
    if ($request_uri ~ /mcp) {
      set_by_lua_block $decision {
        local table = { x = {1, 2}, y = "}" }
        local literal = [==[ } { " secret-placeholder ]==]
        -- } { end
        --[=[ { } arbitrary comment ]=]
        local escaped = 'it\'s {ok}'
        if table then
          ngx.log(ngx.WARN, "secret-placeholder")
          return ngx.var.request_uri
        end
        return "0"
      }
    }
    location / { try_files $uri /index.php; }
    access_log /private/safe.log safe;
    access_by_lua_file /private/handler.lua;
  }
}
"""
r=m.summarize(p,fixture3)
assert r["exact_vhosts"]==1
assert len(r["embedded_lua_inventory"])==1
ind=r["embedded_lua_inventory"][0]["indicators"]
assert ind["logging_indicator"] and ind["header_or_variable_indicator"] and ind["review"]=="REQUIRED"
assert any(x["kind"]=="EMBEDDED_LUA_REVIEW" for x in r["directives"])
assert any(x["kind"]=="SCRIPT_DIRECTIVE_REVIEW" for x in r["directives"])
assert any(x["kind"]=="access_log" for x in r["directives"])
assert "secret-placeholder" not in json.dumps(r) and "/private/" not in json.dumps(r)
assert r["interpretation"]=="STATIC_CANDIDATES_ONLY_NOT_EFFECTIVE_ROUTE_PROOF"
print("NGINX_EMBEDDED_LUA_BLOCK_AND_REVIEW=PASS")
for body,reason in [
    ('local x = "secret-placeholder','LUA_UNTERMINATED_STRING'),
    ('local x = [=[secret-placeholder','LUA_UNTERMINATED_LONG_STRING'),
    ('--[=[secret-placeholder','LUA_UNTERMINATED_LONG_COMMENT'),
    ('local x = {1,2}','LUA_UNCLOSED_BLOCK')]:
    out=io.StringIO()
    try:
        with contextlib.redirect_stdout(out):
            m.parse(p,"# configuration file /private/example.conf:\naccess_by_lua_block {\n"+body)
    except SystemExit as e:assert str(e)=="STOP=NGINX_BLOCK_PARSE_REVIEW"
    else:raise AssertionError("malformed Lua block accepted")
    assert "REASON="+reason in out.getvalue() and "secret-placeholder" not in out.getvalue() and "/private/" not in out.getvalue()
print("NGINX_LUA_FAIL_CLOSED_REDACTION=4/4_PASS")
