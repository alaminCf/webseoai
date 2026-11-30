<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\TechnicalSeo\Services\CoreWebVitalsService;
use App\Domain\TechnicalSeo\Services\InternalLinkingAndSchemaService;
use App\Domain\TechnicalSeo\Services\OnPageOptimizerService;
use App\Http\Controllers\Controller;
use App\Models\CrawledPage;
use App\Models\InternalLinkSuggestion;
use App\Models\OnpageSeoAudit;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SchemaMarkupTemplate;
use App\Models\TechCwvAudit;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TechnicalOnPageSeoController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private CoreWebVitalsService $cwvService,
        private OnPageOptimizerService $onPageService,
        private InternalLinkingAndSchemaService $linkSchemaService
    ) {
    }

    /**
     * Section 1: Combined Technical & On-Page SEO Executive Overview.
     */
    public function overview(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        $latestMobile = TechCwvAudit::where('website_id', $website->id)
            ->where('strategy', 'mobile')
            ->orderByDesc('audited_at')
            ->first();
        $latestDesktop = TechCwvAudit::where('website_id', $website->id)
            ->where('strategy', 'desktop')
            ->orderByDesc('audited_at')
            ->first();

        $onPageAudits = OnpageSeoAudit::where('website_id', $website->id)
            ->orderByDesc('analyzed_at')
            ->limit(25)
            ->get();

        $links = InternalLinkSuggestion::where('website_id', $website->id)->get();
        $schemasCount = SchemaMarkupTemplate::where('website_id', $website->id)->count();
        $crawledCount = CrawledPage::where('website_id', $website->id)->where('status_code', 200)->count();

        return $this->success([
            'metrics' => [
                'mobile_performance_score' => $latestMobile?->performance_score,
                'mobile_cwv_status' => $latestMobile?->cwv_status ?? 'unavailable',
                'mobile_lcp_ms' => $latestMobile?->lcp_ms,
                'mobile_cls_score' => $latestMobile?->cls_score,
                'desktop_performance_score' => $latestDesktop?->performance_score,
                'desktop_cwv_status' => $latestDesktop?->cwv_status ?? 'unavailable',
                'onpage_audits_count' => $onPageAudits->count(),
                'avg_onpage_score' => $onPageAudits->isNotEmpty() ? round((float) $onPageAudits->avg('onpage_score'), 1) : null,
                'open_internal_links' => $links->where('status', 'open')->count(),
                'p1_orphan_links' => $links->where('status', 'open')->where('priority', 'P1')->count(),
                'saved_schemas_count' => $schemasCount,
                'crawled_pages_available' => $crawledCount,
            ],
            'latest_mobile_cwv' => $latestMobile,
            'latest_desktop_cwv' => $latestDesktop,
            'recent_onpage_audits' => $onPageAudits->take(5)->values(),
            'supported_schema_types' => InternalLinkingAndSchemaService::SUPPORTED_SCHEMA_TYPES,
        ]);
    }

    /**
     * Section 2: Core Web Vitals & PageSpeed Insights.
     */
    public function listCwvAudits(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $items = TechCwvAudit::where('website_id', $website->id)
            ->orderByDesc('audited_at')
            ->limit(25)
            ->get();

        return $this->success($items);
    }

    public function runCwvAudit(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'url' => ['nullable', 'string', 'max:500'],
            'strategy' => ['nullable', 'string', Rule::in(['mobile', 'desktop'])],
            'force_refresh' => ['nullable', 'boolean'],
            'skip_external_http' => ['nullable', 'boolean'],
        ]);

        $audit = $this->cwvService->runAudit(
            $website,
            $validated['url'] ?? null,
            $validated['strategy'] ?? 'mobile',
            (bool) ($validated['force_refresh'] ?? false),
            (bool) ($validated['skip_external_http'] ?? false)
        );

        return $this->success($audit, null, 201);
    }

    public function pushCwvToActionPlan(Request $request, Website $website, TechCwvAudit $audit): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($audit->website_id, $website->id);

        $rec = $this->cwvService->pushToActionPlan($website, $audit, $request->user()?->id);
        return $this->success(['recommendation' => $rec, 'audit' => $audit->fresh()], null, 201);
    }

    /**
     * Section 3: Competitor-Benchmarked On-Page SEO Grader & SERP Optimizer.
     */
    public function listOnPageAudits(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $items = OnpageSeoAudit::where('website_id', $website->id)
            ->orderByDesc('analyzed_at')
            ->limit(30)
            ->get();

        return $this->success($items);
    }

    public function runOnPageAudit(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'target_keyword' => ['required', 'string', 'max:240'],
            'url' => ['nullable', 'string', 'max:500'],
            'country' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'string', 'max:10'],
            'skip_external_http' => ['nullable', 'boolean'],
        ]);

        $audit = $this->onPageService->analyzePage(
            $website,
            $validated['target_keyword'],
            $validated['url'] ?? null,
            $validated['country'] ?? null,
            $validated['language'] ?? null,
            $request->user()?->id,
            (bool) ($validated['skip_external_http'] ?? false)
        );

        return $this->success($audit, null, 201);
    }

    public function pushOnPageToActionPlan(Request $request, Website $website, OnpageSeoAudit $audit): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($audit->website_id, $website->id);

        $rec = $this->onPageService->pushToActionPlan($website, $audit, $request->user()?->id);
        return $this->success(['recommendation' => $rec, 'audit' => $audit->fresh()], null, 201);
    }

    public function sendOnPageToContentStudio(Request $request, Website $website, OnpageSeoAudit $audit): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($audit->website_id, $website->id);

        $brief = $this->onPageService->sendToContentStudio($website, $audit, $request->user()?->id);
        return $this->success(['brief' => $brief, 'audit' => $audit->fresh()], null, 201);
    }

    /**
     * Section 4: AI Internal Linking Optimizer.
     */
    public function listInternalLinks(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $items = InternalLinkSuggestion::where('website_id', $website->id)
            ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'applied' THEN 2 ELSE 3 END")
            ->orderBy('priority')
            ->orderByDesc('relevance_score')
            ->limit(60)
            ->get();

        return $this->success([
            'total' => $items->count(),
            'open_count' => $items->where('status', 'open')->count(),
            'p1_count' => $items->where('status', 'open')->where('priority', 'P1')->count(),
            'items' => $items,
        ]);
    }

    public function scanInternalLinks(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $res = $this->linkSchemaService->scanInternalLinkOpportunities($website);
        return $this->success($res, null, 201);
    }

    public function updateInternalLinkStatus(Request $request, Website $website, InternalLinkSuggestion $suggestion): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($suggestion->website_id, $website->id);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'applied', 'dismissed'])],
        ]);
        $suggestion->update(['status' => $validated['status']]);
        return $this->success($suggestion->fresh());
    }

    public function pushInternalLinkToActionPlan(Request $request, Website $website, InternalLinkSuggestion $suggestion): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($suggestion->website_id, $website->id);

        $rec = $this->linkSchemaService->pushLinkSuggestionToActionPlan($website, $suggestion);
        return $this->success(['recommendation' => $rec, 'suggestion' => $suggestion->fresh()], null, 201);
    }

    public function pushAllInternalLinksToActionPlan(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $open = InternalLinkSuggestion::where('website_id', $website->id)
            ->where('status', 'open')
            ->whereNull('saved_recommendation_id')
            ->orderBy('priority')
            ->orderByDesc('relevance_score')
            ->limit(15)
            ->get();

        $pushed = 0;
        foreach ($open as $s) {
            $this->linkSchemaService->pushLinkSuggestionToActionPlan($website, $s);
            $pushed++;
        }

        return $this->success(['pushed_count' => $pushed], null, 201);
    }

    /**
     * Section 5: Universal Schema.org Builder & Live URL Validator.
     */
    public function listSchemas(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $items = SchemaMarkupTemplate::where('website_id', $website->id)
            ->orderByDesc('updated_at')
            ->limit(40)
            ->get();

        return $this->success([
            'supported_types' => InternalLinkingAndSchemaService::SUPPORTED_SCHEMA_TYPES,
            'items' => $items,
        ]);
    }

    public function generateSchema(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'schema_type' => ['required', 'string', Rule::in(InternalLinkingAndSchemaService::SUPPORTED_SCHEMA_TYPES)],
            'name' => ['nullable', 'string', 'max:175'],
            'target_url' => ['nullable', 'string', 'max:500'],
            'payload' => ['required', 'array'],
            'save' => ['nullable', 'boolean'],
        ]);

        $built = $this->linkSchemaService->buildSchemaMarkup($website, $validated['schema_type'], $validated['payload']);
        $savedTemplate = null;

        if ($request->boolean('save', true)) {
            $savedTemplate = SchemaMarkupTemplate::create([
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'target_url' => $validated['target_url'] ?? ($website->target_url ?: "https://{$website->domain}"),
                'schema_type' => $built['schema_type'],
                'name' => mb_substr($validated['name'] ?: "{$built['schema_type']} — {$website->name}", 0, 175),
                'form_payload' => $validated['payload'],
                'json_ld' => $built['json_ld'],
            ]);
        }

        return $this->success(array_merge($built, ['template' => $savedTemplate]), null, 201);
    }

    public function destroySchema(Request $request, Website $website, SchemaMarkupTemplate $template): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($template->website_id, $website->id);

        $template->delete();
        return $this->success(['deleted' => true]);
    }

    public function validateLiveSchemaUrl(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'url' => ['nullable', 'string', 'max:500'],
        ]);

        $res = $this->linkSchemaService->validateLiveUrlSchemas($website, $validated['url'] ?? null);
        return $this->success($res);
    }

    /**
     * Section 6: Interactive Robots.txt Simulator & XML Sitemap Inspector.
     */
    public function inspectRobotsSitemap(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'test_path' => ['nullable', 'string', 'max:500'],
            'user_agent' => ['nullable', 'string', 'max:80'],
        ]);

        $res = $this->linkSchemaService->inspectRobotsAndSitemap(
            $website,
            $validated['test_path'] ?? '/',
            $validated['user_agent'] ?? 'Googlebot'
        );

        return $this->success($res);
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
