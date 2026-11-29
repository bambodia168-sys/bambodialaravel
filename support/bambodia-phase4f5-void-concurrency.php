<?php
/** Independent native issuance races; disposable MySQL CI only. */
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

function demand(bool $ok,string $message): void {if (!$ok) throw new RuntimeException($message);}
demand(getenv('GITHUB_ACTIONS')==='true' && getenv('PHASE4F_ISOLATED')==='1'
    && getenv('APP_ENV')==='testing' && getenv('DB_CONNECTION')==='mysql'
    && getenv('DB_HOST')==='127.0.0.1' && getenv('DB_DATABASE')==='bambodia_invoice_acceptance'
    && getenv('DB_URL')==='','Disposable MySQL CI only.');
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';$app->make(Kernel::class)->bootstrap();
demand(app()->environment('testing') && config('database.default')==='mysql'
    && config('database.connections.mysql.host')==='127.0.0.1'
    && config('database.connections.mysql.database')==='bambodia_invoice_acceptance'
    && !config('database.connections.mysql.url') && config('mail.default')==='array'
    && DB::selectOne('SELECT DATABASE() AS db')->db==='bambodia_invoice_acceptance','Unsafe fixture identity.');
Http::preventStrayRequests();
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
Fixture::enableAllocator();
config(['invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.void_enabled'=>true]);

function service(): InvoiceVoidService { return app(InvoiceVoidService::class); }
function issued(): MarketplaceInvoice {
    $i=Fixture::draft();$s=app(InvoiceLifecycleService::class);
    $p=$s->preview($i->issuer,$i->public_id);$s->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);
    return $i->fresh();
}
const REASON='Synthetic void race សេវាកម្ម';
if (($argv[1]??'')==='worker') {
    $args=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    demand(is_int($args['actor']),'Invalid worker input.');
    $ready=$args['ready'];
    demand(is_string($ready) && str_starts_with($ready,sys_get_temp_dir().'/invoice-void-'),'Invalid barrier.');
    file_put_contents($ready,'ready',LOCK_EX);
    try {
        $result=service()->void(User::query()->findOrFail($args['actor']),$args['id'],REASON,$args['version'],$args['request'],true);
        echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
    } catch (HttpException $e) {echo json_encode(['ok'=>false,'status'=>$e->getStatusCode()],JSON_THROW_ON_ERROR);}
    exit;
}
demand(($argv[1]??'')==='','Invalid invocation.');
function job(MarketplaceInvoice $i): array {
    return ['actor'=>(int)$i->issuer_id,'id'=>$i->public_id,'version'=>service()->preview($i->issuer,$i->public_id,REASON)['version'],
        'request'=>(string)Str::uuid()];
}
function launch(array $jobs,callable $hold): array {
    $workers=[];$paths=[];$results=[];
    DB::beginTransaction();
    try {
        $hold();
        foreach ($jobs as $job) {
            $ready=tempnam(sys_get_temp_dir(),'invoice-void-');demand($ready!==false,'Cannot create barrier.');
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
function verify(MarketplaceInvoice $i): void {
    $number=$i->invoice_number;$i->refresh();
    demand($i->status==='void'&&$i->invoice_number===$number&&$i->revision===3,'Void state invalid.');
    foreach (['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_voids'] as $t)
        demand(DB::table($t)->where('marketplace_invoice_id',$i->id)->count()===1,'Duplicate or missing '.$t);
    demand(DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->count()===2,'Void intent missing.');
    demand(DB::table('mcp_invoice_operations')->where('resource_reference',$i->public_id)->where('tool','invoice.void')->count()===1,'Duplicate void operation.');
}
$a=issued();$b=issued();$c=issued();
$method=CommercePaymentMethod::query()->create(['name'=>'Synthetic void race bank','provider'=>'bank_transfer']);
$before=commerce();$x=job($a);$r=launch([$x,$x],lockActors([$x]));
demand($r[0]['ok']&&$r[1]['ok'],'Same request failed.');
$p=$r[0]['result'];$q=$r[1]['result'];
demand($p['replayed']!==$q['replayed']&&[...$p,'replayed'=>false]===[...$q,'replayed'=>false],'Replay mismatch.');
verify($a);echo "VOID_SAME_REQUEST=PASS\n";
$x=job($b);$y=job($b);$r=launch([$x,$y],lockActors([$x,$y]));
$wins=array_values(array_filter($r,fn($r)=>$r['ok']));$losses=array_values(array_filter($r,fn($r)=>!$r['ok']));
demand(count($wins)===1&&count($losses)===1&&$losses[0]['status']===409,'Distinct request race failed.');
verify($b);echo "VOID_DISTINCT_REQUEST=PASS\n";
demand($before===commerce(),'Protected commerce records changed.');
$x=job($c);
$r=launch([$x],function()use($c,$method):void {
    $o=$c->order()->lockForUpdate()->firstOrFail();
    $o->payments()->create(['number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,'provider'=>'bank_transfer',
        'method_name'=>$method->name,'status'=>'paid','live_mode'=>true,'settlement_reference'=>'SYNTHETIC-VOID-'.(string)Str::uuid()]);
    $o->update(['status'=>'completed','receipt_number'=>(string)Str::uuid(),'completed_at'=>now()]);
});
demand(!$r[0]['ok']&&$r[0]['status']===409,'Paid source permitted void.');
demand($c->fresh()->status==='issued'&&$c->fresh()->invoice_number===$c->invoice_number,'Paid invoice changed.');
demand(DB::table('marketplace_invoice_voids')->where('marketplace_invoice_id',$c->id)->count()===0,'Unexpected void.');
demand($c->order()->firstOrFail()->status==='completed'&&$c->order()->firstOrFail()->payments()->count()===1,'Payment overwritten.');
demand(AuditEvent::query()->where('event','invoice.void')->count()===2,'Void audit mismatch.');
echo "VOID_PAID_SOURCE_RACE=PASS\nVOID_PROTECTED_COMMERCE=PASS\n";
