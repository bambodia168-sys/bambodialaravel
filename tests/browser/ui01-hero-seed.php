<?php
declare(strict_types=1);
use App\Models\{User,MediaAsset};
use Illuminate\Support\Facades\Storage;
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('HERO_UI01_ISOLATED')!=='1'||!app()->environment('testing')||config('app.url')!=='http://127.0.0.1:8098'||config('database.default')!=='mysql'||config('database.connections.mysql.database')!=='bambodia_hero_qa'||config('database.connections.mysql.host')!=='127.0.0.1'||config('social_media.live_publishing_enabled')!==false||User::query()->exists())throw new RuntimeException('Disposable CI fixture only.');
foreach(['desktop','mobile'] as $device){
    foreach(['light','dark'] as $theme){
        $actor=User::create(['name'=>'Hero UI QA '.$device.' '.$theme,'username'=>'hero_'.$device.'_'.$theme,'email'=>'hero-ui-'.$device.'-'.$theme.'@example.test','role'=>'super_admin','locale'=>'en','password'=>'HeroUiIsolated123!']);
    }
}
$image=imagecreatetruecolor(1600,900);
imagefill($image,0,0,imagecolorallocate($image,28,63,120));
imagefilledellipse($image,1250,450,550,700,imagecolorallocate($image,222,174,69));
ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
Storage::disk('local')->put('hero-ui-qa/background.png',$png);
MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'Hero QA background.png','storage_path'=>'hero-ui-qa/background.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>1600,'height'=>900,'alt_text'=>'Hero QA background','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'pending']);
