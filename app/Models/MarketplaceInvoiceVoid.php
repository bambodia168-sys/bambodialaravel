<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MarketplaceInvoiceVoid extends Model
{
    public $timestamps = false;
    protected $guarded = ['*'];
    protected $hidden = ['reason'];
    protected function casts(): array { return ['reason'=>'encrypted','voided_at'=>'datetime']; }
    public function invoice(): BelongsTo { return $this->belongsTo(MarketplaceInvoice::class,'marketplace_invoice_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class,'actor_id'); }
}
