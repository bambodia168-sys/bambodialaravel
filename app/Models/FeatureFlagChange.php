<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FeatureFlagChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['feature_key','actor_id','from_enabled','to_enabled','revision_before','revision_after','source','reason','rollback_of_id','schedule_id','created_at'];

    protected function casts(): array
    {
        return ['from_enabled'=>'boolean','to_enabled'=>'boolean','revision_before'=>'integer','revision_after'=>'integer','created_at'=>'datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class,'actor_id');
    }
}
