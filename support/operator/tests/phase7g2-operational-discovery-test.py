#!/usr/bin/env python3
"""Execute the exact production probe's collection block against isolated PHP fixtures."""
import ast,json,pathlib,subprocess
root=pathlib.Path(__file__).resolve().parents[3]
tree=ast.parse((root/"support/operator/phase7g2-registry-inventory.py").read_text())
node=next(n for n in tree.body if isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=="PHP_CHECK" for t in n.targets))
php=ast.literal_eval(node.value)
block=php.split("// BEGIN_OPERATIONAL_DISCOVERY",1)[1].split("\n",1)[1].split("// END_OPERATIONAL_DISCOVERY",1)[0]
fixture=r'''
namespace App\Models {
    class User {
        public static function query(){return new self;}
        public function where(...$args){return $this;}
        public function lazyById($n){
            foreach(json_decode(getenv('FIXTURE_COUNTS'),true,512,JSON_THROW_ON_ERROR) as $row)
                yield (object)['counts'=>$row];
        }
    }
}
namespace App\Support\Mcp {
    class OperationalReviewQueueTools {public static function definitions($a,$r){return array_fill(0,$a->counts[0],'review');}}
    class OperationalSupportTools {public static function definitions($a,$r){return array_fill(0,$a->counts[1],'support');}}
    class OperationalInvoicePdfStatusTools {public static function definitions($a,$r){return array_fill(0,$a->counts[2],'pdf');}}
    class OperationalContractTools {public static function definitions($a,$r){return array_fill(0,$a->counts[3],'contract');}}
}
namespace {
    $base=array_fill(0,(int)getenv('FIXTURE_BASE_COUNT'),'base');
'''
tail=r'''
    echo json_encode(['extra'=>$extra,'actors'=>$eligibleCount,'counts'=>$bestAdapterCounts],JSON_THROW_ON_ERROR);
}
'''
def run(rows,base=51):
    import os
    p=subprocess.run(["php","-r",fixture+block+tail],env={**os.environ,"FIXTURE_COUNTS":json.dumps(rows),"FIXTURE_BASE_COUNT":str(base)},capture_output=True,text=True,check=False)
    assert not p.stderr,p.stderr
    return p.returncode,json.loads(p.stdout)
expected=['review','review','support','support','pdf','contract']
rc,d=run([[2,2,1,1]])
assert rc==0 and d=={'extra':expected,'actors':1,'counts':[2,2,1,1]},(rc,d)
rc,d=run([[0,1,0,0],[2,2,1,1]])
assert rc==0 and d=={'extra':expected,'actors':2,'counts':[2,2,1,1]},(rc,d)
rc,d=run([[2,0,1,1]])
assert rc==47 and d['registry_count_diagnostic']=={'base_count':51,'extra_count':0,'eligible_actors_examined':1,'best_candidate_count':4,'adapter_counts':[2,0,1,1]},(rc,d)
rc,d=run([])
assert rc==47 and d['registry_count_diagnostic']=={'base_count':51,'extra_count':0,'eligible_actors_examined':0,'best_candidate_count':0,'adapter_counts':[]},(rc,d)
rc,d=run([[2,2,1,1]],50)
assert rc==47 and d['registry_count_diagnostic']=={'base_count':50,'extra_count':6,'eligible_actors_examined':1,'best_candidate_count':6,'adapter_counts':[2,2,1,1]},(rc,d)
print("OPERATIONAL_DISCOVERY_REGRESSION=5/5_PASS")
