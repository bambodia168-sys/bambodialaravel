<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\ProductFileVersion;
use App\Models\ProductLicense;
use App\Support\ProductLicenseLifecycle;
use App\Support\ProductReleaseDelivery;
use App\Support\ProductUpdateAccess;
use App\Support\ProductVault;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductUpdateApiController extends Controller
{
    /** The existing domain API remains unchanged. Desktop installations use an
     * independently generated random secret and share the same activation slots.
     */
    private function credentials(Request $request,bool $deviceOnly=false): array
    {
        abort_if(app()->isProduction() && !$request->isSecure(),403,'HTTPS is required.');
        $key=$request->bearerToken();
        $product=$request->header('X-Bambodia-Product');
        $device=$request->header('X-Bambodia-Installation-Key');
        $domain=$request->header('X-Bambodia-Domain');
        abort_unless(is_string($key) && preg_match('/^BAM-[A-F0-9]{48}$/D',$key)
            && is_string($product) && preg_match('/^[0-9]{9}$/D',$product),403,'License authentication failed.');
        if(is_string($device) && $domain===null && preg_match('/^[a-f0-9]{64}$/D',$device)){
            // Colon prevents confusion with the legacy DNS-domain validation.
            $binding='device:'.hash('sha256',$device);
        }elseif(!$deviceOnly && $device===null && is_string($domain)){
            $binding=ProductLicenseLifecycle::domain($domain);
        }else abort(403,'Installation authentication failed.');
        $license=ProductLicenseLifecycle::byKey($key);
        abort_unless($license && ProductLicenseLifecycle::eligible($license)
            && hash_equals((string)$license->product->public_id,$product)
            && $license->customer?->account_status==='active'
            && in_array($license->customer?->role,['customer','subscriber','freelancer'],true),403,'License authentication failed.');
        return [$license,$binding];
    }

    private function active(ProductLicense $license,string $binding): void
    {
        abort_unless($license->activations()->where('domain',$binding)->where('status','active')->exists(),403,'Installation is not active.');
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control','private, no-store, max-age=0')->header('Referrer-Policy','no-referrer');
    }

    public function activateDevice(Request $request): JsonResponse
    {
        [$license,$binding]=$this->credentials($request,true);
        ProductLicenseLifecycle::activate($license,$binding);
        return $this->json(['valid'=>true,'status'=>'activated','license_id'=>$license->public_id,
            'product_id'=>$license->product->public_id,'tier'=>$license->tier,'check_again_after_seconds'=>21600]);
    }

    public function validateDevice(Request $request): JsonResponse
    {
        [$license,$binding]=$this->credentials($request,true);
        $this->active($license,$binding);
        $license->activations()->where('domain',$binding)->where('status','active')->update(['last_validated_at'=>now()]);
        return $this->json(['valid'=>true,'status'=>'active','license_id'=>$license->public_id,
            'product_id'=>$license->product->public_id,'tier'=>$license->tier,'check_again_after_seconds'=>21600]);
    }

    public function deactivateDevice(Request $request): JsonResponse
    {
        [$license,$binding]=$this->credentials($request,true);
        DB::transaction(function()use($license,$binding,$request):void{
            $locked=ProductLicense::query()->lockForUpdate()->findOrFail($license->id);
            $locked->load(['entitlement','version','definition','product']);
            abort_unless(ProductLicenseLifecycle::eligible($locked),403);
            $changed=$locked->activations()->where('domain',$binding)->where('status','active')
                ->update(['status'=>'deactivated','deactivated_at'=>now()]);
            if($changed) AuditEvent::record('license.device.deactivated',$locked->customer,$request);
        });
        return $this->json(['valid'=>true,'status'=>'deactivated']);
    }

    public function check(Request $request): JsonResponse
    {
        [$license,$binding]=$this->credentials($request);
        $this->active($license,$binding);
        abort_unless($license->entitlement?->isActive(),403,'Download entitlement is not active.');
        $data=$request->validate($this->updateRules());
        return $this->json($this->updateData($license,$data));
    }

    private function updateRules(string $requirement='required'): array
    {
        return [
            'target'=>[$requirement==='required'?'required':'required_with:installed_version',Rule::in(array_keys(ProductVault::TARGETS))],
            'installed_version'=>[$requirement==='required'?'required':'required_with:target','string','max:32','regex:/^(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})$/D'],
        ];
    }

    /** A single client-facing round trip for any licensed desktop or web installation.
     * First activation is explicit; a periodic check never consumes or reopens a slot.
     */
    public function sync(Request $request): JsonResponse
    {
        [$license,$binding]=$this->credentials($request);
        abort_unless($license->entitlement?->isActive(),403,'Download entitlement is not active.');
        $data=$request->validate(['activate'=>['sometimes','boolean'],...$this->updateRules('optional')]);
        $updatesChecked=isset($data['target'],$data['installed_version']);
        if($request->boolean('activate')){
            ProductLicenseLifecycle::activate($license,$binding);
        }else{
            $this->active($license,$binding);
        }
        $license->activations()->where('domain',$binding)->where('status','active')->update(['last_validated_at'=>now()]);
        $result=$updatesChecked ? $this->updateData($license,$data) : [
            'valid'=>true,'product_id'=>$license->product->public_id,'check_again_after_seconds'=>21600,
        ];
        return $this->json([...$result,'status'=>'active','license_id'=>$license->public_id,
            'tier'=>$license->tier,'expires_at'=>$license->expires_at?->toIso8601String(),
            'updates_checked'=>$updatesChecked]);
    }

    private function updateData(ProductLicense $license,array $data): array
    {
        $release=ProductUpdateAccess::latest($license,$data['target']);
        $update=$release && version_compare($release->version,$data['installed_version'],'>');
        $metadata=$release?[
            'artifact_id'=>(string)$release->id,'version'=>$release->version,'target'=>$release->target,
            'format'=>$release->file_type,'size_bytes'=>(int)$release->byte_size,'sha256'=>$release->sha256,
            'release_notes'=>$release->release_notes,'approved_at'=>$release->reviewed_at?->toIso8601String(),
            // Credentials are never included in a URL. The client must authenticate again.
            'download_url'=>rtrim(config('app.url'),'/').route('api.v1.product-updates.download',$release,false),
        ]:null;
        return ['valid'=>true,'product_id'=>$license->product->public_id,
            'installed_version'=>$data['installed_version'],'update_available'=>(bool)$update,'latest'=>$metadata,
            'check_again_after_seconds'=>3600];
    }

    public function download(Request $request,ProductFileVersion $release): BinaryFileResponse
    {
        [$license,$binding]=$this->credentials($request);
        $this->active($license,$binding);
        abort_unless((int)$release->marketplace_listing_id===(int)$license->marketplace_listing_id,404);
        return ProductReleaseDelivery::download($request,$license,$release,$binding);
    }
}
