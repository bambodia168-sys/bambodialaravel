<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FeatureFlagSchedule extends Model
{
    protected $fillable = ['feature_key','requested_by','resolved_by','expected_enabled','target_enabled','expected_revision','reason','status','outcome','scheduled_at','processed_at'];

    protected function casts(): array
    {
        return ['expected_enabled'=>'boolean','target_enabled'=>'boolean','expected_revision'=>'integer','scheduled_at'=>'datetime','processed_at'=>'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class,'requested_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class,'resolved_by');
    }
}
