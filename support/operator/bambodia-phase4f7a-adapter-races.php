<?php
/** Independent lifecycle adapter races; private isolated MySQL socket only. */
declare(strict_types=1);

use App\Models\{AuditEvent,CommercePaymentMethod,MarketplaceInvoice,User};
use App\Policies\MarketplaceInvoicePolicy;
use App\Support\Invoices\{InvoiceLifecycleService,InvoiceVoidService};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\Support\InvoiceLifecycleFixture as Fixture;

function demand(bool $ok,string $message): void {if (!$ok) {fwrite(STDERR,$message.PHP_EOL);exit(1);}}
demand(getenv('QA_PHASE4F7A_ISOLATED')==='1' && getenv('QA_PHASE4F7A_DB')==='mysql'
    && getenv('APP_ENV')==='testing' && getenv('DB_CONNECTION')==='mysql'
    && getenv('DB_HOST')==='localhost' && preg_match('#^/var/tmp/bambodia-phase4f7a-runtime\.[A-Za-z0-9]+/mysql/mysql\.sock$#D',(string)getenv('DB_SOCKET'))===1 && getenv('DB_DATABASE')==='bambodia_invoice_oauthqa'
    && getenv('DB_URL')==='','Disposable MySQL CI only.');
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';$app->make(Kernel::class)->bootstrap();
demand(app()->environment('testing') && config('database.default')==='mysql'
    && config('database.connections.mysql.host')==='localhost' && config('database.connections.mysql.unix_socket')===getenv('DB_SOCKET')
    && config('database.connections.mysql.database')==='bambodia_invoice_oauthqa'
    && !config('database.connections.mysql.url') && config('mail.default')==='array'
    && DB::selectOne('SELECT DATABASE() AS db')->db==='bambodia_invoice_oauthqa','Unsafe fixture identity.');
Http::preventStrayRequests();
if(($argv[1]??'')===''){
    $code=$app->make(Kernel::class)->call('migrate:fresh',['--force'=>true]);
    demand($code===0,'Disposable migration failed.');
}
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
Fixture::enableAllocator();
config(['invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.void_enabled'=>true,'invoice_lifecycle.mcp_read_enabled'=>true,'invoice_lifecycle.mcp_write_enabled'=>true,'mcp.production_writes_enabled'=>true]);

function service(): \App\Support\Mcp\InvoiceLifecycleTools {return app(\App\Support\Mcp\InvoiceLifecycleTools::class);}
function draft():MarketplaceInvoice{
    $i=Fixture::draft();$i->issuer->update(['role'=>'super_admin']);return $i->fresh();
}
const REASON='Synthetic MCP void race សេវាកម្ម';
if(($argv[1]??'')==='worker'){
    $a=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    demand(is_int($a['actor'])&&in_array($a['action'],['issue','void'],true),'Invalid input.');
    demand(is_string($a['ready'])&&str_starts_with($a['ready'],sys_get_temp_dir().'/invoice-mcp-'),'Invalid barrier.');
    file_put_contents($a['ready'],'ready',LOCK_EX);
    $args=['invoice_id'=>$a['id'],'expected_version'=>$a['version'],'request_id'=>$a['request'],'confirm'=>true];
    if($a['action']==='void')$args['reason']=REASON;
    try{$r=service()->call('bambodia_invoice_'.$a['action'],$args,User::query()->findOrFail($a['actor']),true,true);
        echo json_encode(['ok'=>true,'result'=>$r],JSON_THROW_ON_ERROR);}
    catch(\Illuminate\Validation\ValidationException $e){echo json_encode(['ok'=>false,'field'=>array_key_first($e->errors())],JSON_THROW_ON_ERROR);}
    exit;
}
demand(($argv[1]??'')==='','Invalid invocation.');
function job(MarketplaceInvoice $i,string $action):array{
    $p=service()->call($action==='issue'?'bambodia_invoice_issue_preview':'bambodia_invoice_document_get',
        ['invoice_id'=>$i->public_id,...($action==='void'?['void_reason'=>REASON]:[])],$i->issuer,true,false);
    return ['actor'=>(int)$i->issuer_id,'id'=>$i->public_id,'version'=>$p[$action==='issue'?'expected_version':'void_expected_version'],
        'request'=>(string)Str::uuid(),'action'=>$action];
}
function launch(array $jobs,callable $hold): array {
    $workers=[];$paths=[];$results=[];
    DB::beginTransaction();
    try {
        $hold();
        foreach ($jobs as $job) {
            $ready=tempnam(sys_get_temp_dir(),'invoice-mcp-');demand($ready!==false,'Cannot create barrier.');
            unlink($ready);$paths[]=$ready;
            $process=new Process([PHP_BINARY,__FILE__,'worker'],dirname(__DIR__));
            $process->setTimeout(45);
            $process->setInput(json_encode([...$job,'ready'=>$ready],JSON_THROW_ON_ERROR));
            $process->start();$workers[]=$process;
        }
        $deadline=microtime(true)+10;
        do {
            $all=true;foreach ($paths as $p) if (!is_file($p)) {$all=false;break;}
            if ($all) break;usleep(20000);
        } while (microtime(true)<$deadline);
        demand($all,'Independent worker barrier timed out.');
        usleep(300000);foreach ($workers as $p) demand($p->isRunning(),'Worker bypassed row lock.');
        DB::commit();
        foreach ($workers as $p) {
            $p->wait();demand($p->isSuccessful(),'Worker failed: '.$p->getErrorOutput());
            $results[]=json_decode($p->getOutput(),true,512,JSON_THROW_ON_ERROR);
        }
        return $results;
    } finally {
        if (DB::transactionLevel()>0) DB::rollBack();
        foreach ($workers as $p) if ($p->isRunning()) $p->stop(1);
        foreach ($paths as $p) if (is_file($p)) unlink($p);
    }
}
function commerce(): array {
    return array_diff_key(Fixture::protectedRecords(),array_flip(['marketplace_invoices','mcp_invoice_operations','audit_events']));
}
function lockActors(array $jobs): Closure {
    return fn()=>User::query()->whereIn('id',array_unique(array_column($jobs,'actor')))->orderBy('id')->lockForUpdate()->get();
}
function verify(MarketplaceInvoice $i,string $action):void{
    $i->refresh();demand($i->status===($action==='issue'?'issued':'void')&&preg_match('/^inv-[1-9][0-9]{9}$/D',$i->invoice_number)===1,'State invalid.');
    foreach(['marketplace_invoice_number_reservations','marketplace_invoice_snapshots'] as $table)
        demand(DB::table($table)->where('marketplace_invoice_id',$i->id)->count()===1,'Invalid immutable history.');
    demand(DB::table('mcp_invoice_operations')->where('resource_reference',$i->public_id)->where('tool','invoice.'.$action)->count()===1,'Duplicate operation.');
    demand(AuditEvent::query()->where('actor_id',$i->issuer_id)->where('event','mcp.invoice.'.$action)->count()===1,'Duplicate or missing MCP audit.');
}
$a=draft();$b=draft();$before=commerce();
foreach(['issue','void'] as $action){
    $x=job($a,$action);$r=launch([$x,$x],lockActors([$x]));
    demand($r[0]['ok']&&$r[1]['ok'],'Same request failed.');
    $p=$r[0]['result'];$q=$r[1]['result'];
    demand($p['replayed']!==$q['replayed']&&[...$p,'replayed'=>false]===[...$q,'replayed'=>false],'Replay mismatch.');
    verify($a,$action);echo 'MCP_'.strtoupper($action)."_SAME_REQUEST=PASS\n";
    $x=job($b,$action);$y=job($b,$action);$r=launch([$x,$y],lockActors([$x,$y]));
    $wins=array_values(array_filter($r,fn($r)=>$r['ok']));$losses=array_values(array_filter($r,fn($r)=>!$r['ok']));
    demand(count($wins)===1&&count($losses)===1&&$losses[0]['field']==='conflict','Distinct request race failed.');
    verify($b,$action);echo 'MCP_'.strtoupper($action)."_DISTINCT_REQUEST=PASS\n";
}
demand($before===commerce(),'Protected commerce changed.');
echo "MCP_LIFECYCLE_PROTECTED_COMMERCE=PASS\n";
