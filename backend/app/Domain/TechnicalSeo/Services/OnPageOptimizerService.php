<?php

namespace App\Domain\TechnicalSeo\Services;

use App\Domain\Competitors\Providers\SerperProvider;
use App\Domain\Competitors\Support\CountryCatalog;
use App\Domain\ContentStudio\ContentStrategist;
use App\Domain\Crawler\UrlSecurityValidator;
use App\Domain\RankChecker\SerpCreditService;
use App\Models\AiRecommendation;
use App\Models\ContentBrief;
use App\Models\OnpageSeoAudit;
use App\Models\PlatformApiKey;
use App\Models\Website;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Competitor-Benchmarked Per-Page On-Page SEO Grader & SERP Optimizer.
 *
 * Inspects a live URL against a target keyword across 16 weighted On-Page SEO checks,
 * benchmarks word count, heading depth, schema types, and missing semantic/NLP terms
 * against live Top-5 SERP competitors (when Serper is configured), generates copy-ready
 * <title>, <meta description>, <h1>, and <h2> rewrites, and pushes fixes straight to SEO Action Plan.
 */
class OnPageOptimizerService
{
    private const STOPWORDS = [
        'the', 'and', 'for', 'with', 'that', 'this', 'from', 'your', 'you', 'are', 'our', 'can', 'will',
        'have', 'has', 'was', 'were', 'been', 'not', 'but', 'all', 'any', 'more', 'most', 'into', 'out',
        'about', 'also', 'than', 'then', 'when', 'what', 'where', 'which', 'who', 'why', 'how', 'their',
        'there', 'these', 'those', 'they', 'them', 'here', 'just', 'like', 'only', 'over', 'such', 'very',
        'get', 'make', 'best', 'top', 'new', 'one', 'two', 'use', 'using', 'used', 'well', 'each', 'some',
        'home', 'page', 'click', 'read', 'view', 'contact', 'menu', 'search', 'skip', 'content', 'privacy',
        'policy', 'terms', 'copyright', 'rights', 'reserved', 'login', 'sign', 'email', 'phone', 'call',
    ];

    public function __construct(
        private SerperProvider $serperProvider,
        private SerpCreditService $serpCreditService
    ) {
    }

    public function analyzePage(
        Website $website,
        string $targetKeyword,
        ?string $url = null,
        ?string $country = null,
        ?string $language = null,
        ?int $userId = null,
        bool $skipExternalHttp = false
    ): OnpageSeoAudit {
        $keyword = trim($targetKeyword);
        $targetUrl = $this->normalizeTargetUrl($website, $url);
        $countryCode = strtoupper(trim((string) ($country ?: ($website->target_country ?: 'US'))));
        $langCode = strtolower(trim((string) ($language ?: ($website->preferred_language ?: 'en'))));

        // 1. Fetch & parse target page live HTML
        $pageData = $skipExternalHttp
            ? $this->emptyParsedPage($targetUrl)
            : $this->fetchAndParsePage($targetUrl, $website->domain);

        // 2. Fetch live Top-5 SERP competitors (when Serper is configured) & inspect Top 3 HTML
        $serpBenchmark = [
            'serp_available' => false,
            'competitors_analyzed' => 0,
            'avg_word_count' => null,
            'avg_h2_count' => null,
            'common_schema_types' => [],
            'competitors' => [],
        ];
        $missingSemanticTerms = [];

        if (!$skipExternalHttp && $this->serperProvider->isConfigured($website->organization_id)) {
            $serpResult = $this->fetchSerpCompetitors($website, $keyword, $countryCode, $langCode, $userId);
            if (!empty($serpResult['competitors'])) {
                $serpBenchmark = $serpResult['benchmark'];
                $missingSemanticTerms = $this->computeMissingSemanticTerms(
                    $pageData['plain_text'] ?? '',
                    $serpResult['competitor_texts'] ?? [],
                    $keyword
                );
            }
        }

        // 3. Evaluate 16-Point Weighted On-Page SEO Audit Checklist
        $eval = $this->evaluateChecklist($pageData, $targetUrl, $keyword, $serpBenchmark);

        // 4. Generate concrete copy-ready rewrites + numbered step-by-step fix plan
        $rewrites = $this->buildRecommendedRewrites(
            $website,
            $pageData,
            $targetUrl,
            $keyword,
            $eval['checklist'],
            $missingSemanticTerms,
            $serpBenchmark
        );

        return OnpageSeoAudit::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'url' => $targetUrl,
            'target_keyword' => mb_substr($keyword, 0, 250),
            'country' => mb_substr($countryCode, 0, 10),
            'language' => mb_substr($langCode, 0, 10),
            'onpage_score' => round(min(100, max(0, (float) $eval['score'])), 2),
            'grade' => mb_substr((string) $eval['grade'], 0, 10),
            'current_title' => $pageData['title'],
            'current_meta_description' => $pageData['meta_description'],
            'current_h1' => $pageData['h1'],
            'word_count' => max(0, (int) $pageData['word_count']),
            'keyword_count' => max(0, (int) $eval['keyword_count']),
            'keyword_density_pct' => round(min(999.99, max(0, (float) $eval['keyword_density_pct'])), 2),
            'readability_score' => $pageData['readability_score'] !== null ? round(min(999.99, max(-999.99, (float) $pageData['readability_score'])), 2) : null,
            'internal_links_count' => min(32767, max(0, (int) $pageData['internal_links_count'])),
            'external_links_count' => min(32767, max(0, (int) $pageData['external_links_count'])),
            'images_count' => min(32767, max(0, (int) $pageData['images_count'])),
            'images_missing_alt' => min(32767, max(0, (int) $pageData['images_missing_alt'])),
            'serp_benchmark' => $serpBenchmark,
            'checklist' => $eval['checklist'],
            'missing_semantic_terms' => $missingSemanticTerms,
            'recommended_rewrites' => $rewrites,
            'data_source' => $serpBenchmark['serp_available'] ? 'live_html_and_serp' : 'live_html',
            'analyzed_at' => now(),
        ]);
    }

    /**
     * Push an On-Page SEO Optimization Audit directly into SEO Action Plan (`ai_recommendations`).
     */
    public function pushToActionPlan(Website $website, OnpageSeoAudit $audit, ?int $userId = null): AiRecommendation
    {
        $rewrites = is_array($audit->recommended_rewrites) ? $audit->recommended_rewrites : [];
        $steps = is_array($rewrites['step_by_step_plan'] ?? null) ? $rewrites['step_by_step_plan'] : [];
        $numbered = [];
        foreach ($steps as $i => $s) {
            $numbered[] = ($i + 1) . '. ' . $s;
        }

        $failedChecks = collect($audit->checklist ?? [])->where('passed', false)->pluck('label')->values()->toArray();
        $impact = $audit->onpage_score < 60 ? 9 : ($audit->onpage_score < 80 ? 8 : 6);
        $confidence = 9;
        $effort = 3;
        $risk = 1;

        $recAttrs = [
            'title' => mb_substr("[On-Page SEO] Optimize \"{$audit->target_keyword}\" ({$audit->grade} / {$audit->onpage_score}/100) on " . (parse_url($audit->url, PHP_URL_PATH) ?: '/'), 0, 245),
            'category' => 'content',
            'affected_url' => mb_substr($audit->url, 0, 250),
            'evidence' => [
                'onpage_audit_id' => $audit->id,
                'target_keyword' => $audit->target_keyword,
                'onpage_score' => $audit->onpage_score,
                'grade' => $audit->grade,
                'failed_checks' => $failedChecks,
                'missing_semantic_terms' => array_slice($audit->missing_semantic_terms ?? [], 0, 12),
                'recommended_title' => $rewrites['recommended_title'] ?? null,
                'recommended_meta_description' => $rewrites['recommended_meta_description'] ?? null,
                'recommended_h1' => $rewrites['recommended_h1'] ?? null,
            ],
            'recommended_action' => "Upgrade On-Page SEO for \"{$audit->target_keyword}\" on {$audit->url} (Current Score: {$audit->onpage_score}/100, Grade {$audit->grade}).\n\nRecommended Title: " . ($rewrites['recommended_title'] ?? '') . "\nRecommended Meta: " . ($rewrites['recommended_meta_description'] ?? '') . "\nRecommended H1: " . ($rewrites['recommended_h1'] ?? '') . "\n\nStep-by-Step Optimization Plan:\n" . implode("\n", $numbered),
            'reasoning_summary' => count($failedChecks) . ' On-Page SEO optimization gaps detected for "' . $audit->target_keyword . '": ' . implode(', ', array_slice($failedChecks, 0, 5)) . '.',
            'expected_benefit' => "Closing these on-page relevance & semantic coverage gaps strengthens ranking eligibility for \"{$audit->target_keyword}\" and raises organic CTR.",
            'confidence_level' => 'high',
            'effort' => 'low',
            'risk_level' => 'low',
            'required_permissions' => 'editor',
            'verification_procedure' => "Publish the updated Title, Meta Description, H1, semantic H2 sections, and alt tags on {$audit->url}, then re-run Technical & On-Page → On-Page Grader to confirm Score ≥ 85 (Grade A).",
            'impact_score' => $impact,
            'confidence_score' => $confidence,
            'effort_score' => $effort,
            'risk_score' => $risk,
            'priority_score' => AiRecommendation::calculatePriority($impact, $confidence, $effort, $risk),
        ];

        if ($audit->saved_recommendation_id) {
            $existing = AiRecommendation::find($audit->saved_recommendation_id);
            if ($existing) {
                $existing->update($recAttrs);
                return $existing->fresh();
            }
        }

        $rec = AiRecommendation::create(array_merge($recAttrs, [
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'status' => AiRecommendation::STATUS_PROPOSED,
        ]));

        $audit->update(['saved_recommendation_id' => $rec->id]);
        return $rec;
    }

    public function sendToContentStudio(Website $website, OnpageSeoAudit $audit, ?int $userId = null): ContentBrief
    {
        $targetWords = max(1200, (int) ($audit->serp_benchmark['avg_word_count'] ?? 1500));
        $strategist = new ContentStrategist($website);
        $brief = $strategist->generateBrief(
            $audit->target_keyword,
            'commercial',
            min(3500, $targetWords),
            $userId
        );

        $audit->update(['saved_brief_id' => $brief->id]);
        return $brief;
    }

    private function fetchAndParsePage(string $url, string $siteDomain): array
    {
        $empty = $this->emptyParsedPage($url);
        try {
            if (!app()->runningUnitTests()) {
                UrlSecurityValidator::validate($url);
            }
            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiOnPageBot/2.0)',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
            ])->timeout(10)->get($url);

            if (!$res->successful()) {
                $empty['error'] = "HTTP {$res->status()}";
                return $empty;
            }

            return $this->parseHtml($res->body(), $url, $siteDomain);
        } catch (Throwable $e) {
            $empty['error'] = $e->getMessage();
            return $empty;
        }
    }

    private function parseHtml(string $html, string $url, string $siteDomain): array
    {
        $title = preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)
            ? trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5))
            : null;

        $metaDesc = null;
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $mm)
            || preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $html, $mm)) {
            $metaDesc = trim(html_entity_decode($mm[1], ENT_QUOTES | ENT_HTML5));
        }

        $canonical = null;
        if (preg_match('/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/is', $html, $cm)
            || preg_match('/<link[^>]+href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\']/is', $html, $cm)) {
            $canonical = trim($cm[1]);
        }

        $hasViewport = (bool) preg_match('/<meta[^>]+name=["\']viewport["\']/i', $html);

        preg_match_all('/<h1[^>]*>(.*?)<\/h1>/is', $html, $h1Matches);
        $h1List = array_values(array_filter(array_map(fn ($v) => trim(html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5)), $h1Matches[1] ?? [])));

        preg_match_all('/<h2[^>]*>(.*?)<\/h2>/is', $html, $h2Matches);
        $h2List = array_values(array_filter(array_map(fn ($v) => trim(html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5)), $h2Matches[1] ?? [])));

        preg_match_all('/<h3[^>]*>(.*?)<\/h3>/is', $html, $h3Matches);
        $h3List = array_values(array_filter(array_map(fn ($v) => trim(html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5)), $h3Matches[1] ?? [])));

        // Extract Schema.org JSON-LD types
        $schemaTypes = [];
        if (preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $sm)) {
            foreach ($sm[1] as $rawJson) {
                $decoded = json_decode(trim($rawJson), true);
                if (!is_array($decoded)) {
                    continue;
                }
                $nodes = isset($decoded['@graph']) && is_array($decoded['@graph'])
                    ? $decoded['@graph']
                    : (array_is_list($decoded) ? $decoded : [$decoded]);
                foreach ($nodes as $node) {
                    if (is_array($node) && !empty($node['@type'])) {
                        foreach ((is_array($node['@type']) ? $node['@type'] : [$node['@type']]) as $t) {
                            $schemaTypes[] = trim((string) $t);
                        }
                    }
                }
            }
        }

        // Images & alt attributes
        preg_match_all('/<img\b[^>]*>/i', $html, $imgMatches);
        $imgs = $imgMatches[0] ?? [];
        $missingAlt = 0;
        $altTexts = [];
        foreach ($imgs as $tag) {
            if (preg_match('/\balt\s*=\s*["\']([^"\']*)["\']/i', $tag, $am) && trim($am[1]) !== '') {
                $altTexts[] = trim($am[1]);
            } else {
                $missingAlt++;
            }
        }

        // Internal vs external links
        preg_match_all('/<a[^>]+href=["\']([^"\'#]+)["\']/i', $html, $linkMatches);
        $internalLinks = 0;
        $externalLinks = 0;
        $baseHost = preg_replace('/^www\./i', '', strtolower((string) (parse_url($url, PHP_URL_HOST) ?: $siteDomain)));
        foreach ($linkMatches[1] ?? [] as $href) {
            $href = trim($href);
            if ($href === '' || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:') || str_starts_with($href, 'javascript:')) {
                continue;
            }
            if (str_starts_with($href, '/')) {
                $internalLinks++;
            } else {
                $h = preg_replace('/^www\./i', '', strtolower((string) parse_url($href, PHP_URL_HOST)));
                if ($h === $baseHost || str_ends_with($h, '.' . $baseHost)) {
                    $internalLinks++;
                } elseif ($h !== '') {
                    $externalLinks++;
                }
            }
        }

        // Clean body text excluding scripts/styles/svg/noscript
        $bodyHtml = preg_match('/<body[^>]*>(.*?)<\/body>/is', $html, $bm) ? $bm[1] : $html;
        $cleanBody = preg_replace('/<(script|style|noscript|svg)[^>]*>.*?<\/\1>/is', ' ', $bodyHtml) ?? $bodyHtml;
        $plainText = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($cleanBody), ENT_QUOTES | ENT_HTML5)) ?? '');
        $words = preg_split('/\s+/', $plainText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $wordCount = count($words);
        $first100Words = implode(' ', array_slice($words, 0, 100));

        // Approximate Flesch Reading Ease
        $sentences = max(1, preg_match_all('/[.!?]+/', $plainText));
        $syllables = max(1, (int) round(strlen(preg_replace('/[^a-zA-Z]/', '', $plainText) ?? '') / 3.1));
        $readability = $wordCount >= 30
            ? round(max(0, min(100, 206.835 - 1.015 * ($wordCount / $sentences) - 84.6 * ($syllables / $wordCount))), 1)
            : null;

        return [
            'fetched' => true,
            'title' => $title,
            'meta_description' => $metaDesc,
            'canonical' => $canonical,
            'has_viewport' => $hasViewport,
            'h1' => $h1List[0] ?? null,
            'h1_count' => count($h1List),
            'h2_list' => $h2List,
            'h3_list' => $h3List,
            'schema_types' => array_values(array_unique($schemaTypes)),
            'images_count' => count($imgs),
            'images_missing_alt' => $missingAlt,
            'alt_texts' => $altTexts,
            'internal_links_count' => $internalLinks,
            'external_links_count' => $externalLinks,
            'word_count' => $wordCount,
            'first_100_words' => $first100Words,
            'plain_text' => $plainText,
            'readability_score' => $readability,
            'error' => null,
        ];
    }

    private function fetchSerpCompetitors(Website $website, string $keyword, string $country, string $language, ?int $userId): array
    {
        $candidates = $this->serperProvider->resolveCandidateKeys($website->organization_id);
        if (empty($candidates)) {
            return ['competitors' => []];
        }

        $baseUrl = rtrim((string) config('competitors.providers.serper.base_url', 'https://google.serper.dev'), '/');
        $gl = CountryCatalog::gl($country);
        $organic = [];

        foreach ($candidates as $cand) {
            try {
                $res = Http::withHeaders([
                    'X-API-KEY' => $cand['key'],
                    'Content-Type' => 'application/json',
                ])->timeout(12)->post("{$baseUrl}/search", [
                    'q' => $keyword,
                    'gl' => $gl,
                    'hl' => $language,
                    'num' => 8,
                ]);

                if ($res->successful()) {
                    $organic = $res->json('organic') ?? [];
                    if ($cand['model'] instanceof PlatformApiKey) {
                        $cand['model']->recordUsage(1);
                    }
                    $this->serpCreditService->recordUsage(
                        $website,
                        $userId,
                        $cand['model'] instanceof PlatformApiKey ? $cand['model']->id : null,
                        'serper_onpage_serp',
                        $keyword,
                        $country,
                        8,
                        1,
                        false,
                        (string) $cand['source']
                    );
                    break;
                }
            } catch (Throwable) {
                continue;
            }
        }

        $targetDom = preg_replace('/^www\./i', '', strtolower((string) $website->domain));
        $competitors = [];
        $competitorTexts = [];
        $wordCounts = [];
        $h2Counts = [];
        $schemaPool = [];

        foreach ($organic as $item) {
            $link = trim((string) ($item['link'] ?? ''));
            if ($link === '') {
                continue;
            }
            $host = preg_replace('/^www\./i', '', strtolower((string) parse_url($link, PHP_URL_HOST)));
            if ($host === '' || $host === $targetDom || str_ends_with($host, '.' . $targetDom)) {
                continue;
            }

            $compEntry = [
                'position' => (int) ($item['position'] ?? (count($competitors) + 1)),
                'title' => trim((string) ($item['title'] ?? '')),
                'url' => $link,
                'domain' => $host,
                'word_count' => null,
                'h2_count' => null,
                'schema_types' => [],
            ];

            // Fetch real HTML of top 3 SERP rivals for deep semantic & word-count benchmarking
            if (count($competitors) < 3) {
                $parsed = $this->fetchAndParsePage($link, $host);
                if (!empty($parsed['fetched']) && $parsed['word_count'] > 50) {
                    $compEntry['word_count'] = $parsed['word_count'];
                    $compEntry['h2_count'] = count($parsed['h2_list']);
                    $compEntry['schema_types'] = $parsed['schema_types'];
                    $wordCounts[] = $parsed['word_count'];
                    $h2Counts[] = count($parsed['h2_list']);
                    $schemaPool = array_merge($schemaPool, $parsed['schema_types']);
                    $competitorTexts[] = $parsed['plain_text'] . ' ' . implode(' ', $parsed['h2_list']) . ' ' . ($parsed['title'] ?? '');
                }
            }

            $competitors[] = $compEntry;
            if (count($competitors) >= 5) {
                break;
            }
        }

        return [
            'competitors' => $competitors,
            'competitor_texts' => $competitorTexts,
            'benchmark' => [
                'serp_available' => !empty($competitors),
                'competitors_analyzed' => count($competitors),
                'avg_word_count' => !empty($wordCounts) ? (int) round(array_sum($wordCounts) / count($wordCounts)) : null,
                'avg_h2_count' => !empty($h2Counts) ? (int) round(array_sum($h2Counts) / count($h2Counts)) : null,
                'common_schema_types' => array_slice(array_keys(array_count_values($schemaPool)), 0, 6),
                'competitors' => $competitors,
            ],
        ];
    }

    private function computeMissingSemanticTerms(string $targetText, array $competitorTexts, string $keyword): array
    {
        if (empty($competitorTexts)) {
            return [];
        }

        $targetLower = strtolower($targetText);
        $kwTokens = array_filter(preg_split('/[^a-z0-9]+/i', strtolower($keyword), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $termDocFreq = [];

        foreach ($competitorTexts as $doc) {
            $tokens = preg_split('/[^a-z0-9]+/i', strtolower($doc), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $seenInDoc = [];
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $w1 = $tokens[$i];
                if (strlen($w1) >= 4 && !in_array($w1, self::STOPWORDS, true) && !is_numeric($w1) && !in_array($w1, $kwTokens, true)) {
                    $seenInDoc[$w1] = true;
                }
                if ($i + 1 < $count) {
                    $w2 = $tokens[$i + 1];
                    if (strlen($w1) >= 3 && strlen($w2) >= 3 && !in_array($w1, self::STOPWORDS, true) && !in_array($w2, self::STOPWORDS, true) && !is_numeric($w1) && !is_numeric($w2)) {
                        $bigram = "{$w1} {$w2}";
                        if (!str_contains(strtolower($keyword), $bigram)) {
                            $seenInDoc[$bigram] = true;
                        }
                    }
                }
            }

            foreach (array_keys($seenInDoc) as $term) {
                $termDocFreq[$term] = ($termDocFreq[$term] ?? 0) + 1;
            }
        }

        arsort($termDocFreq);
        $missing = [];
        $minDocs = count($competitorTexts) >= 2 ? 2 : 1;

        foreach ($termDocFreq as $term => $freq) {
            if ($freq < $minDocs) {
                continue;
            }
            if (!str_contains($targetLower, $term)) {
                $missing[] = [
                    'term' => $term,
                    'used_by_rivals' => $freq,
                    'total_rivals' => count($competitorTexts),
                ];
            }
            if (count($missing) >= 15) {
                break;
            }
        }

        return $missing;
    }

    private function evaluateChecklist(array $page, string $url, string $keyword, array $serpBenchmark): array
    {
        $kwLower = strtolower($keyword);
        $kwWords = array_values(array_filter(preg_split('/[^a-z0-9]+/i', $kwLower, -1, PREG_SPLIT_NO_EMPTY) ?: [], fn ($w) => strlen($w) >= 3));

        $containsKw = function (?string $text) use ($kwLower, $kwWords): bool {
            if (!$text) {
                return false;
            }
            $t = strtolower($text);
            if (str_contains($t, $kwLower)) {
                return true;
            }
            if (count($kwWords) >= 2) {
                $hits = 0;
                foreach ($kwWords as $w) {
                    if (str_contains($t, $w)) {
                        $hits++;
                    }
                }
                return $hits >= (int) ceil(count($kwWords) * 0.75);
            }
            return false;
        };

        $plainLower = strtolower($page['plain_text'] ?? '');
        $kwCount = $kwLower !== '' ? substr_count($plainLower, $kwLower) : 0;
        if ($kwCount === 0 && !empty($kwWords)) {
            // Partial phrase fallback count
            $minTokenCount = PHP_INT_MAX;
            foreach ($kwWords as $w) {
                $minTokenCount = min($minTokenCount, substr_count($plainLower, $w));
            }
            $kwCount = $minTokenCount === PHP_INT_MAX ? 0 : $minTokenCount;
        }
        $density = $page['word_count'] > 0
            ? round(($kwCount * max(1, count($kwWords)) / $page['word_count']) * 100, 2)
            : 0.0;

        $titleLen = mb_strlen((string) ($page['title'] ?? ''));
        $metaLen = mb_strlen((string) ($page['meta_description'] ?? ''));
        $urlPath = strtolower((string) parse_url($url, PHP_URL_PATH));
        $h2Joined = implode(' | ', $page['h2_list'] ?? []);
        $altJoined = implode(' | ', $page['alt_texts'] ?? []);
        $targetWordMin = $serpBenchmark['avg_word_count']
            ? max(500, (int) round($serpBenchmark['avg_word_count'] * 0.8))
            : 600;

        $checks = [
            $this->check('kw_in_title', 'Target Keyword in <title> Tag', $containsKw($page['title']), 10, 'Place your exact primary keyword near the beginning of your <title> tag.'),
            $this->check('title_length', 'Optimal Title Length (35–65 chars)', $titleLen >= 35 && $titleLen <= 65, 6, "Current title is {$titleLen} characters. Aim for 50–60 characters so Google doesn't truncate it."),
            $this->check('kw_in_h1', 'Target Keyword in Main <h1> Heading', $containsKw($page['h1']), 9, 'Ensure your single visible <h1> clearly targets the primary keyword.'),
            $this->check('single_h1', 'Exactly One <h1> Tag on Page', ($page['h1_count'] ?? 0) === 1, 5, 'Found ' . ($page['h1_count'] ?? 0) . ' <h1> tag(s). Use exactly one primary <h1>.'),
            $this->check('kw_in_meta', 'Keyword in Meta Description', $containsKw($page['meta_description']), 5, 'Include the primary keyword and a clear value CTA inside your meta description.'),
            $this->check('meta_length', 'Optimal Meta Description Length (110–160 chars)', $metaLen >= 110 && $metaLen <= 160, 5, "Current meta description is {$metaLen} characters. Aim for 135–155 characters."),
            $this->check('kw_in_first_100', 'Keyword in First 100 Words', $containsKw($page['first_100_words']), 7, 'Mention the target keyword naturally within the opening intro paragraph.'),
            $this->check('kw_in_h2', 'Keyword / Topic Variants in <h2> Subheadings', $containsKw($h2Joined) && count($page['h2_list'] ?? []) >= 2, 7, 'Use structured <h2> subheadings covering key subtopics & user questions.'),
            $this->check('kw_in_url', 'Clean Keyword-Relevant URL Slug', $urlPath === '' || $urlPath === '/' || $containsKw(str_replace(['-', '_', '/'], ' ', $urlPath)), 5, 'Keep URL slugs short, lowercase, hyphenated, and aligned with the primary topic.'),
            $this->check('content_depth', "Competitive Content Depth (≥ {$targetWordMin} words)", ($page['word_count'] ?? 0) >= $targetWordMin, 9, "Current page has {$page['word_count']} words (target ≥ {$targetWordMin} words based on SERP depth)."),
            $this->check('kw_density', 'Natural Keyword Usage (0.3%–3.0% density)', $density >= 0.3 && $density <= 3.0, 5, "Measured keyword density is {$density}%. Avoid under-optimization or keyword stuffing."),
            $this->check('image_alts', 'All Images Have Descriptive Alt Text', ($page['images_count'] ?? 0) > 0 && ($page['images_missing_alt'] ?? 0) === 0, 5, ($page['images_count'] ?? 0) === 0 ? 'Add relevant original visual(s) with descriptive alt text.' : "{$page['images_missing_alt']} image(s) missing alt attributes."),
            $this->check('internal_links', 'Strong Internal Linking (≥ 3 internal links)', ($page['internal_links_count'] ?? 0) >= 3, 6, "Found {$page['internal_links_count']} internal link(s). Add contextual links to related service/pillar pages."),
            $this->check('canonical_tag', 'Valid Canonical Link Tag Present', !empty($page['canonical']), 5, 'Add a self-referencing `<link rel="canonical" href="...">` to prevent duplicate indexing.'),
            $this->check('structured_data', 'JSON-LD Structured Data Detected', !empty($page['schema_types']), 6, 'Add valid Schema.org JSON-LD (e.g. Service, Article, FAQPage, Product) using the Schema Builder tab.'),
            $this->check('mobile_viewport', 'Mobile-Friendly Viewport Meta Configured', !empty($page['has_viewport']), 5, 'Include `<meta name="viewport" content="width=device-width, initial-scale=1">`.'),
        ];

        $earned = 0;
        $max = 0;
        foreach ($checks as $c) {
            $max += $c['weight'];
            if ($c['passed']) {
                $earned += $c['weight'];
            }
        }
        $score = $max > 0 ? round(($earned / $max) * 100, 1) : 0.0;
        $grade = match (true) {
            $score >= 90 => 'A+',
            $score >= 80 => 'A',
            $score >= 70 => 'B',
            $score >= 55 => 'C',
            $score >= 40 => 'D',
            default => 'F',
        };

        return [
            'score' => $score,
            'grade' => $grade,
            'keyword_count' => $kwCount,
            'keyword_density_pct' => $density,
            'checklist' => $checks,
        ];
    }

    private function buildRecommendedRewrites(
        Website $website,
        array $page,
        string $url,
        string $keyword,
        array $checklist,
        array $missingTerms,
        array $serpBenchmark
    ): array {
        $kwTitle = ucwords(trim($keyword));
        $brand = trim((string) $website->name);
        $recTitle = mb_substr("{$kwTitle} — Expert Guide & Services | {$brand}", 0, 60);
        if (mb_strlen("{$kwTitle} | {$brand}") <= 60 && mb_strlen($recTitle) > 58) {
            $recTitle = "{$kwTitle} | {$brand}";
        }

        $topTerms = array_slice(array_column($missingTerms, 'term'), 0, 3);
        $termMention = !empty($topTerms) ? ' covering ' . implode(', ', $topTerms) : '';
        $recMeta = mb_substr("Looking for {$keyword}? {$brand} delivers proven {$keyword} solutions{$termMention}. Compare options, transparent details & get started today.", 0, 155);
        $recH1 = "{$kwTitle}: Complete Overview & Trusted Solutions";

        $suggestedH2s = [
            "What Is {$kwTitle} and How Does It Work?",
            "Key Benefits of Choosing {$brand} for {$kwTitle}",
            !empty($topTerms) ? 'Essential Factors: ' . ucwords(implode(', ', $topTerms)) : "Pricing, Process & What to Expect",
            "Frequently Asked Questions About {$kwTitle}",
        ];

        $steps = [];
        foreach ($checklist as $c) {
            if (!$c['passed']) {
                $steps[] = "{$c['label']}: {$c['guidance']}";
            }
        }
        if (!empty($topTerms)) {
            $steps[] = 'Weave competitor-validated semantic terms naturally into body copy & H2s: ' . implode(', ', array_slice(array_column($missingTerms, 'term'), 0, 8)) . '.';
        }
        if (!empty($serpBenchmark['avg_word_count']) && $page['word_count'] < $serpBenchmark['avg_word_count']) {
            $gapWords = $serpBenchmark['avg_word_count'] - $page['word_count'];
            $steps[] = "Expand content depth by ~{$gapWords} words (SERP Top-3 average is {$serpBenchmark['avg_word_count']} words vs your {$page['word_count']} words) with actionable FAQs, proof, and comparisons.";
        }

        return [
            'recommended_title' => $recTitle,
            'recommended_meta_description' => $recMeta,
            'recommended_h1' => $recH1,
            'suggested_h2s' => $suggestedH2s,
            'step_by_step_plan' => array_slice($steps, 0, 8),
        ];
    }

    private function check(string $key, string $label, bool $passed, int $weight, string $guidance): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'passed' => $passed,
            'weight' => $weight,
            'guidance' => $guidance,
        ];
    }

    private function emptyParsedPage(string $url): array
    {
        return [
            'fetched' => false,
            'title' => null,
            'meta_description' => null,
            'canonical' => null,
            'has_viewport' => false,
            'h1' => null,
            'h1_count' => 0,
            'h2_list' => [],
            'h3_list' => [],
            'schema_types' => [],
            'images_count' => 0,
            'images_missing_alt' => 0,
            'alt_texts' => [],
            'internal_links_count' => 0,
            'external_links_count' => 0,
            'word_count' => 0,
            'first_100_words' => '',
            'plain_text' => '',
            'readability_score' => null,
            'error' => null,
        ];
    }

    private function normalizeTargetUrl(Website $website, ?string $url): string
    {
        $clean = trim((string) ($url ?? ''));
        if ($clean === '') {
            return $website->target_url ?: "https://{$website->domain}";
        }
        if (str_starts_with($clean, '/')) {
            $base = rtrim($website->target_url ?: "https://{$website->domain}", '/');
            return $base . $clean;
        }
        return str_contains($clean, '://') ? $clean : "https://{$clean}";
    }
}
