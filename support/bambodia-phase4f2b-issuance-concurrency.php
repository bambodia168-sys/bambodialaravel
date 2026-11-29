<?php
/** Independent native issuance races; disposable MySQL CI only. */
declare(strict_types=1);

use App\Models\{AuditEvent,CommercePaymentMethod,MarketplaceInvoice,User};
use App\Policies\MarketplaceInvoicePolicy;
use App\Support\Invoices\{InvoiceLifecycleService,InvoiceNumberAllocator};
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
config(['invoice_lifecycle.billing_identity_approved'=>true]);

function service(?string $fallback=null): InvoiceLifecycleService {
    if ($fallback===null) return app(InvoiceLifecycleService::class);
    $allocator=new class($fallback) extends InvoiceNumberAllocator {
        private int $calls=0;
        public function __construct(private string $fallback) {}
        protected function candidate(): string {return $this->calls++===0?'inv-1234567890':$this->fallback;}
    };
    return new InvoiceLifecycleService(app(MarketplaceInvoicePolicy::class),$allocator);
}
if (($argv[1]??'')==='worker') {
    $args=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    demand(is_int($args['actor']) && ($args['fallback']===null || in_array($args['fallback'],['inv-2345678901','inv-3456789012'],true)),'Invalid worker input.');
    $ready=$args['ready'];
    demand(is_string($ready) && str_starts_with($ready,sys_get_temp_dir().'/invoice-issue-'),'Invalid barrier.');
    file_put_contents($ready,'ready',LOCK_EX);
    try {
        $result=service($args['fallback'])->issue(User::query()->findOrFail($args['actor']),$args['id'],$args['version'],$args['request'],true);
        echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR);
    } catch (HttpException $e) {
        echo json_encode(['ok'=>false,'status'=>$e->getStatusCode()],JSON_THROW_ON_ERROR);
    }
    exit;
}
demand(($argv[1]??'')==='','Invalid invocation.');
function job(MarketplaceInvoice $i,?string $fallback=null): array {
    return ['actor'=>(int)$i->issuer_id,'id'=>$i->public_id,'version'=>service()->preview($i->issuer,$i->public_id)['version'],
        'request'=>(string)Str::uuid(),'fallback'=>$fallback];
}
function launch(array $jobs,callable $hold): array {
    $workers=[];$paths=[];$results=[];
    DB::beginTransaction();
    try {
        $hold();
        foreach ($jobs as $job) {
            $ready=tempnam(sys_get_temp_dir(),'invoice-issue-');demand($ready!==false,'Cannot create barrier.');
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
    $i->refresh();
    demand($i->status==='issued' && preg_match('/^inv-[1-9][0-9]{9}$/D',$i->invoice_number)===1,'Issue state invalid.');
    demand(DB::table('marketplace_invoice_number_reservations')->where('marketplace_invoice_id',$i->id)->where('invoice_number',$i->invoice_number)->count()===1,'Reservation missing.');
    foreach (['marketplace_invoice_snapshots','marketplace_invoice_outbox'] as $t)
        demand(DB::table($t)->where('marketplace_invoice_id',$i->id)->count()===1,'Duplicate or missing '.$t);
    demand(DB::table('mcp_invoice_operations')->where('resource_reference',$i->public_id)->where('tool','invoice.issue')->count()===1,'Duplicate issue operation.');
}
$a=Fixture::draft();$b=Fixture::draft();$c=Fixture::draft();$d=Fixture::draft();$e=Fixture::draft();
$method=CommercePaymentMethod::query()->create(['name'=>'Synthetic issuance race bank','provider'=>'bank_transfer']);
$before=commerce();
$x=job($a);$results=launch([$x,$x],lockActors([$x]));
demand($results[0]['ok']&&$results[1]['ok'],'Same request failed.');
$p=$results[0]['result'];$q=$results[1]['result'];
demand($p['replayed']!==$q['replayed']&&[...$p,'replayed'=>false]===[...$q,'replayed'=>false],'Replay mismatch.');
verify($a);
echo "ISSUE_SAME_REQUEST=PASS\n";
$x=job($b);$y=job($b);$results=launch([$x,$y],lockActors([$x,$y]));
$wins=array_values(array_filter($results,fn($r)=>$r['ok']));$losses=array_values(array_filter($results,fn($r)=>!$r['ok']));
demand(count($wins)===1&&count($losses)===1&&$losses[0]['status']===409,'Distinct request race failed.');
verify($b);
echo "ISSUE_DISTINCT_REQUEST=PASS\n";
$x=job($c,'inv-2345678901');$y=job($d,'inv-3456789012');$results=launch([$x,$y],lockActors([$x,$y]));
demand($results[0]['ok']&&$results[1]['ok'],'Forced collision failed.');
$numbers=array_map(fn($r)=>$r['result']['invoice_number'],$results);
demand($numbers[0]!==$numbers[1]&&in_array('inv-1234567890',$numbers,true),'Collision not exercised.');
verify($c);verify($d);
echo "ISSUE_RANDOM_COLLISION=PASS\n";
demand($before===commerce(),'Protected commerce records changed.');
$x=job($e);
$results=launch([$x],function()use($e,$method): void {
    $o=$e->order()->lockForUpdate()->firstOrFail();
    $o->payments()->create(['number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,'provider'=>'bank_transfer',
        'method_name'=>$method->name,'status'=>'paid','live_mode'=>true,'settlement_reference'=>'SYNTHETIC-ONLY']);
    $o->update(['status'=>'completed','receipt_number'=>(string)Str::uuid(),'completed_at'=>now()]);
});
demand(!$results[0]['ok']&&$results[0]['status']===409,'Payment race permitted issue.');
demand($e->fresh()->status==='draft'&&$e->fresh()->invoice_number===null,'Paid source draft changed.');
foreach (['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_outbox'] as $t)
    demand(DB::table($t)->where('marketplace_invoice_id',$e->id)->count()===0,'Paid race left artifacts.');
demand($e->order()->firstOrFail()->status==='completed'&&$e->order()->firstOrFail()->payments()->count()===1,'Authoritative payment evidence overwritten.');
demand(AuditEvent::query()->where('event','invoice.issue')->count()===4,'Duplicate or missing issuance audit.');
echo "ISSUE_PAID_SOURCE_RACE=PASS\nISSUE_PROTECTED_COMMERCE=PASS\n";
