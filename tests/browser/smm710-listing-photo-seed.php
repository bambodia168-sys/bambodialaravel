<?php
declare(strict_types=1);
use App\Models\{User,MediaAsset,MarketplaceListing};
use Illuminate\Support\Facades\Storage;
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('SMM55_ISOLATED')!=='1'||!app()->environment('testing')||config('app.url')!=='http://127.0.0.1:8098'||config('database.default')!=='mysql'||config('database.connections.mysql.database')!=='bambodia_smm55_qa'||config('database.connections.mysql.host')!=='127.0.0.1'||config('social_media.live_publishing_enabled')!==false||User::query()->exists())throw new RuntimeException('Disposable CI fixture only.');
$actor=User::create(['name'=>'Listing Photo QA','username'=>'short_links_ci','email'=>'short-links-ci@example.test','role'=>'super_admin','locale'=>'en','password'=>'ShortLinksIsolated123!']);
$image=imagecreatetruecolor(640,360);imagefill($image,0,0,imagecolorallocate($image,28,103,180));ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
Storage::disk('local')->put('listing-qa/approved.png',$png);
$asset=MediaAsset::create(['user_id'=>$actor->id,'original_name'=>'approved.png','storage_path'=>'listing-qa/approved.png','storage_disk'=>'local','mime_type'=>'image/png','bytes'=>strlen($png),'width'=>640,'height'=>360,'alt_text'=>'Approved fixture photo','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>'approved']);
$base=['user_id'=>$actor->id,'type'=>'service','description'=>str_repeat('Public details. ',80),'price'=>10,'currency'=>'USD','status'=>'published'];
MarketplaceListing::create($base+['title'=>'Approved listing photo browser fixture','featured_kind'=>'image','featured_media_id'=>$asset->id]);
MarketplaceListing::create($base+['title'=>'Text only browser fixture']);
