<?php

namespace App\Http\Controllers\Creator;

use App\Http\Controllers\Controller;
use App\Support\BuilderContent;
use App\Support\BuilderGallery;
use App\Support\BuilderSubmissionTerms;
use App\Support\BuilderFeaturedMedia;
use App\Models\AuditEvent;
use App\Models\FeatureFlag;
use App\Models\LicenseDefinition;
use App\Models\MarketplaceListing;
use App\Models\MediaAsset;
use App\Models\MarketplaceCategory;
use App\Support\ProductReadiness;
use App\Support\ProductVault;
use App\Support\SubmissionNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string)$request->query('status','all');
        abort_unless(in_array($status,['all','draft','pending','in_review','published','rejected','archived'],true),404);
        $search = trim((string)$request->query('q',''));
        abort_unless(mb_strlen($search)<=120,404);
        $owned = MarketplaceListing::query()->inCreatorStudio()->where('type','product')
            ->where('user_id',$request->user()->id);
        $counts = (clone $owned)->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total','status');
        $products = (clone $owned)
            ->with(['licenseDefinition:id,name,version,tier,status,public_id,slug',
                    'extendedLicenseDefinition:id,name,version,tier,status,public_id,slug',
                    'coverAsset:id,public_id,alt_text,review_status'])
            ->when($status!=='all',fn($q)=>$q->where('status',$status))
            ->when($status==='all',fn($q)=>$q->where('status','!=','archived'))
            ->when($search!=='',fn($q)=>$q->where(function($inner)use($search){
                $inner->where('title','like','%'.$search.'%')
                    ->orWhere('public_id','like','%'.$search.'%');
            }))
            ->latest()->paginate(10)->withQueryString();

        $licenses = LicenseDefinition::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'version']);
        $assets = MediaAsset::query()->where('user_id', $request->user()->id)
            ->latest()->get(['id', 'public_id', 'alt_text']);

        $categories=MarketplaceCategory::query()->where('type','product')
            ->where('is_active',true)->orderBy('sort_order')->orderBy('name')->get(['id','name']);
        return view('account.products', compact('products', 'licenses', 'assets','categories','status','search','counts'));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(FeatureFlag::isEnabled('creator_submissions'), 403);
        $data = $this->validated($request);
        $termsHash = BuilderSubmissionTerms::requireAcceptance($request, draft: $data['status'] === 'draft');

        if ($data['status'] === 'pending') {
            ProductReadiness::assertReady(
                $request->user()->id,
                $data['license_definition_id'] ?? null,
                $data['cover_media_id'] ?? null
            );
        }

        $product = DB::transaction(function () use ($data, $request, $termsHash) {
            $product = MarketplaceListing::query()->create([
                ...$data,
                'user_id' => $request->user()->id,
                'type' => 'product',
                'currency' => 'USD',
            ]);
            BuilderSubmissionTerms::record($termsHash, (int) $request->user()->id, 'product', (int) $product->id);
            AuditEvent::record('product.created', $request->user(), $request);
            if ($product->status === 'pending') {
                SubmissionNotifications::send($product);
            }

            return $product;
        });

        if ($request->boolean('builder_mode')) {
            return redirect('/builder?='.$product->public_id)->with('status', 'Digital product saved.');
        }

        return redirect()->route('studio.products.index')->with('status', 'Digital product saved.');
    }

    public function update(Request $request, MarketplaceListing $product): RedirectResponse
    {
        abort_unless(FeatureFlag::isEnabled('creator_submissions'), 403);
        DB::transaction(function () use ($request, $product): void {
            $record = MarketplaceListing::query()->lockForUpdate()->findOrFail($product->id);
            abort_unless($record->type === 'product' && (int) $record->user_id === (int) $request->user()->id, 404);
            abort_unless(in_array($record->status, ['draft', 'rejected'], true), 409, 'Submitted or published products cannot be edited directly.');

            $data = $this->validated($request, (int) $record->user_id, $record);
            $termsHash = BuilderSubmissionTerms::requireAcceptance($request, 'product', (int) $record->id, $data['status'] === 'draft');
            if ($data['status'] === 'pending') {
                ProductReadiness::assertReady(
                    (int) $record->user_id,
                    array_key_exists('license_definition_id', $data) ? $data['license_definition_id'] : $record->license_definition_id,
                    array_key_exists('cover_media_id', $data) ? $data['cover_media_id'] : $record->cover_media_id,
                    $record->cover_media_id,
                );
            }

            $record->update($data);
            BuilderSubmissionTerms::record($termsHash, (int) $request->user()->id, 'product', (int) $record->id);
            AuditEvent::record('product.updated', $request->user(), $request);
            if ($record->status === 'pending') {
                SubmissionNotifications::send($record);
            }
        });

        return back()->with('status', 'Product changes saved.');
    }

    public function validated(Request $request, ?int $ownerId = null, ?MarketplaceListing $record = null): array
    {
        $ownerId ??= (int) $request->user()->id;
        BuilderContent::prepare($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'min:4', 'max:180'],
            'description' => ['required', 'string', 'min:40', 'max:10000'],
            ...BuilderFeaturedMedia::rules(),
            ...BuilderGallery::rules(),
            'description_html' => ['nullable', 'string', 'max:60000'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'regular_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'preview_url' => ['nullable','string','max:500'],
            'software_version' => ['nullable', 'string', 'max:48', 'regex:/^v?[0-9]+\\.[0-9]+\\.[0-9]+(?:-[0-9A-Za-z][0-9A-Za-z.-]{0,24})?$/'],
            'software_published_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'required_with:software_updated_on'],
            'software_updated_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:software_published_on'],
            'extended_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'extended_license_definition_id' => ['nullable', 'integer', Rule::exists('license_definitions', 'id')],
            'license_terms' => ['nullable', 'string', 'max:20000'],
            'license_definition_id' => ['nullable', 'integer', Rule::exists('license_definitions', 'id')],
            'cover_media_id' => ['nullable', 'integer', Rule::exists('media_assets', 'id')],
            'category_id' => ['nullable','integer',Rule::exists('marketplace_categories','id')],
            'status' => ['required', Rule::in(['draft', 'pending'])],
        ]);

        if (! empty($data['cover_media_id'])
            && (int) $data['cover_media_id'] !== (int) $record?->cover_media_id
            && ! MediaAsset::query()->whereKey($data['cover_media_id'])
                ->where('user_id', $ownerId)->exists()) {
            throw ValidationException::withMessages([
                'cover_media_id' => 'Select a preview image from your own Media Library.',
            ]);
        }

        if(!empty($data['category_id']) && !MarketplaceCategory::query()
            ->whereKey($data['category_id'])->where('type','product')->where('is_active',true)->exists()){
            throw ValidationException::withMessages(['category_id'=>'Select an active product category.']);
        }
        BuilderFeaturedMedia::check($data, $ownerId, $record?->featured_media_id);
        BuilderGallery::check($data, $request, $ownerId, $record ? ($record->gallery_media_ids ?? []) : null);
        // Keep existing preview links when older product forms do not send this field.
        if (array_key_exists('preview_url',$data)) {
            $rawPreview=trim((string)($data['preview_url'] ?? ''));
            $data['preview_url']=\App\Support\MarketplaceCardPresentation::safePreviewUrl($rawPreview);
            if($rawPreview!=='' && $data['preview_url']===null) {
                throw ValidationException::withMessages(['preview_url'=>'Use a valid public HTTPS preview link without credentials or a custom port.']);
            }
        }
        if (!empty($data['license_definition_id'])) {
            $regular = LicenseDefinition::query()->find($data['license_definition_id']);
            if (!$regular || !$regular->allowsTier('regular')) {
                throw ValidationException::withMessages(['license_definition_id' =>
                    'Choose an administrator-reviewed Regular License definition.']);
            }
        }
        if (!empty($data['extended_license_definition_id'])) {
            $extended = LicenseDefinition::query()->find($data['extended_license_definition_id']);
            if (!$extended || !$extended->allowsTier('extended')) {
                throw ValidationException::withMessages(['extended_license_definition_id' =>
                    'Choose an administrator-reviewed Extended License definition.']);
            }
        }
        // The editable upload form is separate from the listing form. Store its
        // unfinished metadata only, never a file or an attestation/approval record.
        // Older forms and management edits that omit this field must not erase it.
        if ($request->boolean('builder_mode') && (int) $request->user()->id === $ownerId
            && $request->has('original_release_draft')) {
            $draft = $request->validate([
                'original_release_draft' => ['required', 'array:version,target,shared_update,release_notes,rights_evidence,rights_source_url,rights_attested'],
                'original_release_draft.version' => ['nullable', 'string', 'max:32'],
                'original_release_draft.target' => ['required', Rule::in(array_keys(ProductVault::TARGETS))],
                'original_release_draft.shared_update' => ['required', 'boolean'],
                'original_release_draft.release_notes' => ['nullable', 'string', 'max:3000'],
                'original_release_draft.rights_evidence' => ['nullable', 'string', 'max:3000'],
                'original_release_draft.rights_source_url' => ['nullable', 'string', 'max:500'],
                'original_release_draft.rights_attested' => ['required', 'boolean'],
            ])['original_release_draft'];
            $draft['shared_update'] = (bool) $draft['shared_update'];
            $draft['rights_attested'] = (bool) $draft['rights_attested'];
            $data['original_release_draft'] = $draft;
        }

        if ($request->boolean('builder_mode')) {
            $data['price'] = $data['regular_price'] ?? null;
            if ($data['status'] === 'pending' && ($data['regular_price'] ?? null) === null) {
                throw ValidationException::withMessages(['regular_price' => 'Set a Regular License price before submitting for review.']);
            }
            if (($data['extended_price'] ?? null) !== null) {
                $license = !empty($data['extended_license_definition_id'])
                    ? LicenseDefinition::query()->find($data['extended_license_definition_id'])
                    : null;
                if (!$license || $license->status !== 'active' || !$license->allowsTier('extended')) {
                    throw ValidationException::withMessages([
                        'extended_license_definition_id' => 'Choose an active, administrator-reviewed Extended License.',
                    ]);
                }
            } else {
                $data['extended_license_definition_id'] = null;
            }
        } else {
            unset($data['regular_price'], $data['extended_price'], $data['extended_license_definition_id'],
                $data['software_version'], $data['software_published_on'], $data['software_updated_on']);
        }
        return $data;
    }
}
