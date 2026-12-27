<?php

declare(strict_types=1);

use App\Models\CommercePaymentMethod;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require dirname(__DIR__,2).'/vendor/autoload.php';
$app=require dirname(__DIR__,2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.default') !== 'sqlite'
    || ! config('commerce.enabled') || ! str_ends_with((string)config('database.connections.sqlite.database'), '/database/database.sqlite')) {
    throw new RuntimeException('Project tracking browser fixtures require the isolated SQLite QA application.');
}
$users=[];
foreach (['customer'=>'customer','creator'=>'freelancer','admin'=>'admin','staff'=>'staff','developer'=>'super_admin'] as $key=>$role) {
    $users[$key]=User::query()->create(['name'=>'Tracking QA '.ucfirst($key),
        'email'=>"tracking.qa.$key@example.test",'password'=>'BrowserTrackingOnly123!','role'=>$role]);
}
DB::table('user_permission_overrides')->insert(['user_id'=>$users['staff']->id,'permission'=>'project_tracking',
    'allowed'=>true,'created_at'=>now(),'updated_at'=>now()]);
$listing=MarketplaceListing::query()->create([
    'user_id'=>$users['creator']->id,'type'=>'project','title'=>'Original QA project: accessible responsive website and long development reference',
    'description'=>'An isolated verified order used only for responsive browser verification.','status'=>'published','price'=>'85.00','currency'=>'USD',
]);
$method=CommercePaymentMethod::query()->firstOrCreate(['name'=>'Tracking browser fixture'],['available'=>true]);
$order=MarketplaceOrder::query()->create([
    'number'=>(string)Str::uuid(),'request_key'=>(string)Str::uuid(),
    'buyer_id'=>$users['customer']->id,'seller_id'=>$users['creator']->id,'marketplace_listing_id'=>$listing->id,
    'listing_title'=>$listing->title,'buyer_name'=>$users['customer']->name,'seller_name'=>$users['creator']->name,
    'total'=>'85.00','currency'=>'USD','status'=>'completed','completed_at'=>now(),
]);
$order->payments()->create(['number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,'method_name'=>$method->name,
    'provider'=>'bank_transfer','status'=>'paid','live_mode'=>true,'settlement_reference'=>'BROWSER-QA-'.$order->id]);
$order->serviceInquiry()->create(['marketplace_listing_id'=>$listing->id,'client_id'=>$users['customer']->id,
    'creator_id'=>$users['creator']->id,'subject'=>$listing->title,'status'=>'open','currency'=>'USD','delivery_status'=>'in_progress']);
foreach (['planned','in_progress','completed'] as $index=>$status) {
    DB::table('order_tracking_tasks')->insert(['marketplace_order_id'=>$order->id,'created_by'=>$users['creator']->id,
        'title'=>ucfirst(str_replace('_',' ',$status)).' responsive project checklist item for review','status'=>$status,
        'position'=>$index+1,'due_on'=>now()->addDays($index)->toDateString(),'completed_at'=>$status==='completed'?now():null,
        'created_at'=>now(),'updated_at'=>now()]);
}
DB::table('order_tracking_resources')->insert(['marketplace_order_id'=>$order->id,'created_by'=>$users['creator']->id,
    'kind'=>'repository','title'=>'Responsive project repository fixture','url'=>'https://example.test/development/reference','status'=>'reference',
    'created_at'=>now(),'updated_at'=>now()]);
DB::table('order_tracking_oversight')->insert(['marketplace_order_id'=>$order->id,'created_by'=>$users['admin']->id,'updated_by'=>$users['admin']->id,
    'state'=>'action_required','priority'=>'high','follow_up_on'=>now()->toDateString(),'note'=>'Isolated follow-up note','created_at'=>now(),'updated_at'=>now()]);
file_put_contents(storage_path('framework/project-tracking-browser.json'),json_encode(['reference'=>$order->reference()],JSON_THROW_ON_ERROR));
