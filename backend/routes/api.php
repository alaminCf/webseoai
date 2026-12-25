<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AiRecommendationController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ContentStudioController;
use App\Http\Controllers\Api\V1\ContextProfileController;
use App\Http\Controllers\Api\V1\CrawlController;
use App\Http\Controllers\Api\V1\KeywordIntelligenceController;
use App\Http\Controllers\Api\V1\KeywordResearchController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\SearchConsoleController;
use App\Http\Controllers\Api\V1\SearchOpportunityController;
use App\Http\Controllers\Api\V1\WebsiteController;
use App\Http\Controllers\Api\V1\CmsExecutionController;
use App\Http\Controllers\Api\V1\WorkflowAutomationController;
use App\Http\Controllers\Api\V1\WebsiteIntegrationController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\ClientManagementController;
use App\Http\Controllers\Api\V1\CompetitorAnalysisController;
use App\Http\Controllers\Api\V1\LiveTrafficController;
use App\Http\Controllers\Api\V1\LocalSeoController;
use App\Http\Controllers\Api\V1\SpeedOptimizerController;
use App\Http\Controllers\Api\V1\TechnicalOnPageSeoController;
use App\Http\Controllers\Api\V1\RankCheckerController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\WhiteLabelReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Web SEO AI (Version 1)
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // System Health Check
    Route::get('/health', function () {
        $dbConnected = false;
        $usersCount = null;
        try {
            $usersCount = \App\Models\User::count();
            $dbConnected = true;
        } catch (\Throwable) {
            $dbConnected = false;
        }

        return response()->json([
            'success' => true,
            'status' => $dbConnected ? 'healthy' : 'degraded',
            'platform' => 'Web SEO AI',
            'database' => config('database.default'),
            'db_connected' => $dbConnected,
            'users_count' => $usersCount,
            'version' => '1.0.0',
            'timestamp' => now()->toIso8601String(),
        ]);
    });

    // Public / Rate-limited Auth Endpoints
    Route::prefix('auth')->middleware('throttle:20,1')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::get('/google/url', [AuthController::class, 'googleUrl']);
        Route::get('/google/callback', [AuthController::class, 'googleCallback']);
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    });

    // Standalone Super Admin Portal Login (separate email + password login)
    Route::post('/admin/auth/login', [AdminController::class, 'adminLogin'])->middleware('throttle:20,1');

    // Public OAuth Callbacks
    Route::get('/integrations/google-search-console/callback', [SearchConsoleController::class, 'callback']);
    Route::get('/integrations/google-search-console/sandbox-callback', [SearchConsoleController::class, 'callback']);

    // Public Real-Time Traffic Tracker Script & Beacon Ingestion (CORS-proof, token-scoped)
    Route::get('/t/{token}.js', [LiveTrafficController::class, 'script']);
    Route::get('/public/speed-boost/{token}.js', [SpeedOptimizerController::class, 'publicSpeedBoostScript']);
    Route::get('/t/p.gif', [LiveTrafficController::class, 'pixel'])->middleware('throttle:120,1');
    Route::options('/t/collect', [LiveTrafficController::class, 'preflight']);
    Route::post('/t/collect', [LiveTrafficController::class, 'collect'])->middleware('throttle:120,1');

    // Phase 7: Public Billing Webhook
    Route::post('/billing/webhook', [BillingController::class, 'webhook']);

    // Phase 7: Public Client Approval Sign-off Links
    Route::get('/client-approvals/{token}', [ClientManagementController::class, 'publicShowApproval']);
    Route::post('/client-approvals/{token}/respond', [ClientManagementController::class, 'publicRespondApproval']);

    // Authenticated Endpoints
    Route::middleware('auth:sanctum')->group(function () {
        // User Profile & Session
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Organizations (Global user list & creation)
        Route::get('/organizations', [OrganizationController::class, 'index']);
        Route::post('/organizations', [OrganizationController::class, 'store']);

        // Super Admin Control Panel (Protected by super.admin middleware)
        Route::prefix('admin')->middleware('super.admin')->group(function () {
            Route::get('/auth/me', [AdminController::class, 'adminMe']);
            Route::post('/auth/logout', [AdminController::class, 'adminLogout']);
            Route::get('/overview', [AdminController::class, 'overview']);

            // Admin Accounts Management
            Route::get('/admins', [AdminController::class, 'listAdmins']);
            Route::post('/admins', [AdminController::class, 'createAdminUser']);
            Route::patch('/users/{user}/password', [AdminController::class, 'resetUserPassword']);

            // Manual bKash Payment Upgrade Verification Queue
            Route::get('/payment-requests', [AdminController::class, 'listPaymentRequests']);
            Route::post('/payment-requests/{paymentRequest}/approve', [AdminController::class, 'approvePaymentRequest']);
            Route::post('/payment-requests/{paymentRequest}/reject', [AdminController::class, 'rejectPaymentRequest']);

            // Multi-Key SERP API Pool & Auto-Failover
            Route::get('/serp-keys', [AdminController::class, 'listSerpKeys']);
            Route::post('/serp-keys', [AdminController::class, 'addSerpKey']);
            Route::post('/serp-keys/import-legacy', [AdminController::class, 'importLegacySerpKey']);
            Route::patch('/serp-keys/{key}', [AdminController::class, 'updateSerpKey']);
            Route::delete('/serp-keys/{key}', [AdminController::class, 'deleteSerpKey']);

            // DataForSEO v3 Platform Credentials (Search Volume, KD, CPC, Backlinks)
            Route::get('/dataforseo', [AdminController::class, 'getDataForSeo']);
            Route::post('/dataforseo', [AdminController::class, 'saveDataForSeo']);
            Route::delete('/dataforseo', [AdminController::class, 'deleteDataForSeo']);

            Route::get('/pagespeed', [AdminController::class, 'getPageSpeed']);
            Route::post('/pagespeed', [AdminController::class, 'savePageSpeed']);
            Route::delete('/pagespeed', [AdminController::class, 'deletePageSpeed']);

            // Platform Settings (Quotas, Smart Cache TTL, Default Depth, Registration)
            Route::get('/settings', [AdminController::class, 'getSettings']);
            Route::put('/settings', [AdminController::class, 'updateSettings']);
            Route::post('/cache/flush', [AdminController::class, 'flushCache']);

            // Users, Workspaces, Websites & 360° Activity Management
            Route::get('/users', [AdminController::class, 'listUsers']);
            Route::patch('/users/{user}', [AdminController::class, 'updateUser']);
            Route::patch('/users/{user}/plan', [AdminController::class, 'updateUserPlan']);
            Route::get('/users/{user}/activity', [AdminController::class, 'userActivity']);
            Route::delete('/users/{user}', [AdminController::class, 'deleteUser']);

            Route::get('/organizations', [AdminController::class, 'listOrganizations']);
            Route::patch('/organizations/{organization}', [AdminController::class, 'updateOrganization']);
            Route::delete('/organizations/{organization}', [AdminController::class, 'deleteOrganization']);

            Route::get('/websites', [AdminController::class, 'listWebsites']);
            Route::get('/activity', [AdminController::class, 'globalActivity']);
        });

        // Organization-Scoped Domain Endpoints
        Route::middleware('org.context')->group(function () {
            // Organization Details & Membership
            Route::get('/organizations/current', [OrganizationController::class, 'show']);
            Route::get('/organizations/current/members', [OrganizationController::class, 'members']);
            Route::post('/organizations/current/members', [OrganizationController::class, 'addMember'])
                ->middleware('org.role:admin');
            Route::patch('/organizations/current/members/{member}', [OrganizationController::class, 'updateMemberRole'])
                ->middleware('org.role:admin');
            Route::delete('/organizations/current/members/{member}', [OrganizationController::class, 'removeMember'])
                ->middleware('org.role:admin');

            // Website Management
            Route::get('/websites', [WebsiteController::class, 'index']);
            Route::post('/websites', [WebsiteController::class, 'store'])
                ->middleware('org.role:editor');
            Route::get('/websites/preview', [WebsiteController::class, 'preview']);
            Route::get('/websites/{id}', [WebsiteController::class, 'show']);
            Route::patch('/websites/{id}', [WebsiteController::class, 'update'])
                ->middleware('org.role:editor');
            Route::post('/websites/{id}/verify', [WebsiteController::class, 'verifyOwnership'])
                ->middleware('org.role:editor');
            Route::post('/websites/{id}/archive', [WebsiteController::class, 'archive'])
                ->middleware('org.role:admin');
            Route::post('/websites/{id}/restore', [WebsiteController::class, 'restore'])
                ->middleware('org.role:admin');
            Route::delete('/websites/{id}', [WebsiteController::class, 'destroy'])
                ->middleware('org.role:admin');

            // Website Integrations
            Route::get('/websites/{id}/integrations', [WebsiteIntegrationController::class, 'index']);
            Route::post('/websites/{id}/integrations', [WebsiteIntegrationController::class, 'store'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{id}/integrations/{provider}/test', [WebsiteIntegrationController::class, 'testConnection'])
                ->middleware('org.role:seo_manager');
            Route::delete('/websites/{id}/integrations/{provider}', [WebsiteIntegrationController::class, 'disconnect'])
                ->middleware('org.role:seo_manager');

            // Phase 2: Crawler Engine Endpoints
            Route::post('/websites/{id}/crawl', [CrawlController::class, 'startCrawl'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{id}/crawl/status', [CrawlController::class, 'getCrawlStatus']);
            Route::post('/crawl-jobs/{id}/cancel', [CrawlController::class, 'cancelCrawl'])
                ->middleware('org.role:seo_manager');
            Route::get('/crawl-jobs/{id}/pages', [CrawlController::class, 'listPages']);
            Route::get('/crawl-jobs/{id}/pages/{pageId}', [CrawlController::class, 'getPageDetails']);

            // Phase 2: Technical SEO Audit Endpoints
            Route::get('/websites/{id}/audits', [AuditController::class, 'listAudits']);
            Route::get('/websites/{id}/audits/latest', [AuditController::class, 'getLatestAudit']);
            Route::get('/websites/{id}/audits/compare', [AuditController::class, 'compareAudits']);
            Route::get('/audits/{id}/issues', [AuditController::class, 'listIssues']);
            Route::get('/audits/{id}/export', [AuditController::class, 'exportAudit']);

            // Phase 3: Website Context Profile
            Route::get('/websites/{id}/context-profile', [ContextProfileController::class, 'getProfile']);
            Route::put('/websites/{id}/context-profile', [ContextProfileController::class, 'updateProfile']);
            Route::post('/websites/{id}/context-profile/approve', [ContextProfileController::class, 'approveProfile']);

            // Phase 3: AI Recommendations (ICE prioritized)
            Route::get('/websites/{id}/recommendations', [AiRecommendationController::class, 'listRecommendations']);
            Route::post('/websites/{id}/recommendations/generate', [AiRecommendationController::class, 'generateRecommendations']);
            Route::patch('/recommendations/{id}/status', [AiRecommendationController::class, 'updateStatus']);
            Route::post('/recommendations/{id}/verify', [AiRecommendationController::class, 'verifyLive']);

            // Phase 3: Content Studio & Pro Autonomous Blog Publishing Engine
            Route::get('/websites/{id}/content/briefs', [ContentStudioController::class, 'listBriefs']);
            Route::post('/websites/{id}/content/briefs', [ContentStudioController::class, 'createBrief']);
            Route::get('/content/briefs/{id}', [ContentStudioController::class, 'getBrief']);
            Route::get('/websites/{id}/content/articles', [ContentStudioController::class, 'listArticles']);
            Route::post('/websites/{id}/content/articles', [ContentStudioController::class, 'generateArticle']);
            Route::get('/content/articles/{id}', [ContentStudioController::class, 'getArticle']);
            Route::put('/content/articles/{id}', [ContentStudioController::class, 'updateArticle']);
            Route::post('/content/articles/{id}/status', [ContentStudioController::class, 'updateArticleStatus']);
            Route::post('/content/articles/{id}/banner', [ContentStudioController::class, 'saveArticleBanner']);
            Route::post('/content/articles/{id}/evaluate-seo', [ContentStudioController::class, 'evaluateArticleSeo']);
            Route::post('/content/articles/{id}/assist', [ContentStudioController::class, 'assistArticle']);
            Route::post('/content/articles/{id}/publish', [ContentStudioController::class, 'publishArticle']);
            Route::get('/websites/{id}/content/keyword-opportunities', [ContentStudioController::class, 'getKeywordOpportunities']);
            Route::post('/websites/{id}/content/generate-blog', [ContentStudioController::class, 'generateBlogFromKeyword']);
            Route::get('/websites/{id}/content/brand-kit', [ContentStudioController::class, 'getBrandKit']);
            Route::put('/websites/{id}/content/brand-kit', [ContentStudioController::class, 'updateBrandKit']);
            Route::post('/websites/{id}/content/refresh-brand-logo', [ContentStudioController::class, 'refreshBrandLogo']);
            Route::post('/websites/{id}/content/generate-banner-artwork', [ContentStudioController::class, 'generateBannerArtwork']);
            Route::get('/websites/{id}/content/publishing-channels', [ContentStudioController::class, 'getPublishingChannels']);
            Route::get('/websites/{id}/content/calendar', [ContentStudioController::class, 'getContentCalendar']);
            Route::post('/websites/{id}/content/generate-titles-meta', [ContentStudioController::class, 'generateTitlesAndMeta']);
            Route::post('/websites/{id}/content/generate-faq', [ContentStudioController::class, 'generateFaq']);
            Route::post('/websites/{id}/content/gaps', [ContentStudioController::class, 'getGapAnalysis']);
            Route::get('/websites/{id}/ai/usage', [ContentStudioController::class, 'getUsageStats']);

            // Phase 4: Google Search Console
            Route::get('/websites/{website}/search-console/connect', [SearchConsoleController::class, 'connect']);
            Route::post('/websites/{website}/search-console/reuse', [SearchConsoleController::class, 'reuseExisting'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/search-console/disconnect', [SearchConsoleController::class, 'disconnect'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/search-console/status', [SearchConsoleController::class, 'status']);
            Route::post('/websites/{website}/search-console/property', [SearchConsoleController::class, 'selectProperty'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/search-console/sync', [SearchConsoleController::class, 'sync'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/search-console/performance', [SearchConsoleController::class, 'performance']);
            Route::post('/websites/{website}/search-console/inspect', [SearchConsoleController::class, 'inspectUrl']);

            // Real-Time Live Traffic & Country/Region Geo Analytics + Native GA4 Realtime
            Route::get('/websites/{website}/traffic/realtime', [LiveTrafficController::class, 'realtime']);
            Route::post('/websites/{website}/traffic/verify-install', [LiveTrafficController::class, 'verifyInstall']);
            Route::post('/websites/{website}/traffic/test-ping', [LiveTrafficController::class, 'testPing']);
            Route::delete('/websites/{website}/traffic/test-events', [LiveTrafficController::class, 'clearTestEvents']);
            Route::get('/websites/{website}/traffic/ga4/connect', [LiveTrafficController::class, 'connectGa4']);
            Route::post('/websites/{website}/traffic/ga4/refresh-properties', [LiveTrafficController::class, 'refreshGa4Properties']);
            Route::post('/websites/{website}/traffic/ga4/property', [LiveTrafficController::class, 'selectGa4Property']);
            Route::post('/websites/{website}/traffic/ga4/disconnect', [LiveTrafficController::class, 'disconnectGa4']);

            // Live Geo-Located Keyword Rank Checker & SERP Simulator
            Route::get('/websites/{website}/rank-checker/context', [RankCheckerController::class, 'context']);
            Route::post('/websites/{website}/rank-checker/check', [RankCheckerController::class, 'check'])->middleware('throttle:30,1');
            Route::get('/websites/{website}/rank-checker/history/{snapshot}', [RankCheckerController::class, 'showSnapshot']);
            Route::post('/websites/{website}/rank-checker/provider-key', [RankCheckerController::class, 'saveProviderKey'])
                ->middleware('org.role:editor');
            Route::delete('/websites/{website}/rank-checker/provider-key', [RankCheckerController::class, 'deleteProviderKey'])
                ->middleware('org.role:editor');

            // Phase 4: Search Opportunities
            Route::get('/websites/{website}/opportunities', [SearchOpportunityController::class, 'index']);
            Route::post('/websites/{website}/opportunities/detect', [SearchOpportunityController::class, 'detect'])
                ->middleware('org.role:seo_manager');
            Route::patch('/websites/{website}/opportunities/{opportunity}/status', [SearchOpportunityController::class, 'updateStatus']);

            // Phase 4: Keyword Research Provider (Legacy — preserved intact)
            Route::get('/keywords/search', [KeywordResearchController::class, 'search']);
            Route::get('/keywords/clusters', [KeywordResearchController::class, 'clusters']);
            Route::get('/keywords/history', [KeywordResearchController::class, 'history']);

            // Phase 9: AI Keyword Intelligence & Automation System
            Route::prefix('/websites/{website}/keyword-intelligence')->group(function () {
                Route::get('/overview', [KeywordIntelligenceController::class, 'overview']);
                Route::get('/providers', [KeywordIntelligenceController::class, 'providers']);
                Route::post('/discover', [KeywordIntelligenceController::class, 'discover'])->middleware(['org.role:editor', 'throttle:25,1']);
                Route::post('/ai/auto-research', [KeywordIntelligenceController::class, 'aiAutoResearch'])->middleware(['org.role:editor', 'throttle:20,1']);

                Route::get('/keywords', [KeywordIntelligenceController::class, 'keywords']);
                Route::post('/keywords/bulk', [KeywordIntelligenceController::class, 'bulkKeywords'])->middleware('org.role:editor');
                Route::get('/keywords/{keyword}', [KeywordIntelligenceController::class, 'showKeyword']);
                Route::post('/keywords/{keyword}/ai-blueprint', [KeywordIntelligenceController::class, 'aiKeywordBlueprint'])->middleware(['throttle:30,1']);
                Route::post('/keywords/{keyword}/serp', [KeywordIntelligenceController::class, 'inspectSerp'])->middleware('throttle:30,1');
                Route::patch('/keywords/{keyword}', [KeywordIntelligenceController::class, 'updateKeyword'])->middleware('org.role:editor');
                Route::delete('/keywords/{keyword}', [KeywordIntelligenceController::class, 'destroyKeyword'])->middleware('org.role:editor');
                Route::post('/keywords/{keyword}/send-action-plan', [KeywordIntelligenceController::class, 'sendKeywordToActionPlan'])->middleware('org.role:editor');
                Route::post('/keywords/{keyword}/send-content-studio', [KeywordIntelligenceController::class, 'sendKeywordToContentStudio'])->middleware('org.role:editor');
                Route::post('/keywords/{keyword}/monitor-rank', [KeywordIntelligenceController::class, 'monitorKeywordRank'])->middleware(['org.role:editor', 'throttle:20,1']);

                Route::get('/history', [KeywordIntelligenceController::class, 'history']);
                Route::get('/questions', [KeywordIntelligenceController::class, 'questions']);
                Route::post('/questions/faq-ideas', [KeywordIntelligenceController::class, 'generateFaqIdeas'])->middleware('org.role:editor');
                Route::get('/long-tail', [KeywordIntelligenceController::class, 'longTail']);
                Route::get('/intent-summary', [KeywordIntelligenceController::class, 'intentSummary']);
                Route::post('/intent/classify', [KeywordIntelligenceController::class, 'classifyIntentWithAi'])->middleware('org.role:editor');

                Route::get('/opportunities', [KeywordIntelligenceController::class, 'opportunities']);
                Route::put('/scoring-weights', [KeywordIntelligenceController::class, 'updateScoringWeights'])->middleware('org.role:editor');

                Route::get('/clusters', [KeywordIntelligenceController::class, 'clusters']);
                Route::get('/clusters/export', [KeywordIntelligenceController::class, 'exportClustersCsv']);
                Route::post('/clusters/generate', [KeywordIntelligenceController::class, 'generateClusters'])->middleware('org.role:editor');
                Route::post('/clusters', [KeywordIntelligenceController::class, 'createCluster'])->middleware('org.role:editor');
                Route::post('/clusters/merge', [KeywordIntelligenceController::class, 'mergeClusters'])->middleware('org.role:editor');
                Route::patch('/clusters/{cluster}', [KeywordIntelligenceController::class, 'updateCluster'])->middleware('org.role:editor');
                Route::post('/clusters/{cluster}/split', [KeywordIntelligenceController::class, 'splitCluster'])->middleware('org.role:editor');
                Route::post('/clusters/{cluster}/keywords', [KeywordIntelligenceController::class, 'addClusterKeywords'])->middleware('org.role:editor');
                Route::delete('/clusters/{cluster}/keywords/{keyword}', [KeywordIntelligenceController::class, 'removeClusterKeyword'])->middleware('org.role:editor');
                Route::delete('/clusters/{cluster}', [KeywordIntelligenceController::class, 'destroyCluster'])->middleware('org.role:editor');
                Route::post('/clusters/{cluster}/send-content-studio', [KeywordIntelligenceController::class, 'sendClusterToContentStudio'])->middleware('org.role:editor');

                Route::get('/cannibalization', [KeywordIntelligenceController::class, 'cannibalization']);
                Route::post('/cannibalization/analyze', [KeywordIntelligenceController::class, 'analyzeCannibalization'])->middleware('org.role:editor');
                Route::patch('/cannibalization/{finding}', [KeywordIntelligenceController::class, 'updateCannibalizationStatus'])->middleware('org.role:editor');

                Route::post('/strategist/analyze', [KeywordIntelligenceController::class, 'strategistAnalyze'])->middleware(['org.role:editor', 'throttle:15,1']);

                Route::get('/automations', [KeywordIntelligenceController::class, 'automations']);
                Route::post('/automations', [KeywordIntelligenceController::class, 'createAutomation'])->middleware('org.role:editor');
                Route::patch('/automations/{workflow}', [KeywordIntelligenceController::class, 'updateAutomation'])->middleware('org.role:editor');
                Route::post('/automations/{workflow}/run', [KeywordIntelligenceController::class, 'runAutomation'])->middleware(['org.role:editor', 'throttle:15,1']);
                Route::delete('/automations/{workflow}', [KeywordIntelligenceController::class, 'destroyAutomation'])->middleware('org.role:editor');
                Route::get('/automations/{workflow}/runs', [KeywordIntelligenceController::class, 'automationRuns']);

                Route::get('/alerts', [KeywordIntelligenceController::class, 'alerts']);
                Route::patch('/alerts/{alert}/read', [KeywordIntelligenceController::class, 'markAlertRead']);
                Route::post('/alerts/read-all', [KeywordIntelligenceController::class, 'markAllAlertsRead']);
            });

            // Phase 10: Local SEO & Competitor Local Gap Intelligence System
            Route::prefix('/websites/{website}/local-seo')->group(function () {
                Route::get('/overview', [LocalSeoController::class, 'overview']);

                Route::get('/profile', [LocalSeoController::class, 'getProfile']);
                Route::put('/profile', [LocalSeoController::class, 'updateProfile'])->middleware('org.role:editor');
                Route::post('/profile/sync-gbp', [LocalSeoController::class, 'syncGbp'])->middleware(['org.role:editor', 'throttle:20,1']);
                Route::post('/profile/audit', [LocalSeoController::class, 'runSiteAudit'])->middleware(['org.role:editor', 'throttle:20,1']);

                Route::get('/competitor-gaps', [LocalSeoController::class, 'listCompetitorGaps']);
                Route::post('/competitor-gaps/analyze', [LocalSeoController::class, 'analyzeCompetitorGaps'])->middleware(['org.role:editor', 'throttle:15,1']);
                Route::patch('/gaps/{gap}', [LocalSeoController::class, 'updateGapStatus'])->middleware('org.role:editor');
                Route::post('/gaps/{gap}/push-action-plan', [LocalSeoController::class, 'pushGapToActionPlan'])->middleware('org.role:editor');
                Route::post('/gaps/push-all-action-plan', [LocalSeoController::class, 'pushAllGapsToActionPlan'])->middleware('org.role:editor');
                Route::post('/gaps/{gap}/send-content-studio', [LocalSeoController::class, 'sendGapToContentStudio'])->middleware('org.role:editor');

                Route::get('/schema', [LocalSeoController::class, 'getSchema']);
                Route::post('/schema/validate', [LocalSeoController::class, 'validateLiveSchema'])->middleware(['org.role:editor', 'throttle:20,1']);

                Route::get('/geogrid', [LocalSeoController::class, 'listGeogridScans']);
                Route::post('/geogrid/scan', [LocalSeoController::class, 'runGeogridScan'])->middleware(['org.role:editor', 'throttle:15,1']);

                Route::get('/citations', [LocalSeoController::class, 'listCitations']);
                Route::post('/citations', [LocalSeoController::class, 'storeCitation'])->middleware('org.role:editor');
                Route::patch('/citations/{citation}', [LocalSeoController::class, 'updateCitation'])->middleware('org.role:editor');
                Route::delete('/citations/{citation}', [LocalSeoController::class, 'destroyCitation'])->middleware('org.role:editor');

                Route::get('/reviews', [LocalSeoController::class, 'listReviews']);
                Route::post('/reviews', [LocalSeoController::class, 'storeReview'])->middleware('org.role:editor');
                Route::post('/reviews/{review}/ai-reply', [LocalSeoController::class, 'generateReviewReply'])->middleware(['org.role:editor', 'throttle:20,1']);
                Route::patch('/reviews/{review}', [LocalSeoController::class, 'updateReview'])->middleware('org.role:editor');
                Route::delete('/reviews/{review}', [LocalSeoController::class, 'destroyReview'])->middleware('org.role:editor');

                Route::get('/landing-pages', [LocalSeoController::class, 'listLandingPages']);
                Route::post('/landing-pages/generate', [LocalSeoController::class, 'generateLandingPages'])->middleware('org.role:editor');
                Route::post('/landing-pages/{landingPage}/send-content-studio', [LocalSeoController::class, 'sendLandingPageToStudio'])->middleware('org.role:editor');
            });

            // Phase 11: Advanced Technical SEO & On-Page SEO Optimizer Suite
            Route::prefix('/websites/{website}/tech-onpage')->group(function () {
                Route::get('/overview', [TechnicalOnPageSeoController::class, 'overview']);

                Route::get('/cwv', [TechnicalOnPageSeoController::class, 'listCwvAudits']);
                Route::post('/cwv/run', [TechnicalOnPageSeoController::class, 'runCwvAudit'])->middleware(['org.role:editor', 'throttle:15,1']);
                Route::post('/cwv/{audit}/push-action-plan', [TechnicalOnPageSeoController::class, 'pushCwvToActionPlan'])->middleware('org.role:editor');

                Route::get('/onpage', [TechnicalOnPageSeoController::class, 'listOnPageAudits']);
                Route::post('/onpage/analyze', [TechnicalOnPageSeoController::class, 'runOnPageAudit'])->middleware(['org.role:editor', 'throttle:15,1']);
                Route::post('/onpage/{audit}/push-action-plan', [TechnicalOnPageSeoController::class, 'pushOnPageToActionPlan'])->middleware('org.role:editor');
                Route::post('/onpage/{audit}/send-content-studio', [TechnicalOnPageSeoController::class, 'sendOnPageToContentStudio'])->middleware('org.role:editor');

                Route::get('/internal-links', [TechnicalOnPageSeoController::class, 'listInternalLinks']);
                Route::post('/internal-links/scan', [TechnicalOnPageSeoController::class, 'scanInternalLinks'])->middleware('org.role:editor');
                Route::patch('/internal-links/{suggestion}', [TechnicalOnPageSeoController::class, 'updateInternalLinkStatus'])->middleware('org.role:editor');
                Route::post('/internal-links/{suggestion}/push-action-plan', [TechnicalOnPageSeoController::class, 'pushInternalLinkToActionPlan'])->middleware('org.role:editor');
                Route::post('/internal-links/push-all-action-plan', [TechnicalOnPageSeoController::class, 'pushAllInternalLinksToActionPlan'])->middleware('org.role:editor');

                Route::get('/schemas', [TechnicalOnPageSeoController::class, 'listSchemas']);
                Route::post('/schemas/generate', [TechnicalOnPageSeoController::class, 'generateSchema'])->middleware('org.role:editor');
                Route::delete('/schemas/{template}', [TechnicalOnPageSeoController::class, 'destroySchema'])->middleware('org.role:editor');
                Route::post('/schemas/validate-url', [TechnicalOnPageSeoController::class, 'validateLiveSchemaUrl'])->middleware(['org.role:editor', 'throttle:20,1']);

                Route::post('/robots-sitemap/inspect', [TechnicalOnPageSeoController::class, 'inspectRobotsSitemap'])->middleware(['org.role:editor', 'throttle:20,1']);
            });

            // Phase 12: Dedicated Website Speed Lab & Complete Speed Optimization System
            Route::prefix('/websites/{website}/speed')->group(function () {
                Route::get('/overview', [SpeedOptimizerController::class, 'overview']);
                Route::get('/runs', [SpeedOptimizerController::class, 'listRuns']);
                Route::get('/runs/{run}', [SpeedOptimizerController::class, 'showRun']);
                Route::post('/test', [SpeedOptimizerController::class, 'runTest'])->middleware(['org.role:editor', 'throttle:15,1']);
                Route::patch('/tasks/{task}', [SpeedOptimizerController::class, 'updateTaskStatus'])->middleware('org.role:editor');
                Route::post('/tasks/{task}/push-action-plan', [SpeedOptimizerController::class, 'pushTaskToActionPlan'])->middleware('org.role:editor');
                Route::post('/runs/{run}/push-all-action-plan', [SpeedOptimizerController::class, 'pushAllRunTasksToActionPlan'])->middleware('org.role:editor');
                Route::get('/runs/{run}/export-csv', [SpeedOptimizerController::class, 'exportCsv']);

                Route::get('/auto-optimize/status', [SpeedOptimizerController::class, 'autoOptimizeStatus']);
                Route::post('/auto-optimize/cloudflare', [SpeedOptimizerController::class, 'connectCloudflare'])->middleware('org.role:editor');
                Route::delete('/auto-optimize/cloudflare', [SpeedOptimizerController::class, 'disconnectCloudflare'])->middleware('org.role:editor');
                Route::post('/auto-optimize/execute', [SpeedOptimizerController::class, 'executeAutoOptimize'])->middleware(['org.role:editor', 'throttle:15,1']);
                Route::post('/auto-optimize/executions/{execution}/rollback', [SpeedOptimizerController::class, 'rollbackExecution'])->middleware('org.role:editor');
            });

            // Phase 5: CMS Integrations and Safe SEO Execution
            Route::get('/websites/{website}/cms/capabilities', [CmsExecutionController::class, 'capabilities']);
            Route::get('/websites/{website}/cms/change-requests', [CmsExecutionController::class, 'index']);
            Route::post('/websites/{website}/cms/change-requests/stage', [CmsExecutionController::class, 'stage']);
            Route::post('/websites/{website}/cms/change-requests/{changeRequest}/approve', [CmsExecutionController::class, 'approve'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/cms/change-requests/{changeRequest}/reject', [CmsExecutionController::class, 'reject'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/cms/change-requests/{changeRequest}/execute', [CmsExecutionController::class, 'execute'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/cms/change-requests/{changeRequest}/rollback', [CmsExecutionController::class, 'rollback'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/cms/snapshots', [CmsExecutionController::class, 'snapshots']);

            // Phase 6: SEO Autopilot & Workflow Automation
            Route::get('/websites/{website}/automation/rules', [WorkflowAutomationController::class, 'indexRules']);
            Route::post('/websites/{website}/automation/rules', [WorkflowAutomationController::class, 'storeRule'])
                ->middleware('org.role:seo_manager');
            Route::patch('/websites/{website}/automation/rules/{rule}/status', [WorkflowAutomationController::class, 'updateRuleStatus'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/automation/rules/{rule}/trigger', [WorkflowAutomationController::class, 'triggerRule'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/automation/runs', [WorkflowAutomationController::class, 'indexRuns']);
            Route::get('/websites/{website}/automation/runs/{run}', [WorkflowAutomationController::class, 'showRun']);
            Route::post('/websites/{website}/automation/runs/{run}/cancel', [WorkflowAutomationController::class, 'cancelRun'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/automation/approvals', [WorkflowAutomationController::class, 'indexApprovals']);
            Route::post('/websites/{website}/automation/approvals/{approval}/approve', [WorkflowAutomationController::class, 'approveAction'])
                ->middleware('org.role:seo_manager');
            Route::post('/websites/{website}/automation/approvals/{approval}/reject', [WorkflowAutomationController::class, 'rejectAction'])
                ->middleware('org.role:seo_manager');

            // Phase 7: Subscriptions & Billing
            Route::get('/billing/plans', [BillingController::class, 'indexPlans']);
            Route::get('/billing/usage', [BillingController::class, 'getUsage']);
            Route::post('/billing/checkout-session', [BillingController::class, 'createCheckoutSession'])
                ->middleware('org.role:admin');
            Route::post('/billing/portal-session', [BillingController::class, 'createPortalSession'])
                ->middleware('org.role:admin');
            Route::post('/billing/cancel', [BillingController::class, 'cancelSubscription'])
                ->middleware('org.role:owner');
            Route::post('/billing/resume', [BillingController::class, 'resumeSubscription'])
                ->middleware('org.role:admin');
            Route::post('/billing/admin-override', [BillingController::class, 'adminOverride'])
                ->middleware('org.role:owner');

            // Manual bKash Payment Upgrade Flow
            Route::get('/billing/payment-config', [BillingController::class, 'paymentConfig']);
            Route::get('/billing/payment-requests', [BillingController::class, 'listPaymentRequests']);
            Route::post('/billing/payment-requests', [BillingController::class, 'submitPaymentRequest']);

            // Phase 7: Client Workspaces & Permissions
            Route::get('/clients/workspaces', [ClientManagementController::class, 'indexWorkspaces']);
            Route::post('/clients/workspaces', [ClientManagementController::class, 'storeWorkspace'])
                ->middleware('org.role:admin');
            Route::post('/clients/workspaces/{workspace}/websites', [ClientManagementController::class, 'assignWebsites'])
                ->middleware('org.role:admin');
            Route::get('/clients/approvals', [ClientManagementController::class, 'listApprovalRequests']);
            Route::post('/websites/{website}/client-approvals', [ClientManagementController::class, 'createApprovalRequest'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/permissions', [ClientManagementController::class, 'getWebsitePermissions']);
            Route::post('/websites/{website}/permissions', [ClientManagementController::class, 'updateWebsitePermissions'])
                ->middleware('org.role:admin');

            // Phase 7: White-Label Reports & Agency Branding
            Route::get('/white-label/branding', [WhiteLabelReportController::class, 'getBranding']);
            Route::put('/white-label/branding', [WhiteLabelReportController::class, 'updateBranding'])
                ->middleware('org.role:seo_manager');
            Route::get('/websites/{website}/reports/white-label', [WhiteLabelReportController::class, 'getReport']);

            // Comprehensive Platform Reporting & PDF/CSV Exports (All Modules)
            Route::get('/websites/{website}/reports/bundle', [ReportController::class, 'bundle']);
            Route::get('/websites/{website}/reports/export/csv', [ReportController::class, 'exportCsv']);

            // Phase 7: Organization & Account Deletion Workflow
            Route::post('/organizations/current/delete', [OrganizationController::class, 'destroyOrganization'])
                ->middleware('org.role:owner');

            // Phase 8: Competitor Analysis Module
            Route::prefix('/websites/{website}/competitors')->group(function () {
                Route::get('/providers', [CompetitorAnalysisController::class, 'providers']);
                Route::get('/overview', [CompetitorAnalysisController::class, 'overview']);
                Route::get('/', [CompetitorAnalysisController::class, 'index']);
                Route::post('/', [CompetitorAnalysisController::class, 'store'])->middleware('org.role:editor');
                Route::patch('/{competitor}', [CompetitorAnalysisController::class, 'update'])->middleware('org.role:editor');
                Route::delete('/{competitor}', [CompetitorAnalysisController::class, 'destroy'])->middleware('org.role:editor');

                Route::get('/discoveries', [CompetitorAnalysisController::class, 'listDiscoveries']);
                Route::post('/discover', [CompetitorAnalysisController::class, 'discover'])->middleware(['org.role:seo_manager', 'throttle:30,1']);
                Route::post('/discoveries/{run}/confirm', [CompetitorAnalysisController::class, 'confirmDiscovery'])->middleware('org.role:editor');
                Route::post('/compare-direct', [CompetitorAnalysisController::class, 'compareDirect'])->middleware('org.role:editor');

                Route::post('/analyze', [CompetitorAnalysisController::class, 'launchAnalysis'])->middleware(['org.role:seo_manager', 'throttle:20,1']);
                Route::get('/jobs', [CompetitorAnalysisController::class, 'listJobs']);
                Route::get('/comparison', [CompetitorAnalysisController::class, 'comparison']);
                Route::get('/{competitor}/deep-dive', [CompetitorAnalysisController::class, 'deepDive']);
                Route::post('/{competitor}/deep-dive/save-action', [CompetitorAnalysisController::class, 'saveDeepDiveAction'])->middleware('org.role:editor');

                Route::get('/keyword-gap', [CompetitorAnalysisController::class, 'keywordGap']);
                Route::post('/keyword-gap/{keyword}/save-action', [CompetitorAnalysisController::class, 'saveKeywordToActionPlan'])->middleware('org.role:editor');

                Route::get('/content-gap', [CompetitorAnalysisController::class, 'contentGap']);
                Route::post('/content-gap/analyze', [CompetitorAnalysisController::class, 'analyzeContentGap'])->middleware('org.role:seo_manager');
                Route::post('/content-gap/{gap}/send-to-studio', [CompetitorAnalysisController::class, 'sendContentGapToStudio'])->middleware('org.role:editor');

                Route::get('/backlink-gap', [CompetitorAnalysisController::class, 'backlinkGap']);

                Route::get('/serp/snapshots', [CompetitorAnalysisController::class, 'listSerpSnapshots']);
                Route::post('/serp/analyze', [CompetitorAnalysisController::class, 'analyzeSerp'])->middleware(['org.role:seo_manager', 'throttle:30,1']);
                Route::patch('/serp/snapshots/{snapshot}/monitor', [CompetitorAnalysisController::class, 'toggleSerpMonitor'])->middleware('org.role:editor');

                Route::get('/strategy', [CompetitorAnalysisController::class, 'listStrategyReports']);
                Route::post('/strategy/generate', [CompetitorAnalysisController::class, 'generateStrategy'])->middleware('org.role:seo_manager');
                Route::post('/strategy/{report}/save-action', [CompetitorAnalysisController::class, 'saveStrategyAction'])->middleware('org.role:editor');

                Route::get('/monitoring', [CompetitorAnalysisController::class, 'monitoring']);
                Route::put('/monitoring', [CompetitorAnalysisController::class, 'updateMonitoring'])->middleware('org.role:seo_manager');
                Route::post('/monitoring/run', [CompetitorAnalysisController::class, 'runMonitoring'])->middleware(['org.role:seo_manager', 'throttle:20,1']);
            });

            // Audit Trail
            Route::get('/audit-logs', [AuditLogController::class, 'index']);
        });
    });
});
