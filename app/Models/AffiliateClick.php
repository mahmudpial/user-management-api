<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateClick extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'affiliate_link_id',
        'source',
        'campaign',
        'referrer_domain',
        'user_agent_category',
        'is_suspicious',
        'clicked_at',
    ];

    protected $casts = [
        'is_suspicious' => 'boolean',
        'clicked_at' => 'datetime',
    ];

    public function link(): BelongsTo
    {
        return $this->belongsTo(AffiliateLink::class, 'affiliate_link_id');
    }
}
