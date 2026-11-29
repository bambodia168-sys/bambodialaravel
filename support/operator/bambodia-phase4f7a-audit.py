#!/usr/bin/env python3
"""Exact additive audit overlay for the approved Phase 4E live and tracked sources."""
import hashlib,re,sys
from pathlib import Path
BASE="4812c5d412c4711e37237d4e2f83bf0daf98657a"
LIVE="39b2103391358fcb8bf03af677beb08840fb3cab"
CANDIDATE="222c062af9d8b3860d6abf3e321fcc563b6ede20"
LEGACY=set("job.owner.archived job.owner.deleted job.owner.draft job.review.archived job.review.deleted license.definition.archived license.definition.deleted listing.review.archived listing.review.deleted mcp.draft.created mcp.draft.deleted mcp.draft.updated mcp.media.attached mcp.media.detached".split())
NEW=("invoice.issue","invoice.void","mcp.invoice.issue","mcp.invoice.void","invoice.delivery.requested","invoice.delivery.accepted")
def require(ok,msg):
    if not ok: raise ValueError(msg)
def blob(data): return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
def inspect(data):
    ms=list(re.finditer(rb"public const EVENTS\s*=\s*\[(.*?)\];",data,re.S))
    require(len(ms)==1,"Unique allowlist required")
    m=ms[0];p=rb"\s*'([a-zA-Z0-9_.-]+)'\s*,"
    events=[e.decode() for e in re.findall(p,m.group(1))]
    require(len(events)==len(set(events)) and not re.sub(p,b"",m.group(1)).strip(),"Unexpected allowlist")
    return events,data[:m.start(1)]+data[m.end(1):],m
def append(data,events):
    _,_,m=inspect(data);pos=m.start(1)+re.search(rb"\n[ \t]*$",m.group(1)).start()
    ins=b"".join(b"\n        '"+e.encode()+b"'," for e in events)
    return data[:pos]+ins+data[pos:]
def merge(base,live,candidate):
    b,bc,_=inspect(base);l,lc,_=inspect(live);c,cc,_=inspect(candidate)
    require(bc==lc==cc,"Non-allowlist drift")
    require(len(b)==251 and len(l)==265 and len(c)==257,"Event count")
    require(set(l)==set(b)|LEGACY and set(c)==set(b)|set(NEW),"Unexpected event set")
    require([e for e in l if e in b]==b and [e for e in c if e in b]==b,"Base event order changed")
    out=append(live,NEW);o,oc,_=inspect(out)
    require(o==l+list(NEW) and oc==lc,"Nonadditive merge")
    return out
def main():
    if len(sys.argv)==3 and sys.argv[1]=="--self-test":
        c=Path(sys.argv[2]).read_bytes();require(blob(c)==CANDIDATE,"Candidate drift")
        b=c
        for e in NEW:
            line=b"        '"+e.encode()+b"',\n";require(b.count(line)==1,"Unexpected event line");b=b.replace(line,b"",1)
        require(blob(b)==BASE,"Base reconstruction failed")
        l=append(b,sorted(LEGACY));require(len(inspect(merge(b,l,c))[0])==271,"Count")
        for bad in (l+b"\n",append(l,["unexpected.event"]),l.replace(b"'mcp.draft.created',",b"")):
            try: merge(b,bad,c)
            except ValueError: continue
            raise AssertionError("Accepted drift")
        print("PHASE4F7A_AUDIT_OVERLAY_SELFTEST=PASS");return
    require(len(sys.argv)==5,"Usage: base live candidate new-output")
    paths=list(map(Path,sys.argv[1:]));require(all(p.is_file() and not p.is_symlink() for p in paths[:3]),"Invalid source")
    b,l,c=[p.read_bytes() for p in paths[:3]];require([blob(x) for x in (b,l,c)]==[BASE,LIVE,CANDIDATE],"Exact fingerprints required")
    out=merge(b,l,c)
    with paths[3].open("xb") as f:f.write(out)
    print("AUDIT_LIVE_EVENTS_PRESERVED=265\nAUDIT_LIFECYCLE_EVENTS_ADDED=6\nAUDIT_ADDITIVE_OVERLAY=PASS")
if __name__=="__main__":main()
