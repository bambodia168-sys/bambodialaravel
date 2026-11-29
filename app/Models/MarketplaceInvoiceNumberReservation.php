<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MarketplaceInvoiceNumberReservation extends Model
{
    public $timestamps = false;
    protected $guarded = ['*'];
    protected function casts(): array { return ['reserved_at'=>'datetime']; }
    public function invoice(): BelongsTo { return $this->belongsTo(MarketplaceInvoice::class,'marketplace_invoice_id'); }
}
