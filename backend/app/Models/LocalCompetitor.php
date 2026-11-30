<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalCompetitor extends Model
{
    use HasFactory;

    protected $table = 'local_competitors';

    protected $fillable = [
        'organization_id',
        'website_id',
        'business_name',
        'domain',
        'website_url',
        'primary_category',
        'secondary_categories',
        'address',
        'city',
        'phone',
        'gbp_place_id',
        'gbp_maps_url',
        'rating',
        'review_count',
        'local_pack_appearances',
        'avg_map_position',
        'has_local_schema',
        'has_embedded_map',
        'has_nap_on_site',
        'service_pages_count',
        'citation_count_estimate',
        'strengths',
        'weaknesses',
        'data_source',
        'last_analyzed_at',
    ];

    protected $casts = [
        'secondary_categories' => 'array',
        'strengths' => 'array',
        'weaknesses' => 'array',
        'rating' => 'float',
        'review_count' => 'integer',
        'local_pack_appearances' => 'integer',
        'avg_map_position' => 'float',
        'has_local_schema' => 'boolean',
        'has_embedded_map' => 'boolean',
        'has_nap_on_site' => 'boolean',
        'service_pages_count' => 'integer',
        'citation_count_estimate' => 'integer',
        'last_analyzed_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
