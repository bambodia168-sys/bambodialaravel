<?php
declare(strict_types=1);
use App\Models\{User,MediaAsset};
use Illuminate\Support\Facades\Storage;
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('FOOTER_UI02_ISOLATED')!=='1'||!app()->environment('testing')||config('app.url')!=='http://127.0.0.1:8098'||config('database.default')!=='mysql'||config('database.connections.mysql.database')!=='bambodia_footer_qa'||config('database.connections.mysql.host')!=='127.0.0.1'||config('social_media.live_publishing_enabled')!==false||User::query()->exists())throw new RuntimeException('Disposable CI fixture only.');
foreach(['desktop','mobile'] as $device){
    foreach(['light','dark'] as $theme){
        $actor=User::create(['name'=>'Footer UI QA '.$device.' '.$theme,'username'=>'footer_'.$device.'_'.$theme,'email'=>'footer-ui-'.$device.'-'.$theme.'@example.test','role'=>'super_admin','locale'=>'en','password'=>'FooterUiIsolated123!']);
    }
}
$image=imagecreatetruecolor(1600,900);
imagefill($image,0,0,imagecolorallocate($image,28,63,120));
imagefilledellipse($image,1250,450,550,700,imagecolorallocate($image,222,174,69));
ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
Storage::disk('local')->put('footer-ui-qa/background.png',$png);
MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'Footer QA background.png','storage_path'=>'footer-ui-qa/background.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1600,'height'=>900,'alt_text'=>'Footer QA background','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);

foreach(['facebook','linkedin','telegram'] as $i=>$platform){
    \App\Models\SiteSocialLink::create(['platform'=>$platform,'label'=>ucfirst($platform),'url'=>'https://example.test/'.$platform,'sort_order'=>$i,'is_active'=>true,'updated_by'=>$actor->id]);
}
