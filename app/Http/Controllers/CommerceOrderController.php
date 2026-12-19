<?php

namespace App\Http\Controllers;

use App\Models\CommercePaymentMethod;
use App\Models\CommerceCart;
use App\Models\CommercePayment;
use App\Models\AuditEvent;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\SiteBrandAsset;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\CommerceCollection;
use App\Support\CommerceOffers;
use App\Support\CommercePaymentStart;
use App\Support\OrderFulfillment;
use App\Support\OrderReceipt;
use App\Support\UserManagementAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CommerceOrderController extends Controller
{
    public function __construct(private readonly CommercePaymentStart $paymentStart) {}

    public function index(Request $request): View
    {
        [$orders, $section, $workspace, $heading] = $this->workspace($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(MarketplaceOrder::STATUSES))],
            'q' => ['nullable', 'string', 'max:180'],
        ]);
        $status = $filters['status'] ?? null;
        $search = trim($filters['q'] ?? '');
        $orders = $orders->withExists('paidAttempt')->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $match) => $match->matchingReference($search)->orWhere('listing_title', 'like', '%'.$search.'%')
            ))
            ->latest('id')->paginate(10)->withQueryString();

        return view('commerce.orders', compact('orders', 'section', 'workspace', 'heading', 'status', 'search'));
    }

    public function show(Request $request, string $number): Response
    {
        [$orders, $section, $workspace] = $this->workspace($request);
        $order = $orders->matchingReference($number)
            ->withExists('paidAttempt')->firstOrFail();
        if ($section !== 'dashboard.orders' && in_array($order->status, ['completed', 'refunded'], true)) {
            $order->load('serviceInquiry');
            if ($section === 'account.orders') {
                $order->load(['entitlement' => fn ($grant) => $grant->with([
                    'version:id,file_type',
                    'license:id,product_entitlement_id,marketplace_listing_id,product_file_version_id,user_id',
                ])]);
                $order->entitlement?->setRelation('purchaseOrder', $order);
            }
        }

        $methods = $section === 'account.orders' && $order->status === 'awaiting_payment'
            ? CommercePaymentMethod::query()->where('available', true)->orderBy('name')->get()
            : collect();

        $collectingPayments = CommerceCollection::enabled();
        $payments = $order->payments()->latest('id')->get();
        $refundTracking = $order->license_tier !== null && in_array($order->status, ['completed', 'refunded'], true)
            && Schema::hasTable('commerce_order_operations');
        if ($refundTracking) {
            $order->load('operations');
        }
        $canRecordStripeRefund = $refundTracking && $section === 'dashboard.orders' && $order->status === 'completed'
            && $request->user()->role === 'super_admin'
            && $order->paidAttempt()->where('provider', 'stripe')->exists();
        if ($section !== 'studio.orders') {
            $order->load('review');
        }
        $canReview = $section === 'account.orders' && $order->review === null && $order->isReviewEligible();
        $receiptStatus = OrderReceipt::status($order);
        $hasReceipt = $receiptStatus !== null;
        $showOrderSheet = $section !== 'account.orders' || $hasReceipt;
        $verificationUrl = $receiptStatus ? OrderReceipt::verificationUrl($order) : null;
        $verificationQr = $verificationUrl ? OrderReceipt::qrSource($verificationUrl) : null;

        return response()->view('commerce.show', compact(
            'order', 'section', 'workspace', 'methods', 'payments', 'canReview', 'collectingPayments', 'canRecordStripeRefund',
            'hasReceipt', 'showOrderSheet', 'receiptStatus', 'verificationUrl', 'verificationQr',
        ))
            ->header('Cache-Control', 'private, no-store');
    }

    public function receipt(Request $request, string $number): Response
    {
        [$orders, $section, $workspace] = $this->workspace($request);
        $order = $orders->matchingReference($number)->whereIn('status', ['completed', 'refunded'])
            ->whereNotNull('receipt_number')->withExists('paidAttempt')->firstOrFail();
        $receiptStatus = OrderReceipt::status($order);
        abort_unless($receiptStatus !== null, 404, 'A verified receipt is not available for this order.');
        $verificationUrl = $receiptStatus ? OrderReceipt::verificationUrl($order) : null;
        $qr = $verificationUrl ? OrderReceipt::qrSource($verificationUrl) : null;

        $people = $this->receiptPeople($order, withEmail: true);
        $contacts = [];
        foreach (['buyer' => $order->buyer_id, 'seller' => $order->seller_id] as $party => $id) {
            $person = $people->get($id);
            $canSeeEmail = $section === 'dashboard.orders' || (int) $request->user()->id === (int) $id;
            $contacts[$party] = [
                'location' => $person?->userProfile?->public_location,
                'email' => $canSeeEmail ? $person?->email : null,
            ];
        }

        return response()->view('commerce.receipt', compact('order', 'section', 'workspace', 'receiptStatus', 'verificationUrl', 'qr', 'contacts') + [
            'policies' => OrderReceipt::legalPolicies(),
            'telegramUrl' => OrderReceipt::TELEGRAM_URL,
            'telegramQr' => OrderReceipt::qrSource(OrderReceipt::TELEGRAM_URL),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function verifyReceipt(Request $request, string $reference, string $token): Response
    {
        $order = MarketplaceOrder::query()->select([
            'id', 'public_reference', 'receipt_number', 'status', 'total', 'currency', 'completed_at',
            'marketplace_listing_id', 'buyer_id', 'seller_id',
        ])
            ->where('public_reference', $reference)->whereNotNull('receipt_number')->withExists('paidAttempt')->firstOrFail();
        $status = OrderReceipt::status($order);
        abort_unless($status && hash_equals(OrderReceipt::token($order), $token), 404);

        $viewer = $request->user();
        $authorized = $viewer?->account_status === 'active'
            && (in_array((int) $viewer->id, [(int) $order->buyer_id, (int) $order->seller_id], true)
                || UserManagementAccess::allows($viewer, 'commerce_orders'));
        $listing = MarketplaceListing::query()->publiclyAvailable()->with([
            'creator:id,name,account_status',
            'creator.creatorProfile:user_id,is_public',
            'creator.userProfile:user_id,public_location',
        ])->find($order->marketplace_listing_id);
        $seller = $listing?->creator;
        $publicSeller = $seller?->account_status === 'active' && (int) $seller->id === (int) $order->seller_id;
        $parties = $authorized ? $this->receiptParties($order) : [];
        if (! $authorized && $publicSeller) {
            $parties['seller'] = [
                'name' => $seller->name,
                'location' => $seller->creatorProfile?->is_public ? $seller->userProfile?->public_location : null,
            ];
        }
        $verificationUrl = OrderReceipt::verificationUrl($order);

        return response()->view('commerce.receipt-verification', [
            'reference' => $order->reference(),
            'listing' => $authorized ? $parties['listing'] : $listing?->title,
            'listingUrl' => $listing?->publicUrl(),
            'customer' => $parties['customer'] ?? null,
            'seller' => $parties['seller'] ?? null,
            'signInUrl' => $viewer ? null : route('commerce.receipts.verify.details', compact('reference', 'token')),
            'platform' => SiteSetting::setting('identity.name'),
            'platformAddress' => trim(SiteSetting::setting('identity.receipt_address')),
            'logo' => SiteBrandAsset::urlFor('logo_light'),
            'policies' => OrderReceipt::legalPolicies(),
            'verificationUrl' => $verificationUrl,
            'receiptQr' => OrderReceipt::qrSource($verificationUrl),
            'telegramUrl' => OrderReceipt::TELEGRAM_URL,
            'telegramQr' => OrderReceipt::qrSource(OrderReceipt::TELEGRAM_URL),
            'status' => $status,
            'amount' => $order->currency.' '.$order->total,
            'recorded' => $order->completed_at->setTimezone('Asia/Phnom_Penh')->format('d M Y, H:i'),
        ])->withHeaders([
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function receiptParties(MarketplaceOrder $order): array
    {
        $snapshot = MarketplaceOrder::query()->whereKey($order->id)->firstOrFail(['listing_title', 'buyer_name', 'seller_name']);
        $people = $this->receiptPeople($order);

        return [
            'listing' => $snapshot->listing_title,
            'customer' => ['name' => $snapshot->buyer_name, 'location' => $people->get($order->buyer_id)?->userProfile?->public_location],
            'seller' => ['name' => $snapshot->seller_name, 'location' => $people->get($order->seller_id)?->userProfile?->public_location],
        ];
    }

    private function receiptPeople(MarketplaceOrder $order, bool $withEmail = false): Collection
    {
        return User::query()->whereKey([$order->buyer_id, $order->seller_id])
            ->with('userProfile:user_id,public_location')
            ->get($withEmail ? ['id', 'email'] : ['id'])
            ->keyBy('id');
    }

    public function emailReceipt(Request $request, string $number): RedirectResponse
    {
        [$orders] = $this->workspace($request);
        $order = $orders->matchingReference($number)->where('status', 'completed')
            ->where('total', '>', 0)->whereNotNull('receipt_number')->whereHas('paidAttempt')->firstOrFail();
        $delivery = OrderFulfillment::queueReceipt($order);
        if (! $delivery) {
            return back()->with('error', 'Receipt email is currently disabled.');
        }
        $delivery->retryFailed();

        return back()->with('status', $delivery->status === 'sent'
            ? 'Your receipt email was already accepted by the mail transport.'
            : 'Receipt email requested. You can also view and print the receipt here.');
    }

    public function create(Request $request, string $listing): Response
    {
        abort_unless(config('commerce.enabled'), 404);
        $record = $this->availableListing($listing);
        abort_if((int) $record->user_id === (int) $request->user()->id, 403);
        $quotes = collect(CommerceOffers::quotes($record));
        abort_if($quotes->isEmpty(), 404);
        $collectingPayments = CommerceCollection::enabled();
        if ($collectingPayments && $record->type === 'product'
            && $quotes->contains(fn (array $quote) => $quote['total'] !== '0.00')) {
            $definition = isset($quotes['regular']) ? $record->licenseDefinition : $record->extendedLicenseDefinition;
            OrderFulfillment::ensureOfferReady($record, OrderFulfillment::snapshot($definition, $record, $request->user()));
        }
        $methods = CommercePaymentMethod::query()->where('available', true)->orderBy('name')->get();
        $requestKey = (string) Str::uuid();

        return response()->view('commerce.create', compact('record', 'quotes', 'methods', 'requestKey', 'collectingPayments'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $listing): RedirectResponse
    {
        return $this->place($request, $listing, false);
    }

    public function placeFromCart(Request $request, string $listing): RedirectResponse
    {
        abort_unless(config('commerce.enabled'), 404);
        if (! $request->user()->hasVerifiedEmail()) {
            return \App\Http\Controllers\Auth\EmailVerificationController::requireForCheckout($request);
        }

        return $this->place($request, $listing, true);
    }

    private function place(Request $request, string $listing, bool $fromCart): RedirectResponse
    {
        abort_unless(config('commerce.enabled'), 404);
        $data = $request->validate([
            'tier' => ['required', Rule::in(['regular', 'extended', 'standard'])],
            'request_key' => ['required', 'uuid'],
            'quote' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'payment_method' => ['nullable', 'integer', 'min:1'],
        ]);

        [$order, $method] = DB::transaction(function () use ($request, $listing, $data, $fromCart): array {
            $buyer = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($buyer->account_status === 'active' && (! $fromCart || $buyer->hasVerifiedEmail()), 403);
            $existing = MarketplaceOrder::query()->where('buyer_id', $buyer->id)
                ->where('request_key', $data['request_key'])->first();
            if ($existing) {
                $matches = MarketplaceListing::query()->whereKey($existing->marketplace_listing_id)
                    ->where('public_id', $listing)->exists();
                abort_unless($matches && ($existing->license_tier ?? 'standard') === $data['tier'], 409);

                return [$existing, null];
            }

            $cart = $fromCart ? CommerceCart::query()->whereKey($buyer->id)->lockForUpdate()->first() : null;
            $items = $cart?->items ?? [];
            if ($fromCart) {
                $line = $items[$listing] ?? null;
                abort_unless($line && $line['request_key'] === $data['request_key']
                    && $line['tier'] === $data['tier'], 409, 'The cart changed. Review checkout again.');
            }

            $record = $this->availableListing($listing, lock: true);
            abort_if((int) $record->user_id === (int) $buyer->id, 403);
            $quote = CommerceOffers::quote($record, $data['tier']);
            abort_unless($quote && hash_equals($quote['signature'], $data['quote']), 409, 'The listing price or terms changed. Reopen the order form.');
            $noPaymentDue = $quote['total'] === '0.00';
            $collectingPayments = ! $noPaymentDue && CommerceCollection::enabled();
            $preferredMethodId = $data['payment_method'] ?? null;
            $method = null;
            if ($fromCart && ! $noPaymentDue) {
                abort_unless($collectingPayments && $quote['currency'] === 'USD', 422, 'Payment is not available for this item.');
                $checkoutMethods = CommercePaymentMethod::query()->where('available', true)->get()
                    ->filter(fn (CommercePaymentMethod $option) => $option->availableForCheckout());
                abort_if($checkoutMethods->isEmpty(), 422, 'Payment is not available for this item.');
                if ($preferredMethodId !== null) {
                    $method = $checkoutMethods->find($preferredMethodId);
                    if (! $method) {
                        throw ValidationException::withMessages(['payment_method' => 'That payment method is unavailable. Choose another method.']);
                    }
                }
            } elseif (! $noPaymentDue) {
                $method = $this->availableMethod($preferredMethodId);
            }
            $definition = $data['tier'] === 'extended' ? $record->extendedLicenseDefinition : $record->licenseDefinition;

            $snapshot = [];
            if (! $noPaymentDue && $record->type === 'product') {
                $snapshot = OrderFulfillment::snapshot($definition, $record, $buyer);
                if ($collectingPayments) {
                    OrderFulfillment::ensureOfferReady($record, $snapshot);
                }
            }

            $order = MarketplaceOrder::query()->create([
                'number' => (string) Str::uuid(),
                'buyer_id' => $buyer->id,
                'seller_id' => $record->user_id,
                'marketplace_listing_id' => $record->id,
                'request_key' => $data['request_key'],
                'listing_title' => $record->title,
                'buyer_name' => $buyer->name,
                'seller_name' => $record->creator->name,
                'license_tier' => $record->type === 'product' ? $data['tier'] : null,
                'license_name' => $quote['license'],
                'total' => $quote['total'],
                'currency' => $quote['currency'],
                'payment_method' => $method?->name,
                'status' => $noPaymentDue ? 'completed' : 'awaiting_payment',
                'receipt_number' => $noPaymentDue ? (string) Str::uuid() : null,
                'completed_at' => $noPaymentDue ? now() : null,
                ...$snapshot,
            ]);
            if ($cart) {
                unset($items[$listing]);
                $cart->update(['items' => $items]);
            }
            AuditEvent::record('commerce.order.created', $buyer, $request);

            return [$order, $method];
        }, 3);

        return $this->showAfterPaymentSelection($order, $method, 'Order recorded.');
    }

    public function cancel(Request $request, string $number): RedirectResponse
    {
        [$orders] = $this->workspace($request);
        DB::transaction(function () use ($orders, $number, $request): void {
            $order = $orders->where('number', $number)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'cancelled') {
                abort_unless($order->status === 'awaiting_payment', 409);
                abort_if($order->payments()->whereIn('status', CommercePayment::ACTIVE)->exists(), 409, 'An existing payment is still open.');
                $order->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                AuditEvent::record('commerce.order.cancelled', $request->user(), $request);
            }
        }, 3);

        return redirect()->route('account.orders.show', $number)->with('status', 'Order cancelled.');
    }

    public function updatePaymentMethod(Request $request, string $number): RedirectResponse
    {
        [$orders] = $this->workspace($request);
        $data = $request->validate(['payment_method' => ['present', 'nullable', 'integer', 'min:1']]);

        [$order, $method] = DB::transaction(function () use ($orders, $number, $data, $request): array {
            $order = $orders->where('number', $number)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === 'awaiting_payment', 409);
            abort_if($order->payments()->whereIn('status', CommercePayment::ACTIVE)->exists(), 409, 'An existing payment is still open.');
            $method = $this->availableMethod($data['payment_method'] ?? null);
            if ($method && CommerceCollection::enabled() && ! $method->availableForCheckout()) {
                throw ValidationException::withMessages(['payment_method' => 'That payment method is unavailable. Choose another method.']);
            }
            $order->update(['payment_method' => $method?->name]);
            if ($order->wasChanged('payment_method')) {
                AuditEvent::record('commerce.order.payment_method_changed', $request->user(), $request);
            }

            return [$order, $method];
        }, 3);

        return $this->showAfterPaymentSelection($order, $method, 'Payment preference updated.');
    }

    private function showAfterPaymentSelection(MarketplaceOrder $order, ?CommercePaymentMethod $method, string $status): RedirectResponse
    {
        $redirect = redirect()->route('account.orders.show', $order->number);
        if ($method?->dynamicQr() && $order->currency === 'USD' && CommerceCollection::enabled()) {
            try {
                $this->paymentStart->prepare($order, $method->id, requireSelectedQr: true);
            } catch (Throwable $exception) {
                report($exception);

                return $redirect->with('error', 'Your order is saved. The payment QR could not be opened automatically. Continue from your order.');
            }
        }

        return $redirect->with('status', $status);
    }

    private function workspace(Request $request): array
    {
        abort_unless(config('commerce.enabled'), 404);
        $orders = MarketplaceOrder::query();
        $user = $request->user();
        $route = (string) $request->route()->getName();
        if (str_contains($route, 'dashboard.orders.')) {
            return [$orders, 'dashboard.orders', 'admin', 'Marketplace Orders'];
        }
        if (str_contains($route, 'studio.orders.')) {
            return [$orders->where('seller_id', $user->id), 'studio.orders', 'creator', 'Sales Orders'];
        }

        return [$orders->where('buyer_id', $user->id), 'account.orders', 'account', 'Order History'];
    }

    private function availableListing(string $publicId, bool $lock = false): MarketplaceListing
    {
        $listing = MarketplaceListing::query()->publiclyAvailable()
            ->where('public_id', $publicId)->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->firstOrFail();
        $listing->load(['creator', 'licenseDefinition', 'extendedLicenseDefinition']);
        abort_unless(CommerceOffers::eligible($listing), 404);

        return $listing;
    }

    private function availableMethod(?int $id): ?CommercePaymentMethod
    {
        return $id === null ? null
            : CommercePaymentMethod::query()->where('available', true)->lockForUpdate()->findOrFail($id);
    }
}
