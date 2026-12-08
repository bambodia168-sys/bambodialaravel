<?php
declare(strict_types=1);
use App\Models\User;
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('SMM55_ISOLATED')!=='1'||!app()->environment('testing')||config('app.url')!=='http://127.0.0.1:8098'||config('database.default')!=='mysql'||config('database.connections.mysql.database')!=='bambodia_smm55_qa'||config('database.connections.mysql.host')!=='127.0.0.1'||config('social_media.live_publishing_enabled')!==false||User::query()->exists())throw new RuntimeException('Disposable CI fixture only.');
User::create(['name'=>'Short Links QA','username'=>'short_links_ci','email'=>'short-links-ci@example.test','role'=>'super_admin','locale'=>'en','password'=>'ShortLinksIsolated123!']);
