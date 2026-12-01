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
     * Generate a SERP-grounded, competitor-informed SEO Content Brief.
     */
    public function generateBrief(
        string $topic,
        ?string $searchIntent = null,
        int $targetWordCount = 1400,
        ?int $userId = null,
        ?string $sourceType = 'manual',
        ?array $sourceMetadata = null,
        bool $includeLiveSerp = true
    ): ContentBrief {
        $existingPages = CrawledPage::where('website_id', $this->website->id)
            ->whereNotNull('page_title')
            ->orderByDesc('id')
            ->take(20)
            ->get(['url', 'page_title']);

        $internalInventory = $existingPages->map(fn ($p) => ['url' => $p->url, 'title' => $p->page_title])->toArray();

        // Optional live SERP competitor benchmark (uses platform Serper key when configured)
        $serpBenchmark = [
            'serp_available' => false,
            'competitors_count' => 0,
            'competitors' => [],
            'people_also_ask' => [],
            'related_searches' => [],
        ];
        $serpSemanticTerms = [];

        if ($includeLiveSerp && !app()->runningUnitTests()) {
            [$serpBenchmark, $serpSemanticTerms] = $this->gatherLiveSerpContext($topic);
        }

        $systemPrompt = <<<SYS
You are a senior Editorial Director and SEO Content Architect for Web SEO AI.
Generate a deeply researched, human-first SEO Content Brief for a blog post targeting the given keyword/topic.
Requirements:
- Align tightly with real user search intent and competitor SERP gaps.
- Recommend natural internal links ONLY pointing to existing crawled pages provided in the inventory.
- Include realistic, non-generic H2/H3 outline sections with specific practical takeaways and examples.
- Include realistic People-Also-Ask style FAQ pairs that real customers actually search.
- Extract 8-14 natural semantic/NLP terms that help the blog rank organically without keyword stuffing.
SYS;

        $userPrompt = "Target Keyword / Topic: {$topic}\n" .
            "Target Word Count: {$targetWordCount}\n" .
            "Intent Preference: " . ($searchIntent ?? 'Auto-detect') . "\n" .
            "Website: {$this->website->name} ({$this->website->domain})\n" .
            "Target Country / Language: " . ($this->website->target_country ?: 'US') . " / " . ($this->website->preferred_language ?: 'en') . "\n" .
            "Brand Voice: " . ($this->profile?->brand_voice ?? 'Warm, trustworthy, knowledgeable, and genuinely helpful') . "\n" .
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

        $data = $this->ai->generateStructured($systemPrompt, $userPrompt, $jsonSchema, 'brief_generation');

        $aiTerms = is_array($data['semantic_terms'] ?? null) ? $data['semantic_terms'] : [];
        $secondary = is_array($data['secondary_keywords'] ?? null) ? $data['secondary_keywords'] : [];
        $mergedSemantic = array_values(array_unique(array_filter(array_map(
            fn ($t) => trim((string) $t),
            array_merge($serpSemanticTerms, $aiTerms, $secondary)
        ))));
        if (empty($mergedSemantic)) {
            $mergedSemantic = $this->deriveFallbackSemanticTerms($topic);
        }

        $faqItems = is_array($data['faq_items'] ?? null) ? $data['faq_items'] : [];
        if (empty($faqItems) && !empty($serpBenchmark['people_also_ask'])) {
            foreach (array_slice($serpBenchmark['people_also_ask'], 0, 4) as $q) {
                $faqItems[] = [
                    'question' => (string) $q,
                    'answer' => "Provide a clear, practical answer addressing \"{$q}\" tailored to {$this->website->name}'s audience.",
                ];
            }
        }

        $suggestedTitle = trim((string) ($data['suggested_title'] ?? "Practical Guide to {$topic}"));
        $suggestedMeta = trim((string) ($data['suggested_meta_description'] ?? "Discover actionable strategies, tips, and real examples for {$topic} from {$this->website->name}."));

        return ContentBrief::create([
            'organization_id' => $this->website->organization_id,
            'website_id' => $this->website->id,
            'created_by' => $userId,
            'target_keyword' => mb_substr(trim((string) ($data['target_keyword'] ?? strtolower($topic))), 0, 250),
            'secondary_keywords' => array_slice($secondary, 0, 12),
            'search_intent' => $data['search_intent'] ?? ($searchIntent ?? 'informational'),
            'target_audience' => mb_substr((string) ($this->profile?->target_audience ?? 'Readers seeking trustworthy guidance'), 0, 250),
            'content_type' => 'blog_post',
            'source_type' => mb_substr((string) ($sourceType ?: 'manual'), 0, 45),
            'source_metadata' => $sourceMetadata,
            'suggested_title' => mb_substr($suggestedTitle, 0, 250),
            'suggested_meta_description' => mb_substr($suggestedMeta, 0, 250),
            'word_count_target' => max(400, min(5000, (int) ($data['word_count_target'] ?? $targetWordCount))),
            'outline' => $data['outline'] ?? [],
            'internal_link_suggestions' => $data['internal_link_suggestions'] ?? [],
            'faq_items' => $faqItems,
            'serp_benchmark' => $serpBenchmark,
            'semantic_terms' => array_slice($mergedSemantic, 0, 18),
            'status' => ContentBrief::STATUS_DRAFT,
        ]);
    }

    /**
     * Generate length-bounded Page Title and Meta Description variants.
     */
    public function generateTitleAndMeta(string $topic, ?string $contentSnippet = null): array
    {
        $systemPrompt = <<<SYS
You are a meticulous SEO copywriter.
Generate 3 distinct title and meta description candidate pairs for the target topic.
CRITICAL LENGTH CONSTRAINTS:
- Titles MUST be between 40 and 60 characters (optimal SERP pixel display width).
- Meta descriptions MUST be between 140 and 160 characters.
Do not exceed these bounds.
SYS;

        $userPrompt = "Topic: {$topic}\n" .
            "Brand Voice: " . ($this->profile?->brand_voice ?? 'Professional') . "\n" .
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
            $title = trim($c['title'] ?? '');
            if (mb_strlen($title) > 60) {
                $c['title'] = mb_substr($title, 0, 57) . '...';
            }
            $desc = trim($c['meta_description'] ?? '');
            if (mb_strlen($desc) > 160) {
                $c['meta_description'] = mb_substr($desc, 0, 157) . '...';
            }
            $c['title_length'] = mb_strlen($c['title']);
            $c['meta_length'] = mb_strlen($c['meta_description']);
        }

        return $candidates;
    }

    /**
     * Generate a natural, human-sounding, SEO-ready Blog Post Draft from a Content Brief,
     * complete with Branded Banner configuration, Article + FAQPage JSON-LD schema,
     * and Live SEO + Human Naturalness scores.
     */
    public function draftArticle(ContentBrief $brief, ?int $userId = null, array $options = []): ContentArticle
    {
        $tone = trim((string) ($options['tone'] ?? ($this->profile?->brand_voice ?: 'Warm, natural, expert, and human-first')));
        $semanticTerms = is_array($brief->semantic_terms) ? $brief->semantic_terms : [];
        $internalLinks = is_array($brief->internal_link_suggestions) ? $brief->internal_link_suggestions : [];
        $faqItems = is_array($brief->faq_items) ? $brief->faq_items : [];
        $brandKit = BlogPublishingService::resolveBrandKit($this->website);

        $systemPrompt = <<<SYS
You are a seasoned human subject-matter writer crafting an engaging, genuinely helpful blog article for {$this->website->name}.

CRITICAL HUMAN-WRITING & NATURALNESS RULES:
1. Write like a real experienced practitioner talking directly to a reader — clear, grounded, specific, and natural.
2. STRICTLY FORBIDDEN AI CLICHÉS (NEVER use any of these): "in today's fast-paced world", "in today's digital landscape", "delve into", "tapestry", "game-changer", "unlock the power", "unleash", "let's dive in", "ever-evolving", "navigate the complexities", "realm of", "testament to", "in conclusion, it is clear".
3. Vary sentence length naturally: mix crisp short sentences with thoughtful explanations. Keep paragraphs scannable (2-4 lines max).
4. Include concrete scenarios, practical checklists, and honest trade-offs — never vague filler or made-up statistics.
5. Structure cleanly in Markdown: open with a compelling hook paragraph (mention the target keyword naturally within the first 100 words), use clear `##` H2 and `###` H3 subheadings, bulleted/numbered takeaways, weave the provided internal links naturally as Markdown `[anchor](url)` where real URLs exist, and close with a `## Frequently Asked Questions` section plus a helpful next-step call to action for {$this->website->name}.
SYS;

        $userPrompt = "Primary SEO Keyword: {$brief->target_keyword}\n" .
            "Blog Title: {$brief->suggested_title}\n" .
            "Target Word Count: {$brief->word_count_target}\n" .
            "Search Intent: {$brief->search_intent}\n" .
            "Target Country / Language: " . ($this->website->target_country ?: 'US') . " / " . ($this->website->preferred_language ?: 'en') . "\n" .
            "Brand Voice / Tone: {$tone}\n" .
            "Business Context: " . ($this->profile?->business_description ?? $this->website->name) . "\n" .
            "Semantic Terms to weave naturally: " . implode(', ', array_slice($semanticTerms, 0, 14)) . "\n" .
            "Outline: " . json_encode($brief->outline) . "\n" .
            (!empty($internalLinks) ? "Internal Link Opportunities: " . json_encode($internalLinks) . "\n" : '') .
            (!empty($faqItems) ? "FAQ Questions to Answer Clearly: " . json_encode($faqItems) . "\n" : '');

        $body = trim((string) $this->ai->generateText($systemPrompt, $userPrompt, 'article_drafting'));

        if ($body === '' || mb_strlen($body) < 120) {
            $body = $this->buildStructuredNaturalFallbackDraft($brief);
        }

        // Ensure real internal links from crawled site if none exist in generated text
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
            (int) ($brief->word_count_target ?: 1200)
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
            'status' => ContentArticle::STATUS_DRAFT, // Always starts as draft; publishing requires explicit permission!
            'version' => 1,
        ]);

        $article->recordRevision($userId, 'Initial natural SEO blog draft generated');

        return $article;
    }

    /**
     * Real-time Live SEO & Human Naturalness Evaluator (SurferSEO-style).
     */
    public function evaluateArticleSeo(
        string $title,
        string $metaDescription,
        string $body,
        string $targetKeyword,
        array $semanticTerms = [],
        int $wordTarget = 1200
    ): array {
        $plainText = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('/```.*?```/s', ' ', $body))) ?? '');
        $plainLower = strtolower($plainText);
        $kw = strtolower(trim($targetKeyword));
        $wordCount = str_word_count($plainText);

        // Extract H2/H3 headings & links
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

        // Keyword checks
        $kwInTitle = $kw !== '' && str_contains(strtolower($title), $kw);
        $kwInMeta = $kw !== '' && str_contains(strtolower($metaDescription), $kw);
        $first120Words = implode(' ', array_slice(preg_split('/\s+/', $plainLower) ?: [], 0, 120));
        $kwInIntro = $kw !== '' && str_contains($first120Words, $kw);
        $kwInH2 = $kw !== '' && collect($h2List)->contains(fn ($h) => str_contains(strtolower($h), $kw));
        $kwOccurrences = $kw !== '' ? substr_count($plainLower, $kw) : 0;
        $kwWords = max(1, str_word_count($kw));
        $densityPct = $wordCount > 0 ? round((($kwOccurrences * $kwWords) / $wordCount) * 100, 2) : 0.0;
        $densityHealthy = $kw === '' || ($densityPct >= 0.35 && $densityPct <= 2.6);

        // Semantic term coverage
        $termStatus = [];
        $coveredCount = 0;
        foreach (array_slice($semanticTerms, 0, 18) as $term) {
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

        // Readability & scannability
        $sentences = preg_split('/[.!?]+/', $plainText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $avgSentenceLen = count($sentences) > 0 ? round($wordCount / count($sentences), 1) : 0.0;
        $hasFaq = str_contains($plainLower, 'frequently asked') || str_contains($plainLower, '## faq');
        $hasLists = (bool) preg_match('/^(\-|\*|\d+\.)\s+/m', $body);

        // Naturalness / Anti-AI-Cliché Audit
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
        if ($densityPct > 3.2) {
            $naturalness -= 18; // Keyword stuffing hurts naturalness
        }
        if (!$hasLists && $wordCount > 500) {
            $naturalness -= 6;
        }
        $naturalnessScore = max(25, min(100, (int) round($naturalness)));

        // Weighted 10-Point Live SEO Checklist
        $titleLen = mb_strlen(trim($title));
        $metaLen = mb_strlen(trim($metaDescription));
        $targetMin = max(600, (int) round($wordTarget * 0.75));

        $checks = [
            ['id' => 'kw_title', 'label' => 'Primary keyword in Blog Title', 'passed' => $kwInTitle, 'weight' => 14, 'detail' => $kwInTitle ? 'Found in title' : "Add \"{$targetKeyword}\" into title"],
            ['id' => 'title_len', 'label' => 'Title length (35–65 chars)', 'passed' => $titleLen >= 35 && $titleLen <= 65, 'weight' => 8, 'detail' => "{$titleLen} chars"],
            ['id' => 'meta_len', 'label' => 'Meta description (115–165 chars) + keyword', 'passed' => $metaLen >= 115 && $metaLen <= 165 && $kwInMeta, 'weight' => 10, 'detail' => "{$metaLen} chars" . ($kwInMeta ? ' • keyword present' : ' • add keyword')],
            ['id' => 'kw_intro', 'label' => 'Primary keyword in opening 120 words', 'passed' => $kwInIntro, 'weight' => 10, 'detail' => $kwInIntro ? 'Natural intro placement' : 'Mention keyword naturally near the top'],
            ['id' => 'word_depth', 'label' => "Content depth (target ≥ {$targetMin} words)", 'passed' => $wordCount >= $targetMin, 'weight' => 14, 'detail' => "{$wordCount} / {$wordTarget} words"],
            ['id' => 'headings', 'label' => 'Structured H2/H3 subheadings (≥ 3 H2s)', 'passed' => count($h2List) >= 3, 'weight' => 10, 'detail' => count($h2List) . ' H2, ' . count($h3List) . ' H3' . ($kwInH2 ? ' • keyword in H2' : '')],
            ['id' => 'density', 'label' => 'Natural keyword density (0.35%–2.6%)', 'passed' => $densityHealthy, 'weight' => 8, 'detail' => "{$densityPct}% ({$kwOccurrences}x)"],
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
        // Partial credit for semantic terms & word count so live progress feels smooth
        if (!$checks[4]['passed'] && $wordCount > 250) {
            $seoScore += (int) min(10, round(($wordCount / max(1, $targetMin)) * 10));
        }
        if (!$checks[7]['passed'] && $termCoveragePct > 0) {
            $seoScore += (int) round(($termCoveragePct / 100) * 8);
        }

        $seoScore = max(0, min(100, $seoScore));
        $readingMinutes = max(1, (int) ceil($wordCount / 210));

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
     * AI Inline Editorial Assistant for an existing article:
     * humanize, expand, inject_links, add_faq, regenerate_schema.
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
                'summary' => 'Regenerated Article + FAQPage JSON-LD schema.',
            ];
        }

        if ($action === 'inject_links') {
            $pages = CrawledPage::where('website_id', $this->website->id)
                ->where('status_code', 200)
                ->whereNotNull('page_title')
                ->orderByDesc('id')
                ->limit(8)
                ->get(['url', 'page_title']);

            $added = [];
            foreach ($pages as $p) {
                $url = trim((string) $p->url);
                if ($url === '' || str_contains($body, $url)) {
                    continue;
                }
                $anchor = trim(preg_split('/[\|\-–—]/', (string) $p->page_title)[0] ?? (string) $p->page_title);
                if ($anchor !== '' && mb_strlen($anchor) <= 75) {
                    $added[] = "- [{$anchor}]({$url})";
                }
                if (count($added) >= 3) {
                    break;
                }
            }

            if (!empty($added)) {
                $section = "\n\n### Helpful Resources on {$this->website->name}\n" . implode("\n", $added) . "\n";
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
                'summary' => 'All top crawled site pages are already linked or no crawled pages found yet.',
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
                'summary' => 'Added natural Frequently Asked Questions section.',
            ];
        }

        // LLM-powered rewrite actions: humanize | expand
        if ($action === 'humanize') {
            $sys = "You are a human senior editor. Rewrite the provided Markdown blog post so it sounds 100% natural, warm, grounded, and written by a real domain expert. Remove all robotic AI clichés ('delve into', 'tapestry', 'game-changer', 'in today's fast-paced world', 'let's dive in', etc.). Preserve all Markdown headings, links, factual accuracy, and the target keyword \"{$kw}\". Return ONLY the revised Markdown body.";
        } else {
            $sys = "You are a senior content editor. Expand the provided Markdown blog post with deeper practical insights, concrete step-by-step examples, and a helpful comparison or checklist while keeping a natural human voice. Preserve existing headings and links. Return ONLY the expanded Markdown body.";
        }

        $usr = ($customInstruction ? "Additional Instruction: {$customInstruction}\n\n" : '') .
            "Target Keyword: {$kw}\n\nCurrent Article Markdown:\n{$body}";

        $revised = trim((string) $this->ai->generateText($sys, $usr, "article_{$action}"));
        if ($revised !== '' && mb_strlen($revised) >= 120) {
            // Strip any remaining obvious clichés deterministically
            if ($action === 'humanize') {
                $revised = $this->stripObviousAiCliches($revised);
            }
            return [
                'action' => $action,
                'content_body' => $revised,
                'summary' => $action === 'humanize'
                    ? 'Humanized article tone and removed AI cliché phrasing.'
                    : 'Expanded article with deeper practical examples and takeaways.',
            ];
        }

        // Deterministic fallback if AI provider is offline/sandboxed
        if ($action === 'humanize') {
            $cleaned = $this->stripObviousAiCliches($body);
            return [
                'action' => $action,
                'content_body' => $cleaned,
                'summary' => 'Cleaned robotic AI cliché phrases for more natural flow.',
            ];
        }

        return [
            'action' => $action,
            'content_body' => $body,
            'summary' => 'Article preserved (configure an AI provider key in Admin/Settings for full AI rewriting).',
        ];
    }

    /**
     * Build valid Article + FAQPage JSON-LD schema for the blog post.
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
                    'logo' => !empty($brandKit['logo_url']) ? ['@type' => 'ImageObject', 'url' => $brandKit['logo_url']] : null,
                ]),
                'datePublished' => now()->toIso8601String(),
                'dateModified' => now()->toIso8601String(),
                'wordCount' => str_word_count(strip_tags($body)),
            ],
        ];

        // Extract Q&As from FAQ items or Markdown headings ending with ?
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
     * Build default company-branded blog cover banner config.
     */
    public function buildDefaultBannerConfig(
        string $title,
        string $keyword,
        string $category,
        int $wordCount,
        array $brandKit
    ): array {
        $readingMins = max(1, (int) ceil($wordCount / 210));
        return [
            'template' => $brandKit['default_banner_template'] ?? 'editorial_dark',
            'headline' => mb_substr($title, 0, 95),
            'subtitle' => 'Insights & Practical Guide • ' . ucwords(mb_substr($keyword, 0, 48)),
            'badge_text' => strtoupper(mb_substr($category ?: 'SEO GUIDE', 0, 28)),
            'reading_time' => "{$readingMins} min read",
            'brand_name' => $brandKit['brand_name'] ?: $this->website->name,
            'domain' => $this->website->domain,
            'logo_url' => $brandKit['logo_url'] ?? null,
            'primary_color' => $brandKit['primary_color'] ?? '#10b981',
            'accent_color' => $brandKit['accent_color'] ?? '#3b82f6',
            'background_color' => $brandKit['background_color'] ?? '#09090b',
            'author_name' => $brandKit['author_name'] ?? ($this->website->name . ' Editorial Team'),
        ];
    }

    /**
     * Quality controls validating structure, language, and search intent alignment.
     */
    public function performQualityCheck(string $title, string $body): array
    {
        $score = 90;
        $notes = [];

        $wordCount = str_word_count(strip_tags($body));
        if ($wordCount < 400) {
            $score -= 20;
            $notes[] = [
                'type' => 'thin_content',
                'severity' => 'warning',
                'message' => "Draft is relatively short ({$wordCount} words). Consider adding practical examples.",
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
                'message' => 'AI stock phrases detected (' . implode(', ', array_slice($cliches, 0, 3)) . '). Use "Humanize Tone" to make it sound completely natural.',
            ];
        }

        return [
            'score' => max(40, min(100, $score)),
            'notes' => $notes,
        ];
    }

    /**
     * Generate genuine FAQs for a topic or page.
     */
    public function generateFaqs(string $topic): array
    {
        $systemPrompt = "Generate 4 realistic, helpful FAQ pairs for '{$topic}'. Write direct, human-sounding answers. Format as clean JSON.";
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

    /**
     * Analyze content gaps between website business goals and existing crawled inventory.
     */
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
                ? array_values(array_filter(array_map(fn ($x) => trim((string) ($x['question'] ?? '')), array_slice($res['peopleAlsoAsk'], 0, 5))))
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
            // Gracefully fall back without blocking brief generation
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
        return array_values(array_unique(array_merge(array_slice($related, 0, 6), $top)));
    }

    private function deriveFallbackSemanticTerms(string $topic): array
    {
        $clean = trim(strtolower($topic));
        return [
            $clean,
            "{$clean} checklist",
            "{$clean} cost",
            "{$clean} benefits",
            "how to choose {$clean}",
            "{$clean} best practices",
        ];
    }

    private function buildStructuredNaturalFallbackDraft(ContentBrief $brief): string
    {
        $title = $brief->suggested_title;
        $kw = $brief->target_keyword;
        $siteName = $this->website->name;
        $sections = is_array($brief->outline) ? $brief->outline : [];
        $faqs = is_array($brief->faq_items) ? $brief->faq_items : [];

        $lines = [
            "# {$title}",
            '',
            "Choosing the right approach to **{$kw}** rarely comes down to guesswork. Most readers looking into {$kw} want clear, practical answers they can apply right away—without wading through vague marketing claims. In this guide, the team at {$siteName} breaks down what actually matters, common pitfalls to avoid, and a step-by-step checklist you can rely on.",
            '',
        ];

        if (!empty($sections)) {
            foreach ($sections as $sec) {
                $heading = trim((string) ($sec['heading'] ?? 'Key Considerations'));
                $points = is_array($sec['key_points'] ?? null) ? $sec['key_points'] : [];
                $lines[] = "## {$heading}";
                $lines[] = '';
                $lines[] = "When evaluating {$heading} for {$kw}, focus on measurable outcomes and consistency. Below are the specific details that separate dependable results from costly rework:";
                $lines[] = '';
                foreach ($points as $pt) {
                    $lines[] = '- ' . trim((string) $pt);
                }
                $lines[] = '';
            }
        } else {
            $lines[] = "## Why {$kw} Matters Right Now";
            $lines[] = '';
            $lines[] = "Understanding the core fundamentals of {$kw} helps you make faster, smarter decisions and avoid hidden costs.";
            $lines[] = '';
            $lines[] = "## Step-by-Step Checklist for Getting Started";
            $lines[] = '';
            $lines[] = "1. Clarify your exact goal and timeline before comparing options.";
            $lines[] = "2. Verify real proof, transparent pricing, and quality standards.";
            $lines[] = "3. Start with a focused pilot, measure results, and refine from there.";
            $lines[] = '';
            $lines[] = "## Common Mistakes to Avoid";
            $lines[] = '';
            $lines[] = "- Focusing only on upfront price instead of long-term reliability.";
            $lines[] = "- Skipping clear expectations, documentation, and follow-up support.";
            $lines[] = '';
        }

        if (!empty($faqs)) {
            $lines[] = '## Frequently Asked Questions';
            $lines[] = '';
            foreach ($faqs as $f) {
                $q = trim((string) ($f['question'] ?? ''));
                $a = trim((string) ($f['answer'] ?? ''));
                if ($q !== '' && $a !== '') {
                    $lines[] = "### {$q}";
                    $lines[] = $a;
                    $lines[] = '';
                }
            }
        }

        $siteUrl = rtrim((string) ($this->website->target_url ?: "https://{$this->website->domain}"), '/');
        $lines[] = '## Final Thoughts';
        $lines[] = '';
        $lines[] = "Getting {$kw} right is much easier when you follow a clear process and work with specialists who know the nuances firsthand. If you need tailored support, explore [our services at {$siteName}]({$siteUrl}) to see how we can help.";

        return implode("\n", $lines);
    }

    private function weaveRealInternalLinkIfMissing(string $body, ContentBrief $brief): string
    {
        $siteUrl = rtrim((string) ($this->website->target_url ?: "https://{$this->website->domain}"), '/');
        $firstPage = CrawledPage::where('website_id', $this->website->id)
            ->where('status_code', 200)
            ->whereNotNull('page_title')
            ->orderByDesc('id')
            ->first(['url', 'page_title']);

        $targetUrl = $firstPage?->url ?: $siteUrl;
        $anchor = $firstPage?->page_title
            ? trim(preg_split('/[\|\-–—]/', (string) $firstPage->page_title)[0] ?? (string) $firstPage->page_title)
            : $this->website->name;

        return rtrim($body) . "\n\n---\n\n*Want help putting this into action? Explore [{$anchor}]({$targetUrl}) on {$this->website->name}.*\n";
    }

    private function stripObviousAiCliches(string $text): string
    {
        $replacements = [
            '/in today\'s fast-paced (digital )?(world|landscape),?\s*/i' => 'Right now, ',
            '/in today\'s digital landscape,?\s*/i' => 'Today, ',
            '/let\'s dive (right )?in[.!]?/i' => 'Here is how it works.',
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
        return match ($brief->search_intent) {
            'commercial' => 'Buyer Guides',
            'transactional' => 'Services & Solutions',
            'navigational' => 'Resources',
            default => 'Guides & Insights',
        };
    }
}
