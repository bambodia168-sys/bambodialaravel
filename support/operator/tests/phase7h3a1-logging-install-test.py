import pathlib,importlib.util,tempfile,os,types,hashlib
root=pathlib.Path(__file__).resolve().parents[3]
def load(name):
    p=root/"support/operator"/name;s=importlib.util.spec_from_file_location(name,p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
m=load("phase7h3a1-logging-install.py");r=load("phase7h3-log-review.py")
with tempfile.TemporaryDirectory() as td:
    p=pathlib.Path(td)
    raw=("# configuration file /etc/nginx/nginx.conf:\nhttp {\n"
      " log_format bambodia_smm_safe '$time_iso8601 $status $request_time $body_bytes_sent';\n"
      " server { server_name bambodia.com www.bambodia.com;\n"
      " access_log "+str(p/"site")+" site_total if=$bambodia_smm_log_normal;\n"
      " access_log "+str(p/"normal")+" combined if=$bambodia_smm_log_normal;\n"
      " access_log "+str(p/"safe")+" bambodia_smm_safe if=$bambodia_smm_log_safe;\n"
      " error_log "+str(p/"error")+" error;\n }\n}\n").encode()
    (p/"site").touch()  # production monitor preflight expects an existing destination
    logs,names,pattern,monitor=m.public_logs(r,raw,p)
    assert len(logs)==4 and names=={"bambodia.com","www.bambodia.com"}
    logs["gateway_error"]=p/"gateway"
    for path in logs.values():path.write_bytes(b"historical-marker must never be read\n")
    before=m.snapshot(logs)
    with logs["bambodia_smm_safe"].open("ab") as f:f.write(b"2026-12-12T14:00:00+00:00 401 0.001 42\n")
    d=m.delta(logs,before)
    assert not any(b"historical-marker" in x for x in d.values())
    counts=m.match_counts(d,"127.77.2.3","synthetic-marker")
    stamp=m.datetime.fromisoformat("2026-12-12T14:00:00+00:00").timestamp()
    response={"status":401,"body_bytes":42,"started":stamp,"ended":stamp+.1,"elapsed":.1}
    matches=m.tuple_count(d["bambodia_smm_safe"],pattern,response)
    assert matches==1 and m.verdict(counts,True,matches)=="PASS"
    assert m.verdict(counts,True,2)=="AMBIGUOUS_SAFE_RESPONSE_TUPLE"
    assert m.tuple_count(d["bambodia_smm_safe"],pattern,{**response,"body_bytes":43})==0
    d["combined"]=b"127.77.2.3 GET /mcp?fixture=synthetic-marker"
    assert m.verdict(m.match_counts(d,"127.77.2.3","synthetic-marker"),True,1)=="SENSITIVE_NORMAL_OR_MARKER"
    d={k:b"" for k in logs};d["combined"]=d["site_total"]=b"synthetic-marker"
    assert m.verdict(m.match_counts(d,"127.77.2.3","synthetic-marker"),False,0)=="PASS"
    d["gateway_error"]=b"synthetic-marker"
    assert m.verdict(m.match_counts(d,"127.77.2.3","synthetic-marker"),False,0)=="ERROR_LOG_CORRELATION"
    logs["combined"].unlink();logs["combined"].write_bytes(b"new inode")
    try:m.delta(logs,before)
    except SystemExit:pass
    else:raise AssertionError("rotation not rejected")
    print("BOUNDED_LOG_DELTA_CORRELATION_AND_ROTATION=PASS")
    # Local monitor socket is not intercepted; the common gate is verified separately.
    import socket
    with socket.socket(socket.AF_UNIX,socket.SOCK_DGRAM) as receiver:
        sockpath=p/"monitor.sock";receiver.bind(str(sockpath))
        sysraw=raw.replace(str(p/"site").encode(),("syslog:server=unix:"+str(sockpath)+",nohostname,tag=site_total").encode())
        paths,_,_,monitor=m.public_logs(r,sysraw,p)
        assert "site_total" not in paths and monitor["mode"]=="LOCAL_UNIX_SYSLOG_SHARED_GATE" and monitor["direct_sink_inspection"] is False
        m.monitor_guard(monitor)
        ordinary={k:{"ip_lines":1,"marker_lines":1} if k=="combined" else {"ip_lines":0,"marker_lines":0} for k in paths}
        assert m.verdict(ordinary,False,0)=="PASS"
        try:m.public_logs(r,sysraw.replace(b"site_total if=$bambodia_smm_log_normal",b"site_total if=$bambodia_smm_log_safe"),p)
        except SystemExit:pass
        else:raise AssertionError("different monitor gate accepted")
    try:m.safe_pattern(["log_format","bambodia_smm_safe","$time_iso8601 $status $request_time $body_bytes_sent $remote_addr"])
    except SystemExit:pass
    else:raise AssertionError("identifying variable accepted")
    assert m.tuple_count(b"2026-12-12T14:00:00+00:00 401 0.001 42\n"*2,pattern,response)==2
    print("ANONYMOUS_RESPONSE_TUPLE_AND_SHARED_MONITOR_GATE=PASS")
    target=p/"map.conf";target.write_bytes(b"original");meta=m.metadata(target.stat())
    def read(path):return path.read_bytes(),path.stat()
    def atomic(path,data,uid,gid,mode,replace):
        tmp=path.with_suffix(".tmp");tmp.write_bytes(data);os.chmod(tmp,mode);os.replace(tmp,path)
    dep=types.SimpleNamespace(read=read,atomic=atomic)
    calls=[]
    def validate(on):assert target.read_bytes()==(b"candidate" if on else b"original");calls.append(("validate",on))
    def reload():calls.append(("reload",target.read_bytes()))
    def journal(s):calls.append(("journal",s))
    assert m.transact(dep,target,b"original",b"candidate",meta,validate,reload,lambda:42,journal)==42
    assert target.read_bytes()==b"candidate"
    target.write_bytes(b"original");calls.clear()
    def fail():raise SystemExit("STOP=FIXTURE_FAILURE")
    try:m.transact(dep,target,b"original",b"candidate",meta,validate,reload,fail,journal)
    except SystemExit as e:assert str(e)=="STOP=INSTALLATION_REVERTED"
    else:raise AssertionError("acceptance failure not rolled back")
    assert target.read_bytes()==b"original" and ("reload",b"original") in calls
    target.write_bytes(b"original");calls.clear()
    def bad_validate(on):
        if on:raise SystemExit("STOP=FIXTURE_SYNTAX")
        validate(on)
    try:m.transact(dep,target,b"original",b"candidate",meta,bad_validate,reload,lambda:42,journal)
    except SystemExit as e:assert str(e)=="STOP=INSTALLATION_REVERTED"
    assert target.read_bytes()==b"original" and not any(x[0]=="reload" for x in calls)
    target.write_bytes(b"original")
    def drift():target.write_bytes(b"third party");raise SystemExit("STOP=FIXTURE_DRIFT")
    try:m.transact(dep,target,b"original",b"candidate",meta,validate,reload,drift,journal)
    except SystemExit as e:assert str(e)=="STOP=ROLLBACK_REQUIRES_OPERATOR"
    assert target.read_bytes()==b"third party"
    print("ATOMIC_INSTALL_PRE_RELOAD_POST_RELOAD_AND_DRIFT_ROLLBACK=PASS")
