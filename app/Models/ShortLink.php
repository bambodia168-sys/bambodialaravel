<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShortLink extends Model
{
    protected $fillable = ['code', 'original_url', 'url_hash', 'created_by', 'is_active', 'tracking_enabled'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'tracking_enabled' => 'boolean', 'click_count' => 'integer'];
    }

    public function publicUrl(): string
    {
        return 'https://bambodia.com/s/'.$this->code;
    }
}
