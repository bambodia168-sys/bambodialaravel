<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CloudflareWafConnection extends Model
{
    protected $fillable = ['id', 'zone_id', 'api_token', 'snapshot', 'rule_fingerprints', 'last_status', 'checked_at', 'attempted_at'];

    protected $hidden = ['api_token', 'rule_fingerprints'];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'snapshot' => 'array',
            'rule_fingerprints' => 'array',
            'checked_at' => 'datetime',
            'attempted_at' => 'datetime',
        ];
    }
}
