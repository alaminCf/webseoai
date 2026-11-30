<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpeedBoostConfig extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'public_token',
        'enabled',
        'lcp_preload_url',
        'preconnect_origins',
        'lazy_load_images',
        'lazy_load_iframes',
        'async_decode_images',
        'defer_third_party_widgets',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'preconnect_origins' => 'array',
        'lazy_load_images' => 'boolean',
        'lazy_load_iframes' => 'boolean',
        'async_decode_images' => 'boolean',
        'defer_third_party_widgets' => 'boolean',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
