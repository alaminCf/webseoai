<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\SpeedOptimizer\Services\SpeedAutoOptimizerService;
use App\Domain\SpeedOptimizer\Services\SpeedOptimizationEngineService;
use App\Domain\TechnicalSeo\Services\CoreWebVitalsService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SpeedOptimizationExecution;
use App\Models\SpeedOptimizationTask;
use App\Models\SpeedTestRun;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SpeedOptimizerController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private SpeedOptimizationEngineService $speedService,
        private SpeedAutoOptimizerService $autoOptimizer
    ) {
    }

    public function overview(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        $latestRun = SpeedTestRun::where('website_id', $website->id)
            ->with(['mobileAudit', 'desktopAudit', 'tasks'])
            ->orderByDesc('tested_at')
            ->first();

        $totalRuns = SpeedTestRun::where('website_id', $website->id)->count();
        $resolvedTasks = SpeedOptimizationTask::where('website_id', $website->id)
            ->whereIn('status', ['applied', 'verified'])
            ->count();

        $psiResolved = CoreWebVitalsService::resolveApiKey();

        return $this->success([
            'psi_configured' => $psiResolved['key'] !== '',
            'total_runs' => $totalRuns,
            'resolved_tasks_count' => $resolvedTasks,
            'progress_delta' => $this->speedService->computeProgressDelta($website),
            'latest_run' => $latestRun,
        ]);
    }

    public function listRuns(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        $runs = SpeedTestRun::where('website_id', $website->id)
            ->with(['mobileAudit:id,lcp_ms,inp_ms,cls_score,fcp_ms,ttfb_ms,tbt_ms,performance_score,seo_score,cwv_status,data_source', 'desktopAudit:id,lcp_ms,inp_ms,cls_score,fcp_ms,ttfb_ms,tbt_ms,performance_score,seo_score,cwv_status,data_source'])
            ->orderByDesc('tested_at')
            ->limit(25)
            ->get();

        return $this->success($runs);
    }

    public function showRun(Request $request, Website $website, SpeedTestRun $run): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->ensureBelongsToWebsite($run->website_id, $website->id);

        return $this->success($run->load(['mobileAudit', 'desktopAudit', 'tasks']));
    }

    public function runTest(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'url' => ['nullable', 'string', 'max:500'],
            'skip_external_http' => ['nullable', 'boolean'],
        ]);

        $run = $this->speedService->runFullSpeedTest(
            $website,
            $validated['url'] ?? null,
            (bool) ($validated['skip_external_http'] ?? false)
        );

        AuditLog::record(
            $website->organization_id,
            $request->user()?->id,
            'speed.tested',
            $run,
            null,
            [
                'website_id' => $website->id,
                'domain' => $website->domain,
                'url' => $run->url,
                'mobile_score' => $run->mobile_score,
                'desktop_score' => $run->desktop_score,
                'issues_count' => $run->issues_count,
            ],
            $request
        );

        return $this->success($run, null, 201);
    }

    public function updateTaskStatus(Request $request, Website $website, SpeedOptimizationTask $task): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        if ($denied = $this->requireCapability($request, 'speed_optimize', 'Speed Optimization Playbooks', 'starter')) {
            return $denied;
        }
        $this->ensureBelongsToWebsite($task->website_id, $website->id);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'applied', 'verified', 'dismissed'])],
        ]);

        $task->update(['status' => $validated['status']]);
        return $this->success($task->fresh());
    }

    public function pushTaskToActionPlan(Request $request, Website $website, SpeedOptimizationTask $task): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        if ($denied = $this->requireCapability($request, 'speed_optimize', 'Speed Optimization Actions', 'starter')) {
            return $denied;
        }
        $this->ensureBelongsToWebsite($task->website_id, $website->id);

        $rec = $this->speedService->pushTaskToActionPlan($website, $task);
        return $this->success(['recommendation' => $rec, 'task' => $task->fresh()], null, 201);
    }

    public function pushAllRunTasksToActionPlan(Request $request, Website $website, SpeedTestRun $run): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        if ($denied = $this->requireCapability($request, 'speed_optimize', 'Speed Optimization Actions', 'starter')) {
            return $denied;
        }
        $this->ensureBelongsToWebsite($run->website_id, $website->id);

        $openTasks = $run->tasks()->where('status', 'open')->whereNull('saved_recommendation_id')->get();
        $pushed = 0;
        foreach ($openTasks as $t) {
            $this->speedService->pushTaskToActionPlan($website, $t);
            $pushed++;
        }

        return $this->success(['pushed_count' => $pushed], null, 201);
    }

    public function exportCsv(Request $request, Website $website, SpeedTestRun $run): Response|JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        if ($denied = $this->requireCapability($request, 'exports_pdf_csv', 'Speed Report CSV Export', 'starter')) {
            return $denied;
        }
        $this->ensureBelongsToWebsite($run->website_id, $website->id);

        $csv = $this->speedService->exportRunCsv($run);
        $safeDomain = preg_replace('/[^a-z0-9\-]+/i', '-', $run->domain ?: 'website');

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"speed-report-{$safeDomain}-{$run->id}.csv\"",
        ]);
    }

    /**
     * Live In-Platform Auto-Optimize: status of all connected remote channels + execution history.
     */
    public function autoOptimizeStatus(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        return $this->success($this->autoOptimizer->getStatus($website));
    }

    public function connectCloudflare(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        if ($denied = $this->requireCapability($request, 'speed_live_auto_optimize', 'Live Speed Auto-Optimize (Cloudflare / CMS)', 'agency_pro')) {
            return $denied;
        }

        $validated = $request->validate([
            'api_token' => ['required', 'string', 'min:10', 'max:255'],
            'zone_id' => ['required', 'string', 'min:10', 'max:120'],
            'skip_verify' => ['nullable', 'boolean'],
        ]);

        $res = $this->autoOptimizer->connectCloudflare(
            $website,
            $validated['api_token'],
            $validated['zone_id'],
            (bool) ($validated['skip_verify'] ?? false)
        );

        if (!($res['connected'] ?? false)) {
            return $this->error($res['error'] ?? 'Cloudflare verification failed.', 'CLOUDFLARE_INVALID', null, 422);
        }

        return $this->success($res, null, 201);
    }

    public function disconnectCloudflare(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $this->autoOptimizer->disconnectCloudflare($website);
        return $this->success(['disconnected' => true]);
    }

    public function executeAutoOptimize(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        if ($denied = $this->requireCapability($request, 'speed_live_auto_optimize', 'Live Speed Auto-Optimize', 'agency_pro')) {
            return $denied;
        }

        $validated = $request->validate([
            'speed_test_run_id' => ['nullable', 'integer'],
            'channels' => ['nullable', 'array'],
            'channels.*' => ['string', Rule::in(['wordpress_rest', 'shopify_theme', 'cloudflare_cdn', 'custom_webhook', 'hosted_speed_script'])],
            'preload_lcp' => ['nullable', 'boolean'],
            'lcp_preload_url' => ['nullable', 'string', 'max:500'],
            'preconnect_origins' => ['nullable', 'array', 'max:6'],
            'preconnect_origins.*' => ['string', 'max:250'],
            'lazy_load_images' => ['nullable', 'boolean'],
            'lazy_load_iframes' => ['nullable', 'boolean'],
            'async_decode_images' => ['nullable', 'boolean'],
            'cf_brotli' => ['nullable', 'boolean'],
            'cf_early_hints' => ['nullable', 'boolean'],
            'cf_http3' => ['nullable', 'boolean'],
            'cf_0rtt' => ['nullable', 'boolean'],
            'cf_browser_cache_ttl' => ['nullable', 'integer', 'min:0', 'max:31536000'],
            'cf_purge_cache' => ['nullable', 'boolean'],
        ]);

        $res = $this->autoOptimizer->executeLiveOptimizations(
            $website,
            $validated,
            $validated['speed_test_run_id'] ?? null,
            $request->user()?->id
        );

        return $this->success($res, null, 201);
    }

    public function rollbackExecution(Request $request, Website $website, SpeedOptimizationExecution $execution): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        if ($denied = $this->requireCapability($request, 'speed_live_auto_optimize', 'Live Speed Auto-Optimize Rollback', 'agency_pro')) {
            return $denied;
        }
        $this->ensureBelongsToWebsite($execution->website_id, $website->id);

        $updated = $this->autoOptimizer->rollbackExecution($website, $execution);
        return $this->success($updated);
    }

    /**
     * Public CORS-safe live Speed Boost runtime script served to user websites.
     */
    public function publicSpeedBoostScript(string $token): Response
    {
        $js = $this->autoOptimizer->renderPublicSpeedScript($token);
        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=300',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    private function authorizeWebsite(Request $request, Website $website): void
    {
        /** @var Organization|null $org */
        $org = $request->attributes->get('organization');
        $orgId = $org?->id ?? $request->header('X-Organization-Id');

        if ($orgId && (int) $website->organization_id !== (int) $orgId) {
            abort(403, 'Unauthorized access to website.');
        }
    }

    private function ensureBelongsToWebsite(int $resourceWebsiteId, int $websiteId): void
    {
        if ($resourceWebsiteId !== $websiteId) {
            abort(404, 'Resource does not belong to this website.');
        }
    }

    private function requireMinimumRole(Request $request, string $minRole): void
    {
        /** @var OrganizationMember|null $membership */
        $membership = $request->attributes->get('membership');
        if (!$membership || !$membership->hasMinimumRole($minRole)) {
            abort(403, "Insufficient role permissions. Requires at least {$minRole}.");
        }
    }

    private function requireCapability(Request $request, string $capability, string $featureLabel, string $requiredPlan): ?JsonResponse
    {
        /** @var Organization|null $org */
        $org = $request->attributes->get('organization');
        if ($org && !$org->hasCapability($capability)) {
            return $this->planUpgradeRequired($featureLabel, $requiredPlan, $org);
        }
        return null;
    }
}
