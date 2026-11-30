<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\SpeedOptimizer\Services\SpeedOptimizationEngineService;
use App\Domain\TechnicalSeo\Services\CoreWebVitalsService;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationMember;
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

    public function __construct(private SpeedOptimizationEngineService $speedService)
    {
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

        return $this->success($run, null, 201);
    }

    public function updateTaskStatus(Request $request, Website $website, SpeedOptimizationTask $task): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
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
        $this->ensureBelongsToWebsite($task->website_id, $website->id);

        $rec = $this->speedService->pushTaskToActionPlan($website, $task);
        return $this->success(['recommendation' => $rec, 'task' => $task->fresh()], null, 201);
    }

    public function pushAllRunTasksToActionPlan(Request $request, Website $website, SpeedTestRun $run): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($run->website_id, $website->id);

        $openTasks = $run->tasks()->where('status', 'open')->whereNull('saved_recommendation_id')->get();
        $pushed = 0;
        foreach ($openTasks as $t) {
            $this->speedService->pushTaskToActionPlan($website, $t);
            $pushed++;
        }

        return $this->success(['pushed_count' => $pushed], null, 201);
    }

    public function exportCsv(Request $request, Website $website, SpeedTestRun $run): Response
    {
        $this->authorizeWebsite($request, $website);
        $this->ensureBelongsToWebsite($run->website_id, $website->id);

        $csv = $this->speedService->exportRunCsv($run);
        $safeDomain = preg_replace('/[^a-z0-9\-]+/i', '-', $run->domain ?: 'website');

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"speed-report-{$safeDomain}-{$run->id}.csv\"",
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
}
