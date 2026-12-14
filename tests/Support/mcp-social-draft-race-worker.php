<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use App\Support\Mcp\{SocialMediaDraftTools,SocialMediaScheduleTools};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Validation\ValidationException;
if(!app()->environment('testing')||DB::connection()->getDriverName()!=='mysql'||DB::connection()->getDatabaseName()!=='bambodia_phase7_ci'||getenv('MCP_SOCIAL_MYSQL_CI')!=='1')exit(2);
config(['mcp_social.draft_enabled'=>true,'mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,
 'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
Http::fake([]);Http::preventStrayRequests();
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$actor=User::findOrFail($input['actor']);
$name=$input['tool'];
$service=in_array($name,SocialMediaDraftTools::TOOLS,true)?app(SocialMediaDraftTools::class):app(SocialMediaScheduleTools::class);
echo "READY\n";flush();
try{
    $r=$service->call($name,$input['args'],$actor,true);
    $result=['result'=>'success','replayed'=>$r['replayed']];
}catch(ValidationException $e){$result=['result'=>'denied','fields'=>array_keys($e->errors())];}
Http::assertNothingSent();
echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
