<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AffiliateLink extends Model
{
    protected $fillable = [
        'affiliate_resource_id',
        'slug',
        'label',
        'destination_url',
        'allowed_domain',
        'campaign_name',
        'is_active',
        'clicks_count',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'clicks_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (AffiliateLink $link) {
            if (empty($link->slug)) {
                $link->slug = Str::slug($link->label);
            }
            if (empty($link->allowed_domain) && ! empty($link->destination_url)) {
                $link->allowed_domain = self::extractHost($link->destination_url) ?? '';
            }
        });
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(AffiliateResource::class, 'affiliate_resource_id');
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(AffiliateClick::class, 'affiliate_link_id');
    }

    public static function extractHost(string $url): ?string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }

    /**
     * Validate that an outbound affiliate URL is a safe public HTTPS URL
     * matching its registered allowed_domain (prevents open redirects & SSRF).
     */
    public static function isSafeDestinationUrl(string $url, ?string $expectedDomain = null): bool
    {
        $url = trim($url);
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'https') {
            return false;
        }

        $host = self::extractHost($url);
        if (! $host || ! str_contains($host, '.')) {
            return false;
        }

        // Block localhost & direct IP targets
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }

        if ($expectedDomain !== null && $expectedDomain !== '') {
            $normalizedExpected = strtolower(trim($expectedDomain));
            $normalizedExpected = preg_replace('/^www\./i', '', $normalizedExpected);
            $normalizedHost = preg_replace('/^www\./i', '', $host);

            if ($normalizedHost !== $normalizedExpected && ! str_ends_with($normalizedHost, '.'.$normalizedExpected)) {
                return false;
            }
        }

        return true;
    }
}
