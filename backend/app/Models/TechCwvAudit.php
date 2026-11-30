<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechCwvAudit extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'url',
        'url_hash',
        'strategy',
        'data_source',
        'performance_score',
        'seo_score',
        'accessibility_score',
        'best_practices_score',
        'lcp_ms',
        'inp_ms',
        'cls_score',
        'fcp_ms',
        'ttfb_ms',
        'speed_index_ms',
        'tbt_ms',
        'cwv_status',
        'crux_field_data',
        'opportunities',
        'diagnostics',
        'saved_recommendation_id',
        'audited_at',
    ];

    protected $casts = [
        'performance_score' => 'integer',
        'seo_score' => 'integer',
        'accessibility_score' => 'integer',
        'best_practices_score' => 'integer',
        'lcp_ms' => 'float',
        'inp_ms' => 'float',
        'cls_score' => 'float',
        'fcp_ms' => 'float',
        'ttfb_ms' => 'float',
        'speed_index_ms' => 'float',
        'tbt_ms' => 'float',
        'crux_field_data' => 'array',
        'opportunities' => 'array',
        'diagnostics' => 'array',
        'audited_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
