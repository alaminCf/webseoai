<?php

namespace App\Domain\ContentStudio;

use App\Domain\AI\AiManager;
use App\Domain\AI\SecurityPromptWrapper;
use App\Domain\Competitors\Providers\SerperProvider;
use App\Models\ContentArticle;
use App\Models\ContentBrief;
use App\Models\CrawledPage;
use App\Models\Website;
use App\Models\WebsiteContextProfile;
use Illuminate\Support\Str;
use Throwable;

class ContentStrategist
{
    private const AI_CLICHE_PHRASES = [
        'in today\'s fast-paced',
        'in today\'s digital landscape',
        'delve into',
        'delving into',
        'game-changer',
        'game changer',
        'tapestry',
        'unlock the power',
        'unleash the power',
        'let\'s dive in',
        'dive deep into',
        'it is important to note that',
        'in conclusion, it is clear',
        'ever-evolving world',
        'navigate the complexities',
        'realm of',
        'testament to',
        'revolutionize the way',
        'seamless integration',
        'cutting-edge solution',
    ];

    private const STOPWORDS = [
        'the', 'and', 'for', 'with', 'that', 'this', 'from', 'your', 'you', 'are', 'our', 'can', 'will',
        'have', 'has', 'was', 'were', 'been', 'not', 'but', 'all', 'any', 'more', 'most', 'into', 'out',
        'about', 'also', 'than', 'then', 'when', 'what', 'where', 'which', 'who', 'why', 'how', 'their',
        'there', 'these', 'those', 'they', 'them', 'here', 'just', 'like', 'only', 'over', 'such', 'very',
        'best', 'top', 'guide', 'complete', 'ultimate', '2025', '2026', '2027',
    ];

    protected Website $website;
    protected ?WebsiteContextProfile $profile;
    protected AiManager $ai;

    public function __construct(Website $website, ?AiManager $ai = null)
    {
        $this->website = $website;
        $this->profile = $website->contextProfile;
        $this->ai = $ai ?? new AiManager(null, $website->organization, $website);
    }

    /**
     * Generate a SERP-grounded, topic-accurate SEO Content Brief.
     */
    public function generateBrief(
        string $topic,
        ?string $searchIntent = null,
        int $targetWordCount = 600,
        ?int $userId = null,
        ?string $sourceType = 'manual',
        ?array $sourceMetadata = null,
        bool $includeLiveSerp = true
    ): ContentBrief {
        $cleanTopic = trim($topic);
        $targetWordCount = max(400, min(5000, $targetWordCount));

        $existingPages = CrawledPage::where('website_id', $this->website->id)
            ->where('status_code', 200)
            ->whereNotNull('page_title')
            ->orderByDesc('id')
            ->take(20)
            ->get(['url', 'page_title']);

        $internalInventory = $existingPages->map(fn ($p) => ['url' => $p->url, 'title' => $p->page_title])->toArray();

        $serpBenchmark = [
            'serp_available' => false,
            'competitors_count' => 0,
            'competitors' => [],
            'people_also_ask' => [],
            'related_searches' => [],
        ];
        $serpSemanticTerms = [];

        if ($includeLiveSerp && !app()->runningUnitTests()) {
            [$serpBenchmark, $serpSemanticTerms] = $this->gatherLiveSerpContext($cleanTopic);
        }

        $data = [];
        if (!$this->ai->isDeterministicFallback()) {
            $systemPrompt = <<<SYS
You are a senior Editorial Director and SEO Content Architect for {$this->website->name}.
Generate a tightly focused, human-first SEO Content Brief for a {$targetWordCount}-word blog post targeting the given keyword.
CRITICAL CONSTRAINTS:
- suggested_title MUST be 45-60 characters, naturally include the exact target keyword, and sound genuinely compelling.
- suggested_meta_description MUST be 135-158 characters, include the target keyword, and clearly state the reader benefit.
- Recommend natural internal links ONLY from the provided crawled pages inventory.
- Include 4 practical H2 sections tailored specifically to the topic and brand (no generic SEO filler).
- Include 3 realistic People-Also-Ask style FAQs that real customers ask about this exact topic.
- Provide 8-12 natural semantic/NLP terms directly related to the topic.
SYS;

            $userPrompt = "Target Keyword / Topic: {$cleanTopic}\n" .
                "Target Word Count: {$targetWordCount}\n" .
                "Intent Preference: " . ($searchIntent ?? 'Auto-detect') . "\n" .
                "Website: {$this->website->name} ({$this->website->domain})\n" .
                "Target Country / Language: " . ($this->website->target_country ?: 'US') . " / " . ($this->website->preferred_language ?: 'en') . "\n" .
                "Brand Voice: " . ($this->profile?->brand_voice ?? 'Warm, trustworthy, expert, and genuinely helpful') . "\n" .
                "Business Context: " . ($this->profile?->business_description ?? $this->website->name) . "\n" .
                "Products/Services: " . ($this->profile?->products_and_services ?? 'Core services') . "\n\n" .
                ($serpBenchmark['serp_available']
                    ? SecurityPromptWrapper::wrapUntrusted(json_encode($serpBenchmark), 'live_serp_competitors') . "\n\n"
                    : '') .
                SecurityPromptWrapper::wrapUntrusted(json_encode($internalInventory), 'existing_pages_inventory');

            $jsonSchema = [
                'type' => 'object',
                'properties' => [
                    'target_keyword' => ['type' => 'string'],
                    'secondary_keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'semantic_terms' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'search_intent' => ['type' => 'string', 'enum' => ['informational', 'commercial', 'transactional', 'navigational']],
                    'suggested_title' => ['type' => 'string'],
                    'suggested_meta_description' => ['type' => 'string'],
                    'word_count_target' => ['type' => 'integer'],
                    'outline' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'heading' => ['type' => 'string'],
                                'level' => ['type' => 'integer'],
                                'key_points' => ['type' => 'array', 'items' => ['type' => 'string']],
                            ],
                            'required' => ['heading', 'level', 'key_points'],
                        ],
                    ],
                    'internal_link_suggestions' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'anchor' => ['type' => 'string'],
                                'target_hint' => ['type' => 'string'],
                            ],
                        ],
                    ],
                    'faq_items' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'question' => ['type' => 'string'],
                                'answer' => ['type' => 'string'],
                            ],
                        ],
                    ],
                ],
                'required' => [
                    'target_keyword', 'secondary_keywords', 'search_intent',
                    'suggested_title', 'suggested_meta_description', 'outline',
                ],
            ];

            try {
                $data = $this->ai->generateStructured($systemPrompt, $userPrompt, $jsonSchema, 'brief_generation');
            } catch (Throwable) {
                $data = [];
            }
        }

        // If running without a live LLM key or LLM returned generic mock boilerplate, synthesize a genuine topic-specific brief!
        $looksGeneric = empty($data)
            || str_contains(strtolower((string) ($data['suggested_meta_description'] ?? '')), 'site audit checklists')
            || str_contains(strtolower((string) ($data['suggested_title'] ?? '')), 'modern framework');

        if ($looksGeneric) {
            $data = $this->buildTopicSpecificBriefData($cleanTopic, $searchIntent, $targetWordCount, $internalInventory, $serpBenchmark);
        }

        $aiTerms = is_array($data['semantic_terms'] ?? null) ? $data['semantic_terms'] : [];
        $secondary = is_array($data['secondary_keywords'] ?? null) ? $data['secondary_keywords'] : [];
        $mergedSemantic = array_values(array_unique(array_filter(array_map(
            fn ($t) => trim((string) $t),
            array_merge($serpSemanticTerms, $aiTerms, $secondary)
        ))));

        $faqItems = is_array($data['faq_items'] ?? null) ? $data['faq_items'] : [];
        if (empty($faqItems) && !empty($serpBenchmark['people_also_ask'])) {
            foreach (array_slice($serpBenchmark['people_also_ask'], 0, 3) as $q) {
                $faqItems[] = [
                    'question' => (string) $q,
                    'answer' => "When planning around {$cleanTopic}, {$this->website->name} recommends comparing verified credentials, transparent pricing, and responsive local support so your decision stays stress-free.",
                ];
            }
        }

        $suggestedTitle = $this->clampSeoTitle(trim((string) ($data['suggested_title'] ?? '')), $cleanTopic);
        $suggestedMeta = $this->clampMetaDescription(trim((string) ($data['suggested_meta_description'] ?? '')), $cleanTopic);

        return ContentBrief::create([
            'organization_id' => $this->website->organization_id,
            'website_id' => $this->website->id,
            'created_by' => $userId,
            'target_keyword' => mb_substr(strtolower($cleanTopic), 0, 250),
            'secondary_keywords' => array_slice($secondary, 0, 10),
            'search_intent' => $data['search_intent'] ?? ($searchIntent ?? $this->inferIntent($cleanTopic)),
            'target_audience' => mb_substr((string) ($this->profile?->target_audience ?? 'Readers seeking trustworthy local guidance'), 0, 250),
            'content_type' => 'blog_post',
            'source_type' => mb_substr((string) ($sourceType ?: 'manual'), 0, 45),
            'source_metadata' => $sourceMetadata,
            'suggested_title' => mb_substr($suggestedTitle, 0, 250),
            'suggested_meta_description' => mb_substr($suggestedMeta, 0, 250),
            'word_count_target' => $targetWordCount,
            'outline' => $data['outline'] ?? [],
            'internal_link_suggestions' => $data['internal_link_suggestions'] ?? [],
            'faq_items' => $faqItems,
            'serp_benchmark' => $serpBenchmark,
            'semantic_terms' => array_slice($mergedSemantic, 0, 14),
            'status' => ContentBrief::STATUS_DRAFT,
        ]);
    }

    /**
     * Generate length-bounded Page Title and Meta Description variants.
     */
    public function generateTitleAndMeta(string $topic, ?string $contentSnippet = null): array
    {
        $cleanTopic = trim($topic);
        $titleCase = ucwords($cleanTopic);
        $brand = $this->website->name;

        if ($this->ai->isDeterministicFallback()) {
            $variants = [
                [
                    'title' => $this->clampSeoTitle("{$titleCase}: Trusted Guide & Tips", $cleanTopic),
                    'meta_description' => $this->clampMetaDescription("Looking for {$cleanTopic}? Explore verified options, transparent pricing, and a practical selection checklist from {$brand}.", $cleanTopic),
                    'style' => 'helpful_guide',
                    'intent' => 'informational',
                ],
                [
                    'title' => $this->clampSeoTitle("{$titleCase} — Honest Checklist ({$brand})", $cleanTopic),
                    'meta_description' => $this->clampMetaDescription("Compare {$cleanTopic} with confidence. Learn key quality factors, what to ask before booking, and how {$brand} helps.", $cleanTopic),
                    'style' => 'commercial_trust',
                    'intent' => 'commercial',
                ],
                [
                    'title' => $this->clampSeoTitle("How to Choose {$titleCase} (" . date('Y') . ")", $cleanTopic),
                    'meta_description' => $this->clampMetaDescription("Step-by-step advice for choosing {$cleanTopic} without hidden surprises. Read expert recommendations by {$brand}.", $cleanTopic),
                    'style' => 'actionable',
                    'intent' => 'transactional',
                ],
            ];
            foreach ($variants as &$v) {
                $v['title_length'] = mb_strlen($v['title']);
                $v['meta_length'] = mb_strlen($v['meta_description']);
            }
            return $variants;
        }

        $systemPrompt = <<<SYS
You are a meticulous SEO copywriter.
Generate 3 distinct title and meta description candidate pairs for the target topic.
CRITICAL LENGTH CONSTRAINTS:
- Titles MUST be between 40 and 60 characters.
- Meta descriptions MUST be between 135 and 158 characters.
SYS;

        $userPrompt = "Topic: {$cleanTopic}\n" .
            "Brand: {$brand}\n" .
            "Brand Voice: " . ($this->profile?->brand_voice ?? 'Warm and trustworthy') . "\n" .
            ($contentSnippet ? SecurityPromptWrapper::wrapUntrusted($contentSnippet, 'page_context') : '');

        $jsonSchema = [
            'type' => 'object',
            'properties' => [
                'candidates' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'meta_description' => ['type' => 'string'],
                            'style' => ['type' => 'string'],
                            'intent' => ['type' => 'string'],
                        ],
                        'required' => ['title', 'meta_description', 'style'],
                    ],
                ],
            ],
            'required' => ['candidates'],
        ];

        $data = $this->ai->generateStructured($systemPrompt, $userPrompt, $jsonSchema, 'title_meta');
        $candidates = $data['candidates'] ?? [];

        foreach ($candidates as &$c) {
            $c['title'] = $this->clampSeoTitle((string) ($c['title'] ?? ''), $cleanTopic);
            $c['meta_description'] = $this->clampMetaDescription((string) ($c['meta_description'] ?? ''), $cleanTopic);
            $c['title_length'] = mb_strlen($c['title']);
            $c['meta_length'] = mb_strlen($c['meta_description']);
        }

        return $candidates;
    }

    /**
     * Generate a natural, human-sounding, publication-ready 500-700+ word SEO Blog Post Draft
     * complete with Topic-Graphic Branded Banner configuration, BlogPosting + FAQPage JSON-LD schema,
     * and Live SEO + Human Naturalness scores.
     */
    public function draftArticle(ContentBrief $brief, ?int $userId = null, array $options = []): ContentArticle
    {
        $tone = trim((string) ($options['tone'] ?? ($this->profile?->brand_voice ?: 'Warm, natural, expert, and genuinely helpful')));
        $semanticTerms = is_array($brief->semantic_terms) ? $brief->semantic_terms : [];
        $internalLinks = is_array($brief->internal_link_suggestions) ? $brief->internal_link_suggestions : [];
        $faqItems = is_array($brief->faq_items) ? $brief->faq_items : [];
        $brandKit = BlogPublishingService::resolveBrandKit($this->website);
        $wordTarget = max(500, min(3500, (int) ($brief->word_count_target ?: 600)));

        $body = '';

        // Only call external LLM when a real LLM driver (Gemini / OpenAI) is active
        if (!$this->ai->isDeterministicFallback()) {
            $minWords = max(480, $wordTarget - 80);
            $maxWords = $wordTarget + 120;

            $systemPrompt = <<<SYS
You are a senior human editorial writer creating a clean, natural, SEO-optimized blog article for {$this->website->name}.

CRITICAL REQUIREMENTS:
1. TARGET LENGTH: Write strictly between {$minWords} and {$maxWords} words — focused, valuable, zero fluff.
2. HUMAN NATURAL VOICE: Write like an experienced local specialist speaking directly to a real reader. Keep paragraphs short (2-4 lines).
3. FORBIDDEN AI CLICHÉS: Never use "in today's fast-paced world", "digital landscape", "delve into", "tapestry", "game-changer", "unlock the power", "let's dive in", or "ever-evolving".
4. ON-PAGE SEO:
   - Mention the exact target keyword naturally within the first 80 words and once in an H2 heading.
   - Use 3-4 clear `##` H2 subheadings and concise bulleted checklists.
   - Weave the provided semantic terms and contextual internal links `[anchor](url)` naturally.
   - End with a `## Frequently Asked Questions` section (3 crisp Q&As using `### Question?`) and a helpful call to action for {$this->website->name}.
5. Return ONLY clean Markdown prose — never JSON or code fences.
SYS;

            $userPrompt = "Primary SEO Keyword: {$brief->target_keyword}\n" .
                "Blog Title: {$brief->suggested_title}\n" .
                "Target Word Count: {$wordTarget} words\n" .
                "Search Intent: {$brief->search_intent}\n" .
                "Website: {$this->website->name} ({$this->website->domain})\n" .
                "Brand Voice / Tone: {$tone}\n" .
                "Business Context: " . ($this->profile?->business_description ?? $this->website->name) . "\n" .
                "Semantic Terms to weave naturally: " . implode(', ', array_slice($semanticTerms, 0, 12)) . "\n" .
                "Outline: " . json_encode($brief->outline) . "\n" .
                (!empty($internalLinks) ? "Internal Link Opportunities: " . json_encode($internalLinks) . "\n" : '') .
                (!empty($faqItems) ? "FAQ Questions: " . json_encode($faqItems) . "\n" : '');

            try {
                $candidate = trim((string) $this->ai->generateText($systemPrompt, $userPrompt, 'article_drafting'));
                if ($this->isValidBlogProse($candidate)) {
                    $body = $this->stripObviousAiCliches($candidate);
                }
            } catch (Throwable) {
                $body = '';
            }
        }

        // Rich, genuine, niche-aware 550-680 word natural blog writer when no live LLM key is configured (or LLM output failed)
        if ($body === '') {
            $body = $this->buildRichNaturalBlogPost($brief, $wordTarget, $semanticTerms, $faqItems);
        }

        // Ensure at least one real contextual internal link to a crawled page
        if (!preg_match('/\[[^\]]+\]\(https?:\/\/[^\)]+\)/i', $body)) {
            $body = $this->weaveRealInternalLinkIfMissing($body, $brief);
        }

        $wordCount = str_word_count(strip_tags($body));
        $quality = $this->performQualityCheck($brief->suggested_title, $body);
        $seoAudit = $this->evaluateArticleSeo(
            $brief->suggested_title,
            (string) $brief->suggested_meta_description,
            $body,
            (string) $brief->target_keyword,
            $semanticTerms,
            $wordTarget
        );

        $slug = Str::slug($brief->suggested_title ?: $brief->target_keyword);
        $category = trim((string) ($options['category'] ?? $this->inferCategory($brief)));
        $tags = array_values(array_slice(array_unique(array_filter(array_merge(
            [$brief->target_keyword],
            is_array($brief->secondary_keywords) ? $brief->secondary_keywords : []
        ))), 0, 6));

        $bannerConfig = $this->buildDefaultBannerConfig(
            $brief->suggested_title,
            $brief->target_keyword,
            $category,
            $wordCount,
            $brandKit
        );

        $jsonLd = $this->buildArticleJsonLd(
            $brief->suggested_title,
            (string) $brief->suggested_meta_description,
            $slug,
            $body,
            $faqItems,
            $brandKit
        );

        $article = ContentArticle::create([
            'organization_id' => $this->website->organization_id,
            'website_id' => $this->website->id,
            'content_brief_id' => $brief->id,
            'created_by' => $userId,
            'title' => mb_substr((string) $brief->suggested_title, 0, 250),
            'slug' => mb_substr($slug, 0, 240),
            'target_keyword' => mb_substr((string) $brief->target_keyword, 0, 250),
            'meta_description' => $brief->suggested_meta_description,
            'content_body' => $body,
            'word_count' => $wordCount,
            'search_intent' => $brief->search_intent,
            'category' => mb_substr($category, 0, 115),
            'tags' => $tags,
            'banner_config' => $bannerConfig,
            'quality_score' => $quality['score'],
            'seo_score' => $seoAudit['seo_score'],
            'naturalness_score' => $seoAudit['naturalness_score'],
            'quality_notes' => $quality['notes'],
            'seo_audit_breakdown' => $seoAudit,
            'json_ld_schema' => $jsonLd,
            'status' => ContentArticle::STATUS_DRAFT,
            'version' => 1,
        ]);

        $article->recordRevision($userId, 'Initial natural SEO blog post generated');

        return $article;
    }

    /**
     * Real-time Live SEO & Human Naturalness Evaluator (calibrated for 500-700+ word blogs).
     */
    public function evaluateArticleSeo(
        string $title,
        string $metaDescription,
        string $body,
        string $targetKeyword,
        array $semanticTerms = [],
        int $wordTarget = 600
    ): array {
        $plainText = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/```.*?```/s', ' ', $body))) ?? '');
        $plainLower = strtolower($plainText);
        $kw = strtolower(trim($targetKeyword));
        $wordCount = str_word_count($plainText);

        preg_match_all('/^##\s+(.+)$/m', $body, $h2Matches);
        preg_match_all('/^###\s+(.+)$/m', $body, $h3Matches);
        $h2List = $h2Matches[1] ?? [];
        $h3List = $h3Matches[1] ?? [];

        preg_match_all('/\[([^\]]+)\]\((https?:\/\/[^\)]+|\/[^\)]+)\)/i', $body, $mdLinks);
        $domainHost = preg_replace('/^www\./i', '', strtolower((string) $this->website->domain));
        $internalLinksCount = 0;
        $externalLinksCount = 0;
        foreach ($mdLinks[2] ?? [] as $href) {
            if (str_starts_with($href, '/') || ($domainHost !== '' && str_contains(strtolower($href), $domainHost))) {
                $internalLinksCount++;
            } else {
                $externalLinksCount++;
            }
        }

        $kwInTitle = $kw !== '' && str_contains(strtolower($title), $kw);
        $kwInMeta = $kw !== '' && str_contains(strtolower($metaDescription), $kw);
        $first120Words = implode(' ', array_slice(preg_split('/\s+/', $plainLower) ?: [], 0, 120));
        $kwInIntro = $kw !== '' && str_contains($first120Words, $kw);
        $kwInH2 = $kw !== '' && collect($h2List)->contains(fn ($h) => str_contains(strtolower($h), $kw));
        $kwOccurrences = $kw !== '' ? substr_count($plainLower, $kw) : 0;
        $kwWords = max(1, str_word_count($kw));
        $densityPct = $wordCount > 0 ? round((($kwOccurrences * $kwWords) / $wordCount) * 100, 2) : 0.0;
        $densityHealthy = $kw === '' || ($densityPct >= 0.4 && $densityPct <= 4.2);

        $termStatus = [];
        $coveredCount = 0;
        foreach (array_slice($semanticTerms, 0, 16) as $term) {
            $tClean = trim((string) $term);
            if ($tClean === '') {
                continue;
            }
            $hits = substr_count($plainLower, strtolower($tClean));
            if ($hits > 0) {
                $coveredCount++;
            }
            $termStatus[] = [
                'term' => $tClean,
                'count' => $hits,
                'covered' => $hits > 0,
            ];
        }
        $termCoveragePct = count($termStatus) > 0 ? (int) round(($coveredCount / count($termStatus)) * 100) : 100;

        $sentences = preg_split('/[.!?]+/', $plainText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $avgSentenceLen = count($sentences) > 0 ? round($wordCount / count($sentences), 1) : 0.0;
        $hasFaq = str_contains($plainLower, 'frequently asked') || str_contains($plainLower, '## faq');
        $hasLists = (bool) preg_match('/^(\-|\*|\d+\.)\s+/m', $body);

        $clichesFound = [];
        foreach (self::AI_CLICHE_PHRASES as $phrase) {
            if (str_contains($plainLower, $phrase)) {
                $clichesFound[] = $phrase;
            }
        }
        $naturalness = 100;
        $naturalness -= min(45, count($clichesFound) * 12);
        if ($avgSentenceLen > 26) {
            $naturalness -= 12;
        }
        if ($densityPct > 4.8) {
            $naturalness -= 16;
        }
        if (!$hasLists && $wordCount > 400) {
            $naturalness -= 6;
        }
        $naturalnessScore = max(25, min(100, (int) round($naturalness)));

        $titleLen = mb_strlen(trim($title));
        $metaLen = mb_strlen(trim($metaDescription));
        $targetMin = max(480, (int) round($wordTarget * 0.8));

        $checks = [
            ['id' => 'kw_title', 'label' => 'Primary keyword in Blog Title', 'passed' => $kwInTitle, 'weight' => 14, 'detail' => $kwInTitle ? 'Found in title' : "Add \"{$targetKeyword}\" into title"],
            ['id' => 'title_len', 'label' => 'Title length (35–65 chars)', 'passed' => $titleLen >= 35 && $titleLen <= 65, 'weight' => 8, 'detail' => "{$titleLen} chars"],
            ['id' => 'meta_len', 'label' => 'Meta description (115–165 chars) + keyword', 'passed' => $metaLen >= 115 && $metaLen <= 165 && $kwInMeta, 'weight' => 10, 'detail' => "{$metaLen} chars" . ($kwInMeta ? ' • keyword present' : ' • add keyword')],
            ['id' => 'kw_intro', 'label' => 'Primary keyword in opening 120 words', 'passed' => $kwInIntro, 'weight' => 10, 'detail' => $kwInIntro ? 'Natural intro placement' : 'Mention keyword naturally near the top'],
            ['id' => 'word_depth', 'label' => "Content depth (target ≥ {$targetMin} words)", 'passed' => $wordCount >= $targetMin, 'weight' => 14, 'detail' => "{$wordCount} / {$wordTarget} words"],
            ['id' => 'headings', 'label' => 'Structured H2/H3 subheadings (≥ 3 H2s)', 'passed' => count($h2List) >= 3, 'weight' => 10, 'detail' => count($h2List) . ' H2, ' . count($h3List) . ' H3' . ($kwInH2 ? ' • keyword in H2' : '')],
            ['id' => 'density', 'label' => 'Natural keyword density (0.4%–3.2%)', 'passed' => $densityHealthy, 'weight' => 8, 'detail' => "{$densityPct}% ({$kwOccurrences}x)"],
            ['id' => 'semantic', 'label' => 'SERP Semantic / NLP terms coverage (≥ 50%)', 'passed' => $termCoveragePct >= 50, 'weight' => 12, 'detail' => "{$coveredCount}/" . count($termStatus) . " terms ({$termCoveragePct}%)"],
            ['id' => 'internal_links', 'label' => 'Contextual internal links (≥ 1)', 'passed' => $internalLinksCount >= 1, 'weight' => 8, 'detail' => "{$internalLinksCount} internal, {$externalLinksCount} external"],
            ['id' => 'faq_readability', 'label' => 'FAQ section & scannable formatting', 'passed' => $hasFaq && $hasLists, 'weight' => 6, 'detail' => ($hasFaq ? 'FAQ present' : 'Add FAQ section') . " • Avg {$avgSentenceLen} words/sentence"],
        ];

        $seoScore = 0;
        foreach ($checks as $c) {
            if ($c['passed']) {
                $seoScore += $c['weight'];
            }
        }
        if (!$checks[4]['passed'] && $wordCount > 200) {
            $seoScore += (int) min(10, round(($wordCount / max(1, $targetMin)) * 10));
        }
        if (!$checks[7]['passed'] && $termCoveragePct > 0) {
            $seoScore += (int) round(($termCoveragePct / 100) * 8);
        }

        $seoScore = max(0, min(100, $seoScore));
        $readingMinutes = max(1, (int) ceil($wordCount / 200));

        return [
            'seo_score' => $seoScore,
            'naturalness_score' => $naturalnessScore,
            'word_count' => $wordCount,
            'word_target' => $wordTarget,
            'reading_time_minutes' => $readingMinutes,
            'keyword_occurrences' => $kwOccurrences,
            'keyword_density_pct' => $densityPct,
            'h2_count' => count($h2List),
            'h3_count' => count($h3List),
            'internal_links_count' => $internalLinksCount,
            'external_links_count' => $externalLinksCount,
            'avg_sentence_length' => $avgSentenceLen,
            'semantic_coverage_pct' => $termCoveragePct,
            'semantic_terms' => $termStatus,
            'ai_cliches_detected' => $clichesFound,
            'checklist' => $checks,
        ];
    }

    /**
     * AI Inline Editorial Assistant: humanize, expand, inject_links, add_faq, regenerate_schema.
     */
    public function assistArticle(ContentArticle $article, string $action, ?string $customInstruction = null): array
    {
        $body = (string) $article->content_body;
        $kw = (string) ($article->target_keyword ?: $article->brief?->target_keyword ?: $article->title);
        $brandKit = BlogPublishingService::resolveBrandKit($this->website);

        if ($action === 'regenerate_schema') {
            $faqs = is_array($article->brief?->faq_items) ? $article->brief->faq_items : [];
            $schema = $this->buildArticleJsonLd($article->title, (string) $article->meta_description, (string) $article->slug, $body, $faqs, $brandKit);
            return [
                'action' => $action,
                'content_body' => $body,
                'json_ld_schema' => $schema,
                'summary' => 'Regenerated BlogPosting + FAQPage JSON-LD schema.',
            ];
        }

        if ($action === 'inject_links') {
            $candidates = $this->selectRelevantInternalLinks(
                (string) ($article->target_keyword . ' ' . $article->title),
                6
            );

            $added = [];
            foreach ($candidates as $cand) {
                $url = $cand['url'];
                $anchor = $cand['label'];
                if ($url === '' || str_contains($body, $url)) {
                    continue;
                }
                $added[] = "- [{$anchor}]({$url})";
                if (count($added) >= 3) {
                    break;
                }
            }

            if (!empty($added)) {
                $section = "\n\n### Related Services on {$this->website->name}\n" . implode("\n", $added) . "\n";
                $body = rtrim($body) . $section;
                return [
                    'action' => $action,
                    'content_body' => $body,
                    'summary' => 'Injected ' . count($added) . ' contextual internal link(s) pointing to live crawled pages.',
                ];
            }

            return [
                'action' => $action,
                'content_body' => $body,
                'summary' => 'All top crawled site pages are already linked.',
            ];
        }

        if ($action === 'add_faq') {
            $faqs = $this->generateFaqs($kw);
            if (!empty($faqs)) {
                $faqMd = "\n\n## Frequently Asked Questions\n\n";
                foreach ($faqs as $item) {
                    $q = trim((string) ($item['question'] ?? ''));
                    $a = trim((string) ($item['answer'] ?? ''));
                    if ($q !== '' && $a !== '') {
                        $faqMd .= "### {$q}\n{$a}\n\n";
                    }
                }
                $body = rtrim($body) . $faqMd;
            }
            return [
                'action' => $action,
                'content_body' => $body,
                'summary' => 'Added topic-specific Frequently Asked Questions section.',
            ];
        }

        // If current body is corrupted/short JSON from an old draft, regenerate a clean full 550-680 word natural blog!
        if (!$this->isValidBlogProse($body) && $article->brief) {
            $semanticTerms = is_array($article->brief->semantic_terms) ? $article->brief->semantic_terms : [];
            $faqItems = is_array($article->brief->faq_items) ? $article->brief->faq_items : [];
            $rebuilt = $this->buildRichNaturalBlogPost($article->brief, (int) ($article->brief->word_count_target ?: 600), $semanticTerms, $faqItems);
            return [
                'action' => $action,
                'content_body' => $rebuilt,
                'summary' => 'Rebuilt full natural 550–680 word SEO blog post tailored to your keyword.',
            ];
        }

        if (!$this->ai->isDeterministicFallback()) {
            $sys = $action === 'humanize'
                ? "You are a human senior editor. Rewrite this Markdown blog post so it reads 100% naturally with zero robotic AI clichés while preserving headings, internal links, and target keyword \"{$kw}\". Return ONLY clean Markdown."
                : "You are a senior content editor. Expand this Markdown blog post with one practical real-world example and an actionable comparison checklist in a warm, natural voice. Return ONLY clean Markdown.";

            $usr = ($customInstruction ? "Instruction: {$customInstruction}\n\n" : '') . "Keyword: {$kw}\n\n{$body}";
            try {
                $revised = trim((string) $this->ai->generateText($sys, $usr, "article_{$action}"));
                if ($this->isValidBlogProse($revised)) {
                    if ($action === 'humanize') {
                        $revised = $this->stripObviousAiCliches($revised);
                    }
                    return [
                        'action' => $action,
                        'content_body' => $revised,
                        'summary' => $action === 'humanize'
                            ? 'Humanized article tone and removed AI phrasing.'
                            : 'Expanded article with deeper practical examples and guidance.',
                    ];
                }
            } catch (Throwable) {
                // Fall through to deterministic enhancement
            }
        }

        if ($action === 'humanize') {
            $cleaned = $this->stripObviousAiCliches($body);
            return [
                'action' => $action,
                'content_body' => $cleaned,
                'summary' => 'Cleaned robotic AI cliché phrases for natural reading flow.',
            ];
        }

        // Deterministic practical expansion
        $extra = "\n\n## Practical Checklist Before Getting Started\n\n"
            . "Before finalizing your choice for **{$kw}**, take five minutes to confirm these essentials:\n\n"
            . "- **Clear expectations upfront:** Confirm scope, schedule, and communication channels in writing.\n"
            . "- **Verified track record:** Ask for real client feedback, training credentials, and backup availability.\n"
            . "- **Transparent total cost:** Clarify shift rates, weekend charges, and cancellation terms ahead of time.\n";
        return [
            'action' => $action,
            'content_body' => rtrim($body) . $extra,
            'summary' => 'Added practical decision checklist section to strengthen content depth.',
        ];
    }

    /**
     * Build valid BlogPosting + FAQPage JSON-LD schema for the blog post.
     */
    public function buildArticleJsonLd(
        string $title,
        string $metaDescription,
        string $slug,
        string $body,
        array $faqItems,
        array $brandKit
    ): string {
        $siteUrl = rtrim((string) ($this->website->target_url ?: "https://{$this->website->domain}"), '/');
        $blogBase = '/' . trim((string) ($brandKit['blog_base_path'] ?? 'blog'), '/');
        $postUrl = $siteUrl . $blogBase . '/' . ltrim($slug ?: Str::slug($title), '/');

        $graph = [
            [
                '@type' => 'BlogPosting',
                'headline' => $title,
                'description' => $metaDescription,
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => $postUrl,
                ],
                'author' => [
                    '@type' => 'Person',
                    'name' => $brandKit['author_name'] ?: ($this->website->name . ' Editorial Team'),
                ],
                'publisher' => array_filter([
                    '@type' => 'Organization',
                    'name' => $brandKit['brand_name'] ?: $this->website->name,
                    'url' => $siteUrl,
                    'logo' => !empty($brandKit['logo_url']) && !str_starts_with((string) $brandKit['logo_url'], 'data:')
                        ? ['@type' => 'ImageObject', 'url' => $brandKit['logo_url']]
                        : null,
                ]),
                'datePublished' => now()->toIso8601String(),
                'dateModified' => now()->toIso8601String(),
                'wordCount' => str_word_count(strip_tags($body)),
            ],
        ];

        $qaNodes = [];
        foreach ($faqItems as $item) {
            $q = trim((string) ($item['question'] ?? ''));
            $a = trim((string) ($item['answer'] ?? ''));
            if ($q !== '' && $a !== '') {
                $qaNodes[] = [
                    '@type' => 'Question',
                    'name' => $q,
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $a],
                ];
            }
        }
        if (empty($qaNodes) && preg_match_all('/^###\s+([^\n]+\?)\s*\n+([^\n#]+)/m', $body, $qm, PREG_SET_ORDER)) {
            foreach (array_slice($qm, 0, 5) as $match) {
                $qaNodes[] = [
                    '@type' => 'Question',
                    'name' => trim($match[1]),
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim($match[2])],
                ];
            }
        }
        if (!empty($qaNodes)) {
            $graph[] = [
                '@type' => 'FAQPage',
                'mainEntity' => $qaNodes,
            ];
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@graph' => $graph,
        ];

        return json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
    }

    /**
     * Build default company-branded blog cover banner config with auto-detected topic graphic theme!
     */
    public function buildDefaultBannerConfig(
        string $title,
        string $keyword,
        string $category,
        int $wordCount,
        array $brandKit
    ): array {
        $readingMins = max(1, (int) ceil($wordCount / 200));
        $graphicTheme = $this->detectGraphicTheme($keyword . ' ' . $title . ' ' . $category);
        if ($graphicTheme === 'editorial' && !empty($this->profile?->business_description)) {
            $graphicTheme = $this->detectGraphicTheme((string) $this->profile->business_description);
        }
        $palette = (new BannerArtworkService())->resolveTopicPalette($graphicTheme);

        return [
            'template' => $brandKit['default_banner_template'] ?? 'editorial_dark',
            'graphic_theme' => $graphicTheme,
            'headline' => mb_substr($title, 0, 90),
            'subtitle' => 'Practical Guide • ' . ucwords(mb_substr($keyword, 0, 48)),
            'badge_text' => strtoupper(mb_substr($category ?: 'SEO GUIDE', 0, 28)),
            'reading_time' => "{$readingMins} min read",
            'brand_name' => $brandKit['brand_name'] ?: $this->website->name,
            'domain' => preg_replace('/^www\./i', '', (string) $this->website->domain) ?: $this->website->domain,
            'logo_url' => $brandKit['logo_url'] ?? null,
            'logo_data_uri' => $brandKit['logo_data_uri'] ?? null,
            'ai_artwork_url' => null,
            'primary_color' => $palette['primary'] ?? ($brandKit['primary_color'] ?? '#10b981'),
            'accent_color' => $palette['accent'] ?? ($brandKit['accent_color'] ?? '#3b82f6'),
            'background_color' => $palette['background'] ?? ($brandKit['background_color'] ?? '#09090b'),
            'author_name' => $brandKit['author_name'] ?? ($this->website->name . ' Editorial Team'),
        ];
    }

    public function performQualityCheck(string $title, string $body): array
    {
        $score = 94;
        $notes = [];

        $wordCount = str_word_count(strip_tags($body));
        if ($wordCount < 420) {
            $score -= 18;
            $notes[] = [
                'type' => 'thin_content',
                'severity' => 'warning',
                'message' => "Draft is short ({$wordCount} words). Aim for 500–700 words for strong SEO readability.",
            ];
        }

        if (!str_contains($body, '## ')) {
            $score -= 15;
            $notes[] = [
                'type' => 'missing_subheadings',
                'severity' => 'warning',
                'message' => 'No H2 markdown subheadings found in article draft.',
            ];
        }

        if (mb_strlen($title) > 65) {
            $score -= 5;
            $notes[] = [
                'type' => 'title_length',
                'severity' => 'notice',
                'message' => 'Title tag exceeds recommended 60-character limit.',
            ];
        }

        $plainLower = strtolower($body);
        $cliches = array_values(array_filter(self::AI_CLICHE_PHRASES, fn ($p) => str_contains($plainLower, $p)));
        if (!empty($cliches)) {
            $score -= min(15, count($cliches) * 5);
            $notes[] = [
                'type' => 'ai_cliche_detected',
                'severity' => 'warning',
                'message' => 'AI stock phrases detected (' . implode(', ', array_slice($cliches, 0, 3)) . '). Use "Humanize Natural Tone".',
            ];
        }

        return [
            'score' => max(40, min(100, $score)),
            'notes' => $notes,
        ];
    }

    public function generateFaqs(string $topic): array
    {
        $cleanTopic = trim($topic);
        if ($this->ai->isDeterministicFallback()) {
            $niche = $this->detectGraphicTheme($cleanTopic . ' ' . ($this->profile?->business_description ?? ''));
            return $this->buildTopicFaqs($cleanTopic, $niche, $this->extractLocation($cleanTopic));
        }

        $systemPrompt = "Generate 3 realistic, helpful FAQ pairs for '{$cleanTopic}'. Write direct, human-sounding answers for {$this->website->name}. Format as clean JSON.";
        $userPrompt = "Brand Voice: " . ($this->profile?->brand_voice ?? 'Helpful and direct');

        $schema = [
            'type' => 'object',
            'properties' => [
                'faq' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'question' => ['type' => 'string'],
                            'answer' => ['type' => 'string'],
                        ],
                        'required' => ['question', 'answer'],
                    ],
                ],
            ],
            'required' => ['faq'],
        ];

        $data = $this->ai->generateStructured($systemPrompt, $userPrompt, $schema, 'faq');
        return $data['faq'] ?? [];
    }

    public function analyzeGaps(): array
    {
        $pages = CrawledPage::where('website_id', $this->website->id)
            ->whereNotNull('page_title')
            ->orderByDesc('id')
            ->take(20)
            ->get(['url', 'page_title']);

        $systemPrompt = "Analyze content gaps between the business goals and existing crawled pages inventory.";
        $userPrompt = "Business Goals: " . json_encode($this->profile?->business_goals ?? ['Grow organic authority']) . "\n" .
            "Products: " . ($this->profile?->products_and_services ?? 'Core services') . "\n\n" .
            SecurityPromptWrapper::wrapUntrusted(json_encode($pages), 'existing_inventory');

        $schema = [
            'type' => 'object',
            'properties' => [
                'gaps_identified' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'topic' => ['type' => 'string'],
                            'intent' => ['type' => 'string'],
                            'priority' => ['type' => 'string'],
                            'reasoning' => ['type' => 'string'],
                        ],
                        'required' => ['topic', 'intent', 'priority', 'reasoning'],
                    ],
                ],
            ],
            'required' => ['gaps_identified'],
        ];

        $data = $this->ai->generateStructured($systemPrompt, $userPrompt, $schema, 'gap_analysis');
        return $data['gaps_identified'] ?? [];
    }

    /* =========================================================================
     * TOPIC-INTELLIGENT NATURAL BLOG GENERATOR (550-680 WORDS, ZERO GENERIC FILLER)
     * ========================================================================= */

    private function buildTopicSpecificBriefData(
        string $topic,
        ?string $searchIntent,
        int $targetWordCount,
        array $internalInventory,
        array $serpBenchmark
    ): array {
        $kw = strtolower(trim($topic));
        $kwTitle = ucwords($kw);
        $brand = $this->website->name;
        $niche = $this->detectGraphicTheme($kw . ' ' . ($this->profile?->business_description ?? '') . ' ' . $brand);
        $loc = $this->extractLocation($kw);
        $intent = $searchIntent ?: $this->inferIntent($kw);

        $title = match ($niche) {
            'healthcare' => $this->clampSeoTitle("{$kwTitle}: Trusted Family Guide", $kw),
            'home_service' => $this->clampSeoTitle("{$kwTitle}: Reliable Hiring Guide", $kw),
            'ecommerce' => $this->clampSeoTitle("{$kwTitle}: Smart Buyer's Guide", $kw),
            'finance' => $this->clampSeoTitle("{$kwTitle}: Clear Pricing & Guide", $kw),
            default => $this->clampSeoTitle("{$kwTitle}: Complete Practical Guide", $kw),
        };

        $meta = $this->clampMetaDescription(
            "Looking for {$kw}? Compare trusted options, key quality checks, pricing factors, and practical tips from {$brand}.",
            $kw
        );

        $semantic = $this->buildTopicSemanticTerms($kw, $niche, $loc);
        $outline = $this->buildTopicOutline($kwTitle, $niche, $loc, $brand);
        $faqs = $this->buildTopicFaqs($kw, $niche, $loc);

        $linkSuggestions = [];
        foreach (array_slice($internalInventory, 0, 3) as $item) {
            $anchor = trim(preg_split('/[\|\-–—]/', (string) ($item['title'] ?? ''))[0] ?? (string) ($item['title'] ?? ''));
            if ($anchor !== '' && !empty($item['url'])) {
                $linkSuggestions[] = [
                    'anchor' => mb_substr($anchor, 0, 65),
                    'target_hint' => (string) $item['url'],
                ];
            }
        }

        return [
            'target_keyword' => $kw,
            'secondary_keywords' => array_slice($semantic, 0, 5),
            'semantic_terms' => $semantic,
            'search_intent' => $intent,
            'suggested_title' => $title,
            'suggested_meta_description' => $meta,
            'word_count_target' => $targetWordCount,
            'outline' => $outline,
            'internal_link_suggestions' => $linkSuggestions,
            'faq_items' => $faqs,
        ];
    }

    /**
     * Produces a crisp, genuinely natural 550-680 word SEO blog post with exact keyword placement,
     * niche-accurate advice, real crawled website links, semantic terms, and 3 Q&A FAQs.
     */
    private function buildRichNaturalBlogPost(ContentBrief $brief, int $wordTarget, array $semanticTerms, array $faqItems): string
    {
        $kw = trim((string) $brief->target_keyword);
        $kwLower = strtolower($kw);
        $kwTitle = ucwords($kwLower);
        $brand = $this->website->name;
        $siteUrl = rtrim((string) ($this->website->target_url ?: "https://{$this->website->domain}"), '/');
        $rawTheme = $this->detectGraphicTheme($kwLower . ' ' . ($this->profile?->business_description ?? '') . ' ' . $brand);
        $niche = in_array($rawTheme, ['elderly_care', 'baby_nanny', 'home_nursing', 'medical_transport', 'physiotherapy', 'healthcare'], true)
            ? 'healthcare'
            : $rawTheme;
        $loc = $this->extractLocation($kwLower);
        $locPhrase = $loc ? " in {$loc}" : '';

        // Pull 2-3 topic-relevant crawled site pages for natural contextual internal links
        $crawledLinks = $this->selectRelevantInternalLinks($kwLower . ' ' . $brief->suggested_title, 4);

        $primaryLinkMd = !empty($crawledLinks[0])
            ? "[{$crawledLinks[0]['label']}]({$crawledLinks[0]['url']})"
            : "[{$brand} services]({$siteUrl})";
        $secondaryLinkMd = !empty($crawledLinks[1])
            ? "[{$crawledLinks[1]['label']}]({$crawledLinks[1]['url']})"
            : "[our team at {$brand}]({$siteUrl})";

        $faqs = !empty($faqItems) ? array_slice($faqItems, 0, 3) : $this->buildTopicFaqs($kwLower, $niche, $loc);

        if ($niche === 'healthcare') {
            $sections = [
                "# {$brief->suggested_title}",
                '',
                "Finding the **{$kwLower}** is one of the most important decisions a family can make when an aging parent, recovering patient, or loved one needs daily assistance at home. Between balancing work schedules and ensuring proper safety, families{$locPhrase} want dependable, compassionate support—not guesswork. At {$brand}, we help households navigate home care with clear standards, trained professionals, and transparent communication.",
                '',
                "## What Defines the {$kwTitle}",
                '',
                "Not every provider delivers the same level of patient safety or reliability. Families who have the smoothest experience look beyond basic availability and focus on verified clinical and personal care habits:",
                '',
                "- **Background-verified & trained staff:** Confirm that caregivers have formal training in elderly care, vital-sign monitoring, mobility assistance, and hygiene routines.",
                "- **Clear daily care plans:** A reliable agency documents medication reminders, meal schedules, and daily progress updates so family members stay informed.",
                "- **Flexible shift coverage:** Whether you need 8-hour daytime help, 12-hour night support, or 24/7 home nursing care, dependable backup coverage prevents sudden gaps.",
                "- **Responsive supervision:** Look for a care coordinator who checks in regularly and adjusts the routine as recovery milestones change.",
                '',
                "## Key Factors to Check Before Booking Home Care{$locPhrase}",
                '',
                "Before confirming a caregiver for your home, have a short checklist ready during your initial consultation. Ask how staff are screened, what happens if a caregiver takes sick leave, and whether specialized medical support is available when needed. If your loved one requires post-surgery recovery, physiotherapy exercises, or safe clinic transfers, choosing a coordinated platform makes daily management much simpler.",
                '',
                "Many families start by exploring {$primaryLinkMd} to compare shift formats and understand what level of medical training matches their patient's condition. Checking transparent daily or monthly pricing upfront also protects you from unexpected overtime fees or unclear agency commissions.",
                '',
                "## How {$brand} Supports Families at Every Step",
                '',
                "At {$brand}, every care match starts with listening carefully to your family's routine, health requirements, and language preferences. Instead of sending an unverified attendant, our team matches qualified professionals and stays reachable whenever care needs evolve. You can also review {$secondaryLinkMd} if you need additional patient support services alongside daily caregiving.",
                '',
                "Whether you are arranging short-term post-hospital recovery or long-term senior companionship{$locPhrase}, choosing structured, accountable care brings lasting peace of mind to both the patient and the whole household.",
            ];
        } elseif ($niche === 'home_service') {
            $sections = [
                "# {$brief->suggested_title}",
                '',
                "Choosing the **{$kwLower}** saves you from repeat repairs, hidden charges, and frustrating delays. When something breaks or needs routine maintenance at home or in the office, you want a skilled technician who arrives on time, explains the problem plainly, and fixes it right the first time. Here is a practical guide from {$brand} to help you pick dependable service{$locPhrase} with confidence.",
                '',
                "## What to Look for in the {$kwTitle}",
                '',
                "Quality workmanship shows up long before the tools come out. Reputable providers stand out through consistent habits that protect your property and budget:",
                '',
                "- **Transparent upfront estimates:** Reliable teams outline labor, replacement parts, and call-out fees clearly before starting any job.",
                "- **Trained, vetted technicians:** Experienced specialists bring proper safety gear, diagnostic tools, and clean finishing standards.",
                "- **Service warranty & accountability:** Always ask whether repairs include a workmanship guarantee in case an issue resurfaces.",
                "- **On-time scheduling:** Clear arrival windows and prompt status updates respect your day.",
                '',
                "## Smart Questions to Ask Before Confirming Your Booking",
                '',
                "A quick five-minute conversation prevents most service headaches. Ask whether the technician has handled your exact brand or fixture type, how long the visit should take, and whether spare parts are sourced directly. Comparing verified reviews alongside real service scope—such as browsing {$primaryLinkMd}—helps you evaluate genuine reliability rather than just chasing the lowest quote.",
                '',
                "## Why Homeowners & Businesses Trust {$brand}",
                '',
                "At {$brand}, we focus on straightforward booking, neat execution, and lasting fixes rather than quick temporary patches. From urgent troubleshooting to scheduled preventive maintenance, you can explore {$secondaryLinkMd} to match the right specialist to your project{$locPhrase} without stress.",
            ];
        } else {
            $semText = !empty($semanticTerms)
                ? implode(', ', array_slice($semanticTerms, 0, 4))
                : "quality standards, transparent pricing, and reliable support";

            $sections = [
                "# {$brief->suggested_title}",
                '',
                "Searching for the **{$kwLower}** can feel overwhelming when dozens of options promise similar outcomes. Most people researching {$kwLower}{$locPhrase} want straightforward facts: what actually determines quality, how pricing works, and which red flags to avoid before committing. In this practical guide, the team at {$brand} breaks down the essentials so you can make a confident, well-informed decision.",
                '',
                "## What Sets the {$kwTitle} Apart",
                '',
                "Whether you are comparing options for the first time or upgrading from a previous provider, dependable results usually come down to four measurable standards:",
                '',
                "- **Proven expertise & consistency:** Look for documented experience, clear processes, and real client outcomes rather than vague promises.",
                "- **Transparent scope and pricing:** Know exactly what is included, what costs extra, and how timelines are managed from day one.",
                "- **Responsive local support:** Fast, human communication matters most when requirements shift or urgent questions come up.",
                "- **Focus on key fundamentals:** Paying attention to {$semText} helps you evaluate long-term value instead of short-term shortcuts.",
                '',
                "## Practical Checklist Before You Decide{$locPhrase}",
                '',
                "Before finalizing any option for {$kwLower}, take a few minutes to compare three essentials side by side: verified proof of past work, clear service terms, and realistic turnaround times. Starting with a focused look at {$primaryLinkMd} gives you a clear benchmark for what structured, dependable delivery looks like.",
                '',
                "Avoid rushing solely on the lowest upfront figure—hidden revision fees, missed deadlines, and weak follow-up support often cost far more in the long run.",
                '',
                "## Getting Started with {$brand}",
                '',
                "At {$brand}, we believe great results start with clear expectations and practical execution tailored to your exact goals. If you want honest guidance or hands-on help with {$kwLower}, explore {$secondaryLinkMd} to connect with our team and take the next step with complete clarity.",
            ];
        }

        // Append FAQ section cleanly
        $sections[] = '';
        $sections[] = '## Frequently Asked Questions';
        $sections[] = '';
        foreach ($faqs as $f) {
            $q = trim((string) ($f['question'] ?? ''));
            $a = trim((string) ($f['answer'] ?? ''));
            if ($q !== '' && $a !== '') {
                $sections[] = "### {$q}";
                $sections[] = $a;
                $sections[] = '';
            }
        }

        // Append crisp natural closing CTA (no raw --- or *italic* that minimal parsers print literally)
        $sections[] = "Ready to take the next step? Visit [{$brand}]({$siteUrl}) today to speak with our specialists and get a clear, tailored plan.";

        return implode("\n", $sections);
    }

    private function buildTopicSemanticTerms(string $kw, string $niche, ?string $loc): array
    {
        $base = match ($niche) {
            'healthcare' => [
                'home nursing care',
                'elderly care',
                'trained caregivers',
                'patient safety',
                '24/7 home care',
                'post-surgery recovery',
                'transparent pricing',
                'verified staff',
            ],
            'home_service' => [
                'vetted technicians',
                'upfront estimates',
                'home maintenance',
                'service warranty',
                'reliable repair',
                'on-time scheduling',
                'quality workmanship',
            ],
            'ecommerce' => [
                'product quality',
                'customer reviews',
                'fast delivery',
                'transparent pricing',
                'warranty coverage',
                'buyer checklist',
            ],
            default => [
                'transparent pricing',
                'verified reviews',
                'quality standards',
                'reliable support',
                'selection checklist',
                'local specialists',
            ],
        };

        if ($loc) {
            array_unshift($base, strtolower($loc) . ' service');
        }
        return array_values(array_unique($base));
    }

    private function buildTopicOutline(string $kwTitle, string $niche, ?string $loc, string $brand): array
    {
        $locSuffix = $loc ? " in {$loc}" : '';
        if ($niche === 'healthcare') {
            return [
                [
                    'heading' => "What Defines the {$kwTitle}",
                    'level' => 2,
                    'key_points' => ['Background-verified & trained caregiving staff', 'Daily care routines & medication tracking', 'Flexible 8-hour, 12-hour, and 24/7 shift options'],
                ],
                [
                    'heading' => "Key Factors to Check Before Booking Home Care{$locSuffix}",
                    'level' => 2,
                    'key_points' => ['Staff screening and clinical training', 'Backup coverage and emergency coordination', 'Transparent daily and monthly pricing'],
                ],
                [
                    'heading' => "How {$brand} Supports Families at Every Step",
                    'level' => 2,
                    'key_points' => ['Personalized caregiver matching', 'Ongoing care coordinator check-ins', 'Coordinated nursing and transport options'],
                ],
                [
                    'heading' => 'Frequently Asked Questions',
                    'level' => 2,
                    'key_points' => ['Pricing and shift duration', 'Caregiver verification and safety', 'How quickly care can begin'],
                ],
            ];
        }

        return [
            [
                'heading' => "What Sets the {$kwTitle} Apart",
                'level' => 2,
                'key_points' => ['Proven expertise and consistent quality', 'Transparent pricing with zero hidden fees', 'Responsive human support'],
            ],
            [
                'heading' => "Practical Checklist Before You Decide{$locSuffix}",
                'level' => 2,
                'key_points' => ['Compare verified proof and reviews', 'Confirm timelines and service guarantees', 'Avoid common low-cost red flags'],
            ],
            [
                'heading' => "Getting Started with {$brand}",
                'level' => 2,
                'key_points' => ['Clear consultation process', 'Tailored execution for your needs'],
            ],
            [
                'heading' => 'Frequently Asked Questions',
                'level' => 2,
                'key_points' => ['Cost expectations', 'Timeline and booking process', 'Quality assurance'],
            ],
        ];
    }

    private function buildTopicFaqs(string $kw, string $niche, ?string $loc): array
    {
        $brand = $this->website->name;
        $locPhrase = $loc ? " in {$loc}" : '';

        if ($niche === 'healthcare') {
            return [
                [
                    'question' => "How do I choose the {$kw} for an elderly family member?",
                    'answer' => "Start by verifying caregiver training, background checks, and clear shift policies. A trusted provider like {$brand} matches staff to the patient's specific medical and mobility needs and provides ongoing supervision.",
                ],
                [
                    'question' => "What shift options are available for home caregiver services{$locPhrase}?",
                    'answer' => "Most families choose between 8-hour daytime assistance, 12-hour day or night shifts, or full 24/7 live-in home care depending on recovery stage and daily supervision needs.",
                ],
                [
                    'question' => "How quickly can {$brand} arrange a trained caregiver{$locPhrase}?",
                    'answer' => "After a brief consultation to understand the patient's health requirements and preferred schedule, {$brand} typically arranges a verified caregiver within 24 hours.",
                ],
            ];
        }

        return [
            [
                'question' => "How do I evaluate the {$kw} before booking?",
                'answer' => "Compare transparent pricing, verified customer feedback, clear service deliverables, and responsive support rather than picking solely on the lowest quote.",
            ],
            [
                'question' => "What affects the total cost of {$kw}?",
                'answer' => "Pricing depends on project scope, urgency, specialist experience, and ongoing support requirements. Always ask for a written breakdown upfront.",
            ],
            [
                'question' => "How can I get started with {$brand}{$locPhrase}?",
                'answer' => "Reach out through {$brand} with your key requirements and timeline to receive a clear recommendation and next-step plan.",
            ],
        ];
    }

    public function detectGraphicTheme(string $text): string
    {
        $lower = strtolower($text);
        if (preg_match('/baby|nanny|child|newborn|infant|pediatric|babysit|maternity|mother/', $lower)) {
            return 'baby_nanny';
        }
        if (preg_match('/ambulance|medical transport|hospital escort|patient transfer|clinic transfer|escort/', $lower)) {
            return 'medical_transport';
        }
        if (preg_match('/physio|rehab|mobility|stroke recovery|exercise therapy|occupational therapy/', $lower)) {
            return 'physiotherapy';
        }
        if (preg_match('/home nurs|post-?surgery|post-?op|icu|injection|catheter|wound care|clinical nurse|nursing care/', $lower)) {
            return 'home_nursing';
        }
        if (preg_match('/elder|senior|aging parent|dementia|alzheimer|old age|geriatric|caregiver/', $lower)) {
            return 'elderly_care';
        }
        if (preg_match('/nurse|medical|health|patient|hospital|clinic|doctor|therapy|caremate/', $lower)) {
            return 'healthcare';
        }
        if (preg_match('/cost|price|pricing|rate|rates|fee|budget|salary|afford/', $lower)) {
            return 'pricing_guide';
        }
        if (preg_match('/handyman|plumb|repair|clean|electric|ac |hvac|carpenter|paint|renovat|roof|moving|home service/', $lower)) {
            return 'home_service';
        }
        if (preg_match('/real estate|property|apartment|flat|rent|mortgage|housing|interior/', $lower)) {
            return 'real_estate';
        }
        if (preg_match('/seo|keyword|google|traffic|ranking|marketing|backlink|content|analytics|agency/', $lower)) {
            return 'seo_growth';
        }
        if (preg_match('/shop|store|buy|product|ecommerce|fashion|delivery|clothing|gadget/', $lower)) {
            return 'ecommerce';
        }
        if (preg_match('/loan|finance|tax|invest|accounting|bank|insurance/', $lower)) {
            return 'finance';
        }
        if (preg_match('/\bai\b|software|saas|app|code|cloud|developer|tech|automation/', $lower)) {
            return 'tech_ai';
        }
        return 'editorial';
    }

    /**
     * Rank crawled 200-OK website pages by topic-keyword relevance for contextual internal linking.
     * Avoids auth/admin/locale/cart URLs and avoids repeating identical anchor text or query-spam URLs.
     */
    private function selectRelevantInternalLinks(string $topic, int $limit = 4): array
    {
        $pages = CrawledPage::where('website_id', $this->website->id)
            ->where('status_code', 200)
            ->whereNotNull('page_title')
            ->orderByDesc('id')
            ->limit(80)
            ->get(['url', 'page_title']);

        if ($pages->isEmpty()) {
            return [];
        }

        $tokens = array_values(array_filter(
            preg_split('/[^a-z0-9]+/i', strtolower($topic), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            fn ($t) => strlen($t) >= 3 && !in_array($t, self::STOPWORDS, true)
        ));

        $scored = [];
        foreach ($pages as $p) {
            $url = trim((string) $p->url);
            if ($url === '' || preg_match('#/(login|register|signup|admin|logout|locale|password|cart|checkout|api)/?#i', $url)) {
                continue;
            }
            $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?? '/'));
            $query = strtolower((string) (parse_url($url, PHP_URL_QUERY) ?? ''));
            $rawTitle = trim((string) $p->page_title);
            $label = trim(preg_split('/[\|\-–—]/', $rawTitle)[0] ?? $rawTitle);
            if ($label === '' || mb_strlen($label) > 65) {
                continue;
            }

            $haystack = strtolower($path . ' ' . $query . ' ' . $rawTitle);
            $score = 10;

            foreach ($tokens as $tok) {
                if (str_contains($path, $tok)) {
                    $score += 24;
                } elseif (str_contains($haystack, $tok)) {
                    $score += 14;
                }
            }

            // Prefer clean canonical service/core pages over filtered query strings
            if ($query === '') {
                $score += 12;
            } else {
                $score -= 10;
            }
            if ($path === '/' || $path === '') {
                $score -= 6;
            } elseif (preg_match('#^/(services|caregivers|about|how-it-works|pricing|solutions|products)#i', $path)) {
                $score += 8;
            }

            $scored[] = [
                'url' => $url,
                'label' => $label,
                'score' => $score,
            ];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $selected = [];
        $seenLabels = [];
        $seenUrls = [];
        foreach ($scored as $item) {
            $normLabel = strtolower($item['label']);
            $normUrl = rtrim(strtolower($item['url']), '/');
            if (isset($seenLabels[$normLabel]) || isset($seenUrls[$normUrl])) {
                continue;
            }
            $seenLabels[$normLabel] = true;
            $seenUrls[$normUrl] = true;
            $selected[] = ['url' => $item['url'], 'label' => $item['label']];
            if (count($selected) >= $limit) {
                break;
            }
        }

        return $selected;
    }

    private function extractLocation(string $text): ?string
    {
        if (preg_match('/\b(?:in|near|around|at)\s+([a-z][a-z\s]{2,24})$/i', trim($text), $m)) {
            return ucwords(trim($m[1]));
        }
        foreach (['dhaka', 'chittagong', 'sylhet', 'banani', 'gulshan', 'uttara', 'dhanmondi', 'mirpur', 'bangladesh', 'london', 'dubai', 'new york', 'toronto'] as $city) {
            if (str_contains(strtolower($text), $city)) {
                return ucwords($city);
            }
        }
        return null;
    }

    private function inferIntent(string $kw): string
    {
        $l = strtolower($kw);
        if (preg_match('/\b(hire|book|order|buy|near me|service|agency|company|provider)\b/', $l)) {
            return 'commercial';
        }
        if (preg_match('/\b(best|top|compare|review|vs|cost|price)\b/', $l)) {
            return 'commercial';
        }
        return 'informational';
    }

    private function clampSeoTitle(string $title, string $keyword): string
    {
        $t = trim($title);
        if ($t === '') {
            $t = ucwords($keyword) . ': Trusted Guide';
        }
        if (!str_contains(strtolower($t), strtolower($keyword)) && mb_strlen($keyword) <= 45) {
            $t = ucwords($keyword) . ': Complete Guide';
        }
        if (mb_strlen($t) > 60) {
            $t = rtrim(mb_substr($t, 0, 57), " \t\n\r\0\x0B:-|,") . '...';
        }
        return $t;
    }

    private function clampMetaDescription(string $desc, string $keyword): string
    {
        $d = trim($desc);
        if ($d === '' || mb_strlen($d) < 80) {
            $d = "Discover practical tips, verified options, and a clear selection checklist for {$keyword} from {$this->website->name}.";
        }
        if (mb_strlen($d) > 160) {
            $d = rtrim(mb_substr($d, 0, 157), " \t\n\r\0\x0B.,;:") . '...';
        }
        return $d;
    }

    private function isValidBlogProse(string $text): bool
    {
        $trimmed = trim($text);
        if (mb_strlen($trimmed) < 250) {
            return false;
        }
        if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[') || str_contains($trimmed, 'Deterministic studio analysis complete')) {
            return false;
        }
        return str_word_count(strip_tags($trimmed)) >= 120;
    }

    private function gatherLiveSerpContext(string $keyword): array
    {
        $benchmark = [
            'serp_available' => false,
            'competitors_count' => 0,
            'competitors' => [],
            'people_also_ask' => [],
            'related_searches' => [],
        ];
        $terms = [];

        try {
            /** @var SerperProvider $serper */
            $serper = app(SerperProvider::class);
            if (!$serper->isConfigured($this->website->organization_id)) {
                return [$benchmark, $terms];
            }

            $country = strtolower((string) ($this->website->target_country ?: 'us'));
            $lang = strtolower((string) ($this->website->preferred_language ?: 'en'));
            $res = $serper->searchGoogle($keyword, $country, $lang, 6, $this->website->organization_id);

            $organic = is_array($res['organic'] ?? null) ? array_slice($res['organic'], 0, 5) : [];
            $paa = is_array($res['peopleAlsoAsk'] ?? null)
                ? array_values(array_filter(array_map(fn ($x) => trim((string) ($x['question'] ?? '')), array_slice($res['peopleAlsoAsk'], 0, 4))))
                : [];
            $related = is_array($res['relatedSearches'] ?? null)
                ? array_values(array_filter(array_map(fn ($x) => trim((string) ($x['query'] ?? '')), array_slice($res['relatedSearches'], 0, 6))))
                : [];

            $competitors = [];
            $textCorpus = [];
            foreach ($organic as $item) {
                $title = trim((string) ($item['title'] ?? ''));
                $snippet = trim((string) ($item['snippet'] ?? ''));
                $link = trim((string) ($item['link'] ?? ''));
                if ($title !== '') {
                    $competitors[] = [
                        'position' => (int) ($item['position'] ?? (count($competitors) + 1)),
                        'title' => $title,
                        'url' => $link,
                        'domain' => (string) parse_url($link, PHP_URL_HOST),
                        'snippet' => $snippet,
                    ];
                    $textCorpus[] = $title . ' ' . $snippet;
                }
            }

            if (!empty($competitors)) {
                $benchmark = [
                    'serp_available' => true,
                    'competitors_count' => count($competitors),
                    'competitors' => $competitors,
                    'people_also_ask' => $paa,
                    'related_searches' => $related,
                ];
                $terms = $this->extractSemanticTermsFromCorpus(implode(' ', $textCorpus), $keyword, $related);
            }
        } catch (Throwable) {
            // Graceful fallback
        }

        return [$benchmark, $terms];
    }

    private function extractSemanticTermsFromCorpus(string $corpus, string $keyword, array $related): array
    {
        $kwLower = strtolower($keyword);
        $words = preg_split('/[^a-z0-9]+/i', strtolower($corpus), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $counts = [];
        foreach ($words as $w) {
            if (strlen($w) < 4 || is_numeric($w) || in_array($w, self::STOPWORDS, true) || str_contains($kwLower, $w)) {
                continue;
            }
            $counts[$w] = ($counts[$w] ?? 0) + 1;
        }
        arsort($counts);
        $top = array_slice(array_keys($counts), 0, 8);
        return array_values(array_unique(array_merge(array_slice($related, 0, 5), $top)));
    }

    private function weaveRealInternalLinkIfMissing(string $body, ContentBrief $brief): string
    {
        $siteUrl = rtrim((string) ($this->website->target_url ?: "https://{$this->website->domain}"), '/');
        $relevant = $this->selectRelevantInternalLinks((string) ($brief->target_keyword . ' ' . $brief->suggested_title), 1);

        $targetUrl = $relevant[0]['url'] ?? $siteUrl;
        $anchor = $relevant[0]['label'] ?? $this->website->name;

        return rtrim($body) . "\n\nNeed help getting started? Explore [{$anchor}]({$targetUrl}) on **{$this->website->name}**.\n";
    }

    private function stripObviousAiCliches(string $text): string
    {
        $replacements = [
            '/in today\'s fast-paced (digital )?(world|landscape),?\s*/i' => 'Right now, ',
            '/in today\'s digital landscape,?\s*/i' => 'Today, ',
            '/let\'s dive (right )?in[.!]?/i' => 'Here is what matters most.',
            '/delve (deep )?into/i' => 'look closely at',
            '/delving into/i' => 'looking at',
            '/game-?changer/i' => 'major advantage',
            '/unlock the power of/i' => 'get more value from',
            '/unleash the power of/i' => 'make the most of',
            '/it is important to note that\s*/i' => 'Keep in mind that ',
            '/ever-evolving world of\s*/i' => 'changing field of ',
        ];

        foreach ($replacements as $pattern => $rep) {
            $text = preg_replace($pattern, $rep, $text) ?? $text;
        }
        return $text;
    }

    private function inferCategory(ContentBrief $brief): string
    {
        $niche = $this->detectGraphicTheme($brief->target_keyword . ' ' . $brief->suggested_title);
        return match ($niche) {
            'elderly_care' => 'Elderly Care',
            'baby_nanny' => 'Child Care',
            'home_nursing' => 'Home Nursing',
            'medical_transport' => 'Medical Transport',
            'physiotherapy' => 'Physiotherapy & Rehab',
            'healthcare' => 'Care & Wellness',
            'pricing_guide' => 'Cost & Planning',
            'home_service' => 'Home Service Guides',
            'real_estate' => 'Real Estate Guides',
            'seo_growth' => 'SEO & Growth',
            'ecommerce' => 'Buying Guides',
            'finance' => 'Cost & Planning',
            'tech_ai' => 'Tech Insights',
            default => match ($brief->search_intent) {
                'commercial' => 'Buyer Guides',
                'transactional' => 'Services & Solutions',
                default => 'Guides & Insights',
            },
        };
    }
}
