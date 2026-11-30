<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpeedOptimizationTask extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'speed_test_run_id',
        'issue_key',
        'category',
        'device',
        'severity',
        'priority',
        'title',
        'summary',
        'savings_ms',
        'savings_kb',
        'affected_resources',
        'fix_steps',
        'fix_code_snippet',
        'fix_code_language',
        'status',
        'saved_recommendation_id',
    ];

    protected $casts = [
        'savings_ms' => 'integer',
        'savings_kb' => 'integer',
        'affected_resources' => 'array',
        'fix_steps' => 'array',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(SpeedTestRun::class, 'speed_test_run_id');
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
