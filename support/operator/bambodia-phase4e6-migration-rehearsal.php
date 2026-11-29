<?php
// Disposable CI database only. Run after baseline migrations, before any invoice migration.
declare(strict_types=1);
require __DIR__.'/bambodia-phase4e6-schema-post.php';
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(getenv('GITHUB_ACTIONS')!=='true'||!$app->environment('testing')||config('database.default')!=='mysql'||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='bambodia_invoice_acceptance'||config('database.connections.mysql.url')||config('invoices.enabled')||config('invoices.draft_writes_enabled'))exit(90);
$pdo=\Illuminate\Support\Facades\DB::connection()->getPdo();
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='bambodia_invoice_acceptance')exit(91);
function snapshot(PDO $pdo): array {
    $out=[];
    foreach($pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN) as $t){
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$t))exit(92);
        $out[$t]=[$pdo->query("SHOW CREATE TABLE $t")->fetch(PDO::FETCH_NUM)[1],(int)$pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn()];
    }
    return $out;
}
$before=snapshot($pdo);
if(isset($before['marketplace_invoices'])||count($before)<50)exit(93);
$path='database/migrations/2026_11_28_120000_create_marketplace_invoice_foundation.php';
if(\Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>$path,'--force'=>true,'--no-interaction'=>true])!==0)exit(94);
checkInvoiceSchema($pdo);
$after=snapshot($pdo);
foreach($before as $t=>$v){
    if(!isset($after[$t]))exit(95);
    if($t==='migrations'){if($after[$t][1]!==$v[1]+1)exit(96);}
    elseif($after[$t]!==$v)exit(97);
}
if(count($after)!==count($before)+3)exit(98);
echo "EXACT_TARGET_MIGRATION=PASS\nEXISTING_SCHEMA_AND_COUNTS_PRESERVED=PASS\n";
$m=require dirname(__DIR__,2).'/'.$path;
try{$m->down();exit(99);}catch(RuntimeException $e){if(!str_contains($e->getMessage(),'Preserve invoice and audit history'))throw $e;}
if(snapshot($pdo)!==$after)exit(100);
echo "DESTRUCTIVE_DOWN_REFUSED=PASS\n";
