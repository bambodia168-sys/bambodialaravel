<?php
/** Upgrade and independent-process concurrency acceptance; disposable MySQL CI only. */
declare(strict_types=1);

use App\Support\Invoices\InvoiceNumberAllocator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\{DB,Http,Schema};
use Symfony\Component\Process\Process;
use Tests\Support\InvoiceLifecycleFixture as Fixture;

function demand(bool $ok,string $message): void {if (!$ok) throw new RuntimeException($message);}
demand(getenv('GITHUB_ACTIONS')==='true' && getenv('PHASE4F_ISOLATED')==='1'
    && getenv('APP_ENV')==='testing' && getenv('DB_CONNECTION')==='mysql'
    && getenv('DB_HOST')==='127.0.0.1' && getenv('DB_DATABASE')==='bambodia_invoice_acceptance'
    && getenv('DB_URL')==='','Disposable MySQL CI only.');
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';$kernel=$app->make(Kernel::class);$kernel->bootstrap();
demand(app()->environment('testing') && config('database.default')==='mysql'
    && config('database.connections.mysql.host')==='127.0.0.1'
    && config('database.connections.mysql.database')==='bambodia_invoice_acceptance'
    && !config('database.connections.mysql.url') && config('mail.default')==='array'
    && DB::selectOne('SELECT DATABASE() AS db')->db==='bambodia_invoice_acceptance','Unsafe fixture identity.');
Http::preventStrayRequests();
DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
Fixture::enableAllocator();

function candidateAllocator(string $fallback): InvoiceNumberAllocator {
    return new class($fallback) extends InvoiceNumberAllocator {
        private int $calls=0;
        public function __construct(private string $fallback) {}
        protected function candidate(): string {return $this->calls++===0?'inv-5555555555':$this->fallback;}
    };
}
if (($argv[1]??'')==='worker') {
    $args=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    demand(is_int($args['id']) && in_array($args['fallback'],['inv-6666666666','inv-7777777777','inv-8888888888','inv-9999999999'],true),'Invalid worker input.');
    $ready=$args['ready'];
    demand(is_string($ready) && str_starts_with($ready,sys_get_temp_dir().'/invoice-4f-'),'Invalid barrier.');
    file_put_contents($ready,'ready',LOCK_EX);
    try {
        $number=DB::transaction(fn()=>candidateAllocator($args['fallback'])->reserve($args['id']),3);
        echo json_encode(['ok'=>true,'number'=>$number],JSON_THROW_ON_ERROR);
    } catch (LogicException $e) {
        echo json_encode(['ok'=>false,'reason'=>'conflict'],JSON_THROW_ON_ERROR);
    }
    exit;
}
demand(($argv[1]??'')==='upgrade','Expected upgrade invocation.');
demand(!Schema::hasTable('marketplace_invoice_number_reservations'),'Expected exact pre-4F fixture schema.');
$one=Fixture::draft();$two=Fixture::draft();$three=Fixture::draft();
$before=Fixture::protectedRecords();
$status=$kernel->call('migrate',['--path'=>'database/migrations/2026_11_29_120000_create_invoice_lifecycle_foundation.php','--force'=>true]);
demand($status===0,'Additive migration failed.');
demand($before===Fixture::protectedRecords(),'Migration changed existing fixture rows.');
foreach (['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents',
    'marketplace_invoice_voids','marketplace_invoice_outbox'] as $table) {
    demand(Schema::hasTable($table)&&DB::table($table)->count()===0,'Missing or nonempty additive table.');
}
echo "ADDITIVE_MIGRATION_EXISTING_RECORDS=PASS\n";
try {candidateAllocator('inv-6666666666')->reserve($one->id);throw new RuntimeException('Expected transaction guard.');}
catch (LogicException $e) {demand(str_contains($e->getMessage(),'enclosing issuance transaction'),'Unexpected guard.');}
echo "TRANSACTION_GUARD=PASS\n";

function launch(array $jobs): array {
    $workers=[];$paths=[];$results=[];
    DB::beginTransaction();
    try {
        $ids=array_values(array_unique(array_column($jobs,'id')));
        DB::table('marketplace_invoices')->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
        foreach ($jobs as $job) {
            $ready=tempnam(sys_get_temp_dir(),'invoice-4f-');demand($ready!==false,'Cannot create barrier.');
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
        usleep(300000);foreach ($workers as $p) demand($p->isRunning(),'Worker bypassed invoice row lock.');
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
$distinct=launch([['id'=>$one->id,'fallback'=>'inv-6666666666'],['id'=>$two->id,'fallback'=>'inv-7777777777']]);
demand($distinct[0]['ok']&&$distinct[1]['ok']&&$distinct[0]['number']!==$distinct[1]['number'],'Distinct draft collision race failed.');
demand(in_array('inv-5555555555',array_column($distinct,'number'),true),'Forced collision not exercised.');
echo "CONCURRENT_DISTINCT_DRAFT_COLLISION=PASS\n";
$same=launch([['id'=>$three->id,'fallback'=>'inv-8888888888'],['id'=>$three->id,'fallback'=>'inv-9999999999']]);
demand(count(array_filter($same,fn($r)=>$r['ok']))===1,'Same draft reserved more or less than once.');
demand(DB::table('marketplace_invoice_number_reservations')->count()===3,'Unexpected reservation count.');
demand($before===Fixture::protectedRecords(),'Allocator changed protected Phase 4E or commerce records.');
echo "CONCURRENT_SAME_DRAFT=PASS\nPROTECTED_RECORDS_UNCHANGED=PASS\nMYSQL_LIFECYCLE_CONCURRENCY=PASS\n";
