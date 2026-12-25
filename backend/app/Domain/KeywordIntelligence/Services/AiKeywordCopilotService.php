<?php

namespace App\Domain\KeywordIntelligence\Services;

use App\Domain\AI\AiManager;
use App\Domain\AI\SecurityPromptWrapper;
use App\Domain\Competitors\Support\CountryCatalog;
use App\Domain\Websites\WebsitePreviewService;
use App\Models\CompetitorKeyword;
use App\Models\CrawledPage;
use App\Models\KiCluster;
use App\Models\KiKeyword;
use App\Models\SearchPerformanceRecord;
use App\Models\Website;
use Illuminate\Support\Str;
use Throwable;

/**
 * Autonomous AI Keyword Copilot & Ranking Blueprint Engine.
 *
 * Uses live Gemini/OpenAI (with grounded deterministic fallback) + real workspace evidence
 * (crawled pages, homepage metadata, GSC queries, competitor gaps) to:
 *  1) Run 1-click full-niche or prompt-guided AI keyword discovery + real provider enrichment + auto-clustering.
 *  2) Generate a complete per-keyword AI Ranking & Content Blueprint (SEO title, meta, H2 outline,
 *     NLP semantic entities, PAA FAQs, internal linking targets, and funnel stage).
 *
 * Strict integrity contract: NEVER fabricates third-party search volume, KD, or CPC numbers.
 */
class AiKeywordCopilotService
{
    public const PRESETS = [
        'full_niche' => 'Discover the highest-leverage commercial, transactional, informational, and long-tail keywords across the website\'s entire niche.',
        'buyer_intent' => 'Focus strictly on bottom-of-funnel (BOFU) and middle-of-funnel (MOFU) buyer-intent keywords with high conversion potential (pricing, cost, hire, best, service, agency, near me, book, buy).',
        'quick_wins' => 'Find low-competition long-tail and striking-distance keywords (3-6 words) where this website can realistically break into Google Top 5 quickly.',
        'questions_paa' => 'Generate high-value "People Also Ask" (how, what, why, cost, vs, should I, guide) question keywords ideal for SEO blog posts and Featured Snippets.',
        'local_city' => 'Discover geo-targeted local service and city-specific commercial keywords tailored to the website\'s target country and local audience.',
        'comparison_vs' => 'Find high-converting comparison, alternative, review, and "best X for Y" keywords targeting users actively comparing providers.',
    ];

    public function __construct(
        private KeywordDiscoveryService $discoveryService,
        private KeywordClusteringService $clusteringService,
        private WebsitePreviewService $previewService
    ) {
    }

    /**
     * 1-Click Autonomous AI Keyword Research:
     * Reads website context -> AI expands high-intent localized keywords -> merges & persists with
     * real Autocomplete / GSC / Serper / Competitor / DataForSEO enrichment -> optional auto-clustering.
     */
    public function autoResearch(Website $website, array $input = [], ?int $userId = null): array
    {
        $preset = (string) ($input['preset'] ?? 'full_niche');
        if (!isset(self::PRESETS[$preset])) {
            $preset = 'full_niche';
        }

        $userPromptInput = trim((string) ($input['prompt'] ?? ''));
        $country = CountryCatalog::normalizeCodes(
            [$input['country'] ?? ($website->target_country ?: 'US')],
            $website->target_country ?: 'US',
            1
        )[0];
        $language = strtolower(trim((string) ($input['language'] ?? ($website->preferred_language ?: 'en')))) ?: 'en';
        $autoCluster = array_key_exists('auto_cluster', $input) ? (bool) $input['auto_cluster'] : true;
        $skipExternalHttp = (bool) ($input['skip_external_http'] ?? false);

        // 1. Gather grounded workspace context
        $context = $this->gatherWebsiteContext($website, $skipExternalHttp);

        // 2. Ask AI (Gemini/OpenAI with grounded fallback) for niche summary, seed pillars & targeted keywords
        $ai = new AiManager(null, $website->organization, $website, $userId);
        $aiEngine = $ai->isDeterministicFallback() ? 'studio_grounded' : 'live_llm';

        $systemPrompt = <<<SYS
You are an elite Senior SEO & AI Keyword Research Strategist for Web SEO AI.
Your job is to analyze the target website's real niche, pages, search queries, country, and user goal, and output a laser-targeted keyword research dataset.
STRICT RULES:
1. NEVER invent search volume, keyword difficulty, or CPC numbers.
2. Every keyword must be realistic, natural, search-engine-ready (2-6 words), and directly relevant to this specific business and target country ({$country}).
3. Include a balanced mix aligned with the requested strategy preset, avoiding generic filler terms.
4. For every keyword, provide: exact search_intent (transactional|commercial|informational|navigational), funnel_stage (BOFU|MOFU|TOFU), recommended page_type, a concise 1-sentence ai_rationale explaining why it drives traffic/leads, and a ready-to-use SEO title (<= 60 chars).
SYS;

        $goalText = $userPromptInput !== ''
            ? "User Custom Research Prompt: {$userPromptInput}\nStrategy Preset Guidance: " . self::PRESETS[$preset]
            : "Strategy Preset: {$preset} — " . self::PRESETS[$preset];

        $userPrompt = "Run autonomous AI Keyword Research for {$website->name} ({$website->domain}) targeting country={$country}, language={$language}.\n"
            . "{$goalText}\n"
            . "Return 18-24 high-value, non-duplicate keywords.\n"
            . SecurityPromptWrapper::wrapUntrusted(json_encode($context), 'website_keyword_context');

        $schema = [
            'type' => 'object',
            'properties' => [
                'niche_summary' => ['type' => 'string'],
                'seed_topics' => ['type' => 'array', 'items' => ['type' => 'string']],
                'keywords' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'keyword' => ['type' => 'string'],
                            'search_intent' => ['type' => 'string'],
                            'funnel_stage' => ['type' => 'string'],
                            'page_type' => ['type' => 'string'],
                            'ai_rationale' => ['type' => 'string'],
                            'suggested_title' => ['type' => 'string'],
                        ],
                        'required' => ['keyword', 'search_intent', 'funnel_stage', 'page_type', 'ai_rationale', 'suggested_title'],
                    ],
                ],
            ],
            'required' => ['niche_summary', 'seed_topics', 'keywords'],
        ];

        $aiRaw = $ai->generateStructured($systemPrompt, $userPrompt, $schema, 'ai_keyword_copilot');
        $grounded = $this->ensureGroundedAiExpansion($aiRaw, $website, $context, $preset, $userPromptInput, $country);

        // Index AI metadata by normalized keyword so we attach rich AI annotations to persisted keywords
        $aiMetaByNorm = [];
        $aiKeywordList = [];
        foreach ($grounded['keywords'] as $item) {
            $kw = trim((string) ($item['keyword'] ?? ''));
            if ($kw === '' || mb_strlen($kw) < 3) {
                continue;
            }
            $norm = strtolower(trim((string) preg_replace('/\s+/', ' ', $kw)));
            if ($norm === '' || isset($aiMetaByNorm[$norm])) {
                continue;
            }
            $aiMetaByNorm[$norm] = [
                'keyword' => $kw,
                'search_intent' => $this->normalizeIntent((string) ($item['search_intent'] ?? 'informational')),
                'funnel_stage' => $this->normalizeFunnel((string) ($item['funnel_stage'] ?? ''), (string) ($item['search_intent'] ?? 'informational')),
                'page_type' => trim((string) ($item['page_type'] ?? 'SEO Guide')),
                'ai_rationale' => trim((string) ($item['ai_rationale'] ?? '')),
                'suggested_title' => trim((string) ($item['suggested_title'] ?? ucwords($kw))),
            ];
            $aiKeywordList[] = $kw;
        }

        // 3. Persist + enrich through our real multi-source KeywordDiscoveryService
        $seeds = array_slice(array_values(array_filter($grounded['seed_topics'])), 0, 3);
        if (empty($seeds) && !empty($aiKeywordList)) {
            $seeds = array_slice($aiKeywordList, 0, 2);
        }

        $discoveryResult = $this->discoveryService->discover($website, [
            'seed_type' => 'keyword_list',
            'seed_keywords' => $seeds,
            'keyword_list' => implode("\n", $aiKeywordList),
            'country' => $country,
            'language' => $language,
            'sources' => [
                'suggestions',
                'long_tail',
                'questions',
                'autocomplete',
                'search_related',
                'gsc_queries',
                'competitor_keywords',
                'keyword_gap',
            ],
            'skip_external_http' => $skipExternalHttp,
        ], $userId);

        // 4. Enrich persisted KiKeyword rows with AI rationale & clean intent (preserving verified provider metrics!)
        $persistedKeywords = $discoveryResult['keywords'] ?? collect();
        if (is_array($persistedKeywords)) {
            $persistedKeywords = collect($persistedKeywords);
        }

        $topPicks = [];
        $funnelCounts = ['BOFU' => 0, 'MOFU' => 0, 'TOFU' => 0];

        foreach ($persistedKeywords as $kwModel) {
            $norm = $kwModel->normalized_keyword;
            $meta = $aiMetaByNorm[$norm] ?? null;

            if ($meta) {
                $updates = [];
                if ($kwModel->intent_source !== 'provider') {
                    $updates['search_intent'] = $meta['search_intent'];
                    $updates['intent_source'] = 'ai';
                }
                if ($meta['ai_rationale'] !== '' && (!$kwModel->opportunity_reason || str_starts_with($kwModel->opportunity_reason, 'Calculated from'))) {
                    $updates['opportunity_reason'] = $meta['ai_rationale'];
                }
                if (!empty($updates)) {
                    $kwModel->update($updates);
                    $kwModel->refresh();
                }
            }

            $funnel = $meta['funnel_stage'] ?? $this->normalizeFunnel('', (string) $kwModel->search_intent);
            $funnelCounts[$funnel] = ($funnelCounts[$funnel] ?? 0) + 1;

            if (count($topPicks) < 30) {
                $topPicks[] = [
                    'id' => $kwModel->id,
                    'keyword' => $kwModel->keyword,
                    'search_intent' => $kwModel->search_intent ?: 'informational',
                    'funnel_stage' => $funnel,
                    'page_type' => $meta['page_type'] ?? $this->inferPageType($kwModel->keyword, (string) $kwModel->search_intent),
                    'ai_rationale' => $meta['ai_rationale'] ?: ($kwModel->opportunity_reason ?: 'High relevance to website niche and target audience.'),
                    'suggested_title' => $meta['suggested_title'] ?? $this->buildSeoTitle($kwModel->keyword, $website->name, (string) $kwModel->search_intent),
                    'opportunity_score' => (float) $kwModel->opportunity_score,
                    'opportunity_category' => $kwModel->opportunity_category,
                    'search_volume' => $kwModel->search_volume,
                    'keyword_difficulty' => $kwModel->keyword_difficulty,
                    'current_position' => $kwModel->current_position,
                    'gsc_impressions' => $kwModel->gsc_impressions,
                    'word_count' => $kwModel->word_count,
                    'is_long_tail' => (bool) $kwModel->is_long_tail,
                    'question_category' => $kwModel->question_category,
                    'is_saved' => (bool) $kwModel->is_saved,
                    'data_source' => $meta ? 'ai_copilot+' . $kwModel->data_source : $kwModel->data_source,
                ];
            }
        }

        // 5. Optional 1-click Auto-Clustering into Topic Silos
        $clustersCreated = 0;
        if ($autoCluster && $persistedKeywords->count() >= 3) {
            try {
                $clusterRes = $this->clusteringService->generateClusters($website, 'semantic', [], true);
                $clustersCreated = (int) ($clusterRes['clusters_created'] ?? 0);
            } catch (Throwable) {
                $clustersCreated = 0;
            }
        }

        return [
            'ai_engine' => $aiEngine,
            'preset' => $preset,
            'country' => $country,
            'language' => $language,
            'niche_summary' => $grounded['niche_summary'],
            'seed_topics' => $grounded['seed_topics'],
            'discovered_count' => (int) ($discoveryResult['total_discovered'] ?? $persistedKeywords->count()),
            'new_keywords' => (int) ($discoveryResult['new_keywords'] ?? 0),
            'updated_keywords' => (int) ($discoveryResult['updated_keywords'] ?? 0),
            'clusters_created' => $clustersCreated,
            'providers_used' => array_values(array_unique(array_merge(['ai_copilot'], $discoveryResult['providers_used'] ?? []))),
            'funnel_breakdown' => $funnelCounts,
            'top_ai_picks' => $topPicks,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Generate a comprehensive AI Ranking & Content Blueprint for any individual researched keyword.
     */
    public function generateKeywordBlueprint(Website $website, KiKeyword $keyword, ?int $userId = null): array
    {
        $crawledPages = CrawledPage::where('website_id', $website->id)
            ->whereNotNull('page_title')
            ->limit(25)
            ->get(['url', 'page_title'])
            ->map(fn ($p) => ['url' => $p->url, 'title' => $p->page_title])
            ->toArray();

        $relatedKeywords = KiKeyword::where('website_id', $website->id)
            ->where('id', '!=', $keyword->id)
            ->orderByDesc('opportunity_score')
            ->limit(20)
            ->pluck('keyword')
            ->all();

        $evidence = [
            'website' => [
                'name' => $website->name,
                'domain' => $website->domain,
                'country' => $website->target_country ?: 'US',
                'language' => $website->preferred_language ?: 'en',
                'business_description' => $website->contextProfile?->business_description,
                'products_and_services' => $website->contextProfile?->products_and_services,
                'target_audience' => $website->contextProfile?->target_audience,
            ],
            'keyword' => [
                'text' => $keyword->keyword,
                'search_intent' => $keyword->search_intent,
                'opportunity_score' => $keyword->opportunity_score,
                'search_volume' => $keyword->search_volume,
                'keyword_difficulty' => $keyword->keyword_difficulty,
                'current_position' => $keyword->current_position,
                'gsc_impressions' => $keyword->gsc_impressions,
                'serp_features' => $keyword->serp_features ?? [],
                'serp_top_urls' => array_slice($keyword->serp_top_urls ?? [], 0, 5),
            ],
            'related_workspace_keywords' => $relatedKeywords,
            'existing_website_pages' => $crawledPages,
        ];

        $ai = new AiManager(null, $website->organization, $website, $userId);
        $aiEngine = $ai->isDeterministicFallback() ? 'studio_grounded' : 'live_llm';

        $systemPrompt = <<<SYS
You are a Principal SEO Content Architect & Ranking Strategist.
Create a practical, ready-to-execute AI Ranking & Content Blueprint for the target keyword on the given website.
Never invent fake search volume or traffic numbers. Tailor every section (Title, Meta, H2 outline, NLP entities, PAA FAQs, Internal Links) specifically to the website's brand and audience.
SYS;

        $userPrompt = "Build a complete AI Keyword Ranking & Content Blueprint for keyword \"{$keyword->keyword}\" on {$website->name} ({$website->domain}).\n"
            . SecurityPromptWrapper::wrapUntrusted(json_encode($evidence), 'keyword_blueprint_context');

        $schema = [
            'type' => 'object',
            'properties' => [
                'funnel_stage' => ['type' => 'string'],
                'conversion_potential' => ['type' => 'string'],
                'recommended_page_type' => ['type' => 'string'],
                'recommended_word_count' => ['type' => 'string'],
                'seo_title' => ['type' => 'string'],
                'meta_description' => ['type' => 'string'],
                'target_slug' => ['type' => 'string'],
                'ranking_strategy' => ['type' => 'string'],
                'h2_outline' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'heading' => ['type' => 'string'],
                            'key_points' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['heading', 'key_points'],
                    ],
                ],
                'semantic_entities' => ['type' => 'array', 'items' => ['type' => 'string']],
                'must_answer_questions' => ['type' => 'array', 'items' => ['type' => 'string']],
                'internal_link_suggestions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'url' => ['type' => 'string'],
                            'anchor' => ['type' => 'string'],
                            'reason' => ['type' => 'string'],
                        ],
                        'required' => ['url', 'anchor', 'reason'],
                    ],
                ],
            ],
            'required' => [
                'funnel_stage',
                'recommended_page_type',
                'seo_title',
                'meta_description',
                'h2_outline',
                'semantic_entities',
                'must_answer_questions',
            ],
        ];

        $aiRaw = $ai->generateStructured($systemPrompt, $userPrompt, $schema, 'ai_keyword_blueprint');
        $blueprint = $this->ensureGroundedBlueprint($aiRaw, $website, $keyword, $crawledPages, $relatedKeywords);

        return [
            'ai_engine' => $aiEngine,
            'keyword' => [
                'id' => $keyword->id,
                'keyword' => $keyword->keyword,
                'search_intent' => $keyword->search_intent,
                'opportunity_score' => (float) $keyword->opportunity_score,
                'search_volume' => $keyword->search_volume,
                'keyword_difficulty' => $keyword->keyword_difficulty,
                'current_position' => $keyword->current_position,
                'gsc_impressions' => $keyword->gsc_impressions,
                'serp_features' => $keyword->serp_features ?? [],
            ],
            'blueprint' => $blueprint,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function gatherWebsiteContext(Website $website, bool $skipExternalHttp): array
    {
        $profile = $website->contextProfile;

        $crawledPages = CrawledPage::where('website_id', $website->id)
            ->whereNotNull('page_title')
            ->limit(20)
            ->get(['url', 'page_title', 'meta_description'])
            ->map(fn ($p) => [
                'url' => $p->url,
                'title' => $p->page_title,
                'description' => mb_substr((string) ($p->meta_description ?? ''), 0, 140),
            ])
            ->toArray();

        $homepageMeta = null;
        if (empty($crawledPages) && !$skipExternalHttp) {
            try {
                $preview = $this->previewService->inspect($website->target_url ?: "https://{$website->domain}", false);
                $homepageMeta = [
                    'title' => $preview['title'] ?? null,
                    'description' => $preview['description'] ?? null,
                    'platform' => $preview['platform'] ?? null,
                ];
            } catch (Throwable) {
                $homepageMeta = null;
            }
        }

        $gscQueries = SearchPerformanceRecord::where('website_id', $website->id)
            ->whereDate('date', '>=', now()->subDays(90)->toDateString())
            ->whereNotNull('query')
            ->where('query', '!=', '')
            ->select('query')
            ->selectRaw('SUM(clicks) as clicks, SUM(impressions) as impressions')
            ->groupBy('query')
            ->orderByDesc('impressions')
            ->limit(15)
            ->get()
            ->map(fn ($r) => [
                'query' => $r->query,
                'clicks' => (int) $r->clicks,
                'impressions' => (int) $r->impressions,
            ])
            ->toArray();

        $competitorGaps = CompetitorKeyword::where('website_id', $website->id)
            ->whereNull('target_position')
            ->orderByDesc('search_volume')
            ->limit(15)
            ->pluck('keyword')
            ->all();

        return [
            'name' => $website->name,
            'domain' => $website->domain,
            'country' => $website->target_country ?: 'US',
            'language' => $website->preferred_language ?: 'en',
            'business_description' => $profile?->business_description,
            'products_and_services' => $profile?->products_and_services,
            'target_audience' => $profile?->target_audience,
            'core_topics' => $profile?->core_topics ?? [],
            'homepage_meta' => $homepageMeta,
            'crawled_pages' => $crawledPages,
            'gsc_top_queries' => $gscQueries,
            'competitor_gaps' => $competitorGaps,
        ];
    }

    private function ensureGroundedAiExpansion(
        array $aiRaw,
        Website $website,
        array $context,
        string $preset,
        string $userPromptInput,
        string $country
    ): array {
        if (!empty($aiRaw['keywords']) && is_array($aiRaw['keywords']) && count($aiRaw['keywords']) >= 5) {
            return [
                'niche_summary' => trim((string) ($aiRaw['niche_summary'] ?? "AI keyword research for {$website->name} ({$website->domain}).")),
                'seed_topics' => is_array($aiRaw['seed_topics'] ?? null) ? $aiRaw['seed_topics'] : [$website->name],
                'keywords' => $aiRaw['keywords'],
            ];
        }

        // Grounded intelligent studio expansion using real website identity, crawled titles, GSC & user prompt
        $coreTopic = $this->extractPrimaryTopic($website, $context, $userPromptInput);
        $geoSuffix = $this->countryGeoModifier($country);
        $brandName = $website->name;

        $templatesByPreset = [
            'buyer_intent' => [
                ["best {$coreTopic}" . ($geoSuffix ? " {$geoSuffix}" : ''), 'commercial', 'MOFU', 'Comparison Guide', "Captures high-intent buyers actively comparing top {$coreTopic} options."],
                ["{$coreTopic} pricing" . ($geoSuffix ? " {$geoSuffix}" : ''), 'transactional', 'BOFU', 'Pricing / Service Page', "Targets ready-to-buy visitors evaluating {$coreTopic} packages and cost."],
                ["{$coreTopic} service" . ($geoSuffix ? " {$geoSuffix}" : ''), 'transactional', 'BOFU', 'Landing Page', "Direct service demand with strong lead-generation intent for {$brandName}."],
                ["trusted {$coreTopic} provider", 'commercial', 'MOFU', 'Landing Page', "Addresses trust and verification concerns before purchase."],
                ["hire {$coreTopic}" . ($geoSuffix ? " {$geoSuffix}" : ''), 'transactional', 'BOFU', 'Service Page', "High conversion action query ready for immediate booking."],
                ["affordable {$coreTopic} packages", 'transactional', 'BOFU', 'Pricing Page', "Captures budget-conscious buyers looking for transparent plans."],
                ["24/7 {$coreTopic} support", 'transactional', 'BOFU', 'Service Page', "Targets urgent commercial buyers who need immediate availability."],
                ["top rated {$coreTopic} agency", 'commercial', 'MOFU', 'Comparison Guide', "Positions {$brandName} alongside top-reviewed competitors."],
            ],
            'questions_paa' => [
                ["how much does {$coreTopic} cost", 'commercial', 'MOFU', 'Pricing & FAQ Guide', "Answers the #1 pre-purchase pricing question for Featured Snippets."],
                ["how to choose the best {$coreTopic}", 'informational', 'MOFU', 'Buyer Checklist Blog', "Educates prospects and naturally positions {$brandName} as the standard."],
                ["what is included in {$coreTopic}", 'informational', 'TOFU', 'Service Breakdown Blog', "Clarifies deliverables and reduces friction for first-time visitors."],
                ["why do you need {$coreTopic}", 'informational', 'TOFU', 'Educational Blog', "Builds top-of-funnel organic authority and captures early researchers."],
                ["is {$coreTopic} worth it", 'commercial', 'MOFU', 'ROI Guide', "Overcomes buyer objections with transparent pros, cons, and outcomes."],
                ["how to get started with {$coreTopic}", 'informational', 'TOFU', 'Step-by-Step Guide', "Actionable onboarding guide that funnels readers to your signup/contact CTA."],
                ["what are the benefits of {$coreTopic}", 'informational', 'TOFU', 'Educational Guide', "High-shareability pillar topic for internal linking to commercial pages."],
                ["when should you hire {$coreTopic}", 'informational', 'MOFU', 'Decision Guide', "Captures users at the exact moment they realize they need professional help."],
            ],
            'local_city' => [
                ["{$coreTopic} near me", 'transactional', 'BOFU', 'Local Landing Page', "Captures high-urgency local mobile searchers ready to call or book."],
                ["best {$coreTopic}" . ($geoSuffix ? " {$geoSuffix}" : ' near me'), 'commercial', 'BOFU', 'Local Service Page', "Dominates local pack and organic service rankings in {$country}."],
                ["{$coreTopic} cost" . ($geoSuffix ? " {$geoSuffix}" : ''), 'commercial', 'MOFU', 'Local Pricing Guide', "Attracts local buyers comparing regional pricing and packages."],
                ["verified {$coreTopic}" . ($geoSuffix ? " {$geoSuffix}" : ''), 'transactional', 'BOFU', 'Trust Landing Page', "Differentiates {$brandName} with trust and safety signals."],
                ["top {$coreTopic} company" . ($geoSuffix ? " {$geoSuffix}" : ''), 'commercial', 'MOFU', 'Brand Authority Page', "Captures local brand-comparison searches."],
                ["book {$coreTopic} online" . ($geoSuffix ? " {$geoSuffix}" : ''), 'transactional', 'BOFU', 'Booking Page', "Direct conversion query for online scheduling."],
            ],
            'comparison_vs' => [
                ["best {$coreTopic} alternatives", 'commercial', 'MOFU', 'Comparison Page', "Captures dissatisfied competitor users ready to switch."],
                ["{$coreTopic} comparison guide", 'commercial', 'MOFU', 'Comparison Guide', "Structured feature-by-feature table that wins commercial searchers."],
                ["{$coreTopic} reviews and ratings", 'commercial', 'MOFU', 'Social Proof Page', "Targets buyers validating reputation before committing."],
                ["in-house vs professional {$coreTopic}", 'commercial', 'MOFU', 'Comparison Blog', "Converts DIY researchers into managed-service clients."],
                ["free vs paid {$coreTopic}", 'commercial', 'MOFU', 'Comparison Guide', "Explains ROI of upgrading to professional solutions."],
                ["top 10 {$coreTopic} options", 'commercial', 'MOFU', 'Listicle Guide', "High-CTR editorial format for mid-funnel discovery."],
            ],
            'quick_wins' => [
                ["{$coreTopic} checklist for beginners", 'informational', 'TOFU', 'Long-Tail Blog', "Low-difficulty 4-5 word query ideal for rapid Page-1 ranking."],
                ["how to evaluate {$coreTopic} quality", 'informational', 'MOFU', 'Long-Tail Guide', "Specific buyer criteria query with low SERP competition."],
                ["common {$coreTopic} mistakes to avoid", 'informational', 'TOFU', 'Long-Tail Blog', "High-engagement educational post with strong internal linking value."],
                ["step by step {$coreTopic} guide", 'informational', 'TOFU', 'Pillar Tutorial', "Evergreen long-tail traffic builder aligned with your core offering."],
                ["best {$coreTopic} for small teams", 'commercial', 'MOFU', 'Segment Landing Page', "Niche segment modifier reduces competition while preserving buyer intent."],
                ["complete {$coreTopic} pricing breakdown", 'commercial', 'MOFU', 'Pricing Guide', "Specific long-tail pricing query with strong conversion rate."],
            ],
        ];

        $pool = $templatesByPreset[$preset] ?? array_merge(
            array_slice($templatesByPreset['buyer_intent'], 0, 5),
            array_slice($templatesByPreset['questions_paa'], 0, 4),
            array_slice($templatesByPreset['quick_wins'], 0, 4),
            array_slice($templatesByPreset['comparison_vs'], 0, 3)
        );

        // Also blend in real GSC & competitor gap keywords from the workspace!
        $keywords = [];
        foreach (array_slice($context['competitor_gaps'] ?? [], 0, 4) as $gapKw) {
            $keywords[] = [
                'keyword' => $gapKw,
                'search_intent' => 'commercial',
                'funnel_stage' => 'MOFU',
                'page_type' => 'Dedicated Target Page',
                'ai_rationale' => 'Verified competitor keyword gap where your rivals rank and your domain can capture share.',
                'suggested_title' => $this->buildSeoTitle($gapKw, $brandName, 'commercial'),
            ];
        }

        foreach ($pool as [$kw, $intent, $funnel, $pageType, $rationale]) {
            $keywords[] = [
                'keyword' => trim(preg_replace('/\s+/', ' ', $kw)),
                'search_intent' => $intent,
                'funnel_stage' => $funnel,
                'page_type' => $pageType,
                'ai_rationale' => $rationale,
                'suggested_title' => $this->buildSeoTitle($kw, $brandName, $intent),
            ];
        }

        return [
            'niche_summary' => "AI analyzed {$brandName} ({$website->domain}) for the \"{$coreTopic}\" niche in {$country}, generating " . count($keywords) . " intent-mapped keywords prioritized across buyer (BOFU), evaluation (MOFU), and authority (TOFU) stages.",
            'seed_topics' => array_values(array_unique([$coreTopic, "{$coreTopic} services", "best {$coreTopic}"])),
            'keywords' => $keywords,
        ];
    }

    private function ensureGroundedBlueprint(
        array $aiRaw,
        Website $website,
        KiKeyword $keyword,
        array $crawledPages,
        array $relatedKeywords
    ): array {
        $kwText = $keyword->keyword;
        $intent = (string) ($keyword->search_intent ?: 'informational');
        $funnel = $this->normalizeFunnel((string) ($aiRaw['funnel_stage'] ?? ''), $intent);

        if (!empty($aiRaw['seo_title']) && !empty($aiRaw['h2_outline']) && !empty($aiRaw['semantic_entities'])) {
            $aiRaw['funnel_stage'] = $funnel;
            $aiRaw['target_slug'] = $aiRaw['target_slug'] ?? ('/' . Str::slug($kwText));
            $aiRaw['conversion_potential'] = $aiRaw['conversion_potential'] ?? ($funnel === 'BOFU' ? 'High' : ($funnel === 'MOFU' ? 'Medium-High' : 'Awareness'));
            $aiRaw['recommended_word_count'] = $aiRaw['recommended_word_count'] ?? ($intent === 'informational' ? '1,100–1,500 words' : '700–1,000 words');
            return $aiRaw;
        }

        $titleCase = ucwords($kwText);
        $pageType = $this->inferPageType($kwText, $intent);

        // Match real internal link candidates from website's crawled pages
        $internalLinks = [];
        $kwWords = array_filter(explode(' ', strtolower($kwText)), fn ($w) => strlen($w) >= 4);
        foreach ($crawledPages as $page) {
            $haystack = strtolower(($page['title'] ?? '') . ' ' . ($page['url'] ?? ''));
            foreach ($kwWords as $w) {
                if (str_contains($haystack, $w)) {
                    $internalLinks[] = [
                        'url' => $page['url'],
                        'anchor' => mb_substr($page['title'] ?: $titleCase, 0, 55),
                        'reason' => "Topically aligned existing page on {$website->domain} to strengthen internal link equity.",
                    ];
                    break;
                }
            }
            if (count($internalLinks) >= 3) {
                break;
            }
        }

        $entities = array_values(array_unique(array_merge(
            array_slice($relatedKeywords, 0, 6),
            [
                "{$kwText} checklist",
                "{$kwText} pricing",
                "{$kwText} benefits",
                "verified {$kwText}",
                $website->name,
            ]
        )));

        return [
            'funnel_stage' => $funnel,
            'conversion_potential' => $funnel === 'BOFU' ? 'High (Direct Leads / Sales)' : ($funnel === 'MOFU' ? 'Medium-High (Evaluation)' : 'Organic Authority & Discovery'),
            'recommended_page_type' => $pageType,
            'recommended_word_count' => $intent === 'informational' ? '1,000–1,400 words' : '650–950 words',
            'seo_title' => $this->buildSeoTitle($kwText, $website->name, $intent),
            'meta_description' => mb_substr("Looking for {$kwText}? Explore expert standards, pricing factors, quality checks, and trusted solutions from {$website->name}.", 0, 155),
            'target_slug' => '/' . Str::slug($kwText),
            'ranking_strategy' => $keyword->current_position !== null
                ? "Your site currently ranks around #{$keyword->current_position}. Refresh H1/title alignment, add structured FAQPage schema, and build 2–3 contextual internal links to break into Top 3."
                : "Create a dedicated {$pageType} targeting \"{$kwText}\" directly in the H1, first 100 words, and URL slug, supported by BlogPosting + FAQPage JSON-LD schema.",
            'h2_outline' => [
                [
                    'heading' => "What Makes the Best {$titleCase}?",
                    'key_points' => [
                        "Define core quality benchmarks and real-world expectations for {$kwText}.",
                        "Highlight how {$website->name} solves common buyer pain points.",
                    ],
                ],
                [
                    'heading' => "Key Factors & Pricing Guide for {$titleCase}",
                    'key_points' => [
                        'Break down transparent pricing variables and scope options.',
                        'Include a scannable comparison table for fast mobile reading.',
                    ],
                ],
                [
                    'heading' => "How to Choose & Get Started Step-by-Step",
                    'key_points' => [
                        'Provide a 4-step practical selection checklist.',
                        'Add a clear trust-backed call to action linking to your conversion page.',
                    ],
                ],
                [
                    'heading' => "Frequently Asked Questions About {$titleCase}",
                    'key_points' => [
                        'Answer 4–5 real user questions directly in 2–3 crisp sentences for Featured Snippets.',
                    ],
                ],
            ],
            'semantic_entities' => array_slice($entities, 0, 10),
            'must_answer_questions' => [
                "How much does {$kwText} typically cost?",
                "What should I check before choosing {$kwText}?",
                "How fast can I get started with {$kwText}?",
                "Why choose {$website->name} for {$kwText}?",
            ],
            'internal_link_suggestions' => $internalLinks,
        ];
    }

    private function extractPrimaryTopic(Website $website, array $context, string $userPromptInput): string
    {
        if ($userPromptInput !== '') {
            $cleaned = preg_replace('/\b(find|generate|suggest|give|me|for|my|website|keywords|keyword|best|high|intent|low|competition|seo|with|and|in|to)\b/i', '', $userPromptInput);
            $cleaned = trim(preg_replace('/\s+/', ' ', (string) $cleaned));
            if (mb_strlen($cleaned) >= 3 && mb_strlen($cleaned) <= 60) {
                return strtolower($cleaned);
            }
        }

        if (!empty($context['core_topics']) && is_array($context['core_topics'])) {
            $first = trim((string) ($context['core_topics'][0] ?? ''));
            if ($first !== '') {
                return strtolower($first);
            }
        }

        if (!empty($context['gsc_top_queries'][0]['query'])) {
            return strtolower(trim((string) $context['gsc_top_queries'][0]['query']));
        }

        $homeTitle = trim((string) ($context['homepage_meta']['title'] ?? $context['crawled_pages'][0]['title'] ?? ''));
        if ($homeTitle !== '') {
            $part = trim(explode('|', explode('—', explode(' - ', $homeTitle)[0])[0])[0]);
            if (mb_strlen($part) >= 4 && mb_strlen($part) <= 50) {
                return strtolower($part);
            }
        }

        $domainCore = trim(str_replace(['www.', '.com', '.org', '.net', '.io', '.ai', '.bd', '-', '_'], ' ', strtolower($website->domain)));
        return $domainCore !== '' ? $domainCore : strtolower($website->name);
    }

    private function countryGeoModifier(string $country): string
    {
        return match (strtoupper($country)) {
            'BD' => 'in bangladesh',
            'IN' => 'in india',
            'GB', 'UK' => 'uk',
            'CA' => 'canada',
            'AU' => 'australia',
            'AE' => 'dubai',
            default => '',
        };
    }

    private function normalizeIntent(string $raw): string
    {
        $v = strtolower(trim($raw));
        return in_array($v, ['transactional', 'commercial', 'informational', 'navigational'], true)
            ? $v
            : 'informational';
    }

    private function normalizeFunnel(string $raw, string $intent): string
    {
        $v = strtoupper(trim($raw));
        if (in_array($v, ['BOFU', 'MOFU', 'TOFU'], true)) {
            return $v;
        }
        return match ($intent) {
            'transactional' => 'BOFU',
            'commercial' => 'MOFU',
            default => 'TOFU',
        };
    }

    private function inferPageType(string $keyword, string $intent): string
    {
        $lower = strtolower($keyword);
        if (str_contains($lower, ' vs ') || str_contains($lower, 'alternative') || str_contains($lower, 'comparison')) {
            return 'Comparison Guide';
        }
        if (str_contains($lower, 'price') || str_contains($lower, 'cost') || str_contains($lower, 'package')) {
            return 'Pricing & Service Page';
        }
        if (preg_match('/^(how|what|why|when|where|which|can|should|is)\b/i', $lower)) {
            return 'SEO Blog & FAQ Guide';
        }
        return $intent === 'transactional' ? 'Commercial Landing Page' : ($intent === 'commercial' ? 'Buyer Guide' : 'In-Depth Blog Post');
    }

    private function buildSeoTitle(string $keyword, string $brandName, string $intent): string
    {
        $clean = ucwords(trim($keyword));
        $suffix = match ($intent) {
            'transactional' => " | {$brandName}",
            'commercial' => " — Complete Guide | {$brandName}",
            default => ": Practical Guide ({$brandName})",
        };
        $full = $clean . $suffix;
        return mb_strlen($full) <= 64 ? $full : mb_substr($clean, 0, 58);
    }
}
