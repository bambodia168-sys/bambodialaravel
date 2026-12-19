<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\ProductDownloadEvent;
use App\Models\ProductEntitlement;
use App\Models\ProductFileVersion;
use App\Support\ProductUpdateAccess;
use App\Support\ProductLicenseLifecycle;
use App\Support\ProductReleaseDelivery;
use App\Support\ProductReadiness;
use App\Support\ProductVault;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductDownloadController extends Controller
{
    public function index(Request $request): View
    {
        $entitlements = ProductEntitlement::query()
            ->where('user_id', $request->user()->id)
            ->with(['version.product:id,public_id,user_id,type,title,status,license_definition_id,cover_media_id',
                'license:id,product_entitlement_id,marketplace_listing_id,product_file_version_id,user_id,support_term,support_expires_at',
                'purchaseOrder' => fn ($order) => $order->select(['id','buyer_id','marketplace_listing_id','fulfillment_version_id','license_tier','status'])->withExists('paidAttempt')])
            ->latest()->paginate(10);

        return view('account.downloads', compact('entitlements'));
    }

    public function versions(Request $request,ProductEntitlement $entitlement): View
    {
        abort_unless((int)$entitlement->user_id===(int)$request->user()->id,404);
        $license=$entitlement->license;
        abort_unless($license && $entitlement->isActive() && ProductLicenseLifecycle::eligible($license),403);
        $license->loadMissing(['product','definition','customer','entitlement']);
        $versions=ProductUpdateAccess::query($license)->latest('id')->paginate(15);
        return view('account.product-download-versions',compact('entitlement','license','versions'));
    }

    public function downloadVersion(Request $request,ProductEntitlement $entitlement,ProductFileVersion $release): BinaryFileResponse
    {
        abort_unless((int)$entitlement->user_id===(int)$request->user()->id,404);
        $license=$entitlement->license;
        abort_unless($license && (int)$release->marketplace_listing_id===(int)$license->marketplace_listing_id,404);
        return ProductReleaseDelivery::download($request,$license,$release);
    }

    public function download(Request $request, ProductEntitlement $entitlement): BinaryFileResponse
    {
        abort_unless((int) $entitlement->user_id === (int) $request->user()->id, 404);
        abort_unless(in_array($request->user()->role, ['customer', 'subscriber', 'freelancer'], true), 403);
        $entitlement->load('version.product');

        abort_unless($entitlement->isActive(), 403, 'Download access has expired or been revoked.');
        abort_unless($entitlement->purchaseDeliveryComplete(), 403, 'Purchase delivery is not complete.');
        $version = $entitlement->version;
        abort_unless($version && $version->isApproved(), 403, 'The selected release is not available.');
        $product = $version->product;
        abort_unless($product && $product->type === 'product' && $product->status === 'published', 403);
        ProductReadiness::assertListing($product);

        $path = ProductVault::verifiedPath($version->storage_path, $version->sha256, (int) $version->byte_size);
        abort_unless($path !== null, 409, 'Stored release integrity could not be confirmed.');

        // Restrict the final filename to a predictable, non-user-controlled value.
        $name = 'bambodia-'.$product->public_id.'-'.$version->version.'.'.$version->file_type;
        $mime = match ($version->file_type) {
            'pdf' => 'application/pdf',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'zip' => 'application/zip',
            default => 'application/octet-stream',
        };

        DB::transaction(function () use ($entitlement, $request, $version): void {
            // Re-check revocation on the database row immediately before recording a download.
            $locked = ProductEntitlement::query()->lockForUpdate()->findOrFail($entitlement->id);
            abort_unless($locked->isActive() && $locked->purchaseDeliveryComplete(), 403, 'Download access is no longer available.');
            $current = $version->fresh();
            abort_unless($current && $current->isApproved(), 403);
            ProductDownloadEvent::query()->create([
                'product_entitlement_id' => $locked->id,
                'user_id' => $request->user()->id,
                'product_file_version_id' => $version->id,
                'sha256' => $version->sha256,
                'created_at' => now(),
            ]);
            AuditEvent::record('vault.download.served', $request->user(), $request);
        });

        return response()->download($path, $name, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }
}
