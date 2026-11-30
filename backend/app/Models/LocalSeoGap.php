<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalSeoGap extends Model
{
    use HasFactory;

    protected $table = 'local_seo_gaps';

    protected $fillable = [
        'organization_id',
        'website_id',
        'local_competitor_id',
        'gap_key',
        'gap_category',
        'severity',
        'priority',
        'title',
        'your_current_state',
        'competitor_benchmark',
        'evidence',
        'how_to_solve',
        'step_by_step_plan',
        'expected_impact',
        'effort',
        'status',
        'saved_recommendation_id',
        'saved_brief_id',
        'detected_at',
    ];

    protected $casts = [
        'evidence' => 'array',
        'step_by_step_plan' => 'array',
        'detected_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(LocalCompetitor::class, 'local_competitor_id');
    }
}
