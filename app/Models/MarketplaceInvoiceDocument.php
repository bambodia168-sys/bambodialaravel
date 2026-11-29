<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MarketplaceInvoiceDocument extends Model
{
    public $timestamps = false;
    protected $guarded = ['*'];
    protected $hidden = ['storage_disk','storage_key'];
    protected function casts(): array { return ['byte_size'=>'integer','generated_at'=>'datetime']; }
    public function invoice(): BelongsTo { return $this->belongsTo(MarketplaceInvoice::class,'marketplace_invoice_id'); }
}
