<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpeedOptimizationExecution extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'speed_test_run_id',
        'executed_by_user_id',
        'channel',
        'status',
        'options_applied',
        'changes_summary',
        'before_snapshot',
        'error_message',
        'rolled_back_at',
    ];

    protected $casts = [
        'options_applied' => 'array',
        'changes_summary' => 'array',
        'before_snapshot' => 'array',
        'rolled_back_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(SpeedTestRun::class, 'speed_test_run_id');
    }
}
