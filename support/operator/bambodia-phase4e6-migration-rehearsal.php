<?php
// Disposable CI or network-isolated host fixture only. Never use production.
declare(strict_types=1);
$step='bootstrap';
try {
require __DIR__.'/bambodia-phase4e6-schema-post.php';
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$step='fixture_identity';
$host=getenv('QA_PHASE4E5_ISOLATED')==='1';
$expected=$host?'bambodia_invoice_oauthqa':'bambodia_invoice_acceptance';
if(!$app->environment('testing')||config('database.default')!=='mysql'||config('database.connections.mysql.database')!==$expected||config('database.connections.mysql.url')||config('invoices.enabled')||config('invoices.draft_writes_enabled'))exit(90);
if($host){
    $sock=config('database.connections.mysql.unix_socket');
    if(getenv('QA_PHASE4E5_DB')!=='mysql'||$sock!==getenv('DB_SOCKET')||!preg_match('#^/var/tmp/bambodia-phase4e5-runtime\.[A-Za-z0-9]+/mysql/mysql\.sock$#D',$sock))exit(89);
}elseif(getenv('GITHUB_ACTIONS')!=='true'||config('database.connections.mysql.host')!=='127.0.0.1')exit(88);
$pdo=\Illuminate\Support\Facades\DB::connection()->getPdo();
if($pdo->query('SELECT DATABASE()')->fetchColumn()!==$expected)exit(91);
$step='baseline_migrations';
if($host){
    if((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn()!==0)exit(87);
    $file=dirname(__DIR__,2).'/database/migrations/2026_11_28_120000_create_marketplace_invoice_foundation.php';
    $hold=dirname(__DIR__,2).'/qa-invoice-migration.hold';
    if(!is_file($file)||is_link($file)||file_exists($hold)||is_link($hold)||!rename($file,$hold))exit(86);
    try {
        if(\Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true,'--no-interaction'=>true])!==0)throw new RuntimeException('BASELINE_MIGRATIONS');
    } finally {
        if(!rename($hold,$file))throw new RuntimeException('RESTORE_MIGRATION_FILE');
    }
}
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Queue::fake();
$step='sentinel_fixture';
// User::creating normally allocates an eight-digit public_id. Model events
// stay disabled here; explicitly populate that required non-fillable field.
$sentinel=\App\Models\User::withoutEvents(function(){
    if(\App\Models\User::query()->where('public_id','87654321')->exists())
        throw new RuntimeException('FIXTURE_PUBLIC_ID_COLLISION');
    $user=new \App\Models\User(['name'=>'Isolated migration sentinel','username'=>'qa_migration_sentinel','email'=>'qa-migration@example.test','password'=>'fixture-only-not-a-credential','role'=>'super_admin','account_status'=>'active']);
    $user->forceFill(['public_id'=>'87654321']);
    if(!$user->save())throw new RuntimeException('FIXTURE_USER_SAVE');
    return $user;
});
if((string)$sentinel->fresh()->public_id!=='87654321')throw new RuntimeException('FIXTURE_PUBLIC_ID');
echo "SENTINEL_FIXTURE=PASS\n";
function snapshot(PDO $pdo): array {
    $out=[];
    foreach($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN) as $t){
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$t))exit(92);
        $hashes=[];
        foreach($pdo->query("SELECT * FROM $t")->fetchAll(PDO::FETCH_ASSOC) as $row)$hashes[]=hash('sha256',serialize($row));
        sort($hashes);
        $out[$t]=[$pdo->query("SHOW CREATE TABLE $t")->fetch(PDO::FETCH_NUM)[1],count($hashes),hash('sha256',implode('',$hashes))];
    }
    return $out;
}
$step='baseline_snapshot';
$before=snapshot($pdo);
if(isset($before['marketplace_invoices'])||count($before)<50)exit(93);
$path='database/migrations/2026_11_28_120000_create_marketplace_invoice_foundation.php';
$step='target_migration';
if(\Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>$path,'--force'=>true,'--no-interaction'=>true])!==0)exit(94);
$step='post_schema';
checkInvoiceSchema($pdo);
$step='legacy_row_comparison';
$after=snapshot($pdo);
foreach($before as $t=>$v){
    if(!isset($after[$t]))exit(95);
    if($t==='migrations'){if($after[$t][1]!==$v[1]+1)exit(96);}
    elseif($after[$t]!==$v)exit(97);
}
if(count($after)!==count($before)+3)exit(98);
echo "EXACT_TARGET_MIGRATION=PASS\nEXISTING_SCHEMA_AND_COUNTS_PRESERVED=PASS\nEXISTING_FIXTURE_ROW_DIGESTS_PRESERVED=PASS\n";
$step='non_destructive_down';
$m=require dirname(__DIR__,2).'/'.$path;
try{$m->down();exit(99);}catch(RuntimeException $e){if(!str_contains($e->getMessage(),'Preserve invoice and audit history'))throw $e;}
if(snapshot($pdo)!==$after)exit(100);
echo "DESTRUCTIVE_DOWN_REFUSED=PASS\nMIGRATION_REHEARSAL=PASS\n";
} catch (\Throwable $e) {
    // Laravel's bootstrapped CLI exception handler can render an exception
    // without a nonzero process exit in a standalone PHP entry point.
    // Catch explicitly; emit only the test step, exception class and safe code.
    $code=(string)$e->getCode();
    fwrite(STDERR,"MIGRATION_REHEARSAL_BLOCKED_AT=".$step."\n");
    fwrite(STDERR,"MIGRATION_REHEARSAL_EXCEPTION=".get_class($e)."\n");
    if(preg_match('/^[A-Z0-9]{1,10}$/D',$code))fwrite(STDERR,"MIGRATION_REHEARSAL_ERROR_CODE=".$code."\n");
    exit(1);
}
exit(0);
