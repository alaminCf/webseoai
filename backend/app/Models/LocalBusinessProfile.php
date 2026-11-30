<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalBusinessProfile extends Model
{
    use HasFactory;

    protected $table = 'local_business_profiles';

    protected $fillable = [
        'organization_id',
        'website_id',
        'business_name',
        'schema_type',
        'primary_category',
        'secondary_categories',
        'street_address',
        'city',
        'state_region',
        'postal_code',
        'country',
        'phone',
        'email',
        'website_url',
        'latitude',
        'longitude',
        'service_areas',
        'opening_hours',
        'services_offered',
        'price_range',
        'description',
        'gbp_place_id',
        'gbp_maps_url',
        'gbp_rating',
        'gbp_review_count',
        'gbp_verified',
        'same_as_urls',
        'local_health_score',
        'audit_checklist',
        'live_schema_audit',
        'last_audited_at',
        'last_gbp_sync_at',
    ];

    protected $casts = [
        'secondary_categories' => 'array',
        'service_areas' => 'array',
        'opening_hours' => 'array',
        'services_offered' => 'array',
        'same_as_urls' => 'array',
        'audit_checklist' => 'array',
        'live_schema_audit' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
        'gbp_rating' => 'float',
        'gbp_review_count' => 'integer',
        'gbp_verified' => 'boolean',
        'local_health_score' => 'float',
        'last_audited_at' => 'datetime',
        'last_gbp_sync_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
