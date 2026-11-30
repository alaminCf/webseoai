<?php

namespace App\Domain\TechnicalSeo\Services;

use App\Domain\Crawler\UrlSecurityValidator;
use App\Models\AiRecommendation;
use App\Models\PlatformApiKey;
use App\Models\TechCwvAudit;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Live Google PageSpeed Insights v5 & Core Web Vitals Audit Engine.
 *
 * Strictly reports real PSI Lighthouse + CrUX metrics when available.
 * If PSI is rate-limited or unreachable, performs transparent SSRF-safe live HTML
 * performance diagnostics (TTFB, HTML size, render-blocking assets, unoptimized images)
 * without EVER inventing Lighthouse scores or LCP/INP/CLS numbers.
 */
class CoreWebVitalsService
{
    private const PSI_ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    private const FIX_PLAYBOOKS = [
        'render-blocking-resources' => [
            'title' => 'Eliminate Render-Blocking CSS & JavaScript',
            'steps' => [
                'Add `defer` or `async` attributes to non-critical `<script>` tags in `<head>`.',
                'Inline critical above-the-fold CSS and load remaining stylesheets with `media="print" onload="this.media=\'all\'"`.',
                'Remove unused third-party tag managers or delay chat widgets until user interaction.',
            ],
        ],
        'uses-optimized-images' => [
            'title' => 'Compress & Convert Images to Next-Gen WebP / AVIF',
            'steps' => [
                'Convert large JPEG/PNG hero and product images to WebP or AVIF (typically 40–70% smaller).',
                'Serve responsive `srcset` sizes matching rendered display dimensions.',
                'Add `fetchpriority="high"` on the hero LCP image and `loading="lazy"` on below-the-fold images.',
            ],
        ],
        'modern-image-formats' => [
            'title' => 'Serve Images in Next-Gen Formats (WebP / AVIF)',
            'steps' => [
                'Enable automatic WebP/AVIF conversion via Cloudflare Polish, Next.js Image, or WordPress Imagify/ShortPixel.',
                'Verify hero LCP image is not lazy-loaded so the browser discovers it immediately.',
            ],
        ],
        'largest-contentful-paint-element' => [
            'title' => 'Optimize Largest Contentful Paint (LCP) Element',
            'steps' => [
                'Preload the hero LCP image (`<link rel="preload" as="image" href="..." fetchpriority="high">`).',
                'Eliminate client-side JS delays before rendering the hero heading/image.',
                'Reduce server TTFB below 600ms using edge/CDN page caching.',
            ],
        ],
        'unused-javascript' => [
            'title' => 'Reduce Unused JavaScript & Code-Split Bundles',
            'steps' => [
                'Code-split large route bundles and lazy-load modals, charts, and non-critical widgets.',
                'Audit third-party scripts (analytics, pixels, chat widgets) and remove unused tags.',
            ],
        ],
        'unused-css-rules' => [
            'title' => 'Purge Unused CSS Rules',
            'steps' => [
                'Enable CSS purging (Tailwind JIT / PurgeCSS) and remove legacy theme stylesheets.',
                'Split page-specific CSS instead of shipping one monolithic stylesheet.',
            ],
        ],
        'server-response-time' => [
            'title' => 'Reduce Initial Server Response Time (TTFB)',
            'steps' => [
                'Enable full-page CDN caching (Cloudflare / Vercel Edge / Fastly) for anonymous traffic.',
                'Optimize slow database queries and enable PHP OPcache + Redis object caching.',
            ],
        ],
        'layout-shifts' => [
            'title' => 'Fix Cumulative Layout Shift (CLS)',
            'steps' => [
                'Set explicit `width` and `height` (or CSS `aspect-ratio`) on all `<img>`, `<iframe>`, and video elements.',
                'Reserve fixed height containers for ads, banners, and dynamically injected widgets.',
                'Use `font-display: swap` with metric-compatible fallback fonts.',
            ],
        ],
        'offscreen-images' => [
            'title' => 'Lazy-Load Offscreen Images',
            'steps' => [
                'Add `loading="lazy"` to all images below the initial viewport fold.',
                'Keep the primary above-the-fold hero image eager-loaded (`loading="eager"`).',
            ],
        ],
        'uses-text-compression' => [
            'title' => 'Enable Brotli / Gzip Text Compression',
            'steps' => [
                'Enable Brotli (preferred) or Gzip compression on your CDN / Nginx / Apache server for HTML, CSS, JS, JSON, and SVG.',
            ],
        ],
    ];

    public function runAudit(
        Website $website,
        ?string $url = null,
        string $strategy = 'mobile',
        bool $forceRefresh = false,
        bool $skipExternalHttp = false
    ): TechCwvAudit {
        $strategy = in_array(strtolower($strategy), ['mobile', 'desktop'], true) ? strtolower($strategy) : 'mobile';
        $targetUrl = $this->normalizeTargetUrl($website, $url);
        $urlHash = hash('sha256', strtolower($targetUrl));
        $cacheKey = "tech_cwv_v1:{$urlHash}:{$strategy}";

        if (!$forceRefresh && !$skipExternalHttp) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $this->persistAudit($website, $targetUrl, $urlHash, $strategy, $cached);
            }
        }

        $result = $skipExternalHttp
            ? $this->unavailablePayload('External HTTP disabled for this request.')
            : $this->fetchPageSpeedInsights($targetUrl, $strategy);

        // If PSI failed (e.g. quota/rate-limit/network), run transparent live HTML speed diagnostics without faking CWV
        if (($result['data_source'] ?? '') === 'unavailable' && !$skipExternalHttp) {
            $fallback = $this->runLiveHtmlSpeedDiagnostics($targetUrl, (string) ($result['diagnostics']['psi_error'] ?? 'PSI unavailable'));
            $result = $fallback;
        }

        if (($result['data_source'] ?? '') === 'pagespeed_insights_v5') {
            Cache::put($cacheKey, $result, now()->addHours(6));
        }

        return $this->persistAudit($website, $targetUrl, $urlHash, $strategy, $result);
    }

    /**
     * Push a Core Web Vitals audit's concrete optimization opportunities directly into SEO Action Plan.
     */
    public function pushToActionPlan(Website $website, TechCwvAudit $audit, ?int $userId = null): AiRecommendation
    {
        $opps = is_array($audit->opportunities) ? $audit->opportunities : [];
        $steps = [];
        foreach (array_slice($opps, 0, 5) as $opp) {
            $label = $opp['title'] ?? 'Optimize performance bottleneck';
            $savings = !empty($opp['savings_display']) ? " ({$opp['savings_display']})" : '';
            $steps[] = "{$label}{$savings}: " . (($opp['fix_steps'][0] ?? null) ?: ($opp['description'] ?? 'Optimize asset delivery.'));
        }
        if (empty($steps)) {
            $steps = [
                'Verify Core Web Vitals thresholds: LCP ≤ 2.5s, INP ≤ 200ms, CLS ≤ 0.10.',
                'Compress hero media to WebP/AVIF and preload the LCP asset.',
                'Defer non-critical JavaScript and enable CDN edge caching.',
            ];
        }

        $lcpText = $audit->lcp_ms !== null ? round($audit->lcp_ms / 1000, 2) . 's' : 'N/A';
        $clsText = $audit->cls_score !== null ? (string) $audit->cls_score : 'N/A';
        $inpText = $audit->inp_ms !== null ? round($audit->inp_ms) . 'ms' : ($audit->tbt_ms !== null ? round($audit->tbt_ms) . 'ms TBT' : 'N/A');
        $perfScore = $audit->performance_score !== null ? "{$audit->performance_score}/100" : 'Diagnostics Mode';

        $impact = ($audit->cwv_status === 'poor' || ($audit->performance_score !== null && $audit->performance_score < 50)) ? 9 : 7;
        $confidence = 9;
        $effort = 5;
        $risk = 2;

        $numbered = [];
        foreach ($steps as $i => $s) {
            $numbered[] = ($i + 1) . '. ' . $s;
        }

        $recAttrs = [
            'title' => mb_substr("[Technical SEO / CWV] Optimize {$audit->strategy} Speed ({$perfScore}) for " . (parse_url($audit->url, PHP_URL_PATH) ?: '/'), 0, 245),
            'category' => 'technical',
            'affected_url' => mb_substr($audit->url, 0, 250),
            'evidence' => [
                'cwv_audit_id' => $audit->id,
                'strategy' => $audit->strategy,
                'data_source' => $audit->data_source,
                'performance_score' => $audit->performance_score,
                'lcp_ms' => $audit->lcp_ms,
                'inp_ms' => $audit->inp_ms,
                'cls_score' => $audit->cls_score,
                'ttfb_ms' => $audit->ttfb_ms,
                'cwv_status' => $audit->cwv_status,
                'top_opportunities' => array_slice($opps, 0, 5),
            ],
            'recommended_action' => "Resolve Core Web Vitals & PageSpeed bottlenecks on {$audit->url} ({$audit->strategy} — Perf: {$perfScore}, LCP: {$lcpText}, INP/TBT: {$inpText}, CLS: {$clsText}).\n\nStep-by-Step Fix Plan:\n" . implode("\n", $numbered),
            'reasoning_summary' => "Core Web Vitals ({$audit->strategy}) — Performance: {$perfScore} | LCP: {$lcpText} | INP/TBT: {$inpText} | CLS: {$clsText} | Status: {$audit->cwv_status}.",
            'expected_benefit' => 'Passing Core Web Vitals improves Google page experience signals, crawl efficiency, and mobile conversion rates.',
            'confidence_level' => 'high',
            'effort' => 'medium',
            'risk_level' => 'low',
            'required_permissions' => 'editor',
            'verification_procedure' => "Deploy the speed optimizations above, clear CDN/page cache, and re-run Technical & On-Page → Core Web Vitals for {$audit->url} ({$audit->strategy}) to confirm LCP ≤ 2.5s, CLS ≤ 0.10, and Performance ≥ 80.",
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

    public static function resolveApiKey(): array
    {
        try {
            $dbRow = PlatformApiKey::where('provider', 'pagespeed')
                ->where('status', PlatformApiKey::STATUS_ACTIVE)
                ->orderBy('priority')
                ->orderBy('id')
                ->first();
            if ($dbRow) {
                $decrypted = $dbRow->getDecryptedKey();
                if ($decrypted !== '') {
                    return ['key' => $decrypted, 'source' => 'admin_panel', 'model' => $dbRow];
                }
            }
        } catch (Throwable) {
            // Fall back to env config
        }

        $envKey = trim((string) (config('services.pagespeed.api_key') ?? env('PAGESPEED_API_KEY', '')));
        if ($envKey !== '') {
            return ['key' => $envKey, 'source' => 'env', 'model' => null];
        }

        return ['key' => '', 'source' => 'none', 'model' => null];
    }

    public function verifyApiKey(string $apiKey): array
    {
        try {
            $query = http_build_query([
                'url' => 'https://example.com',
                'strategy' => 'desktop',
                'category' => 'performance',
                'key' => trim($apiKey),
            ]);
            $res = Http::timeout(25)->get(self::PSI_ENDPOINT . '?' . $query);
            if ($res->successful() && is_array($res->json('lighthouseResult'))) {
                return ['valid' => true];
            }
            $msg = trim((string) ($res->json('error.message') ?? "HTTP {$res->status()}"));
            return ['valid' => false, 'error' => "Google PageSpeed API rejected this key: {$msg}"];
        } catch (Throwable $e) {
            return ['valid' => false, 'error' => $e->getMessage()];
        }
    }

    private function fetchPageSpeedInsights(string $url, string $strategy): array
    {
        try {
            $resolved = self::resolveApiKey();
            $apiKey = $resolved['key'];

            // Build query string supporting repeated `category=` parameters required by PSI v5
            $queryParts = [
                'url=' . urlencode($url),
                'strategy=' . urlencode($strategy),
                'category=performance',
                'category=seo',
                'category=accessibility',
                'category=best-practices',
            ];
            if ($apiKey !== '') {
                $queryParts[] = 'key=' . urlencode($apiKey);
            }

            $res = Http::timeout(50)->get(self::PSI_ENDPOINT . '?' . implode('&', $queryParts));
            if (!$res->successful()) {
                $errMsg = trim((string) ($res->json('error.message') ?? "HTTP {$res->status()}"));
                if ($res->status() === 429 && $apiKey === '') {
                    return $this->unavailablePayload('Google PageSpeed Insights requires a FREE API key (Google keyless daily quota is 0). Add your free key (25,000/day) in Admin Panel → API Key Pool → Google PageSpeed Insights.');
                }
                return $this->unavailablePayload("PageSpeed Insights API returned {$errMsg}");
            }

            if ($resolved['model'] instanceof PlatformApiKey) {
                try {
                    $resolved['model']->recordUsage(1);
                } catch (Throwable) {
                }
            }

            $json = $res->json() ?? [];
            $lh = $json['lighthouseResult'] ?? null;
            if (!is_array($lh)) {
                return $this->unavailablePayload('PageSpeed Insights returned an unexpected payload.');
            }

            $cats = $lh['categories'] ?? [];
            $audits = $lh['audits'] ?? [];

            $perfScore = isset($cats['performance']['score']) ? (int) round(((float) $cats['performance']['score']) * 100) : null;
            $seoScore = isset($cats['seo']['score']) ? (int) round(((float) $cats['seo']['score']) * 100) : null;
            $a11yScore = isset($cats['accessibility']['score']) ? (int) round(((float) $cats['accessibility']['score']) * 100) : null;
            $bpScore = isset($cats['best-practices']['score']) ? (int) round(((float) $cats['best-practices']['score']) * 100) : null;

            $lcpMs = $this->numericAudit($audits, 'largest-contentful-paint');
            $fcpMs = $this->numericAudit($audits, 'first-contentful-paint');
            $cls = $this->numericAudit($audits, 'cumulative-layout-shift');
            $tbtMs = $this->numericAudit($audits, 'total-blocking-time');
            $speedIdxMs = $this->numericAudit($audits, 'speed-index');
            $ttfbMs = $this->numericAudit($audits, 'server-response-time');

            // CrUX Real-User Field Data (if the site has enough Chrome traffic)
            $cruxRaw = $json['loadingExperience']['metrics'] ?? [];
            $cruxField = null;
            $inpMs = null;
            if (is_array($cruxRaw) && !empty($cruxRaw)) {
                $inpMs = isset($cruxRaw['INTERACTION_TO_NEXT_PAINT']['percentile'])
                    ? (float) $cruxRaw['INTERACTION_TO_NEXT_PAINT']['percentile']
                    : null;
                $cruxField = [
                    'overall_category' => $json['loadingExperience']['overall_category'] ?? null,
                    'lcp_ms' => $cruxRaw['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] ?? null,
                    'lcp_category' => $cruxRaw['LARGEST_CONTENTFUL_PAINT_MS']['category'] ?? null,
                    'inp_ms' => $inpMs,
                    'inp_category' => $cruxRaw['INTERACTION_TO_NEXT_PAINT']['category'] ?? null,
                    'cls_score' => isset($cruxRaw['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'])
                        ? round(((float) $cruxRaw['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile']) / 100, 3)
                        : null,
                    'cls_category' => $cruxRaw['CUMULATIVE_LAYOUT_SHIFT_SCORE']['category'] ?? null,
                    'fcp_ms' => $cruxRaw['FIRST_CONTENTFUL_PAINT_MS']['percentile'] ?? null,
                    'ttfb_ms' => $cruxRaw['EXPERIMENTAL_TIME_TO_FIRST_BYTE']['percentile'] ?? null,
                ];
            }

            // Compute official Google CWV pass/fail status
            $cwvStatus = $this->computeCwvStatus($lcpMs, $inpMs ?? $tbtMs, $cls);

            // Extract actionable optimization opportunities ordered by ms/byte savings
            $opportunities = [];
            foreach ($audits as $auditId => $auditItem) {
                if (!is_array($auditItem)) {
                    continue;
                }
                $score = $auditItem['score'] ?? 1;
                $detailsType = $auditItem['details']['type'] ?? '';
                $savingsMs = (float) ($auditItem['details']['overallSavingsMs'] ?? 0);
                $savingsBytes = (float) ($auditItem['details']['overallSavingsBytes'] ?? 0);

                if (($detailsType === 'opportunity' || isset(self::FIX_PLAYBOOKS[$auditId])) && is_numeric($score) && (float) $score < 0.9) {
                    $playbook = self::FIX_PLAYBOOKS[$auditId] ?? null;
                    $savingsParts = [];
                    if ($savingsMs >= 50) {
                        $savingsParts[] = 'Est. savings: ' . ($savingsMs >= 1000 ? round($savingsMs / 1000, 2) . 's' : round($savingsMs) . 'ms');
                    }
                    if ($savingsBytes >= 10240) {
                        $savingsParts[] = round($savingsBytes / 1024) . ' KiB';
                    }

                    $opportunities[] = [
                        'id' => $auditId,
                        'title' => $playbook['title'] ?? ($auditItem['title'] ?? $auditId),
                        'score' => round((float) $score, 2),
                        'severity' => (float) $score < 0.5 ? 'critical' : 'high',
                        'savings_ms' => round($savingsMs),
                        'savings_bytes' => (int) $savingsBytes,
                        'savings_display' => implode(' • ', $savingsParts) ?: ($auditItem['displayValue'] ?? null),
                        'description' => preg_replace('/\[([^\]]+)\]\([^\)]+\)/', '$1', (string) ($auditItem['description'] ?? '')),
                        'fix_steps' => $playbook['steps'] ?? [
                            'Inspect affected assets in Chrome DevTools → Lighthouse and optimize delivery.',
                        ],
                    ];
                }
            }

            usort($opportunities, fn ($a, $b) => ($b['savings_ms'] <=> $a['savings_ms']) ?: ($b['savings_bytes'] <=> $a['savings_bytes']));

            return [
                'data_source' => 'pagespeed_insights_v5',
                'performance_score' => $perfScore,
                'seo_score' => $seoScore,
                'accessibility_score' => $a11yScore,
                'best_practices_score' => $bpScore,
                'lcp_ms' => $lcpMs !== null ? round($lcpMs, 2) : null,
                'inp_ms' => $inpMs !== null ? round($inpMs, 2) : null,
                'cls_score' => $cls !== null ? round($cls, 4) : null,
                'fcp_ms' => $fcpMs !== null ? round($fcpMs, 2) : null,
                'ttfb_ms' => $ttfbMs !== null ? round($ttfbMs, 2) : null,
                'speed_index_ms' => $speedIdxMs !== null ? round($speedIdxMs, 2) : null,
                'tbt_ms' => $tbtMs !== null ? round($tbtMs, 2) : null,
                'cwv_status' => $cwvStatus,
                'crux_field_data' => $cruxField,
                'opportunities' => array_slice($opportunities, 0, 10),
                'diagnostics' => [
                    'final_url' => $lh['finalDisplayedUrl'] ?? $url,
                    'lighthouse_version' => $lh['lighthouseVersion'] ?? null,
                    'dom_size' => $audits['dom-size']['displayValue'] ?? null,
                    'total_byte_weight' => $audits['total-byte-weight']['displayValue'] ?? null,
                    'network_requests' => $audits['network-requests']['displayValue'] ?? null,
                ],
            ];
        } catch (Throwable $e) {
            return $this->unavailablePayload($e->getMessage());
        }
    }

    /**
     * Honest SSRF-safe live HTML speed diagnostics when PageSpeed API is unavailable/rate-limited.
     * NEVER fabricates Lighthouse scores or LCP/CLS/INP.
     */
    private function runLiveHtmlSpeedDiagnostics(string $url, string $psiError): array
    {
        $base = $this->unavailablePayload($psiError);
        try {
            if (!app()->runningUnitTests()) {
                UrlSecurityValidator::validate($url);
            }
            $start = microtime(true);
            $res = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiSpeedBot/2.0)'])
                ->timeout(10)
                ->get($url);
            $ttfbMs = round((microtime(true) - $start) * 1000, 2);

            if (!$res->successful()) {
                $base['diagnostics']['http_status'] = $res->status();
                return $base;
            }

            $html = $res->body();
            $htmlKb = round(strlen($html) / 1024, 1);
            $headHtml = preg_match('/<head[^>]*>(.*?)<\/head>/is', $html, $hm) ? $hm[1] : '';

            preg_match_all('/<script[^>]+src=["\'][^"\']+["\'][^>]*>/i', $headHtml, $headScripts);
            $blockingScripts = 0;
            foreach ($headScripts[0] ?? [] as $tag) {
                if (!preg_match('/\b(defer|async|type=["\']module["\'])\b/i', $tag)) {
                    $blockingScripts++;
                }
            }

            preg_match_all('/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $headHtml, $stylesheets);
            $stylesheetCount = count($stylesheets[0] ?? []);

            preg_match_all('/<img\b[^>]*>/i', $html, $imgs);
            $totalImgs = count($imgs[0] ?? []);
            $imgsNoDimensions = 0;
            $imgsNoLazy = 0;
            foreach ($imgs[0] ?? [] as $idx => $imgTag) {
                if (!preg_match('/\bwidth\s*=/i', $imgTag) || !preg_match('/\bheight\s*=/i', $imgTag)) {
                    $imgsNoDimensions++;
                }
                if ($idx > 1 && !preg_match('/loading\s*=\s*["\']lazy["\']/i', $imgTag)) {
                    $imgsNoLazy++;
                }
            }

            $hasViewport = (bool) preg_match('/<meta[^>]+name=["\']viewport["\']/i', $html);
            $hasPreconnect = (bool) preg_match('/<link[^>]+rel=["\']preconnect["\']/i', $html);

            $opps = [];
            if ($ttfbMs > 600) {
                $opps[] = [
                    'id' => 'server-response-time',
                    'title' => 'Reduce Initial Server Response Time (TTFB)',
                    'severity' => $ttfbMs > 1200 ? 'critical' : 'high',
                    'savings_ms' => (int) max(0, $ttfbMs - 400),
                    'savings_bytes' => 0,
                    'savings_display' => "Measured TTFB: {$ttfbMs}ms (target ≤ 600ms)",
                    'description' => 'Live HTTP measurement indicates slow initial HTML response.',
                    'fix_steps' => self::FIX_PLAYBOOKS['server-response-time']['steps'],
                ];
            }
            if ($blockingScripts > 0) {
                $opps[] = [
                    'id' => 'render-blocking-resources',
                    'title' => "Defer {$blockingScripts} Render-Blocking Script(s) in <head>",
                    'severity' => $blockingScripts >= 3 ? 'critical' : 'high',
                    'savings_ms' => 0,
                    'savings_bytes' => 0,
                    'savings_display' => "{$blockingScripts} blocking <script> tag(s) in <head>",
                    'description' => 'Synchronous scripts in <head> pause HTML parsing and delay FCP & LCP.',
                    'fix_steps' => self::FIX_PLAYBOOKS['render-blocking-resources']['steps'],
                ];
            }
            if ($imgsNoDimensions > 0) {
                $opps[] = [
                    'id' => 'layout-shifts',
                    'title' => "Add Explicit Width & Height on {$imgsNoDimensions} Image(s) to Prevent CLS",
                    'severity' => 'high',
                    'savings_ms' => 0,
                    'savings_bytes' => 0,
                    'savings_display' => "{$imgsNoDimensions} of {$totalImgs} images missing dimensions",
                    'description' => 'Images without explicit width/height attributes cause layout shifts while loading.',
                    'fix_steps' => self::FIX_PLAYBOOKS['layout-shifts']['steps'],
                ];
            }
            if ($imgsNoLazy > 2) {
                $opps[] = [
                    'id' => 'offscreen-images',
                    'title' => "Lazy-Load {$imgsNoLazy} Offscreen Image(s)",
                    'severity' => 'medium',
                    'savings_ms' => 0,
                    'savings_bytes' => 0,
                    'savings_display' => "{$imgsNoLazy} below-fold images without loading=\"lazy\"",
                    'description' => 'Eagerly loading offscreen images wastes mobile bandwidth and delays LCP.',
                    'fix_steps' => self::FIX_PLAYBOOKS['offscreen-images']['steps'],
                ];
            }

            return [
                'data_source' => 'live_html_diagnostics',
                'performance_score' => null,
                'seo_score' => null,
                'accessibility_score' => null,
                'best_practices_score' => null,
                'lcp_ms' => null,
                'inp_ms' => null,
                'cls_score' => null,
                'fcp_ms' => null,
                'ttfb_ms' => $ttfbMs,
                'speed_index_ms' => null,
                'tbt_ms' => null,
                'cwv_status' => 'unavailable',
                'crux_field_data' => null,
                'opportunities' => $opps,
                'diagnostics' => [
                    'psi_error' => $psiError,
                    'note' => 'PageSpeed Insights API was unavailable; showing real live HTML speed diagnostics (Lighthouse scores not fabricated).',
                    'http_status' => $res->status(),
                    'html_size_kb' => $htmlKb,
                    'blocking_head_scripts' => $blockingScripts,
                    'stylesheets_count' => $stylesheetCount,
                    'total_images' => $totalImgs,
                    'images_missing_dimensions' => $imgsNoDimensions,
                    'has_viewport' => $hasViewport,
                    'has_preconnect' => $hasPreconnect,
                ],
            ];
        } catch (Throwable $e) {
            $base['diagnostics']['fallback_error'] = $e->getMessage();
            return $base;
        }
    }

    private function persistAudit(Website $website, string $url, string $urlHash, string $strategy, array $data): TechCwvAudit
    {
        return TechCwvAudit::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'url' => $url,
            'url_hash' => $urlHash,
            'strategy' => $strategy,
            'data_source' => mb_substr((string) ($data['data_source'] ?? 'unavailable'), 0, 55),
            'performance_score' => $data['performance_score'] ?? null,
            'seo_score' => $data['seo_score'] ?? null,
            'accessibility_score' => $data['accessibility_score'] ?? null,
            'best_practices_score' => $data['best_practices_score'] ?? null,
            'lcp_ms' => $data['lcp_ms'] ?? null,
            'inp_ms' => $data['inp_ms'] ?? null,
            'cls_score' => $data['cls_score'] ?? null,
            'fcp_ms' => $data['fcp_ms'] ?? null,
            'ttfb_ms' => $data['ttfb_ms'] ?? null,
            'speed_index_ms' => $data['speed_index_ms'] ?? null,
            'tbt_ms' => $data['tbt_ms'] ?? null,
            'cwv_status' => $data['cwv_status'] ?? 'unavailable',
            'crux_field_data' => $data['crux_field_data'] ?? null,
            'opportunities' => $data['opportunities'] ?? [],
            'diagnostics' => $data['diagnostics'] ?? [],
            'audited_at' => now(),
        ]);
    }

    private function computeCwvStatus(?float $lcpMs, ?float $inpOrTbtMs, ?float $cls): string
    {
        if ($lcpMs === null && $cls === null) {
            return 'unavailable';
        }
        $poor = ($lcpMs !== null && $lcpMs > 4000)
            || ($cls !== null && $cls > 0.25)
            || ($inpOrTbtMs !== null && $inpOrTbtMs > 500);
        if ($poor) {
            return 'poor';
        }
        $needsWork = ($lcpMs !== null && $lcpMs > 2500)
            || ($cls !== null && $cls > 0.1)
            || ($inpOrTbtMs !== null && $inpOrTbtMs > 200);
        return $needsWork ? 'needs_improvement' : 'good';
    }

    private function numericAudit(array $audits, string $key): ?float
    {
        $val = $audits[$key]['numericValue'] ?? null;
        return is_numeric($val) ? (float) $val : null;
    }

    private function unavailablePayload(string $reason): array
    {
        return [
            'data_source' => 'unavailable',
            'performance_score' => null,
            'seo_score' => null,
            'accessibility_score' => null,
            'best_practices_score' => null,
            'lcp_ms' => null,
            'inp_ms' => null,
            'cls_score' => null,
            'fcp_ms' => null,
            'ttfb_ms' => null,
            'speed_index_ms' => null,
            'tbt_ms' => null,
            'cwv_status' => 'unavailable',
            'crux_field_data' => null,
            'opportunities' => [],
            'diagnostics' => ['psi_error' => $reason],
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
