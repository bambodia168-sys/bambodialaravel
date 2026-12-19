<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductEntitlement extends Model
{
    protected $fillable = [
        'marketplace_order_id', 'manual_slot', 'user_id', 'product_file_version_id', 'granted_by', 'grant_reason', 'status',
        'expires_at', 'revoked_at', 'revoked_by', 'revocation_reason',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ProductFileVersion::class, 'product_file_version_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrder::class, 'marketplace_order_id');
    }

    /**
     * A manually granted entitlement remains independent of purchase processing.
     * An order-linked entitlement is not complete until settlement and the
     * corresponding installer license have both been recorded.
     */
    public function purchaseDeliveryComplete(?ProductLicense $issuedLicense = null): bool
    {
        if ($this->marketplace_order_id === null) {
            return true;
        }

        $order = $this->purchaseOrder;
        $license = $issuedLicense ?? $this->license;

        // Refund processing may explicitly retain a license and its download.
        // Do not conflate the order state with entitlement revocation or expiry.
        return $order !== null && $license !== null
            && in_array($order->status, ['completed', 'refunded'], true)
            && in_array($order->license_tier, ['regular', 'extended'], true)
            && (int) $order->buyer_id === (int) $this->user_id
            && (int) $order->fulfillment_version_id === (int) $this->product_file_version_id
            && (int) $license->product_entitlement_id === (int) $this->id
            && (int) $license->user_id === (int) $this->user_id
            && (int) $license->product_file_version_id === (int) $this->product_file_version_id
            && (int) $license->marketplace_listing_id === (int) $order->marketplace_listing_id
            && ($order->paid_attempt_exists ?? $order->paidAttempt()->exists());
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ProductEntitlementAction::class, 'product_entitlement_id')->latest('id');
    }

    public function license(): HasOne
    {
        return $this->hasOne(ProductLicense::class,'product_entitlement_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
