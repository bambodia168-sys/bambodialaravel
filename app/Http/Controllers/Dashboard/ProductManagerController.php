<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceListing;
use Illuminate\Http\RedirectResponse;
use App\Support\MarketplaceManagement;
use App\Support\ProductLaunchReadiness;
use App\Support\ProductLaunchPreparation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductManagerController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(MarketplaceManagement::mayView($request->user()), 403);
        $query = MarketplaceListing::query()->where('type', 'product')->with(['creator:id,public_id,name', 'category:id,name,type,is_active', 'licenseDefinition', 'coverAsset', 'featuredAsset']);
        $filters = MarketplaceManagement::applyFilters($query, $request, 'product', [
            'all' => 'All statuses', 'review_queue' => 'Awaiting review', ...MarketplaceManagement::STATUSES, 'withdrawn' => 'Withdrawn',
        ]);
        $tab = $request->query('tab') === 'readiness' ? 'readiness' : 'inventory';
        $products = $query->latest()->paginate(10)->appends($request->except('preflight'));
        $readiness = $tab === 'readiness' ? ProductLaunchReadiness::inspect($products->getCollection()) : [];
        $launchSummary = $tab === 'readiness' ? ProductLaunchReadiness::summary() : [];

        $fileCheck = null;
        $checkedProductId = null;
        if ($tab === 'readiness' && $request->has('preflight')) {
            abort_unless(in_array($request->user()->role, ['admin', 'super_admin'], true), 403);
            $data = $request->validate(['preflight' => ['required', 'string', 'regex:/^[0-9]{9}$/D']]);
            $selected = $products->getCollection()->first(fn ($product) => (string) $product->public_id === $data['preflight']);
            abort_unless($selected, 404);
            $fileCheck = ProductLaunchPreparation::checkFiles($selected, (int) $request->user()->id);
            $checkedProductId = $selected->id;
        }

        return view('dashboard.products', [...$filters, 'products' => $products,
            'tab' => $tab, 'readiness' => $readiness, 'launchSummary' => $launchSummary,
            'fileCheck' => $fileCheck, 'checkedProductId' => $checkedProductId]);
    }

    public function decide(Request $request, MarketplaceListing $product): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['published', 'rejected'])]]);

        DB::transaction(function () use ($product, $data, $request): void {
            $product = MarketplaceListing::query()->lockForUpdate()->findOrFail($product->id);
            abort_unless($product->type === 'product', 404);
            MarketplaceManagement::changeStatus($product, $data['decision'], $request);
        });

        return back()->with('status', 'Product '.$data['decision'].'.');
    }
}
