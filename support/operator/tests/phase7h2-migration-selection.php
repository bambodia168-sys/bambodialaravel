<?php
// CI-only: verify native Migrator API and exact file selection, not full previous suites.
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('APP_ENV')!=='testing'||getenv('DB_DATABASE')!==':memory:')exit(1);
require __DIR__.'/../../../vendor/autoload.php';
$app=require __DIR__.'/../../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
if(!app()->environment('testing')||DB::connection()->getDriverName()!=='sqlite'||DB::connection()->getDatabaseName()!==':memory:')exit(2);
Schema::create('users',function($t){$t->id();});
app('migration.repository')->createRepository();
$migrator=app('migrator');
if(!$migrator->repositoryExists())exit(3);
$paths=[
 '2026_12_11_230000_create_mcp_social_draft_operations.php',
 '2026_12_11_231000_create_mcp_social_schedule_approvals.php',
 '2026_12_12_020000_create_mcp_social_schedule_operations.php',
];
foreach($paths as $i=>$file){
    $migrator->run([database_path('migrations/'.$file)],['step'=>true]);
    $migration=basename($file,'.php');
    $table=substr($migration,strpos($migration,'create_')+7);
    if(!Schema::hasTable($table)||DB::table('migrations')->where('migration',$migration)->count()!==1||DB::table('migrations')->count()!==$i+1||DB::table($table)->count()!==0)exit(4);
}
echo "EXACT_NATIVE_MIGRATOR_SELECTION=3/3_PASS\n";
