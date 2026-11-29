<?php
/** Disposable synthetic acceptance fixtures; never run on a deployed site. */
declare(strict_types=1);
use App\Models\{MarketplaceInvoice, MarketplaceInvoiceItem, MarketplaceListing, MarketplaceOrder, User};
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function demand(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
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
    echo "SYNTHETIC_ISSUANCE_FIXTURE=PASS\n";
    break;
case 'verify':
    $fixture=json_decode(file_get_contents($f),true,512,JSON_THROW_ON_ERROR);
    $i=MarketplaceInvoice::query()->where('public_id',$fixture['id'])->sole();
    demand($i->status==='issued' && $i->revision===2 && preg_match('/^inv-[1-9][0-9]{9}$/D',$i->invoice_number)===1,'Issue state mismatch.');
    demand(snapshot()===json_decode(file_get_contents($b),true,512,JSON_THROW_ON_ERROR),'Protected commerce records changed.');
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
    demand(snapshot()===json_decode(file_get_contents($b),true,512,JSON_THROW_ON_ERROR),'Protected commerce changed.');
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
default: throw new RuntimeException('Unknown fixture operation.');
}
