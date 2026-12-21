<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AffiliateResource extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'category',
        'badge',
        'pricing_note',
        'description',
        'features',
        'platforms',
        'official_url',
        'is_affiliate',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'features' => 'array',
        'platforms' => 'array',
        'is_affiliate' => 'boolean',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (AffiliateResource $resource) {
            if (empty($resource->slug)) {
                $resource->slug = Str::slug($resource->name);
            }
        });
    }

    public function links(): HasMany
    {
        return $this->hasMany(AffiliateLink::class, 'affiliate_resource_id');
    }

    public function getDomainLabelAttribute(): string
    {
        $host = parse_url((string) $this->official_url, PHP_URL_HOST) ?: '';

        return preg_replace('/^www\./i', '', $host);
    }
}
