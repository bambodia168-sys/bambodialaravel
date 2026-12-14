#!/usr/bin/env python3
"""Exercise exact guard/check with real Laravel installed without dev dependencies."""
import ast,pathlib,subprocess,os
root=pathlib.Path(__file__).resolve().parents[3]
tree=ast.parse((root/"support/operator/phase7g2-registry-inventory.py").read_text())
node=next(n for n in tree.body if isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=="PHP_CHECK" for t in n.targets))
php=ast.literal_eval(node.value)
def section(name):
    return php.split("// BEGIN_"+name+"\n",1)[1].split("// END_"+name,1)[0]
guard=section("HTTP_GUARD")
check=section("HTTP_CHECK")
setup=r'''
require 'vendor/autoload.php';
if(class_exists(\PHPUnit\Framework\Assert::class))exit(70);
$container=new \Illuminate\Container\Container;
\Illuminate\Container\Container::setInstance($container);
\Illuminate\Support\Facades\Facade::setFacadeApplication($container);
\Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory);
$httpAttempts=0;
'''
def run(code,expected):
    p=subprocess.run(["php","-r",setup+code],cwd=root,capture_output=True,text=True,check=False,timeout=15)
    assert p.returncode==expected,(p.returncode,p.stdout,p.stderr)
    assert not p.stderr,p.stderr
run(guard+check+'echo "OK";',0)
run(guard+r'''
try{\Illuminate\Support\Facades\Http::get('https://fixture.invalid/no-network');}
catch(\RuntimeException $e){}
if($httpAttempts!==1)exit(71);
'''+check+'exit(72);',48)
# Even if a local test fake returns a response, a recorded request fails the check.
run(r'''
\Illuminate\Support\Facades\Http::fake(['https://fixture.invalid/*'=>\Illuminate\Support\Facades\Http::response('fixture',200)]);
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::get('https://fixture.invalid/recorded');
'''+check+'exit(72);',48)
print("HTTP_PRODUCTION_NO_DEV_REGRESSION=3/3_PASS")
