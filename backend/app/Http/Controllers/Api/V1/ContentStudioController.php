<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\ContentStudio\BannerArtworkService;
use App\Domain\ContentStudio\BlogPublishingService;
use App\Domain\ContentStudio\ContentKeywordResearchService;
use App\Domain\ContentStudio\ContentStrategist;
use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\ContentArticle;
use App\Models\ContentBrief;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContentStudioController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private ContentKeywordResearchService $keywordResearchService,
        private BlogPublishingService $publishingService,
        private BannerArtworkService $bannerArtworkService
    ) {
    }

    /**
     * List content briefs for a website.
     */
    public function listBriefs(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $briefs = ContentBrief::with('creator:id,name', 'approver:id,name')
            ->where('website_id', $website->id)
            ->orderBy('id', 'desc')
            ->paginate($request->integer('per_page', 20));

        return $this->success($briefs->items(), [
            'current_page' => $briefs->currentPage(),
            'per_page' => $briefs->perPage(),
            'total' => $briefs->total(),
            'last_page' => $briefs->lastPage(),
        ]);
    }

    /**
     * Generate and save a new content brief.
     */
    public function createBrief(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to generate content briefs.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        if (!$org->hasCapability('ai_content_studio')) {
            return $this->planUpgradeRequired('AI Content Studio', 'starter', $org);
        }

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'topic' => ['required', 'string', 'max:255'],
            'search_intent' => ['nullable', 'string', 'in:informational,commercial,transactional,navigational'],
            'target_word_count' => ['nullable', 'integer', 'min:300', 'max:5000'],
        ]);

        $strategist = new ContentStrategist($website);
        $brief = $strategist->generateBrief(
            $validated['topic'],
            $validated['search_intent'] ?? null,
            $validated['target_word_count'] ?? 1200,
            $request->user()->id
        );

        AuditLog::record(
            $org->id,
            $request->user()->id,
            'content_studio.brief_created',
            $brief,
            null,
            ['topic' => $validated['topic']],
            $request
        );

        return $this->success($brief, null, 201);
    }

    /**
     * Get a specific content brief.
     */
    public function getBrief(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $brief = ContentBrief::with('creator:id,name', 'approver:id,name', 'articles')
            ->where('organization_id', $org->id)
            ->where('id', $id)
            ->first();

        if (!$brief) {
            return $this->error('Content brief not found.', 'BRIEF_NOT_FOUND', null, 404);
        }

        return $this->success($brief);
    }

    /**
     * List content articles for a website.
     */
    public function listArticles(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $query = ContentArticle::with('author:id,name', 'reviewer:id,name')
            ->where('website_id', $website->id);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $articles = $query->orderBy('id', 'desc')
            ->paginate($request->integer('per_page', 20));

        return $this->success($articles->items(), [
            'current_page' => $articles->currentPage(),
            'per_page' => $articles->perPage(),
            'total' => $articles->total(),
            'last_page' => $articles->lastPage(),
        ]);
    }

    /**
     * Generate a new draft article from a brief or topic.
     */
    public function generateArticle(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to generate articles.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        if (!$org->hasCapability('ai_content_studio')) {
            return $this->planUpgradeRequired('AI Blog Content Generation', 'starter', $org);
        }

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'content_brief_id' => ['nullable', 'exists:content_briefs,id'],
            'topic' => ['required_without:content_brief_id', 'nullable', 'string', 'max:255'],
        ]);

        $strategist = new ContentStrategist($website);

        if (!empty($validated['content_brief_id'])) {
            $brief = ContentBrief::where('organization_id', $org->id)->where('id', $validated['content_brief_id'])->firstOrFail();
        } else {
            $brief = $strategist->generateBrief($validated['topic'], null, 1200, $request->user()->id);
        }

        $article = $strategist->draftArticle($brief, $request->user()->id);

        AuditLog::record(
            $org->id,
            $request->user()->id,
            'content_studio.article_drafted',
            $article,
            null,
            ['title' => $article->title],
            $request
        );

        return $this->success($article, null, 201);
    }

    /**
     * Get a specific article and its revision history.
     */
    public function getArticle(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $article = ContentArticle::with('author:id,name', 'reviewer:id,name', 'revisions.editor:id,name', 'brief')
            ->where('organization_id', $org->id)
            ->where('id', $id)
            ->first();

        if (!$article) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        return $this->success($article);
    }

    /**
     * Update an article's content and record a revision snapshot.
     */
    public function updateArticle(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to edit articles.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        $article = ContentArticle::where('organization_id', $org->id)->where('id', $id)->first();
        if (!$article) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:240'],
            'target_keyword' => ['nullable', 'string', 'max:250'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:120'],
            'tags' => ['nullable', 'array', 'max:12'],
            'tags.*' => ['string', 'max:60'],
            'content_body' => ['required', 'string'],
            'banner_config' => ['nullable', 'array'],
            'banner_image_data' => ['nullable', 'string'],
            'json_ld_schema' => ['nullable', 'string'],
            'scheduled_for' => ['nullable', 'date'],
            'change_summary' => ['nullable', 'string', 'max:255'],
        ]);

        $wordCount = str_word_count(strip_tags($validated['content_body']));
        $newVersion = $article->version + 1;

        $website = $article->website;
        $strategist = $website ? new ContentStrategist($website) : null;
        $targetKw = trim((string) ($validated['target_keyword'] ?? $article->target_keyword ?? $article->brief?->target_keyword ?? ''));
        $semanticTerms = is_array($article->brief?->semantic_terms) ? $article->brief->semantic_terms : [];
        $wordTarget = (int) ($article->brief?->word_count_target ?: 1200);

        $seoAudit = $strategist
            ? $strategist->evaluateArticleSeo(
                $validated['title'],
                (string) ($validated['meta_description'] ?? $article->meta_description ?? ''),
                $validated['content_body'],
                $targetKw,
                $semanticTerms,
                $wordTarget
            )
            : null;

        $quality = $strategist
            ? $strategist->performQualityCheck($validated['title'], $validated['content_body'])
            : null;

        $updatePayload = [
            'title' => mb_substr($validated['title'], 0, 250),
            'slug' => isset($validated['slug']) && trim($validated['slug']) !== ''
                ? Str::slug($validated['slug'])
                : ($article->slug ?: Str::slug($validated['title'])),
            'target_keyword' => $targetKw !== '' ? mb_substr($targetKw, 0, 250) : $article->target_keyword,
            'meta_description' => $validated['meta_description'] ?? $article->meta_description,
            'category' => array_key_exists('category', $validated) ? ($validated['category'] ? mb_substr($validated['category'], 0, 115) : null) : $article->category,
            'tags' => array_key_exists('tags', $validated) ? $validated['tags'] : $article->tags,
            'content_body' => $validated['content_body'],
            'word_count' => $wordCount,
            'version' => $newVersion,
        ];

        if (array_key_exists('banner_config', $validated)) {
            $updatePayload['banner_config'] = $validated['banner_config'];
        }
        if (array_key_exists('banner_image_data', $validated)) {
            $updatePayload['banner_image_data'] = $validated['banner_image_data'];
        }
        if (array_key_exists('json_ld_schema', $validated)) {
            $updatePayload['json_ld_schema'] = $validated['json_ld_schema'];
        }
        if (array_key_exists('scheduled_for', $validated)) {
            $updatePayload['scheduled_for'] = $validated['scheduled_for'];
            if (!empty($validated['scheduled_for']) && !in_array($article->status, [ContentArticle::STATUS_PUBLISHED], true)) {
                $updatePayload['status'] = ContentArticle::STATUS_SCHEDULED;
            }
        }
        if ($seoAudit) {
            $updatePayload['seo_score'] = $seoAudit['seo_score'];
            $updatePayload['naturalness_score'] = $seoAudit['naturalness_score'];
            $updatePayload['seo_audit_breakdown'] = $seoAudit;
        }
        if ($quality) {
            $updatePayload['quality_score'] = $quality['score'];
            $updatePayload['quality_notes'] = $quality['notes'];
        }

        $article->update($updatePayload);

        // Record revision snapshot
        $article->recordRevision($request->user()->id, $validated['change_summary'] ?? "Updated to version {$newVersion}");

        return $this->success($article->fresh()->load('revisions.editor:id,name', 'brief', 'author:id,name', 'reviewer:id,name'));
    }

    /**
     * Update the workflow approval status of an article.
     * Enforces that publication requires explicit human approval.
     */
    public function updateArticleStatus(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        $article = ContentArticle::where('organization_id', $org->id)->where('id', $id)->first();
        if (!$article) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:draft,in_review,approved,ready_for_publish,scheduled,rejected'],
            'scheduled_for' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $targetStatus = $validated['status'];

        // Approving or transitioning to ready_for_publish / scheduled requires at least SEO Manager or Admin/Owner
        if (in_array($targetStatus, [ContentArticle::STATUS_APPROVED, ContentArticle::STATUS_READY_FOR_PUBLISH, ContentArticle::STATUS_SCHEDULED], true)) {
            if (!$membership->hasMinimumRole(OrganizationMember::ROLE_SEO_MANAGER)) {
                return $this->error('Only SEO Managers, Admins, or Owners can approve content for publishing.', 'INSUFFICIENT_PERMISSIONS', null, 403);
            }

            $update = [
                'status' => $targetStatus,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ];
            if (!empty($validated['scheduled_for'])) {
                $update['scheduled_for'] = $validated['scheduled_for'];
            }
            $article->update($update);
        } else {
            // Authors/editors can request review or move back to draft
            if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
                return $this->error('Insufficient permissions.', 'INSUFFICIENT_PERMISSIONS', null, 403);
            }

            $article->update(['status' => $targetStatus]);
        }

        AuditLog::record(
            $org->id,
            $request->user()->id,
            'content_studio.status_changed',
            $article,
            null,
            ['status' => $targetStatus],
            $request
        );

        return $this->success($article->load('reviewer:id,name'));
    }

    /**
     * Generate title and meta description candidate variants.
     */
    public function generateTitlesAndMeta(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'topic' => ['required', 'string', 'max:255'],
            'content_snippet' => ['nullable', 'string', 'max:4000'],
        ]);

        $strategist = new ContentStrategist($website);
        $candidates = $strategist->generateTitleAndMeta($validated['topic'], $validated['content_snippet'] ?? null);

        return $this->success([
            'topic' => $validated['topic'],
            'candidates' => $candidates,
        ]);
    }

    /**
     * Generate FAQ items for a topic.
     */
    public function generateFaq(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'topic' => ['required', 'string', 'max:255'],
        ]);

        $strategist = new ContentStrategist($website);
        $faqs = $strategist->generateFaqs($validated['topic']);

        return $this->success([
            'topic' => $validated['topic'],
            'faq' => $faqs,
        ]);
    }

    /**
     * Analyze content gaps based on website goals vs crawled inventory.
     */
    public function getGapAnalysis(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $strategist = new ContentStrategist($website);
        $gaps = $strategist->analyzeGaps();

        return $this->success([
            'website_id' => $website->id,
            'domain' => $website->domain,
            'gaps' => $gaps,
        ]);
    }

    /**
     * Aggregate AI usage and token costs for a website/organization.
     */
    public function getUsageStats(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $logs = AiUsageLog::where('website_id', $website->id)->orderBy('id', 'desc')->take(50)->get();

        $totalTokens = AiUsageLog::where('website_id', $website->id)->sum('total_tokens');
        $totalCost = AiUsageLog::where('website_id', $website->id)->sum('estimated_cost');
        $successfulRequests = AiUsageLog::where('website_id', $website->id)->where('status', 'success')->count();
        $failedRequests = AiUsageLog::where('website_id', $website->id)->where('status', 'failed')->count();

        return $this->success([
            'summary' => [
                'total_tokens' => (int) $totalTokens,
                'total_cost_usd' => round((float) $totalCost, 4),
                'successful_requests' => $successfulRequests,
                'failed_requests' => $failedRequests,
            ],
            'recent_logs' => $logs->map(fn($l) => [
                'id' => $l->id,
                'provider' => $l->provider,
                'model' => $l->model,
                'feature' => $l->feature,
                'tokens' => $l->total_tokens,
                'cost' => (float) $l->estimated_cost,
                'duration_ms' => $l->duration_ms,
                'status' => $l->status,
                'error_message' => $l->error_message,
                'created_at' => $l->created_at->toIso8601String(),
            ]),
        ]);
    }

    /* =========================================================================
     * PRO CONTENT STUDIO: KEYWORD → NATURAL BLOG ENGINE, BRANDED BANNER,
     * LIVE SEO SCORING, EDITORIAL ASSISTANT, CALENDAR & 1-CLICK LIVE PUBLISH
     * ========================================================================= */

    /**
     * List real researched blog keyword opportunities from Competitor Gaps,
     * Keyword Intelligence, and GSC Striking-Distance / Refresh signals.
     */
    public function getKeywordOpportunities(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $data = $this->keywordResearchService->getBlogKeywordOpportunities(
            $website,
            min(80, max(5, $request->integer('limit', 40)))
        );

        return $this->success($data);
    }

    /**
     * 1-Click End-to-End Natural SEO Blog Generator from a researched/competitor keyword.
     */
    public function generateBlogFromKeyword(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to generate blog posts.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        if (!$org->hasCapability('ai_content_studio')) {
            return $this->planUpgradeRequired('AI Blog Post Generator', 'starter', $org);
        }

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'keyword' => ['required', 'string', 'max:250'],
            'search_intent' => ['nullable', 'string', Rule::in(['informational', 'commercial', 'transactional', 'navigational'])],
            'target_word_count' => ['nullable', 'integer', 'min:400', 'max:4500'],
            'source_type' => ['nullable', 'string', 'max:45'],
            'source_metadata' => ['nullable', 'array'],
            'tone' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:110'],
            'skip_live_serp' => ['nullable', 'boolean'],
        ]);

        $res = $this->keywordResearchService->generateFullBlogFromKeyword(
            $website,
            $validated['keyword'],
            $validated['search_intent'] ?? null,
            (int) ($validated['target_word_count'] ?? 600),
            $request->user()->id,
            $validated['source_type'] ?? 'competitor_keyword',
            $validated['source_metadata'] ?? null,
            [
                'tone' => $validated['tone'] ?? null,
                'category' => $validated['category'] ?? null,
                'skip_live_serp' => (bool) ($validated['skip_live_serp'] ?? false),
            ]
        );

        AuditLog::record(
            $org->id,
            $request->user()->id,
            'content_studio.blog_generated_from_keyword',
            $res['article'],
            null,
            ['keyword' => $validated['keyword'], 'source_type' => $validated['source_type'] ?? 'competitor_keyword'],
            $request
        );

        return $this->success($res, null, 201);
    }

    /**
     * Get or update Website Brand Kit (Company Logo, Brand Colors, Author, Blog Path).
     */
    public function getBrandKit(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        return $this->success(BlogPublishingService::resolveBrandKit($website));
    }

    public function updateBrandKit(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to update brand kit.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'brand_name' => ['nullable', 'string', 'max:120'],
            'logo_url' => ['nullable', 'string', 'max:1500000'], // supports URL or base64 data URI
            'primary_color' => ['nullable', 'string', 'max:20'],
            'accent_color' => ['nullable', 'string', 'max:20'],
            'background_color' => ['nullable', 'string', 'max:20'],
            'author_name' => ['nullable', 'string', 'max:100'],
            'blog_base_path' => ['nullable', 'string', 'max:80'],
            'default_banner_template' => ['nullable', 'string', Rule::in(['editorial_dark', 'modern_split', 'bold_magazine', 'minimal_grid'])],
            'tagline' => ['nullable', 'string', 'max:160'],
        ]);

        $kit = $this->publishingService->updateBrandKit($website, $validated);
        return $this->success($kit);
    }

    /**
     * Force auto-discovery of the website's real original header/JSON-LD logo & return CORS-free base64 data URI.
     */
    public function refreshBrandLogo(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        BlogPublishingService::discoverAndProxyWebsiteLogo($website, true);
        return $this->success(BlogPublishingService::resolveBrandKit($website->fresh(), false));
    }

    /**
     * Generate bespoke AI topic artwork (Gemini Image API) + topic-matched palette/scene for a blog banner.
     */
    public function generateBannerArtwork(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to generate banner artwork.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:120'],
        ]);

        $artwork = $this->bannerArtworkService->generateTopicArtwork(
            $website,
            $validated['title'],
            (string) ($validated['keyword'] ?? ''),
            (string) ($validated['category'] ?? '')
        );

        return $this->success($artwork);
    }

    /**
     * Save rendered Branded Banner (1200x630 PNG/WebP) + design config directly to an article.
     */
    public function saveArticleBanner(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to update article banner.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        $article = ContentArticle::where('organization_id', $org->id)->where('id', $id)->first();
        if (!$article) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'banner_config' => ['required', 'array'],
            'banner_image_data' => ['nullable', 'string', 'max:4500000'],
        ]);

        $article->update([
            'banner_config' => $validated['banner_config'],
            'banner_image_data' => $validated['banner_image_data'] ?? $article->banner_image_data,
        ]);

        return $this->success($article->fresh()->load('brief', 'author:id,name', 'reviewer:id,name'));
    }

    /**
     * Real-time Live SEO & Naturalness evaluation for the editor.
     */
    public function evaluateArticleSeo(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $article = ContentArticle::with('brief', 'website')
            ->where('organization_id', $org->id)
            ->where('id', $id)
            ->first();

        if (!$article || !$article->website) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'content_body' => ['nullable', 'string'],
            'target_keyword' => ['nullable', 'string', 'max:250'],
        ]);

        $strategist = new ContentStrategist($article->website);
        $evaluation = $strategist->evaluateArticleSeo(
            $validated['title'] ?? $article->title,
            (string) ($validated['meta_description'] ?? $article->meta_description ?? ''),
            $validated['content_body'] ?? $article->content_body,
            (string) ($validated['target_keyword'] ?? $article->target_keyword ?? $article->brief?->target_keyword ?? ''),
            is_array($article->brief?->semantic_terms) ? $article->brief->semantic_terms : [],
            (int) ($article->brief?->word_count_target ?: 1200)
        );

        return $this->success($evaluation);
    }

    /**
     * AI Inline Editorial Assistant (humanize, expand, inject_links, add_faq, regenerate_schema).
     */
    public function assistArticle(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_EDITOR)) {
            return $this->error('Insufficient permissions to edit articles.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        $article = ContentArticle::with('brief', 'website')
            ->where('organization_id', $org->id)
            ->where('id', $id)
            ->first();

        if (!$article || !$article->website) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        $validated = $request->validate([
            'action' => ['required', 'string', Rule::in(['humanize', 'expand', 'inject_links', 'add_faq', 'regenerate_schema'])],
            'instruction' => ['nullable', 'string', 'max:500'],
        ]);

        $strategist = new ContentStrategist($article->website);
        $res = $strategist->assistArticle($article, $validated['action'], $validated['instruction'] ?? null);

        $newBody = (string) ($res['content_body'] ?? $article->content_body);
        $newSchema = $res['json_ld_schema'] ?? $article->json_ld_schema;
        $wordCount = str_word_count(strip_tags($newBody));
        $newVersion = $article->version + 1;

        $seoAudit = $strategist->evaluateArticleSeo(
            $article->title,
            (string) ($article->meta_description ?? ''),
            $newBody,
            (string) ($article->target_keyword ?? $article->brief?->target_keyword ?? ''),
            is_array($article->brief?->semantic_terms) ? $article->brief->semantic_terms : [],
            (int) ($article->brief?->word_count_target ?: 1200)
        );
        $quality = $strategist->performQualityCheck($article->title, $newBody);

        $article->update([
            'content_body' => $newBody,
            'json_ld_schema' => $newSchema,
            'word_count' => $wordCount,
            'quality_score' => $quality['score'],
            'quality_notes' => $quality['notes'],
            'seo_score' => $seoAudit['seo_score'],
            'naturalness_score' => $seoAudit['naturalness_score'],
            'seo_audit_breakdown' => $seoAudit,
            'version' => $newVersion,
        ]);

        $article->recordRevision($request->user()->id, "AI Assist ({$validated['action']}): " . ($res['summary'] ?? 'Updated'));

        return $this->success([
            'summary' => $res['summary'] ?? 'Updated article.',
            'article' => $article->fresh()->load('brief', 'revisions.editor:id,name', 'author:id,name', 'reviewer:id,name'),
        ]);
    }

    /**
     * List connected blog publishing channels + Brand Kit for a website.
     */
    public function getPublishingChannels(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        return $this->success($this->publishingService->getPublishingChannels($website));
    }

    /**
     * Permission-Gated 1-Click Live Publish directly to Website Blog Page!
     */
    public function publishArticle(Request $request, int $id): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        $article = ContentArticle::with('website')
            ->where('organization_id', $org->id)
            ->where('id', $id)
            ->first();

        if (!$article || !$article->website) {
            return $this->error('Article not found.', 'ARTICLE_NOT_FOUND', null, 404);
        }

        if (!$membership->hasMinimumRole(OrganizationMember::ROLE_SEO_MANAGER) && !$article->website->userCan($request->user(), 'publish')) {
            return $this->error('Only SEO Managers, Admins, or Owners with publish permission can publish blog posts live.', 'INSUFFICIENT_PERMISSIONS', null, 403);
        }

        if (!$org->hasCapability('cms_auto_publish')) {
            return $this->planUpgradeRequired(
                '1-Click Live Blog Auto-Publish',
                'agency_pro',
                $org,
                'Direct 1-click blog publishing to WordPress, Shopify, and Website Admin Panels is included in Agency Pro and Enterprise.'
            );
        }

        $validated = $request->validate([
            'permission_granted' => ['required', 'boolean'],
            'channel' => ['required', 'string', Rule::in(['wordpress_rest', 'shopify_blog', 'custom_webhook'])],
            'publish_status' => ['nullable', 'string', Rule::in(['publish', 'draft'])],
            'include_schema' => ['nullable', 'boolean'],
            'upload_banner' => ['nullable', 'boolean'],
        ]);

        if (!$validated['permission_granted']) {
            return $this->error('Explicit human publishing permission is required before publishing to the live website.', 'PERMISSION_REQUIRED', null, 422);
        }

        $result = $this->publishingService->publishArticle(
            $article->website,
            $article,
            $validated['channel'],
            [
                'publish_status' => $validated['publish_status'] ?? 'publish',
                'include_schema' => $validated['include_schema'] ?? true,
                'upload_banner' => $validated['upload_banner'] ?? true,
            ],
            $request->user()->id,
            $request
        );

        if (!($result['success'] ?? false)) {
            return $this->error($result['error'] ?? 'Blog publishing failed.', 'PUBLISH_FAILED', $result, 422);
        }

        return $this->success($result, null, 201);
    }

    /**
     * Content Calendar & Editorial Pipeline view.
     */
    public function getContentCalendar(Request $request, int $websiteId): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $website = Website::where('organization_id', $org->id)->where('id', $websiteId)->first();
        if (!$website) {
            return $this->error('Website not found.', 'WEBSITE_NOT_FOUND', null, 404);
        }

        $articles = ContentArticle::with('author:id,name', 'reviewer:id,name')
            ->where('website_id', $website->id)
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get([
                'id', 'website_id', 'content_brief_id', 'created_by', 'reviewed_by',
                'title', 'slug', 'target_keyword', 'category', 'word_count',
                'seo_score', 'naturalness_score', 'quality_score', 'status',
                'scheduled_for', 'published_at', 'published_url', 'published_channel',
                'created_at', 'updated_at',
            ]);

        return $this->success([
            'counts' => [
                'total' => $articles->count(),
                'draft' => $articles->where('status', ContentArticle::STATUS_DRAFT)->count(),
                'in_review' => $articles->where('status', ContentArticle::STATUS_IN_REVIEW)->count(),
                'approved' => $articles->whereIn('status', [ContentArticle::STATUS_APPROVED, ContentArticle::STATUS_READY_FOR_PUBLISH])->count(),
                'scheduled' => $articles->where('status', ContentArticle::STATUS_SCHEDULED)->count(),
                'published' => $articles->where('status', ContentArticle::STATUS_PUBLISHED)->count(),
            ],
            'items' => $articles,
        ]);
    }
}
