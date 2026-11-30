<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\LocalSeo\Services\LocalBusinessAuditService;
use App\Domain\LocalSeo\Services\LocalBusinessCategoryAdvisor;
use App\Domain\LocalSeo\Services\LocalCompetitorGapService;
use App\Domain\LocalSeo\Services\LocalGrowthEngineService;
use App\Domain\LocalSeo\Services\LocalPlacesProviderService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LocalCitation;
use App\Models\LocalCompetitor;
use App\Models\LocalGeogridScan;
use App\Models\LocalLandingPage;
use App\Models\LocalReview;
use App\Models\LocalSeoGap;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocalSeoController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private LocalPlacesProviderService $placesProvider,
        private LocalBusinessAuditService $auditService,
        private LocalCompetitorGapService $gapService,
        private LocalGrowthEngineService $growthService,
        private LocalBusinessCategoryAdvisor $categoryAdvisor
    ) {
    }

    /**
     * Section 1: Local SEO Executive Overview (100% real persisted workspace metrics).
     */
    public function overview(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        $profile = $this->auditService->getOrCreateProfile($website);
        if ($profile->audit_checklist === null) {
            $profile = $this->auditService->runAudit($website, $profile, true);
        }

        $citations = $this->growthService->ensureDefaultCitations($website);
        $gaps = LocalSeoGap::where('website_id', $website->id)
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderByDesc('updated_at')
            ->get();

        $competitorsCount = LocalCompetitor::where('website_id', $website->id)->count();
        $latestGrid = LocalGeogridScan::where('website_id', $website->id)->orderByDesc('scanned_at')->first();
        $reviews = LocalReview::where('website_id', $website->id)->get();
        $landingPages = LocalLandingPage::where('website_id', $website->id)->get();

        return $this->success([
            'profile' => $profile,
            'provider_status' => [
                'places_configured' => $this->placesProvider->isLivePlacesConfigured($website->organization_id),
                'schema_subtypes' => LocalBusinessAuditService::SCHEMA_SUBTYPES,
            ],
            'metrics' => [
                'local_health_score' => $profile->local_health_score,
                'gbp_rating' => $profile->gbp_rating,
                'gbp_review_count' => $profile->gbp_review_count,
                'gbp_verified' => (bool) $profile->gbp_verified,
                'open_gaps_count' => $gaps->where('status', 'open')->count(),
                'critical_gaps_count' => $gaps->where('status', 'open')->where('severity', 'critical')->count(),
                'gaps_in_action_plan' => $gaps->whereNotNull('saved_recommendation_id')->count(),
                'local_competitors_count' => $competitorsCount,
                'nap_consistency_pct' => $citations['summary']['nap_consistency_pct'],
                'citations_listed' => $citations['summary']['listed'],
                'citations_mismatch' => $citations['summary']['mismatch'],
                'citations_total' => $citations['summary']['total'],
                'latest_solv_pct' => $latestGrid?->solv_pct,
                'latest_avg_map_rank' => $latestGrid?->avg_map_rank,
                'reviews_logged' => $reviews->count(),
                'reviews_pending_reply' => $reviews->where('reply_status', 'pending')->count(),
                'local_pages_missing' => $landingPages->where('coverage_status', 'missing')->count(),
                'local_pages_covered' => $landingPages->where('coverage_status', 'covered')->count(),
            ],
            'top_gaps' => $gaps->where('status', 'open')->take(6)->values(),
            'latest_geogrid' => $latestGrid,
        ]);
    }

    /**
     * Section 2: Business Profile & 15-Point GBP Audit.
     */
    public function getProfile(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $profile = $this->auditService->getOrCreateProfile($website);
        if ($profile->audit_checklist === null) {
            $profile = $this->auditService->runAudit($website, $profile, true);
        }

        return $this->success([
            'profile' => $profile,
            'schema_subtypes' => LocalBusinessAuditService::SCHEMA_SUBTYPES,
        ]);
    }

    public function updateProfile(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'business_name' => ['nullable', 'string', 'max:250'],
            'schema_type' => ['nullable', 'string', Rule::in(LocalBusinessAuditService::SCHEMA_SUBTYPES)],
            'primary_category' => ['nullable', 'string', 'max:175'],
            'secondary_categories' => ['nullable', 'array', 'max:10'],
            'secondary_categories.*' => ['string', 'max:150'],
            'street_address' => ['nullable', 'string', 'max:250'],
            'city' => ['nullable', 'string', 'max:115'],
            'state_region' => ['nullable', 'string', 'max:115'],
            'postal_code' => ['nullable', 'string', 'max:35'],
            'country' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:55'],
            'email' => ['nullable', 'email', 'max:175'],
            'website_url' => ['nullable', 'string', 'max:250'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'service_areas' => ['nullable', 'array', 'max:25'],
            'service_areas.*' => ['string', 'max:150'],
            'opening_hours' => ['nullable', 'array', 'max:14'],
            'services_offered' => ['nullable', 'array', 'max:25'],
            'services_offered.*' => ['string', 'max:150'],
            'price_range' => ['nullable', 'string', 'max:35'],
            'description' => ['nullable', 'string', 'max:2000'],
            'gbp_place_id' => ['nullable', 'string', 'max:250'],
            'gbp_maps_url' => ['nullable', 'string', 'max:500'],
            'gbp_rating' => ['nullable', 'numeric', 'between:1,5'],
            'gbp_review_count' => ['nullable', 'integer', 'min:0'],
            'gbp_verified' => ['nullable', 'boolean'],
            'same_as_urls' => ['nullable', 'array', 'max:15'],
            'same_as_urls.*' => ['string', 'max:300'],
        ]);

        $profile = $this->auditService->updateProfile($website, $validated);
        return $this->success(['profile' => $profile]);
    }

    public function syncGbp(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $res = $this->auditService->syncGbpFromLivePlaces($website, $request->user()?->id);
        return $this->success($res);
    }

    public function runSiteAudit(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $profile = $this->auditService->runAudit($website, null, $request->boolean('skip_external_http', false));
        return $this->success(['profile' => $profile]);
    }

    /**
     * Section 3: Competitor Local SEO Gap Analysis & Automated SEO Action Plan Handoff.
     */
    public function listCompetitorGaps(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        $competitors = LocalCompetitor::where('website_id', $website->id)
            ->orderByRaw('CASE WHEN avg_map_position IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('avg_map_position')
            ->orderByDesc('review_count')
            ->get();

        $gaps = LocalSeoGap::where('website_id', $website->id)
            ->with('competitor:id,business_name,rating,review_count,primary_category,avg_map_position')
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderByDesc('updated_at')
            ->get();

        $profile = $this->auditService->getOrCreateProfile($website);
        $advice = $this->categoryAdvisor->advise(
            $website,
            $profile,
            is_array($profile->live_schema_audit) ? $profile->live_schema_audit : [],
            $competitors
        );

        return $this->success([
            'competitors' => $competitors,
            'gaps' => $gaps,
            'category_advice' => $advice,
            'counts' => [
                'total_gaps' => $gaps->count(),
                'open_gaps' => $gaps->where('status', 'open')->count(),
                'critical' => $gaps->where('status', 'open')->where('severity', 'critical')->count(),
                'high' => $gaps->where('status', 'open')->where('severity', 'high')->count(),
                'in_action_plan' => $gaps->whereNotNull('saved_recommendation_id')->count(),
            ],
        ]);
    }

    public function analyzeCompetitorGaps(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'string', 'max:10'],
            'auto_push_action_plan' => ['nullable', 'boolean'],
            'force_refresh' => ['nullable', 'boolean'],
            'skip_external_http' => ['nullable', 'boolean'],
        ]);

        $res = $this->gapService->runCompetitorLocalAnalysis($website, $validated, $request->user()?->id);

        try {
            AuditLog::record(
                $website->organization_id,
                $request->user()?->id,
                'local_seo.competitor_gap_analysis',
                $website,
                null,
                [
                    'keyword' => $res['keyword_analyzed'],
                    'city' => $res['city'],
                    'competitors_analyzed' => $res['competitors_analyzed'],
                    'gaps_found' => $res['gaps_found'],
                    'pushed_to_action_plan' => $res['pushed_to_action_plan'],
                ],
                $request
            );
        } catch (\Throwable) {
            // Audit log must never block analysis
        }

        return $this->success($res);
    }

    public function updateGapStatus(Request $request, Website $website, LocalSeoGap $gap): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($gap->website_id, $website->id);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['open', 'in_progress', 'resolved', 'dismissed'])],
        ]);

        $gap->update(['status' => $validated['status']]);
        return $this->success($gap->fresh());
    }

    public function pushGapToActionPlan(Request $request, Website $website, LocalSeoGap $gap): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($gap->website_id, $website->id);

        $rec = $this->gapService->pushGapToActionPlan($website, $gap, $request->user()?->id);
        return $this->success([
            'recommendation' => $rec,
            'gap' => $gap->fresh(),
        ], null, 201);
    }

    public function pushAllGapsToActionPlan(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'severities' => ['nullable', 'array'],
            'severities.*' => ['string', Rule::in(['critical', 'high', 'medium', 'low'])],
        ]);

        $res = $this->gapService->pushAllGapsToActionPlan(
            $website,
            $validated['severities'] ?? null,
            $request->user()?->id
        );

        return $this->success($res, null, 201);
    }

    public function sendGapToContentStudio(Request $request, Website $website, LocalSeoGap $gap): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($gap->website_id, $website->id);

        $brief = $this->gapService->sendGapToContentStudio($website, $gap, $request->user()?->id);
        return $this->success([
            'brief' => $brief,
            'gap' => $gap->fresh(),
        ], null, 201);
    }

    /**
     * Section 4: LocalBusiness JSON-LD Schema Generator & Live Validator.
     */
    public function getSchema(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $data = $this->auditService->generateLocalBusinessSchema($website);
        return $this->success($data);
    }

    public function validateLiveSchema(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $profile = $this->auditService->runAudit($website, null, $request->boolean('skip_external_http', false));
        $schema = $this->auditService->generateLocalBusinessSchema($website, $profile);
        return $this->success($schema);
    }

    /**
     * Section 5: Local Map Pack Geo-Grid Heatmap.
     */
    public function listGeogridScans(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $scans = LocalGeogridScan::where('website_id', $website->id)
            ->orderByDesc('scanned_at')
            ->limit(20)
            ->get();

        return $this->success($scans);
    }

    public function runGeogridScan(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'keyword' => ['required', 'string', 'max:200'],
            'areas' => ['nullable', 'array', 'max:9'],
            'areas.*' => ['string', 'max:120'],
            'country' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'string', 'max:10'],
            'skip_external_http' => ['nullable', 'boolean'],
        ]);

        $scan = $this->growthService->runGeoGridScan(
            $website,
            $validated['keyword'],
            $validated['areas'] ?? [],
            $validated['country'] ?? null,
            $validated['language'] ?? null,
            $request->user()?->id,
            (bool) ($validated['skip_external_http'] ?? false)
        );

        return $this->success($scan, null, 201);
    }

    /**
     * Section 6: NAP Consistency & Local Citations Manager.
     */
    public function listCitations(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        return $this->success($this->growthService->ensureDefaultCitations($website));
    }

    public function storeCitation(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'directory_name' => ['required', 'string', 'max:145'],
            'directory_url' => ['nullable', 'string', 'max:250'],
            'directory_tier' => ['nullable', 'string', Rule::in(['tier1', 'tier2', 'industry', 'local'])],
            'status' => ['nullable', 'string', Rule::in(['listed', 'missing', 'mismatch', 'pending'])],
            'listing_url' => ['nullable', 'string', 'max:500'],
            'found_name' => ['nullable', 'string', 'max:250'],
            'found_address' => ['nullable', 'string', 'max:250'],
            'found_phone' => ['nullable', 'string', 'max:55'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $citation = $this->growthService->saveCitation($website, $validated);
        return $this->success($citation, null, 201);
    }

    public function updateCitation(Request $request, Website $website, LocalCitation $citation): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($citation->website_id, $website->id);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['listed', 'missing', 'mismatch', 'pending'])],
            'listing_url' => ['nullable', 'string', 'max:500'],
            'found_name' => ['nullable', 'string', 'max:250'],
            'found_address' => ['nullable', 'string', 'max:250'],
            'found_phone' => ['nullable', 'string', 'max:55'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->growthService->saveCitation($website, $validated, $citation);
        return $this->success($updated);
    }

    public function destroyCitation(Request $request, Website $website, LocalCitation $citation): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($citation->website_id, $website->id);

        $citation->delete();
        return $this->success(['deleted' => true]);
    }

    /**
     * Section 7: Customer Reviews Intelligence & AI Reply Studio.
     */
    public function listReviews(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);

        $reviews = LocalReview::where('website_id', $website->id)
            ->orderByDesc('review_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $profile = $this->auditService->getOrCreateProfile($website);
        $avgLogged = $reviews->isNotEmpty() ? round((float) $reviews->avg('rating'), 2) : null;

        return $this->success([
            'summary' => [
                'gbp_rating' => $profile->gbp_rating,
                'gbp_review_count' => $profile->gbp_review_count,
                'logged_count' => $reviews->count(),
                'logged_avg_rating' => $avgLogged,
                'pending_replies' => $reviews->where('reply_status', 'pending')->count(),
                'positive_count' => $reviews->where('sentiment', 'positive')->count(),
                'negative_count' => $reviews->where('sentiment', 'negative')->count(),
            ],
            'items' => $reviews,
        ]);
    }

    public function storeReview(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'source' => ['nullable', 'string', Rule::in(['google', 'facebook', 'yelp', 'trustpilot', 'manual'])],
            'reviewer_name' => ['required', 'string', 'max:175'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'review_text' => ['nullable', 'string', 'max:3000'],
            'review_date' => ['nullable', 'date'],
        ]);

        $review = $this->growthService->createReview($website, $validated);
        return $this->success($review, null, 201);
    }

    public function generateReviewReply(Request $request, Website $website, LocalReview $review): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($review->website_id, $website->id);

        $updated = $this->growthService->generateAiReviewReply($website, $review, $request->user()?->id);
        return $this->success($updated);
    }

    public function updateReview(Request $request, Website $website, LocalReview $review): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($review->website_id, $website->id);

        $validated = $request->validate([
            'reply_status' => ['nullable', 'string', Rule::in(['pending', 'drafted', 'replied'])],
            'ai_suggested_reply' => ['nullable', 'string', 'max:3000'],
        ]);

        if (($validated['reply_status'] ?? null) === 'replied') {
            $validated['replied_at'] = now();
        }
        $review->update($validated);
        return $this->success($review->fresh());
    }

    public function destroyReview(Request $request, Website $website, LocalReview $review): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($review->website_id, $website->id);

        $review->delete();
        return $this->success(['deleted' => true]);
    }

    /**
     * Section 8: Hyper-Local Landing Pages Planner & Content Studio Bridge.
     */
    public function listLandingPages(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $items = LocalLandingPage::where('website_id', $website->id)
            ->orderByRaw("CASE coverage_status WHEN 'missing' THEN 1 WHEN 'weak' THEN 2 ELSE 3 END")
            ->orderBy('priority')
            ->get();

        return $this->success([
            'total' => $items->count(),
            'missing_count' => $items->where('coverage_status', 'missing')->count(),
            'covered_count' => $items->where('coverage_status', 'covered')->count(),
            'items' => $items,
        ]);
    }

    public function generateLandingPages(Request $request, Website $website): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);

        $validated = $request->validate([
            'services' => ['nullable', 'array', 'max:8'],
            'services.*' => ['string', 'max:150'],
            'areas' => ['nullable', 'array', 'max:12'],
            'areas.*' => ['string', 'max:150'],
        ]);

        $res = $this->growthService->generateLocalLandingPages(
            $website,
            $validated['services'] ?? [],
            $validated['areas'] ?? []
        );

        return $this->success($res, null, 201);
    }

    public function sendLandingPageToStudio(Request $request, Website $website, LocalLandingPage $landingPage): JsonResponse
    {
        $this->authorizeWebsite($request, $website);
        $this->requireMinimumRole($request, OrganizationMember::ROLE_EDITOR);
        $this->ensureBelongsToWebsite($landingPage->website_id, $website->id);

        $brief = $this->growthService->sendLandingPageToContentStudio($website, $landingPage, $request->user()?->id);
        return $this->success([
            'brief' => $brief,
            'landing_page' => $landingPage->fresh(),
        ], null, 201);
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
