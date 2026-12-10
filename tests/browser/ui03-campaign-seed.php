<?php
declare(strict_types=1);
use App\Models\{User,MediaAsset};
use Illuminate\Support\Facades\Storage;
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('CAMPAIGN_UI03_ISOLATED')!=='1'||!app()->environment('testing')||config('app.url')!=='http://127.0.0.1:8098'||config('database.default')!=='mysql'||config('database.connections.mysql.database')!=='bambodia_campaign_qa'||config('database.connections.mysql.host')!=='127.0.0.1'||config('social_media.live_publishing_enabled')!==false||User::query()->exists())throw new RuntimeException('Disposable CI fixture only.');
foreach(['desktop','mobile'] as $device){
    foreach(['light','dark'] as $theme){
        $actor=User::create(['name'=>'Campaign QA '.$device.' '.$theme,'username'=>'campaign_'.$device.'_'.$theme,'email'=>'campaign-ui-'.$device.'-'.$theme.'@example.test','role'=>'super_admin','locale'=>'en','password'=>'CampaignUiIsolated123!']);
    }
}
foreach(['one'=>'135677558','two'=>'229852800'] as $name=>$id){
    $bytes=file_get_contents($argv[1].'/'.$name.'.webm');
    if(!is_string($bytes)||strlen($bytes)<1000)throw new RuntimeException('Invalid playable fixture.');
    $path='campaign-ui-qa/'.$name.'.webm';Storage::disk('local')->put($path,$bytes);
    $asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'Campaign '.$name.'.webm','storage_path'=>$path,'storage_disk'=>'local','mime_type'=>'video/webm','bytes'=>strlen($bytes),'width'=>320,'height'=>180,'alt_text'=>'Campaign '.$name,'rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
    $asset->forceFill(['public_id'=>$id])->save();
}
foreach(['facebook','linkedin','telegram'] as $i=>$platform){
    \App\Models\SiteSocialLink::create(['platform'=>$platform,'label'=>ucfirst($platform),'url'=>'https://example.test/'.$platform,'sort_order'=>$i,'is_active'=>true,'updated_by'=>$actor->id]);
}
