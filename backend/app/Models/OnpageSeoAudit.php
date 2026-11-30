<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnpageSeoAudit extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'url',
        'target_keyword',
        'country',
        'language',
        'onpage_score',
        'grade',
        'current_title',
        'current_meta_description',
        'current_h1',
        'word_count',
        'keyword_count',
        'keyword_density_pct',
        'readability_score',
        'internal_links_count',
        'external_links_count',
        'images_count',
        'images_missing_alt',
        'serp_benchmark',
        'checklist',
        'missing_semantic_terms',
        'recommended_rewrites',
        'data_source',
        'saved_recommendation_id',
        'saved_brief_id',
        'analyzed_at',
    ];

    protected $casts = [
        'onpage_score' => 'float',
        'word_count' => 'integer',
        'keyword_count' => 'integer',
        'keyword_density_pct' => 'float',
        'readability_score' => 'float',
        'internal_links_count' => 'integer',
        'external_links_count' => 'integer',
        'images_count' => 'integer',
        'images_missing_alt' => 'integer',
        'serp_benchmark' => 'array',
        'checklist' => 'array',
        'missing_semantic_terms' => 'array',
        'recommended_rewrites' => 'array',
        'analyzed_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
