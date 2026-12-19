<?php

namespace App\Support;

use App\Models\AccountNotification;
use App\Models\ProductFileVersion;
use App\Models\ProductLicense;
use Illuminate\Database\Eloquent\Builder;

final class ProductUpdateAccess
{
    /** A paid customer may use explicitly shared releases under the same license.
     * Complimentary grants stay limited to the original version.
     */
    public static function paidUpdates(ProductLicense $license): bool
    {
        $grant=$license->entitlement;
        $product=$license->product;
        $definition=$license->definition;
        return $license->source==='verified_purchase' && $grant!==null && $grant->marketplace_order_id!==null && $grant->isActive()
            && $license->isActive() && $grant->purchaseDeliveryComplete($license)
            && $product!==null && $product->type==='product' && $product->status==='published'
            && $definition!==null && $definition->status==='active'
            && in_array($license->tier,['regular','extended'],true)
            && $definition->allowsTier($license->tier)
            && ($license->tier!=='extended' || $product->extended_price!==null)
            && (int)$definition->id===(int)($license->tier==='regular'?$product->license_definition_id:$product->extended_license_definition_id)
            && $license->customer?->account_status==='active'
            && in_array($license->customer?->role,['customer','subscriber','freelancer'],true);
    }

    public static function canDownload(ProductLicense $license, ProductFileVersion $release): bool
    {
        return (int)$license->marketplace_listing_id===(int)$release->marketplace_listing_id
            && $release->isApproved()
            && $license->entitlement?->isActive()
            && ProductLicenseLifecycle::eligible($license)
            && $license->customer?->account_status==='active'
            && in_array($license->customer?->role,['customer','subscriber','freelancer'],true)
            && ((int)$release->id===(int)$license->product_file_version_id || ($release->shared_update && self::paidUpdates($license)));
    }

    public static function query(ProductLicense $license): Builder
    {
        $shared=self::paidUpdates($license);
        return ProductFileVersion::query()->where('marketplace_listing_id',$license->marketplace_listing_id)
            ->where('status','approved')->where(function(Builder $q) use($license,$shared): void {
                $q->whereKey($license->product_file_version_id);
                if($shared) $q->orWhere('shared_update',true);
            });
    }

    public static function latest(ProductLicense $license,string $target): ?ProductFileVersion
    {
        $latest=null;
        foreach(self::query($license)->where('target',$target)->cursor() as $release){
            if(!$release->isApproved() || !ProductVault::validVersion($release->version)) continue;
            // Hash the selected, immutable original only at actual delivery.
            if(!ProductVault::availablePath($release->storage_path,(int)$release->byte_size)) continue;
            if(!$latest || version_compare($release->version,$latest->version,'>')) $latest=$release;
        }
        return $latest;
    }

    /** Invoked inside the single transition pending -> approved.
     * No message on raw upload, rejection, or subsequent scanning.
     */
    public static function notifyApproved(ProductFileVersion $release): void
    {
        if(!$release->shared_update || !$release->isApproved()) return;
        $notified=[];
        ProductLicense::query()->where('marketplace_listing_id',$release->marketplace_listing_id)
            ->where('status','active')->whereNull('revoked_at')
            ->with(['entitlement.purchaseOrder'=>fn($q)=>$q->withExists('paidAttempt'),'definition','product','customer','version'])
            ->chunkById(100,function($licenses)use($release,&$notified):void {
                foreach($licenses as $license){
                    if(isset($notified[$license->user_id]) || (int)$license->product_file_version_id===(int)$release->id || !self::paidUpdates($license) || !$license->version
                        || version_compare($release->version,$license->version->version,'<')) continue;
                    $notified[$license->user_id]=true;
                    AccountNotification::deliver((int)$license->user_id,'vault.update.available',
                        'Product update available: '.mb_substr($license->product->title,0,130),
                        'Version '.$release->version.' ('.(ProductVault::TARGETS[$release->target]??$release->target).') passed release review. Sign in to download your licensed update.',
                        route('account.downloads.versions',$license->entitlement,false));
                }
            });
    }
}
