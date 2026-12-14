<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{User,SocialMediaPage,SocialMediaPost};
use Illuminate\Support\Facades\DB;
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('MCP_SOCIAL_BROWSER_CI')!=='1'||!app()->environment('local')||
 config('app.url')!=='http://127.0.0.1:8097'||DB::connection()->getDriverName()!=='sqlite'||
 DB::connection()->getDatabaseName()!==getenv('RUNNER_TEMP').'/phase7f-browser.sqlite'||config('social_media.oauth_enabled')!==false||
 config('mcp_social.schedule_enabled')!==false||config('mcp_social.change_enabled')!==false)throw new RuntimeException('Isolated browser fixture only.');
$path=getenv('RUNNER_TEMP').'/phase7f-browser-fixture.json';
if(($argv[1]??'')==='verify'){
    $hash=trim(stream_get_contents(STDIN));
    $row=DB::table('mcp_social_schedule_approvals')->sole();
    if(!preg_match('/^[a-f0-9]{64}$/D',$hash)||!hash_equals($row->reference_hash,$hash)||$row->consumed_at!==null||
     DB::table('social_media_publications')->count()!==0||DB::table('mcp_social_schedule_operations')->count()!==0||
     SocialMediaPost::where('status','draft')->count()!==1)throw new RuntimeException('Approval side effect or reference mismatch.');
    echo "BROWSER_DB_INVARIANTS=PASS\n";exit;
}
if(User::query()->exists())throw new RuntimeException('Expected empty fixture database.');
$actor=User::create(['name'=>'Browser QA','username'=>'phase7f_browser','email'=>'phase7f-browser@example.test','role'=>'super_admin','locale'=>'en','password'=>'Phase7fBrowserFixture123!']);
$other=User::create(['name'=>'Browser Customer','username'=>'phase7f_customer','email'=>'phase7f-customer@example.test','role'=>'customer','locale'=>'en','password'=>'Phase7fBrowserFixture123!']);
$page=SocialMediaPage::create(['connected_by'=>$actor->id,'provider'=>'facebook','provider_page_id'=>'fixture-page','name'=>'Browser Fixture Page','access_token'=>'phase7f-provider-fixture-secret','verified_at'=>now(),'expires_at'=>now()->addDays(60)]);
$post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Browser fixture caption','page_ids'=>[$page->id],'version'=>1,'status'=>'draft']);
file_put_contents($path,json_encode([['post_id'=>$post->id,'version'=>1,'scheduled_at'=>now('Asia/Phnom_Penh')->addDays(10)->format('Y-m-d\TH:i')]],JSON_THROW_ON_ERROR));
