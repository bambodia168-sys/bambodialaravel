<?php
// Isolated CI worker; no production entry point.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use App\Support\Mcp\SocialMediaScheduleTools;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
if(!app()->environment('testing')||DB::connection()->getDriverName()!=='mysql'||DB::connection()->getDatabaseName()!=='bambodia_phase7_ci'||getenv('MCP_SOCIAL_MYSQL_CI')!=='1')exit(2);
config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,
    'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
Http::fake();
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$actor=User::findOrFail($input['actor']);
echo "READY\n";flush();
try{
    $receipt=(new SocialMediaScheduleTools())->call('bambodia_social_schedule',$input['args'],$actor,true);
    $result=['result'=>'success','replayed'=>$receipt['replayed']];
}catch(ValidationException $e){$result=['result'=>'denied','fields'=>array_keys($e->errors())];}
Http::assertNothingSent();
echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
