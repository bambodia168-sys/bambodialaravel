<?php

namespace Tests\Support;

use App\Models\{MarketplaceInvoice,MarketplaceListing,MarketplaceOrder,User};
use App\Support\Invoices\InvoiceDraftService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InvoiceLifecycleFixture
{
    public static function draft(): MarketplaceInvoice
    {
        config(['commerce.enabled'=>true,'invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true]);
        $seller=User::query()->create(['name'=>'Synthetic seller','email'=>Str::uuid().'@example.test',
            'password'=>'FixtureOnly123!','role'=>'freelancer','account_status'=>'active']);
        $buyer=User::query()->create(['name'=>'Synthetic buyer','email'=>Str::uuid().'@example.test',
            'password'=>'FixtureOnly123!','role'=>'customer','account_status'=>'active']);
        $listing=MarketplaceListing::query()->create(['user_id'=>$seller->id,'type'=>'service','title'=>'Synthetic lifecycle item',
            'description'=>'Disposable fixture only','status'=>'published','currency'=>'USD','price'=>'25.00']);
        $order=MarketplaceOrder::query()->create(['number'=>(string)Str::uuid(),'buyer_id'=>$buyer->id,'seller_id'=>$seller->id,
            'marketplace_listing_id'=>$listing->id,'request_key'=>(string)Str::uuid(),'listing_title'=>$listing->title,
            'buyer_name'=>$buyer->name,'seller_name'=>$seller->name,'total'=>'25.00','currency'=>'USD','status'=>'awaiting_payment']);
        $service=app(InvoiceDraftService::class);
        $preview=$service->preview($seller,$order->reference());
        $receipt=$service->mutate($seller,'create',$order->reference(),$preview['version'],(string)Str::uuid(),true);
        return MarketplaceInvoice::query()->where('public_id',$receipt['invoice_id'])->sole();
    }

    public static function enableAllocator(): void
    {
        config(['commerce.enabled'=>true,'invoices.enabled'=>true,'invoice_lifecycle.issuance_enabled'=>true,
            'invoice_lifecycle.numbering_reconciled'=>true]);
    }

    public static function protectedRecords(): array
    {
        $result=[];
        foreach (['users','marketplace_listings','marketplace_orders','commerce_payments','commerce_order_operations',
            'marketplace_invoices','marketplace_invoice_items','mcp_invoice_operations','audit_events',
            'account_notifications','email_deliveries','product_entitlements','service_inquiries'] as $table) {
            $result[$table]=hash('sha256',DB::table($table)->orderBy('id')->get()->toJson());
        }
        return $result;
    }
}
