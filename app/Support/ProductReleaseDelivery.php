<?php

namespace App\Support;

use App\Models\AuditEvent;
use App\Models\ProductDownloadEvent;
use App\Models\ProductFileVersion;
use App\Models\ProductLicense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ProductReleaseDelivery
{
    public static function download(Request $request,ProductLicense $license,ProductFileVersion $release,?string $deviceBinding=null): BinaryFileResponse
    {
        abort_unless(ProductUpdateAccess::canDownload($license,$release),403,'This release is not available under your license.');
        ProductReadiness::assertListing($license->product);
        $path=ProductVault::verifiedPath($release->storage_path,$release->sha256,(int)$release->byte_size);
        abort_unless($path!==null,409,'Release integrity could not be confirmed.');
        DB::transaction(function()use($request,$license,$release,$deviceBinding):void{
            $locked=ProductLicense::query()->lockForUpdate()->findOrFail($license->id);
            $locked->load(['entitlement','definition','product','version','customer']);
            $current=ProductFileVersion::query()->findOrFail($release->id);
            abort_unless(ProductUpdateAccess::canDownload($locked,$current)
                && hash_equals($current->sha256,$release->sha256)
                && $current->storage_path===$release->storage_path,403);
            if($deviceBinding!==null){
                abort_unless($locked->activations()->where('domain',$deviceBinding)->where('status','active')->exists(),403);
            }
            ProductDownloadEvent::query()->create([
                'product_entitlement_id'=>$locked->product_entitlement_id,'user_id'=>$locked->user_id,
                'product_file_version_id'=>$current->id,'sha256'=>$current->sha256,'created_at'=>now(),
            ]);
            AuditEvent::record('vault.download.served',$locked->customer,$request);
        });
        $name='bambodia-'.$license->product->public_id.'-'.$release->version.'-'.$release->target.'.'.$release->file_type;
        return response()->download($path,$name,[
            'Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store, max-age=0',
            'X-Content-Type-Options'=>'nosniff','Cross-Origin-Resource-Policy'=>'same-origin',
            'Content-Security-Policy'=>'sandbox','Referrer-Policy'=>'no-referrer',
            'X-Artifact-SHA256'=>$release->sha256,
        ]);
    }
}
