#!/usr/bin/env python3
"""Derive a single nontransactional test class from the exact accepted harness."""
import hashlib,sys
from pathlib import Path
def blob(data):return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()
if len(sys.argv)!=3:raise SystemExit("usage: accepted-harness new-output")
a,b=map(Path,sys.argv[1:])
data=a.read_bytes()
if blob(data)!="23354ffe46971819cf442d2bf977fe0ebeab7465":raise SystemExit("Accepted harness drift")
pairs=[
(b"final class BambodiaPhase4F7AIsolatedOAuthTest extends TestCase\n{",b"require_once __DIR__.'/BambodiaPhase4F8AHttpConcurrency.php';\n\nfinal class BambodiaPhase4F8AIsolatedOAuthTest extends TestCase\n{\n    use BambodiaPhase4F8AHttpConcurrency;"),
(b"bambodia-phase4f7a-runtime",b"bambodia-phase4f8a-runtime"),
(b"        $this->refreshFixtureDatabase();",b"""        if(getenv('QA_PHASE4F8A_HTTP')!=='1'||getenv('QA_PHASE4F7A_DB')!=='mysql'||getenv('QA_PHASE4_MODE')!=='candidate')
            throw new \\RuntimeException('Refuse non-HTTP QA fixture.');
        $this->artisan('migrate:fresh',['--force'=>true])->assertSuccessful();
        if (DB::transactionLevel()!==0) throw new \\RuntimeException('Unexpected fixture transaction.');""")]
for old,new in pairs:
    count=data.count(old)
    if count!=(2 if old==b"bambodia-phase4f7a-runtime" else 1):raise SystemExit("Unexpected generation anchor")
    data=data.replace(old,new)
with b.open("xb") as out:out.write(data)
print("PHASE4F8A_DERIVED_HARNESS=PASS")
