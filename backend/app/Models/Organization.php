<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'billing_plan',
        'settings',
    ];

    protected $casts = [
        'settings' => 'array',
    ];

    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_members')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    public function integrations(): HasMany
    {
        return $this->hasMany(WebsiteIntegration::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function clientWorkspaces(): HasMany
    {
        return $this->hasMany(ClientWorkspace::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function subscription(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Subscription::class)->latestOfMany();
    }

    public function clientApprovalRequests(): HasMany
    {
        return $this->hasMany(ClientApprovalRequest::class);
    }

    public function getEffectivePlan(): array
    {
        $plans = config('saas.plans', []);
        if ($this->billing_plan === 'agency_internal' && isset($plans['agency_internal'])) {
            return $plans['agency_internal'];
        }

        $rawPlanId = (string) ($this->subscription?->plan_id ?? $this->billing_plan ?? 'free');
        $planId = match (strtolower(trim($rawPlanId))) {
            'agency', 'pro', 'growth' => 'agency_pro',
            default => strtolower(trim($rawPlanId)),
        };

        return $plans[$planId] ?? $plans['free'] ?? $plans['starter'] ?? [];
    }

    public function getEffectivePlanId(): string
    {
        $plan = $this->getEffectivePlan();
        return (string) ($plan['id'] ?? $this->billing_plan ?? 'free');
    }

    public function getCapabilities(): array
    {
        $plan = $this->getEffectivePlan();
        $defaults = [
            'speed_test' => true,
            'speed_optimize' => false,
            'speed_live_auto_optimize' => false,
            'audit_summary' => true,
            'audit_detail_report' => false,
            'ai_content_studio' => false,
            'cms_auto_publish' => false,
            'competitor_intel' => false,
            'autopilot' => false,
            'white_label_reports' => false,
            'exports_pdf_csv' => false,
        ];

        return array_merge($defaults, $plan['capabilities'] ?? []);
    }

    public function hasCapability(string $capability): bool
    {
        $caps = $this->getCapabilities();
        return (bool) ($caps[$capability] ?? false);
    }

    public function toClientSummaryArray(?string $role = null): array
    {
        $plan = $this->getEffectivePlan();
        $payload = [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'billing_plan' => $this->billing_plan ?? 'free',
            'effective_plan_id' => $plan['id'] ?? $this->billing_plan ?? 'free',
            'effective_plan_name' => $plan['name'] ?? 'Free Plan',
            'capabilities' => $this->getCapabilities(),
            'limits' => [
                'max_websites' => (int) ($plan['max_websites'] ?? 1),
                'max_crawl_pages' => (int) ($plan['max_crawl_pages'] ?? 25),
                'max_audits_monthly' => (int) ($plan['max_audits_monthly'] ?? 1),
                'max_articles_monthly' => (int) ($plan['max_articles_monthly'] ?? 0),
                'max_team_seats' => (int) ($plan['max_team_seats'] ?? 1),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($role !== null) {
            $payload['role'] = $role;
        }

        return $payload;
    }

    public function getWhiteLabelSettings(): array
    {
        $settings = $this->settings ?? [];
        return $settings['white_label'] ?? [
            'brand_name' => $this->name,
            'logo_url' => null,
            'primary_color' => '#10b981', // emerald
            'contact_email' => null,
            'footer_text' => 'Confidential SEO Strategy & Technical Audit Report',
            'remove_platform_branding' => false,
        ];
    }
}
