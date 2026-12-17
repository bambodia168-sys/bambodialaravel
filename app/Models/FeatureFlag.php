<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeatureFlag extends Model
{
    public const AVAILABLE = [
        'registration' => ['label' => 'Public account registration', 'description' => 'Controls access to new customer registration and account creation.'],
        'creator_submissions' => ['label' => 'Creator listing submission', 'description' => 'Controls new creator listing and product submissions and edits.'],
        'marketplace_search' => ['label' => 'Marketplace search', 'description' => 'Controls public discovery of published products, projects, freelancers and services.'],
    ];

    protected $attributes = ['revision'=>0];

    protected $fillable = ['key', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'revision' => 'integer'];
    }

    public static function isEnabled(string $key): bool
    {
        if (! array_key_exists($key, self::AVAILABLE)) {
            return false;
        }

        return (bool) (self::query()->where('key', $key)->value('enabled') ?? true);
    }
}
