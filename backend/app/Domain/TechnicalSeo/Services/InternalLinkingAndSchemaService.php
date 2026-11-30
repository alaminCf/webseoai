<?php

namespace App\Domain\TechnicalSeo\Services;

use App\Domain\Crawler\RobotsTxtParser;
use App\Domain\Crawler\SitemapParser;
use App\Domain\Crawler\UrlSecurityValidator;
use App\Models\AiRecommendation;
use App\Models\CrawledPage;
use App\Models\InternalLinkSuggestion;
use App\Models\SchemaMarkupTemplate;
use App\Models\Website;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * AI Internal Linking Optimizer, Universal Schema.org JSON-LD Builder & Live Validator,
 * and Interactive Robots.txt Simulator & XML Sitemap Health Inspector.
 */
class InternalLinkingAndSchemaService
{
    public const SUPPORTED_SCHEMA_TYPES = [
        'Article',
        'FAQPage',
        'Product',
        'Service',
        'Organization',
        'BreadcrumbList',
        'HowTo',
        'WebSite',
    ];

    private const STOPWORDS = [
        'the', 'and', 'for', 'with', 'from', 'your', 'our', 'best', 'top', 'home', 'page', 'about',
        'contact', 'blog', 'post', 'news', 'more', 'info', 'service', 'services', 'guide', 'how', 'what',
    ];

    /* =========================================================================
     * 1. AI INTERNAL LINKING OPTIMIZER (FROM REAL CRAWLED SITE GRAPH)
     * ========================================================================= */

    public function scanInternalLinkOpportunities(Website $website, int $maxSuggestions = 25): array
    {
        $pages = CrawledPage::where('website_id', $website->id)
            ->where('status_code', 200)
            ->orderByDesc('id')
            ->limit(250)
            ->get([
                'id', 'url', 'page_title', 'h1_tags', 'in_degree', 'depth',
                'word_count', 'internal_links', 'is_indexable',
            ]);

        // Deduplicate by normalized URL (keeping latest crawl)
        $uniquePages = [];
        foreach ($pages as $p) {
            $norm = rtrim(strtolower((string) $p->url), '/');
            if (!isset($uniquePages[$norm])) {
                $uniquePages[$norm] = $p;
            }
        }
        $pageList = array_values($uniquePages);

        if (count($pageList) < 2) {
            return [
                'crawled_pages_analyzed' => count($pageList),
                'orphan_pages_found' => 0,
                'suggestions_generated' => 0,
                'notice' => 'Run Site Audit Crawl first so at least 2 live pages are indexed for internal link graph analysis.',
                'items' => InternalLinkSuggestion::where('website_id', $website->id)->orderBy('priority')->orderByDesc('relevance_score')->get(),
            ];
        }

        // Precompute tokens & outgoing link sets for every page
        $graph = [];
        foreach ($pageList as $p) {
            $norm = rtrim(strtolower((string) $p->url), '/');
            $h1Text = is_array($p->h1_tags) ? implode(' ', $p->h1_tags) : '';
            $pathText = str_replace(['-', '_', '/'], ' ', (string) parse_url((string) $p->url, PHP_URL_PATH));
            $tokens = $this->extractTopicTokens(($p->page_title ?? '') . ' ' . $h1Text . ' ' . $pathText);

            $outgoing = [];
            $siteOrigin = rtrim(strtolower((string) ($website->target_url ?: "https://{$website->domain}")), '/');
            if (is_array($p->internal_links)) {
                foreach ($p->internal_links as $lnk) {
                    $href = trim(is_array($lnk) ? (string) ($lnk['url'] ?? $lnk['href'] ?? '') : (string) $lnk);
                    if ($href !== '') {
                        if (str_starts_with($href, '/')) {
                            $href = $siteOrigin . $href;
                        }
                        $outgoing[rtrim(strtolower($href), '/')] = true;
                    }
                }
            }

            $graph[$norm] = [
                'page' => $p,
                'norm' => $norm,
                'tokens' => $tokens,
                'outgoing' => $outgoing,
                'in_degree' => (int) ($p->in_degree ?? 0),
                'depth' => (int) ($p->depth ?? 1),
                'is_homepage' => ((string) parse_url((string) $p->url, PHP_URL_PATH)) === '' || ((string) parse_url((string) $p->url, PHP_URL_PATH)) === '/',
            ];
        }

        // Identify priority targets: orphan pages (in_degree = 0) and under-linked pages (in_degree <= 2)
        $targets = array_values(array_filter($graph, fn ($node) => !$node['is_homepage'] && $node['in_degree'] <= 2));
        usort($targets, fn ($a, $b) => ($a['in_degree'] <=> $b['in_degree']) ?: ($b['depth'] <=> $a['depth']));

        $orphanCount = count(array_filter($graph, fn ($node) => !$node['is_homepage'] && $node['in_degree'] === 0));
        $candidates = [];

        foreach ($targets as $target) {
            foreach ($graph as $source) {
                if ($source['norm'] === $target['norm']) {
                    continue;
                }
                // Skip if source already links to target
                if (isset($source['outgoing'][$target['norm']])) {
                    continue;
                }

                // Compute Jaccard/overlap topical relevance + authority boost for shallow/hub source pages
                $overlap = array_values(array_intersect($source['tokens'], $target['tokens']));
                $unionCount = count(array_unique(array_merge($source['tokens'], $target['tokens'])));
                $sim = $unionCount > 0 ? (count($overlap) / $unionCount) : 0.0;

                // Allow homepage or strong hub pages to adopt orphan pages even with low lexical overlap
                if (count($overlap) === 0 && !($target['in_degree'] === 0 && ($source['is_homepage'] || $source['depth'] <= 1))) {
                    continue;
                }

                $score = round(min(99, ($sim * 100) + (count($overlap) * 12) + ($target['in_degree'] === 0 ? 25 : 8) + ($source['is_homepage'] ? 15 : 0)), 1);
                $priority = $target['in_degree'] === 0 ? 'P1' : ($score >= 55 ? 'P2' : 'P3');

                $anchor = $this->buildSuggestedAnchor($target['page'], $overlap);
                $reason = $target['in_degree'] === 0
                    ? 'Orphan page (0 incoming internal links). Linking from ' . ($source['is_homepage'] ? 'the Homepage' : 'a topically related page') . ' unlocks crawlability and passes internal authority.'
                    : 'Under-linked page (' . $target['in_degree'] . ' incoming link' . ($target['in_degree'] === 1 ? '' : 's') . ') sharing topical keywords (' . implode(', ', array_slice($overlap, 0, 4)) . ').';

                $guidance = "Open {$source['page']->url}, locate a natural paragraph discussing \"{$anchor}\", and insert <a href=\"{$target['page']->url}\">{$anchor}</a>.";

                $candidates[] = [
                    'source' => $source['page'],
                    'target' => $target['page'],
                    'target_in_degree' => $target['in_degree'],
                    'anchor' => $anchor,
                    'score' => $score,
                    'priority' => $priority,
                    'reason' => $reason,
                    'guidance' => $guidance,
                ];
            }
        }

        usort($candidates, fn ($a, $b) => ($a['priority'] <=> $b['priority']) ?: ($b['score'] <=> $a['score']));

        // Keep at most 2 link sources per target URL to produce a clean, diversified link map
        $perTarget = [];
        $saved = [];
        foreach ($candidates as $cand) {
            $tKey = strtolower((string) $cand['target']->url);
            if (($perTarget[$tKey] ?? 0) >= 2) {
                continue;
            }
            $perTarget[$tKey] = ($perTarget[$tKey] ?? 0) + 1;

            $pairHash = hash('sha256', strtolower($cand['source']->url) . '|' . strtolower($cand['target']->url));
            $existing = InternalLinkSuggestion::where('website_id', $website->id)
                ->where('pair_hash', $pairHash)
                ->first();

            $attrs = [
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'source_url' => $cand['source']->url,
                'source_title' => $cand['source']->page_title ? mb_substr((string) $cand['source']->page_title, 0, 250) : null,
                'target_url' => $cand['target']->url,
                'target_title' => $cand['target']->page_title ? mb_substr((string) $cand['target']->page_title, 0, 250) : null,
                'pair_hash' => $pairHash,
                'target_in_degree' => min(32767, max(0, (int) $cand['target_in_degree'])),
                'suggested_anchor' => mb_substr($cand['anchor'], 0, 250),
                'relevance_score' => round(min(999.99, max(0, (float) $cand['score'])), 2),
                'priority' => $cand['priority'],
                'reason' => $cand['reason'],
                'insertion_guidance' => $cand['guidance'],
            ];

            if ($existing) {
                $existing->update($attrs);
                $saved[] = $existing->fresh();
            } else {
                $attrs['status'] = 'open';
                $saved[] = InternalLinkSuggestion::create($attrs);
            }

            if (count($saved) >= $maxSuggestions) {
                break;
            }
        }

        return [
            'crawled_pages_analyzed' => count($pageList),
            'orphan_pages_found' => $orphanCount,
            'suggestions_generated' => count($saved),
            'items' => InternalLinkSuggestion::where('website_id', $website->id)
                ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'applied' THEN 2 ELSE 3 END")
                ->orderBy('priority')
                ->orderByDesc('relevance_score')
                ->limit(50)
                ->get(),
        ];
    }

    public function pushLinkSuggestionToActionPlan(Website $website, InternalLinkSuggestion $suggestion): AiRecommendation
    {
        $impact = $suggestion->priority === 'P1' ? 8 : 6;
        $confidence = 9;
        $effort = 2;
        $risk = 1;

        $recAttrs = [
            'title' => mb_substr("[Internal Linking] Link \"{$suggestion->suggested_anchor}\" → " . (parse_url($suggestion->target_url, PHP_URL_PATH) ?: '/'), 0, 245),
            'category' => 'links',
            'affected_url' => mb_substr($suggestion->source_url, 0, 250),
            'evidence' => [
                'internal_link_suggestion_id' => $suggestion->id,
                'source_url' => $suggestion->source_url,
                'target_url' => $suggestion->target_url,
                'suggested_anchor' => $suggestion->suggested_anchor,
                'target_in_degree' => $suggestion->target_in_degree,
                'relevance_score' => $suggestion->relevance_score,
            ],
            'recommended_action' => "{$suggestion->reason}\n\nImplementation:\n1. {$suggestion->insertion_guidance}\n2. Ensure the link is dofollow (do not add rel=\"nofollow\").\n3. Re-crawl your site in Site Audit to confirm target page in-degree increases.",
            'reasoning_summary' => $suggestion->reason,
            'expected_benefit' => 'Improves internal PageRank distribution, fixes orphan/under-linked pages, and strengthens anchor text relevance.',
            'confidence_level' => 'high',
            'effort' => 'low',
            'risk_level' => 'low',
            'required_permissions' => 'editor',
            'verification_procedure' => "Verify <a href=\"{$suggestion->target_url}\">{$suggestion->suggested_anchor}</a> is live in the HTML of {$suggestion->source_url} and mark the suggestion Applied.",
            'impact_score' => $impact,
            'confidence_score' => $confidence,
            'effort_score' => $effort,
            'risk_score' => $risk,
            'priority_score' => AiRecommendation::calculatePriority($impact, $confidence, $effort, $risk),
        ];

        if ($suggestion->saved_recommendation_id) {
            $existing = AiRecommendation::find($suggestion->saved_recommendation_id);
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
        $suggestion->update(['saved_recommendation_id' => $rec->id]);
        return $rec;
    }

    /* =========================================================================
     * 2. UNIVERSAL SCHEMA.ORG JSON-LD BUILDER & LIVE URL VALIDATOR
     * ========================================================================= */

    public function buildSchemaMarkup(Website $website, string $schemaType, array $payload): array
    {
        $type = in_array($schemaType, self::SUPPORTED_SCHEMA_TYPES, true) ? $schemaType : 'Organization';
        $siteUrl = rtrim($website->target_url ?: "https://{$website->domain}", '/');
        $schema = ['@context' => 'https://schema.org', '@type' => $type];

        switch ($type) {
            case 'Article':
                $schema['headline'] = trim((string) ($payload['headline'] ?? $website->name));
                if (!empty($payload['description'])) {
                    $schema['description'] = trim((string) $payload['description']);
                }
                if (!empty($payload['url'])) {
                    $schema['mainEntityOfPage'] = trim((string) $payload['url']);
                }
                if (!empty($payload['image'])) {
                    $schema['image'] = trim((string) $payload['image']);
                }
                $schema['author'] = [
                    '@type' => 'Person',
                    'name' => trim((string) ($payload['author_name'] ?? $website->name)),
                ];
                $schema['publisher'] = [
                    '@type' => 'Organization',
                    'name' => trim((string) ($payload['publisher_name'] ?? $website->name)),
                    'url' => $siteUrl,
                ];
                if (!empty($payload['date_published'])) {
                    $schema['datePublished'] = trim((string) $payload['date_published']);
                }
                if (!empty($payload['date_modified'])) {
                    $schema['dateModified'] = trim((string) $payload['date_modified']);
                }
                break;

            case 'FAQPage':
                $items = is_array($payload['questions'] ?? null) ? $payload['questions'] : [];
                $mainEntity = [];
                foreach ($items as $q) {
                    $qText = trim((string) ($q['question'] ?? ''));
                    $aText = trim((string) ($q['answer'] ?? ''));
                    if ($qText !== '' && $aText !== '') {
                        $mainEntity[] = [
                            '@type' => 'Question',
                            'name' => $qText,
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text' => $aText,
                            ],
                        ];
                    }
                }
                $schema['mainEntity'] = $mainEntity;
                break;

            case 'Product':
                $schema['name'] = trim((string) ($payload['name'] ?? $website->name));
                if (!empty($payload['description'])) {
                    $schema['description'] = trim((string) $payload['description']);
                }
                if (!empty($payload['image'])) {
                    $schema['image'] = trim((string) $payload['image']);
                }
                if (!empty($payload['sku'])) {
                    $schema['sku'] = trim((string) $payload['sku']);
                }
                if (!empty($payload['brand'])) {
                    $schema['brand'] = ['@type' => 'Brand', 'name' => trim((string) $payload['brand'])];
                }
                if (isset($payload['price']) && is_numeric($payload['price'])) {
                    $schema['offers'] = [
                        '@type' => 'Offer',
                        'priceCurrency' => strtoupper(trim((string) ($payload['currency'] ?? 'USD'))),
                        'price' => (float) $payload['price'],
                        'availability' => 'https://schema.org/' . trim((string) ($payload['availability'] ?? 'InStock')),
                        'url' => trim((string) ($payload['url'] ?? $siteUrl)),
                    ];
                }
                break;

            case 'Service':
                $schema['name'] = trim((string) ($payload['name'] ?? $website->name));
                if (!empty($payload['service_type'])) {
                    $schema['serviceType'] = trim((string) $payload['service_type']);
                }
                if (!empty($payload['description'])) {
                    $schema['description'] = trim((string) $payload['description']);
                }
                $schema['provider'] = [
                    '@type' => 'Organization',
                    'name' => trim((string) ($payload['provider_name'] ?? $website->name)),
                    'url' => $siteUrl,
                ];
                if (!empty($payload['area_served'])) {
                    $schema['areaServed'] = trim((string) $payload['area_served']);
                }
                break;

            case 'BreadcrumbList':
                $crumbs = is_array($payload['items'] ?? null) ? $payload['items'] : [];
                $listElements = [];
                foreach ($crumbs as $idx => $c) {
                    $cName = trim((string) ($c['name'] ?? ''));
                    $cUrl = trim((string) ($c['url'] ?? ''));
                    if ($cName !== '' && $cUrl !== '') {
                        $listElements[] = [
                            '@type' => 'ListItem',
                            'position' => $idx + 1,
                            'name' => $cName,
                            'item' => $cUrl,
                        ];
                    }
                }
                $schema['itemListElement'] = $listElements;
                break;

            case 'HowTo':
                $schema['name'] = trim((string) ($payload['name'] ?? 'How-To Guide'));
                if (!empty($payload['description'])) {
                    $schema['description'] = trim((string) $payload['description']);
                }
                $steps = is_array($payload['steps'] ?? null) ? $payload['steps'] : [];
                $stepNodes = [];
                foreach ($steps as $idx => $s) {
                    $sText = is_array($s) ? trim((string) ($s['text'] ?? '')) : trim((string) $s);
                    $sName = is_array($s) ? trim((string) ($s['name'] ?? 'Step ' . ($idx + 1))) : 'Step ' . ($idx + 1);
                    if ($sText !== '') {
                        $stepNodes[] = [
                            '@type' => 'HowToStep',
                            'position' => $idx + 1,
                            'name' => $sName,
                            'text' => $sText,
                        ];
                    }
                }
                $schema['step'] = $stepNodes;
                break;

            case 'WebSite':
                $schema['name'] = trim((string) ($payload['name'] ?? $website->name));
                $schema['url'] = trim((string) ($payload['url'] ?? $siteUrl));
                $searchUrl = trim((string) ($payload['search_url'] ?? ($siteUrl . '/search?q={search_term_string}')));
                $schema['potentialAction'] = [
                    '@type' => 'SearchAction',
                    'target' => $searchUrl,
                    'query-input' => 'required name=search_term_string',
                ];
                break;

            case 'Organization':
            default:
                $schema['name'] = trim((string) ($payload['name'] ?? $website->name));
                $schema['url'] = trim((string) ($payload['url'] ?? $siteUrl));
                if (!empty($payload['logo'])) {
                    $schema['logo'] = trim((string) $payload['logo']);
                }
                if (!empty($payload['description'])) {
                    $schema['description'] = trim((string) $payload['description']);
                }
                if (!empty($payload['phone'])) {
                    $schema['contactPoint'] = [
                        '@type' => 'ContactPoint',
                        'telephone' => trim((string) $payload['phone']),
                        'contactType' => 'customer service',
                    ];
                }
                if (!empty($payload['same_as']) && is_array($payload['same_as'])) {
                    $validLinks = array_values(array_filter(array_map('trim', $payload['same_as']), fn ($u) => filter_var($u, FILTER_VALIDATE_URL)));
                    if (!empty($validLinks)) {
                        $schema['sameAs'] = $validLinks;
                    }
                }
                break;
        }

        $jsonLd = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return [
            'schema_type' => $type,
            'schema_object' => $schema,
            'json_ld' => $jsonLd,
            'script_tag' => "<script type=\"application/ld+json\">\n{$jsonLd}\n</script>",
        ];
    }

    public function validateLiveUrlSchemas(Website $website, ?string $url = null): array
    {
        $targetUrl = trim((string) ($url ?: ($website->target_url ?: "https://{$website->domain}")));
        if (!str_contains($targetUrl, '://')) {
            $targetUrl = "https://{$targetUrl}";
        }

        try {
            if (!app()->runningUnitTests()) {
                UrlSecurityValidator::validate($targetUrl);
            }
            $res = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiSchemaBot/2.0)'])
                ->timeout(10)
                ->get($targetUrl);

            if (!$res->successful()) {
                return [
                    'url' => $targetUrl,
                    'fetched' => false,
                    'error' => "HTTP {$res->status()}",
                    'schemas_found' => [],
                ];
            }

            $html = $res->body();
            $found = [];
            $requiredMap = [
                'Article' => ['headline', 'author', 'datePublished'],
                'BlogPosting' => ['headline', 'author', 'datePublished'],
                'FAQPage' => ['mainEntity'],
                'Product' => ['name', 'offers'],
                'Service' => ['name', 'provider'],
                'Organization' => ['name', 'url'],
                'LocalBusiness' => ['name', 'address', 'telephone'],
                'BreadcrumbList' => ['itemListElement'],
                'HowTo' => ['name', 'step'],
                'WebSite' => ['name', 'url'],
            ];

            if (preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
                foreach ($matches[1] as $raw) {
                    $decoded = json_decode(trim($raw), true);
                    if (!is_array($decoded)) {
                        $found[] = [
                            'type' => 'Invalid JSON-LD',
                            'valid' => false,
                            'missing_fields' => ['Syntax error: ' . json_last_error_msg()],
                        ];
                        continue;
                    }
                    $nodes = isset($decoded['@graph']) && is_array($decoded['@graph'])
                        ? $decoded['@graph']
                        : (array_is_list($decoded) ? $decoded : [$decoded]);
                    foreach ($nodes as $node) {
                        if (!is_array($node) || empty($node['@type'])) {
                            continue;
                        }
                        $typeName = is_array($node['@type']) ? (string) ($node['@type'][0] ?? 'Unknown') : (string) $node['@type'];
                        $required = $requiredMap[$typeName] ?? ['name'];
                        $missing = [];
                        foreach ($required as $req) {
                            if (empty($node[$req])) {
                                $missing[] = $req;
                            }
                        }
                        $found[] = [
                            'type' => $typeName,
                            'valid' => empty($missing),
                            'missing_fields' => $missing,
                            'properties_present' => array_values(array_filter(array_keys($node), fn ($k) => !str_starts_with((string) $k, '@'))),
                        ];
                    }
                }
            }

            return [
                'url' => $targetUrl,
                'fetched' => true,
                'total_schemas' => count($found),
                'all_valid' => !empty($found) && collect($found)->every(fn ($s) => $s['valid'] === true),
                'schemas_found' => $found,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'url' => $targetUrl,
                'fetched' => false,
                'error' => $e->getMessage(),
                'schemas_found' => [],
            ];
        }
    }

    /* =========================================================================
     * 3. INTERACTIVE ROBOTS.TXT SIMULATOR & XML SITEMAP VALIDATOR
     * ========================================================================= */

    public function inspectRobotsAndSitemap(
        Website $website,
        ?string $testPath = '/',
        string $userAgent = 'Googlebot'
    ): array {
        $baseUrl = rtrim($website->target_url ?: "https://{$website->domain}", '/');
        $robotsUrl = "{$baseUrl}/robots.txt";
        $rawRobots = '';
        $robotsStatus = null;
        $robotsError = null;

        try {
            if (!app()->runningUnitTests()) {
                UrlSecurityValidator::validate($robotsUrl);
            }
            $rRes = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiBot/2.0)'])
                ->timeout(8)
                ->get($robotsUrl);
            $robotsStatus = $rRes->status();
            if ($rRes->successful()) {
                $rawRobots = $rRes->body();
            }
        } catch (Throwable $e) {
            $robotsError = $e->getMessage();
        }

        $parser = new RobotsTxtParser($rawRobots);
        $cleanTestPath = trim((string) ($testPath ?: '/'));
        if ($cleanTestPath === '') {
            $cleanTestPath = '/';
        }

        // Evaluate bot-specific rule matching in addition to standard parser
        $allowedForAgent = $this->evaluateRobotsForUserAgent($rawRobots, $cleanTestPath, $userAgent);
        $sitemapsListed = $parser->getSitemaps();
        $sitemapUrlToInspect = $sitemapsListed[0] ?? "{$baseUrl}/sitemap.xml";

        // Inspect live XML sitemap
        $sitemapStatus = null;
        $sitemapUrlsCount = 0;
        $childSitemapsCount = 0;
        $isIndex = false;
        $sampleUrls = [];
        $sitemapError = null;

        try {
            if (!app()->runningUnitTests()) {
                UrlSecurityValidator::validate($sitemapUrlToInspect);
            }
            $sRes = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiBot/2.0)'])
                ->timeout(10)
                ->get($sitemapUrlToInspect);
            $sitemapStatus = $sRes->status();
            if ($sRes->successful()) {
                $parsed = SitemapParser::parseDetailed($sRes->body());
                $sitemapUrlsCount = count($parsed['urls']);
                $childSitemapsCount = count($parsed['child_sitemaps']);
                $isIndex = (bool) $parsed['is_index'];
                $sampleUrls = array_slice($parsed['urls'], 0, 10);
                if (empty($sampleUrls) && !empty($parsed['child_sitemaps'])) {
                    $sampleUrls = array_slice($parsed['child_sitemaps'], 0, 10);
                }
            }
        } catch (Throwable $e) {
            $sitemapError = $e->getMessage();
        }

        $recommendedRobots = "User-agent: *\nAllow: /\nDisallow: /wp-admin/\nDisallow: /admin/\nDisallow: /cart/\nDisallow: /checkout/\n\nSitemap: {$baseUrl}/sitemap.xml";

        return [
            'robots' => [
                'url' => $robotsUrl,
                'exists' => $parser->exists(),
                'http_status' => $robotsStatus,
                'blocks_entire_site' => $parser->blocksAll(),
                'crawl_delay' => $parser->getCrawlDelay(),
                'disallow_rules' => $parser->getDisallowRules(),
                'sitemaps_declared' => $sitemapsListed,
                'raw_content' => mb_substr($rawRobots, 0, 8000),
                'error' => $robotsError,
                'recommended_template' => $recommendedRobots,
            ],
            'simulation' => [
                'tested_path' => $cleanTestPath,
                'user_agent' => $userAgent,
                'allowed' => $allowedForAgent['allowed'],
                'matched_rule' => $allowedForAgent['matched_rule'],
            ],
            'sitemap' => [
                'url' => $sitemapUrlToInspect,
                'http_status' => $sitemapStatus,
                'valid' => $sitemapStatus === 200 && ($sitemapUrlsCount > 0 || $childSitemapsCount > 0),
                'is_sitemap_index' => $isIndex,
                'urls_count' => $sitemapUrlsCount,
                'child_sitemaps_count' => $childSitemapsCount,
                'sample_urls' => $sampleUrls,
                'error' => $sitemapError,
            ],
        ];
    }

    private function evaluateRobotsForUserAgent(string $rawRobots, string $pathOrUrl, string $userAgent): array
    {
        if (trim($rawRobots) === '') {
            return ['allowed' => true, 'matched_rule' => 'No robots.txt found (default allow)'];
        }
        $parsed = parse_url($pathOrUrl);
        $path = $parsed['path'] ?? '/';
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        if (!empty($parsed['query'])) {
            $path .= '?' . $parsed['query'];
        }

        $agentLower = strtolower(trim($userAgent));
        $groups = [];
        $activeAgents = [];
        $seenRule = false;
        foreach (preg_split('/\r\n|\r|\n/', $rawRobots) ?: [] as $line) {
            $line = trim(explode('#', $line)[0]);
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$dir, $val] = array_map('trim', explode(':', $line, 2));
            $dir = strtolower($dir);
            if ($dir === 'user-agent') {
                if ($seenRule) {
                    $activeAgents = [];
                    $seenRule = false;
                }
                $a = strtolower($val);
                if ($a !== '') {
                    $activeAgents[] = $a;
                    $groups[$a] = $groups[$a] ?? ['allows' => [], 'disallows' => []];
                }
            } elseif (in_array($dir, ['allow', 'disallow'], true) && $val !== '') {
                $seenRule = true;
                if (empty($activeAgents)) {
                    $activeAgents = ['*'];
                    $groups['*'] = $groups['*'] ?? ['allows' => [], 'disallows' => []];
                }
                foreach ($activeAgents as $a) {
                    $groups[$a][$dir === 'allow' ? 'allows' : 'disallows'][] = $val;
                }
            }
        }

        $rules = $groups[$agentLower] ?? $groups['*'] ?? ['allows' => [], 'disallows' => []];
        $bestAllowLen = -1;
        $bestAllowRule = null;
        $bestDisallowLen = -1;
        $bestDisallowRule = null;

        foreach ($rules['allows'] as $pat) {
            if ($this->robotsPatternMatches($path, $pat) && strlen($pat) > $bestAllowLen) {
                $bestAllowLen = strlen($pat);
                $bestAllowRule = "Allow: {$pat}";
            }
        }
        foreach ($rules['disallows'] as $pat) {
            if ($this->robotsPatternMatches($path, $pat) && strlen($pat) > $bestDisallowLen) {
                $bestDisallowLen = strlen($pat);
                $bestDisallowRule = "Disallow: {$pat}";
            }
        }

        if ($bestAllowLen === -1 && $bestDisallowLen === -1) {
            return ['allowed' => true, 'matched_rule' => 'No matching Disallow rule (allowed)'];
        }
        $allowed = $bestAllowLen >= $bestDisallowLen;
        return [
            'allowed' => $allowed,
            'matched_rule' => $allowed ? $bestAllowRule : $bestDisallowRule,
        ];
    }

    private function robotsPatternMatches(string $path, string $pattern): bool
    {
        $endAnchor = str_ends_with($pattern, '$');
        if ($endAnchor) {
            $pattern = substr($pattern, 0, -1);
        }
        $regex = str_replace('\*', '.*', preg_quote($pattern, '#'));
        return (bool) preg_match("#^{$regex}" . ($endAnchor ? '$' : '') . '#i', $path);
    }

    private function extractTopicTokens(string $text): array
    {
        $tokens = preg_split('/[^a-z0-9]+/i', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $filtered = array_filter($tokens, fn ($t) => strlen($t) >= 3 && !is_numeric($t) && !in_array($t, self::STOPWORDS, true));
        return array_values(array_unique($filtered));
    }

    private function buildSuggestedAnchor(CrawledPage $target, array $overlap): string
    {
        $h1 = is_array($target->h1_tags) && !empty($target->h1_tags) ? trim((string) $target->h1_tags[0]) : '';
        if ($h1 !== '' && mb_strlen($h1) <= 65) {
            return $h1;
        }
        $title = trim((string) ($target->page_title ?? ''));
        if ($title !== '') {
            $clean = trim(preg_split('/[\|\-–—:]/', $title)[0] ?? $title);
            if ($clean !== '' && mb_strlen($clean) <= 65) {
                return $clean;
            }
        }
        $slug = trim((string) parse_url((string) $target->url, PHP_URL_PATH), '/');
        $lastSeg = basename($slug);
        if ($lastSeg !== '') {
            return ucwords(str_replace(['-', '_'], ' ', $lastSeg));
        }
        return !empty($overlap) ? ucwords(implode(' ', array_slice($overlap, 0, 3))) : 'Learn more';
    }
}
