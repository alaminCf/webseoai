<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SpeedTestRun extends Model
{
    protected $fillable = [
        'organization_id',
        'website_id',
        'url',
        'domain',
        'platform_detected',
        'mobile_audit_id',
        'desktop_audit_id',
        'mobile_score',
        'desktop_score',
        'overall_speed_grade',
        'cwv_mobile_status',
        'cwv_desktop_status',
        'resource_breakdown',
        'offending_assets',
        'optimization_kit',
        'issues_count',
        'potential_savings_ms',
        'potential_savings_kb',
        'tested_at',
    ];

    protected $casts = [
        'mobile_score' => 'integer',
        'desktop_score' => 'integer',
        'resource_breakdown' => 'array',
        'offending_assets' => 'array',
        'optimization_kit' => 'array',
        'issues_count' => 'integer',
        'potential_savings_ms' => 'integer',
        'potential_savings_kb' => 'integer',
        'tested_at' => 'datetime',
    ];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function mobileAudit(): BelongsTo
    {
        return $this->belongsTo(TechCwvAudit::class, 'mobile_audit_id');
    }

    public function desktopAudit(): BelongsTo
    {
        return $this->belongsTo(TechCwvAudit::class, 'desktop_audit_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(SpeedOptimizationTask::class)->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")->orderByDesc('savings_ms');
    }
}
