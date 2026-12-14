<?php
// Disposable CI process only.
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use App\Support\Mcp\SocialMediaScheduleChangeTools;
use App\Support\SocialMedia\PublicationWorker;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
if(!app()->environment('testing')||DB::connection()->getDriverName()!=='mysql'||DB::connection()->getDatabaseName()!=='bambodia_phase7_ci'||getenv('MCP_SOCIAL_MYSQL_CI')!=='1')exit(2);
config(['mcp_social.preview_enabled'=>true,'mcp_social.approval_enabled'=>true,'mcp_social.schedule_enabled'=>true,'mcp_social.change_enabled'=>true,
    'social_media.enabled'=>true,'social_media.live_publishing_enabled'=>true,'social_media.scheduled_publishing_enabled'=>true]);
Http::fake();
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$mode=$input['mode'];
$seen=false;
DB::listen(function($query)use($mode,&$seen){
    $sql=strtolower($query->sql);
    if(!$seen&&(($mode==='worker'&&str_contains($sql,'social_media_publications')&&str_contains($sql,'order by')&&str_contains($sql,'limit'))
        ||($mode==='mcp'&&str_contains($sql,'mcp_social_schedule_approvals')&&str_contains($sql,'for update')))){
        $seen=true;echo "CONTENTION_READY\n";flush();
    }
});
if($mode==='worker'){
    Carbon::setTestNow(Carbon::parse($input['clock']));
    $result=['result'=>app(PublicationWorker::class)->runOne()];
}elseif($mode==='mcp'){
    $actor=User::findOrFail($input['actor']);
    try{
        $r=app(SocialMediaScheduleChangeTools::class)->call($input['tool'],$input['args'],$actor,true);
        $result=['result'=>'success','replayed'=>$r['replayed']];
    }catch(ValidationException $e){$result=['result'=>'denied','fields'=>array_keys($e->errors())];}
}else{exit(3);}
Http::assertNothingSent();
echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
