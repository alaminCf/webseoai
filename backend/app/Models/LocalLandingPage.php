<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalLandingPage extends Model
{
    use HasFactory;

    protected $table = 'local_landing_pages';

    protected $fillable = [
        'organization_id',
        'website_id',
        'service_name',
        'target_area',
        'target_keyword',
        'suggested_slug',
        'suggested_title',
        'existing_page_url',
        'coverage_status',
        'priority',
        'local_angle_notes',
        'saved_brief_id',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
