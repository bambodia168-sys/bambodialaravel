<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MarketplaceInvoiceSnapshot extends Model
{
    public $timestamps = false;
    protected $guarded = ['*'];
    protected $hidden = ['payload'];
    protected function casts(): array { return ['schema_version'=>'integer','payload'=>'encrypted','sealed_at'=>'datetime']; }
    public function invoice(): BelongsTo { return $this->belongsTo(MarketplaceInvoice::class,'marketplace_invoice_id'); }
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(MarketplaceInvoiceNumberReservation::class,'marketplace_invoice_id','marketplace_invoice_id');
    }
}
