<?php

namespace App\Http\Controllers\Creator;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\FeatureFlag;
use App\Models\MarketplaceListing;
use App\Models\ProductFileVersion;
use App\Support\ProductVault;
use App\Support\ProductReleaseUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use App\Support\ProductLaunchPreparation;
use App\Support\ProductLaunchReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductVaultController extends Controller
{
    public function index(Request $request, MarketplaceListing $product): View
    {
        $product = $this->ownedProduct($request, $product);
        $status = (string)$request->query('status','all');
        abort_unless(in_array($status,['all','pending','approved','rejected','disabled'],true),404);
        $ownedVersions = ProductFileVersion::query()->where('marketplace_listing_id',$product->id);
        $counts = (clone $ownedVersions)->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total','status');
        $versions = (clone $ownedVersions)
            ->when($status!=='all',fn($q)=>$q->where('status',$status))
            ->latest('id')->paginate(10)->appends($request->except('preflight'));

        $canUpload = FeatureFlag::isEnabled('creator_submissions') && self::uploadableStatus($product->status, false);

        $readiness = ProductLaunchReadiness::inspect(new \Illuminate\Database\Eloquent\Collection([$product]))[$product->id];
        $fileCheck = $request->query('preflight') === '1'
            ? ProductLaunchPreparation::checkFiles($product, (int) $request->user()->id)
            : null;
        return view('account.product-versions',compact('product','versions','status','counts','canUpload','readiness','fileCheck'));
    }

    public function store(Request $request, MarketplaceListing $product): RedirectResponse
    {
        return $this->upload($request, $product, false);
    }

    public function storeFromBuilder(Request $request, MarketplaceListing $product): RedirectResponse
    {
        return $this->upload($request, $product, true);
    }

    private function upload(Request $request, MarketplaceListing $product, bool $fromBuilder, bool $assembled = false): RedirectResponse
    {
        abort_unless(FeatureFlag::isEnabled('creator_submissions'), 403);
        $product = $this->ownedProduct($request, $product);
        abort_unless(self::uploadableStatus($product->status, $fromBuilder), 409,
            'Uploads require an editable product draft or an eligible published product.');

        $data = $request->validate([
            'version' => ['required', 'string', 'max:32', 'regex:/^(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})\.(0|[1-9][0-9]{0,8})$/D'],
            'target' => ['nullable', Rule::in(array_keys(ProductVault::TARGETS))],
            'shared_update' => ['sometimes','accepted'],
            'release_notes' => ['required', 'string', 'min:20', 'max:3000'],
            'rights_attested' => ['required', 'accepted'],
            'rights_evidence' => ['required','string','min:30','max:3000'],
            'rights_source_url' => ['nullable','url','starts_with:https://','max:500'],
            'artifact' => ['required', 'file', 'max:'.($assembled ? ProductVault::MAX_UPLOAD_KB : ProductVault::DIRECT_UPLOAD_KB)],
        ]);

        if (ProductFileVersion::query()->where('marketplace_listing_id', $product->id)
            ->where('version', $data['version'])->where('target',$data['target']??'universal')->exists()) {
            throw ValidationException::withMessages(['version' => 'This version and platform already exist and cannot be replaced.']);
        }

        $file = $request->file('artifact');
        $inspection = ProductVault::inspect($file);
        $path = ProductVault::persist($file, (int) $request->user()->id, (int) $product->id, $inspection['type']);

        try {
            $stored = ProductVault::verifiedPath($path, $inspection['sha256'], (int) $file->getSize());
            if ($stored === null) {
                throw ValidationException::withMessages(['artifact' => 'The private file failed its integrity check.']);
            }

            DB::transaction(function () use ($product, $request, $file, $path, $data, $inspection, $fromBuilder): void {
                // The immutable version and platform combination also has a database unique index.
                $locked = MarketplaceListing::query()->lockForUpdate()->findOrFail($product->id);
                abort_unless($locked->type === 'product'
                    && (int) $locked->user_id === (int) $request->user()->id
                    && self::uploadableStatus($locked->status, $fromBuilder), 409, 'The product is not currently editable.');

                abort_if(ProductFileVersion::query()->where('marketplace_listing_id',$locked->id)->where('version',$data['version'])->where('target',$data['target']??'universal')->exists(),409,'This version and platform already exist.');
                $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $name = preg_replace('/[\x00-\x1f\x7f]/', '', $name) ?: 'product-file.'.$inspection['type'];
                ProductFileVersion::query()->create([
                    'marketplace_listing_id' => $locked->id,
                    'uploaded_by' => $request->user()->id,
                    'version' => $data['version'],
                    'target' => $data['target']??'universal',
                    'shared_update' => $request->boolean('shared_update'),
                    'release_notes' => $data['release_notes'],
                    'original_filename' => mb_substr($name, 0, 180),
                    'storage_path' => $path,
                    'file_type' => $inspection['type'],
                    'byte_size' => $file->getSize(),
                    'sha256' => $inspection['sha256'],
                    'rights_attested_at' => now(),
                    'rights_evidence'=>$data['rights_evidence'],
                    'rights_source_url'=>$data['rights_source_url']??null,
                    'rights_review_status'=>'pending',
                    'malware_scan_status'=>'pending',
                    'status' => 'pending',
                ]);

                AuditEvent::record('vault.version.uploaded', $request->user(), $request);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }

        return ($fromBuilder
            ? redirect('/builder?='.$product->public_id)
            : redirect()->route('studio.vault.index', $product))
            ->with('status', 'Original file uploaded privately. Rights and malware review are required before any downloads.');
    }

    private function uploadScope(Request $request, MarketplaceListing $product): MarketplaceListing
    {
        abort_unless(FeatureFlag::isEnabled('creator_submissions'),403);
        $product=$this->ownedProduct($request,$product);
        abort_unless(self::uploadableStatus($product->status,false),409,'Product is not editable.');
        return $product;
    }

    public function startUpload(Request $request, MarketplaceListing $product): JsonResponse
    {
        $product=$this->uploadScope($request,$product);
        $data=$request->validate([
            'upload_id'=>['required','uuid','regex:/^[a-f0-9-]{36}$/D'],
            'filename'=>['required','string','max:180','regex:/^[^\x00-\x1f\x7f\/\\\\]+$/u'],
            'size'=>['required','integer','min:1','max:'.(ProductVault::MAX_UPLOAD_KB*1024)],
            'fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],
        ]);
        $ext=strtolower(pathinfo($data['filename'],PATHINFO_EXTENSION));
        abort_unless(in_array($ext,ProductVault::ALLOWED_TYPES,true),422,'Unsupported file extension.');
        return response()->json(ProductReleaseUpload::start((int)$request->user()->id,(int)$product->id,$data))
            ->header('Cache-Control','private, no-store');
    }

    public function uploadProgress(Request $request, MarketplaceListing $product, string $upload): JsonResponse
    {
        $product=$this->uploadScope($request,$product);
        return response()->json(ProductReleaseUpload::progress((int)$request->user()->id,(int)$product->id,$upload))
            ->header('Cache-Control','private, no-store');
    }

    public function uploadChunk(Request $request, MarketplaceListing $product, string $upload): JsonResponse
    {
        $product=$this->uploadScope($request,$product);
        $data=$request->validate(['offset'=>['required','integer','min:0','max:'.(ProductVault::MAX_UPLOAD_KB*1024)],
            'chunk'=>['required','file','max:'.intdiv(ProductVault::CHUNK_BYTES,1024)]]);
        return response()->json(ProductReleaseUpload::append((int)$request->user()->id,(int)$product->id,$upload,(int)$data['offset'],$request->file('chunk')))
            ->header('Cache-Control','private, no-store');
    }

    public function completeUpload(Request $request, MarketplaceListing $product, string $upload): JsonResponse
    {
        $product=$this->uploadScope($request,$product);
        ProductReleaseUpload::complete((int)$request->user()->id,(int)$product->id,$upload,function(UploadedFile $file) use($request,$product) {
            $request->files->set('artifact',$file);
            return $this->upload($request,$product,false,true);
        });
        return response()->json(['complete'=>true,'redirect'=>route('studio.vault.index',$product,false)])
            ->header('Cache-Control','private, no-store');
    }

    public function cancelUpload(Request $request, MarketplaceListing $product, string $upload): JsonResponse
    {
        // Cancellation is permitted even if submissions are paused.
        $product=$this->ownedProduct($request,$product);
        ProductReleaseUpload::cancel((int)$request->user()->id,(int)$product->id,$upload);
        return response()->json(['cancelled'=>true])->header('Cache-Control','private, no-store');
    }

    public function evidence(Request $request, MarketplaceListing $product, ProductFileVersion $version): RedirectResponse
    {
        $product=$this->ownedProduct($request,$product);
        abort_unless((int)$version->marketplace_listing_id===(int)$product->id,404);
        $data=$request->validate([
            'rights_evidence'=>['required','string','min:30','max:3000'],
            'rights_source_url'=>['nullable','url','starts_with:https://','max:500'],
        ]);
        DB::transaction(function()use($request,$product,$version,$data){
            $locked=ProductFileVersion::query()->lockForUpdate()->findOrFail($version->id);
            abort_unless((int)$locked->marketplace_listing_id===(int)$product->id
                && in_array($locked->status,['pending','approved'],true),409);

            $locked->update([
                'rights_evidence'=>$data['rights_evidence'],
                'rights_source_url'=>$data['rights_source_url']??null,
                'rights_attested_at'=>now(),
                'rights_review_status'=>'pending','rights_reviewed_by'=>null,
                'rights_reviewed_at'=>null,'rights_review_note'=>null,
            ]);
            AuditEvent::record('vault.rights.evidence_updated',$request->user(),$request);
        });
        return back()->with('status','Rights evidence updated. Independent review is required before downloads are permitted.');
    }

    /** The Builder remains draft-only; the owner-only release workspace also accepts published releases. */
    private static function uploadableStatus(string $status, bool $fromBuilder): bool
    {
        return in_array($status, $fromBuilder ? ['draft', 'rejected'] : ['draft', 'rejected', 'published'], true);
    }

    private function ownedProduct(Request $request, MarketplaceListing $product): MarketplaceListing
    {
        abort_unless($product->type === 'product'
            && (int) $product->user_id === (int) $request->user()->id, 404);

        return $product;
    }
}
