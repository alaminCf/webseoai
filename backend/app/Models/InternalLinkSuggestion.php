<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InternalLinkSuggestion extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'source_url',
        'source_title',
        'target_url',
        'target_title',
        'pair_hash',
        'target_in_degree',
        'suggested_anchor',
        'relevance_score',
        'priority',
        'reason',
        'insertion_guidance',
        'status',
        'saved_recommendation_id',
    ];

    protected $casts = [
        'target_in_degree' => 'integer',
        'relevance_score' => 'float',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
