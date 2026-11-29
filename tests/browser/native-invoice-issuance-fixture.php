<?php
/** Disposable synthetic acceptance fixtures; never run on a deployed site. */
declare(strict_types=1);
use App\Models\{MarketplaceInvoice, MarketplaceInvoiceItem, MarketplaceListing, MarketplaceOrder, User};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function demand(bool $ok,string $message): void { if (!$ok) {fwrite(STDERR,$message.PHP_EOL);exit(1);} }
demand(getenv('GITHUB_ACTIONS')==='true' && getenv('INVOICE_BROWSER_ISOLATED')==='1'
    && getenv('APP_ENV')==='testing' && getenv('DB_HOST')==='127.0.0.1'
    && getenv('DB_DATABASE')==='bambodia_invoice_browser' && getenv('DB_URL')===''
    && getenv('APP_URL')==='http://127.0.0.1:8098','Isolated CI only.');
$base=dirname(__DIR__,2);
require $base.'/vendor/autoload.php';
$app=require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
demand(app()->environment('testing') && config('database.default')==='mysql'
    && config('database.connections.mysql.host')==='127.0.0.1'
    && config('database.connections.mysql.database')==='bambodia_invoice_browser'
    && DB::selectOne('SELECT DATABASE() AS db')->db==='bambodia_invoice_browser'
    && config('app.url')==='http://127.0.0.1:8098' && config('invoices.enabled') && config('invoices.draft_writes_enabled')
    && config('commerce.enabled') && !config('commerce.payments_enabled') && !config('commerce.live_gateways')
    && config('mail.default')==='array','Unsafe fixture configuration.');
function snapshot(): array {
    $out=[];
    foreach (['marketplace_orders','commerce_payments','commerce_order_operations','account_notifications',
        'email_deliveries','product_entitlements','service_inquiries'] as $table)
        $out[$table]=hash('sha256',DB::table($table)->orderBy('id')->get()->toJson());
    return $out;
}
$f=$base.'/storage/framework/native-issuance-browser.json';
$b=$base.'/storage/framework/native-issuance-browser-baseline.json';
$login=$base.'/storage/framework/native-issuance-browser-login.json';
switch ($argv[1]??'') {
case 'seed':
    demand(config('invoice_lifecycle.native_issuance_enabled')===true && config('invoice_lifecycle.issuance_enabled')===true
        && config('invoice_lifecycle.numbering_reconciled')===true && config('invoice_lifecycle.billing_identity_approved')===true,'Issuance test flags missing.');
    $seller=User::query()->where('email','invoice-browser.seller@example.test')->sole();
    $buyer=User::query()->where('email','invoice-browser.buyer@example.test')->sole();
    $seller->update(['name'=>'សាកល្បង 示例客户']);
    $buyer->update(['name'=>'Nguyễn Văn An ลูกค้าตัวอย่าง']);
    $listing=MarketplaceListing::query()->where('user_id',$seller->id)->firstOrFail();
    $order=MarketplaceOrder::query()->create(['number'=>(string)Str::uuid(),'buyer_id'=>$buyer->id,'seller_id'=>$seller->id,
        'marketplace_listing_id'=>$listing->id,'request_key'=>(string)Str::uuid(),'listing_title'=>'Synthetic sealed invoice item សេវាកម្ម 服务 บริการ Dịch vụ',
        'buyer_name'=>$buyer->name,'seller_name'=>$seller->name,'total'=>'45.00','currency'=>'USD','status'=>'awaiting_payment']);
    $service=app(\App\Support\Invoices\InvoiceDraftService::class);
    $p=$service->preview($seller,$order->reference());
    $r=$service->mutate($seller,'create',$order->reference(),$p['version'],(string)Str::uuid(),true);
    file_put_contents($f,json_encode(['id'=>$r['invoice_id'],'reference'=>$order->reference(),'seller'=>$seller->name,'buyer'=>$buyer->name],JSON_THROW_ON_ERROR));
    file_put_contents($b,json_encode(snapshot(),JSON_THROW_ON_ERROR));
    file_put_contents($login,json_encode(['highwater'=>(int)DB::table('email_deliveries')->max('id')],JSON_THROW_ON_ERROR));
    echo "SYNTHETIC_ISSUANCE_FIXTURE=PASS\n";
    break;
case 'baseline':
    $prior=json_decode(file_get_contents($b),true,512,JSON_THROW_ON_ERROR);
    $boundary=json_decode(file_get_contents($login),true,512,JSON_THROW_ON_ERROR);
    demand(isset($boundary['highwater'])&&is_int($boundary['highwater']),'Login baseline already consumed or invalid.');
    $after=snapshot();
    $changes=array_keys(array_filter($after,fn($hash,$table)=>!isset($prior[$table])||$hash!==$prior[$table],ARRAY_FILTER_USE_BOTH));
    echo 'LOGIN_PROTECTED_TABLE_DIFF='.json_encode($changes,JSON_THROW_ON_ERROR).PHP_EOL;
    demand(array_diff($changes,['email_deliveries'])===[],'Unexpected protected table changed during login: '.implode(',',$changes));
    $old=DB::table('email_deliveries')->where('id','<=',$boundary['highwater'])->orderBy('id')->get();
    demand(hash_equals($prior['email_deliveries'],hash('sha256',$old->toJson())),'Existing email records changed during login.');
    $new=DB::table('email_deliveries')->where('id','>',$boundary['highwater'])->orderBy('id')->get();
    $ids=User::query()->whereIn('email',array_map(fn($role)=>'invoice-browser.'.$role.'@example.test',['seller','buyer','outsider','admin']))->pluck('id')->map(fn($id)=>(int)$id)->all();
    demand($new->count()<=4 && $new->pluck('user_id')->unique()->count()===$new->count(),'Unexpected login email count.');
    foreach($new as $row) {
        demand($row->event==='account.sign_in' && in_array((int)$row->user_id,$ids,true)
            && $row->status==='queued' && $row->sent_at===null && $row->email_campaign_id===null,'Unexpected login email record.');
    }
    echo 'SYNTHETIC_LOGIN_EMAILS_QUEUED='.$new->count().PHP_EOL;
    file_put_contents($b,json_encode($after,JSON_THROW_ON_ERROR));
    file_put_contents($b.'.notification',json_encode(['highwater'=>(int)DB::table('account_notifications')->max('id')],JSON_THROW_ON_ERROR));
    unlink($login);
    echo "ISSUANCE_POST_LOGIN_BASELINE=PASS\n";
    break;
case 'verify':
    $fixture=json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
    $i=MarketplaceInvoice::query()->where('public_id',$fixture['id'])->sole();
    demand($i->status==='issued' && $i->revision===2 && preg_match('/^inv-[1-9][0-9]{9}$/D',$i->invoice_number)===1,'Issue state mismatch.');
    demand(!is_file($login),'Post-login baseline missing.');
    $before=json_decode(file_get_contents($b),true,512,JSON_THROW_ON_ERROR);$after=snapshot();
    $diff=array_keys(array_filter($after,fn($hash,$table)=>!isset($before[$table])||$hash!==$before[$table],ARRAY_FILTER_USE_BOTH));
    demand($before===$after,'Protected commerce records changed: '.implode(',',$diff));
    $reservation=DB::table('marketplace_invoice_number_reservations')->where('marketplace_invoice_id',$i->id)->sole();
    $sealed=\App\Models\MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$i->id)->sole();
    $d=json_decode($sealed->payload,true,512,JSON_THROW_ON_ERROR);
    demand($reservation->invoice_number===$i->invoice_number && $d['invoice_number']===$i->invoice_number
        && $d['total']==='45.00' && $d['issuer']['display_name']===$fixture['seller'] && $d['recipient']['display_name']===$fixture['buyer']
        && hash_equals($sealed->payload_sha256,hash('sha256',$sealed->payload)),'Sealed data mismatch.');
    $op=DB::table('mcp_invoice_operations')->where('tool','invoice.issue')->where('resource_reference',$i->public_id)->sole();
    demand(DB::table('audit_events')->where('id',$op->audit_event_id)->where('event','invoice.issue')->exists(),'Audit missing.');
    demand(DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->where('state','pending')->count()===1,'Outbox mismatch.');
    demand(DB::table('marketplace_invoice_documents')->count()===0,'Unexpected rendering.');
    echo "BROWSER_ISSUANCE_ATOMIC=PASS\nBROWSER_COMMERCE_UNCHANGED=PASS\n";
    break;
case 'verify-void':
    $fixture=json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
    $i=MarketplaceInvoice::query()->where('public_id',$fixture['id'])->sole();
    demand($i->status==='void'&&$i->revision===3,'Void state mismatch.');
    demand(!is_file($login),'Post-login baseline missing.');
    $before=json_decode(file_get_contents($b),true,512,JSON_THROW_ON_ERROR);$after=snapshot();
    $diff=array_keys(array_filter($after,fn($hash,$table)=>!isset($before[$table])||$hash!==$before[$table],ARRAY_FILTER_USE_BOTH));
    demand($before===$after,'Protected commerce changed: '.implode(',',$diff));
    $v=\App\Models\MarketplaceInvoiceVoid::query()->where('marketplace_invoice_id',$i->id)->sole();
    demand($v->reason==='សេវាកម្ម 服务 บริการ Dịch vụ — Synthetic correction','Void reason mismatch.');
    $original=\App\Models\MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->where('kind','original')->sole();
    $marked=\App\Models\MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->where('kind','void')->sole();
    $store=app(\App\Support\Invoices\InvoicePdfStorage::class);
    demand(hash_equals($argv[2]??'',hash('sha256',$store->verified($original,$i->public_id)))&&$marked->content_sha256!==$original->content_sha256,'Original bytes changed.');
    demand(DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->where('state','completed')->count()===2,'Outbox mismatch.');
    $op=DB::table('mcp_invoice_operations')->where('resource_reference',$i->public_id)->where('tool','invoice.void')->sole();
    demand(DB::table('audit_events')->where('id',$op->audit_event_id)->where('event','invoice.void')->exists(),'Void audit missing.');
    echo "BROWSER_VOID_ORIGINAL_PRESERVED=PASS\nBROWSER_VOID_COMMERCE_UNCHANGED=PASS\n";
    break;
case 'verify-delivery':
    $fixture=json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
    $i=MarketplaceInvoice::query()->where('public_id',$fixture['id'])->sole();
    $before=json_decode(file_get_contents($b),true,512,JSON_THROW_ON_ERROR);$after=snapshot();
    demand(array_diff_key($before,['account_notifications'=>true])===array_diff_key($after,['account_notifications'=>true]),'Unexpected protected commerce change.');
    $high=json_decode(file_get_contents($b.'.notification'),true,512,JSON_THROW_ON_ERROR)['highwater'];
    demand(hash_equals($before['account_notifications'],hash('sha256',DB::table('account_notifications')->where('id','<=',$high)->orderBy('id')->get()->toJson())),'Existing notifications changed.');
    $new=DB::table('account_notifications')->where('id','>',$high)->get();
    demand($new->count()===1,'Unexpected notification count.');
    $n=$new->first();
    demand((int)$n->user_id===(int)$i->recipient_id&&$n->event==='invoice.delivery.void'&&$n->target_path==='/account/invoices/'.$i->public_id,'Invalid notification target.');
    $row=DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->where('kind','delivery.void')->sole();
    demand($row->state==='completed'&&(int)$row->attempts===1,'Invalid delivery state.');
    $store=app(\App\Support\Invoices\InvoicePdfStorage::class);
    foreach(['original'=>2,'void'=>3] as $kind=>$arg){
        $doc=\App\Models\MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->where('kind',$kind)->sole();
        demand(hash_equals($argv[$arg]??'',hash('sha256',$store->verified($doc,$i->public_id,$kind))),'PDF changed.');
    }
    demand(DB::table('mcp_invoice_operations')->where('resource_reference',$i->public_id)->where('tool','invoice.delivery.requested')->count()===1,'Delivery operation missing.');
    demand(DB::table('audit_events')->where('event','invoice.delivery.accepted')->where('actor_id',$i->issuer_id)->count()===1,'Delivery audit missing.');
    echo "BROWSER_DELIVERY_NOTIFICATION_ONLY=PASS\nBROWSER_DELIVERY_PROTECTED_COMMERCE=PASS\n";
    break;
default: throw new RuntimeException('Unknown fixture operation.');
}
