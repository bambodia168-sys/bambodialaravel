<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MarketplaceInvoiceOutbox extends Model
{
    // Singular "outbox" table; no worker, dispatcher or notification side effects.
    protected $table = 'marketplace_invoice_outbox';
    protected $guarded = ['*'];
    protected $hidden = ['payload','lease_token'];
    protected function casts(): array
    {
        return ['payload'=>'encrypted','attempts'=>'integer','available_at'=>'datetime',
            'leased_until'=>'datetime','completed_at'=>'datetime'];
    }
    public function invoice(): BelongsTo { return $this->belongsTo(MarketplaceInvoice::class,'marketplace_invoice_id'); }
}
