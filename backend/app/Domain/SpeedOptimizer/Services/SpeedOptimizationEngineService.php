<?php

namespace App\Domain\SpeedOptimizer\Services;

use App\Domain\TechnicalSeo\Services\CoreWebVitalsService;
use App\Models\AiRecommendation;
use App\Models\PlatformApiKey;
use App\Models\SpeedOptimizationTask;
use App\Models\SpeedTestRun;
use App\Models\TechCwvAudit;
use App\Models\Website;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Complete Dual-Device (Mobile + Desktop) Speed Testing, Deep Asset Diagnostics,
 * Platform-Aware Optimization Kit Generator & SEO Action Plan Integration Engine.
 */
class SpeedOptimizationEngineService
{
    private const PSI_ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    public function __construct(private CoreWebVitalsService $cwvService)
    {
    }

    /**
     * Run a complete simultaneous Mobile + Desktop Speed Test for ANY URL or domain.
     */
    public function runFullSpeedTest(
        Website $website,
        ?string $rawUrl = null,
        bool $skipExternalHttp = false
    ): SpeedTestRun {
        $targetUrl = $this->normalizeUrl($website, $rawUrl);
        $domain = preg_replace('/^www\./i', '', strtolower((string) (parse_url($targetUrl, PHP_URL_HOST) ?: $website->domain)));
        $urlHash = hash('sha256', strtolower($targetUrl));

        $mobileJson = null;
        $desktopJson = null;
        $mobileAudit = null;
        $desktopAudit = null;

        if (!$skipExternalHttp) {
            $resolved = CoreWebVitalsService::resolveApiKey();
            $apiKey = $resolved['key'];

            // Query Mobile + Desktop Google PageSpeed Insights v5 concurrently via Http::pool()
            try {
                $mobileQuery = $this->buildPsiUrl($targetUrl, 'mobile', $apiKey);
                $desktopQuery = $this->buildPsiUrl($targetUrl, 'desktop', $apiKey);

                $responses = Http::pool(fn (Pool $pool) => [
                    $pool->as('mobile')->timeout(50)->get($mobileQuery),
                    $pool->as('desktop')->timeout(50)->get($desktopQuery),
                ]);

                if (isset($responses['mobile']) && !($responses['mobile'] instanceof Throwable) && $responses['mobile']->successful()) {
                    $mobileJson = $responses['mobile']->json();
                }
                if (isset($responses['desktop']) && !($responses['desktop'] instanceof Throwable) && $responses['desktop']->successful()) {
                    $desktopJson = $responses['desktop']->json();
                }

                if (($mobileJson || $desktopJson) && $resolved['model'] instanceof PlatformApiKey) {
                    try {
                        $resolved['model']->recordUsage(($mobileJson ? 1 : 0) + ($desktopJson ? 1 : 0));
                    } catch (Throwable) {
                    }
                }
            } catch (Throwable) {
                // Fall back to individual CoreWebVitalsService runs below
            }
        }

        // Persist Mobile & Desktop TechCwvAudit records (either from pool PSI JSON or fallback diagnostics)
        $mobileAudit = is_array($mobileJson) && isset($mobileJson['lighthouseResult'])
            ? $this->persistAuditFromPsi($website, $targetUrl, $urlHash, 'mobile', $mobileJson)
            : $this->cwvService->runAudit($website, $targetUrl, 'mobile', true, $skipExternalHttp);

        $desktopAudit = is_array($desktopJson) && isset($desktopJson['lighthouseResult'])
            ? $this->persistAuditFromPsi($website, $targetUrl, $urlHash, 'desktop', $desktopJson)
            : $this->cwvService->runAudit($website, $targetUrl, 'desktop', true, $skipExternalHttp);

        // Extract deep per-resource tables from Mobile (strictest) or Desktop Lighthouse payload
        $primaryPsi = (is_array($mobileJson) && isset($mobileJson['lighthouseResult']))
            ? $mobileJson
            : ((is_array($desktopJson) && isset($desktopJson['lighthouseResult'])) ? $desktopJson : null);

        $resourceBreakdown = $this->extractResourceBreakdown($primaryPsi, $mobileAudit);
        $offendingAssets = $this->extractOffendingAssets($primaryPsi);
        $platform = $this->detectPlatform($website, $primaryPsi, $offendingAssets);

        // Compute combined speed grade
        $scores = array_values(array_filter([$mobileAudit->performance_score, $desktopAudit->performance_score], fn ($v) => $v !== null));
        $avgScore = !empty($scores) ? (int) round(array_sum($scores) / count($scores)) : null;
        $grade = $avgScore === null ? 'N/A' : match (true) {
            $avgScore >= 90 => 'A+',
            $avgScore >= 80 => 'A',
            $avgScore >= 65 => 'B',
            $avgScore >= 50 => 'C',
            $avgScore >= 35 => 'D',
            default => 'F',
        };

        // Build complete platform-tailored 1-click Optimization Kit
        $optimizationKit = $this->buildOptimizationKit($targetUrl, $domain, $platform, $offendingAssets, $mobileAudit);

        // Build concrete prioritized Optimization Tasks
        $taskPayloads = $this->buildOptimizationTasks($targetUrl, $platform, $mobileAudit, $desktopAudit, $offendingAssets);

        $totalSavingsMs = array_sum(array_column($taskPayloads, 'savings_ms'));
        $totalSavingsKb = array_sum(array_column($taskPayloads, 'savings_kb'));

        $run = SpeedTestRun::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'url' => $targetUrl,
            'domain' => mb_substr($domain, 0, 250),
            'platform_detected' => $platform,
            'mobile_audit_id' => $mobileAudit->id,
            'desktop_audit_id' => $desktopAudit->id,
            'mobile_score' => $mobileAudit->performance_score,
            'desktop_score' => $desktopAudit->performance_score,
            'overall_speed_grade' => $grade,
            'cwv_mobile_status' => $mobileAudit->cwv_status,
            'cwv_desktop_status' => $desktopAudit->cwv_status,
            'resource_breakdown' => $resourceBreakdown,
            'offending_assets' => $offendingAssets,
            'optimization_kit' => $optimizationKit,
            'issues_count' => count($taskPayloads),
            'potential_savings_ms' => $totalSavingsMs,
            'potential_savings_kb' => $totalSavingsKb,
            'tested_at' => now(),
        ]);

        foreach ($taskPayloads as $tp) {
            SpeedOptimizationTask::create(array_merge($tp, [
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'speed_test_run_id' => $run->id,
                'status' => 'open',
            ]));
        }

        return $run->fresh(['mobileAudit', 'desktopAudit', 'tasks']);
    }

    /**
     * Compute Before vs After speed progress between latest run and previous/baseline run.
     */
    public function computeProgressDelta(Website $website): ?array
    {
        $runs = SpeedTestRun::where('website_id', $website->id)
            ->with(['mobileAudit:id,lcp_ms,cls_score,ttfb_ms', 'desktopAudit:id,lcp_ms,cls_score,ttfb_ms'])
            ->orderByDesc('tested_at')
            ->limit(10)
            ->get();

        if ($runs->count() < 2) {
            return null;
        }

        $latest = $runs->first();
        $baseline = $runs->last();

        return [
            'runs_compared' => $runs->count(),
            'baseline_date' => $baseline->tested_at?->toIso8601String(),
            'latest_date' => $latest->tested_at?->toIso8601String(),
            'mobile_score_delta' => ($latest->mobile_score !== null && $baseline->mobile_score !== null)
                ? $latest->mobile_score - $baseline->mobile_score
                : null,
            'desktop_score_delta' => ($latest->desktop_score !== null && $baseline->desktop_score !== null)
                ? $latest->desktop_score - $baseline->desktop_score
                : null,
            'mobile_lcp_delta_ms' => ($latest->mobileAudit?->lcp_ms !== null && $baseline->mobileAudit?->lcp_ms !== null)
                ? round($latest->mobileAudit->lcp_ms - $baseline->mobileAudit->lcp_ms)
                : null,
        ];
    }

    /**
     * Push a single SpeedOptimizationTask directly into SEO Action Plan (`ai_recommendations`).
     */
    public function pushTaskToActionPlan(Website $website, SpeedOptimizationTask $task): AiRecommendation
    {
        $run = $task->run;
        $steps = is_array($task->fix_steps) ? $task->fix_steps : [];
        $numbered = [];
        foreach ($steps as $i => $s) {
            $numbered[] = ($i + 1) . '. ' . $s;
        }

        $impact = $task->severity === 'critical' ? 9 : ($task->severity === 'high' ? 8 : 6);
        $confidence = 9;
        $effort = $task->category === 'images' || $task->category === 'caching_ttfb' ? 3 : 5;
        $risk = 2;

        $codeBlock = $task->fix_code_snippet
            ? "\n\nReady-to-Deploy Fix Snippet:\n" . $task->fix_code_snippet
            : '';

        $recAttrs = [
            'title' => mb_substr("[Speed Optimizer] {$task->title}", 0, 245),
            'category' => 'technical',
            'affected_url' => mb_substr($run?->url ?: ($website->target_url ?: "https://{$website->domain}"), 0, 250),
            'evidence' => [
                'speed_task_id' => $task->id,
                'speed_run_id' => $task->speed_test_run_id,
                'category' => $task->category,
                'device' => $task->device,
                'savings_ms' => $task->savings_ms,
                'savings_kb' => $task->savings_kb,
                'affected_resources' => array_slice($task->affected_resources ?? [], 0, 10),
            ],
            'recommended_action' => "{$task->summary}\n\nStep-by-Step Optimization Plan:\n" . implode("\n", $numbered) . $codeBlock,
            'reasoning_summary' => "Speed Bottleneck ({$task->severity} / {$task->device}) — Potential savings: {$task->savings_ms}ms, {$task->savings_kb} KB.",
            'expected_benefit' => "Fixing this bottleneck improves Core Web Vitals, reduces page load time by ~{$task->savings_ms}ms, and boosts mobile conversion rates.",
            'confidence_level' => 'high',
            'effort' => $effort <= 3 ? 'low' : 'medium',
            'risk_level' => 'low',
            'required_permissions' => 'editor',
            'verification_procedure' => 'Deploy the fix snippet/steps, purge CDN/browser cache, and re-run Speed Optimizer to verify score & LCP improvement.',
            'impact_score' => $impact,
            'confidence_score' => $confidence,
            'effort_score' => $effort,
            'risk_score' => $risk,
            'priority_score' => AiRecommendation::calculatePriority($impact, $confidence, $effort, $risk),
        ];

        if ($task->saved_recommendation_id) {
            $existing = AiRecommendation::find($task->saved_recommendation_id);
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

        $task->update(['saved_recommendation_id' => $rec->id]);
        return $rec;
    }

    /**
     * Build a structured CSV string of all Speed Issues & Resources for agency/client reporting.
     */
    public function exportRunCsv(SpeedTestRun $run): string
    {
        $run->loadMissing(['mobileAudit', 'desktopAudit', 'tasks']);
        $rows = [
            ['Web SEO AI — Detailed Website Speed Optimization Report'],
            ['Target URL', $run->url, 'Platform', strtoupper($run->platform_detected), 'Tested At', $run->tested_at?->toIso8601String()],
            ['Mobile Performance', $run->mobile_score ?? 'N/A', 'Mobile LCP (ms)', $run->mobileAudit?->lcp_ms ?? 'N/A', 'Mobile CLS', $run->mobileAudit?->cls_score ?? 'N/A'],
            ['Desktop Performance', $run->desktop_score ?? 'N/A', 'Desktop LCP (ms)', $run->desktopAudit?->lcp_ms ?? 'N/A', 'Desktop CLS', $run->desktopAudit?->cls_score ?? 'N/A'],
            [],
            ['Priority', 'Severity', 'Category', 'Device', 'Issue Title', 'Est. Savings (ms)', 'Est. Savings (KB)', 'Status', 'Summary', 'Top Fix Step'],
        ];

        foreach ($run->tasks as $t) {
            $rows[] = [
                $t->priority,
                strtoupper($t->severity),
                $t->category,
                $t->device,
                $t->title,
                $t->savings_ms,
                $t->savings_kb,
                $t->status,
                $t->summary,
                is_array($t->fix_steps) ? ($t->fix_steps[0] ?? '') : '',
            ];
        }

        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);
        return $csv;
    }

    private function persistAuditFromPsi(Website $website, string $url, string $urlHash, string $strategy, array $json): TechCwvAudit
    {
        $lh = $json['lighthouseResult'];
        $cats = $lh['categories'] ?? [];
        $audits = $lh['audits'] ?? [];

        $perf = isset($cats['performance']['score']) ? (int) round(((float) $cats['performance']['score']) * 100) : null;
        $seo = isset($cats['seo']['score']) ? (int) round(((float) $cats['seo']['score']) * 100) : null;
        $a11y = isset($cats['accessibility']['score']) ? (int) round(((float) $cats['accessibility']['score']) * 100) : null;
        $bp = isset($cats['best-practices']['score']) ? (int) round(((float) $cats['best-practices']['score']) * 100) : null;

        $lcp = isset($audits['largest-contentful-paint']['numericValue']) ? round((float) $audits['largest-contentful-paint']['numericValue'], 2) : null;
        $fcp = isset($audits['first-contentful-paint']['numericValue']) ? round((float) $audits['first-contentful-paint']['numericValue'], 2) : null;
        $cls = isset($audits['cumulative-layout-shift']['numericValue']) ? round((float) $audits['cumulative-layout-shift']['numericValue'], 4) : null;
        $tbt = isset($audits['total-blocking-time']['numericValue']) ? round((float) $audits['total-blocking-time']['numericValue'], 2) : null;
        $si = isset($audits['speed-index']['numericValue']) ? round((float) $audits['speed-index']['numericValue'], 2) : null;
        $ttfb = isset($audits['server-response-time']['numericValue']) ? round((float) $audits['server-response-time']['numericValue'], 2) : null;

        $cruxRaw = $json['loadingExperience']['metrics'] ?? [];
        $inp = isset($cruxRaw['INTERACTION_TO_NEXT_PAINT']['percentile']) ? round((float) $cruxRaw['INTERACTION_TO_NEXT_PAINT']['percentile'], 2) : null;
        $cruxField = (!empty($cruxRaw)) ? [
            'overall_category' => $json['loadingExperience']['overall_category'] ?? null,
            'lcp_ms' => $cruxRaw['LARGEST_CONTENTFUL_PAINT_MS']['percentile'] ?? null,
            'lcp_category' => $cruxRaw['LARGEST_CONTENTFUL_PAINT_MS']['category'] ?? null,
            'inp_ms' => $inp,
            'inp_category' => $cruxRaw['INTERACTION_TO_NEXT_PAINT']['category'] ?? null,
            'cls_score' => isset($cruxRaw['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile'])
                ? round(((float) $cruxRaw['CUMULATIVE_LAYOUT_SHIFT_SCORE']['percentile']) / 100, 3)
                : null,
            'cls_category' => $cruxRaw['CUMULATIVE_LAYOUT_SHIFT_SCORE']['category'] ?? null,
        ] : null;

        $inpOrTbt = $inp ?? $tbt;
        $cwvStatus = 'unavailable';
        if ($lcp !== null || $cls !== null) {
            if (($lcp !== null && $lcp > 4000) || ($cls !== null && $cls > 0.25) || ($inpOrTbt !== null && $inpOrTbt > 500)) {
                $cwvStatus = 'poor';
            } elseif (($lcp !== null && $lcp > 2500) || ($cls !== null && $cls > 0.1) || ($inpOrTbt !== null && $inpOrTbt > 200)) {
                $cwvStatus = 'needs_improvement';
            } else {
                $cwvStatus = 'good';
            }
        }

        return TechCwvAudit::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'url' => $url,
            'url_hash' => $urlHash,
            'strategy' => $strategy,
            'data_source' => 'pagespeed_insights_v5',
            'performance_score' => $perf,
            'seo_score' => $seo,
            'accessibility_score' => $a11y,
            'best_practices_score' => $bp,
            'lcp_ms' => $lcp,
            'inp_ms' => $inp,
            'cls_score' => $cls,
            'fcp_ms' => $fcp,
            'ttfb_ms' => $ttfb,
            'speed_index_ms' => $si,
            'tbt_ms' => $tbt,
            'cwv_status' => $cwvStatus,
            'crux_field_data' => $cruxField,
            'opportunities' => [],
            'diagnostics' => [
                'final_url' => $lh['finalDisplayedUrl'] ?? $url,
                'dom_size' => $audits['dom-size']['displayValue'] ?? null,
                'total_byte_weight' => $audits['total-byte-weight']['displayValue'] ?? null,
            ],
            'audited_at' => now(),
        ]);
    }

    private function extractResourceBreakdown(?array $psiJson, TechCwvAudit $fallbackAudit): array
    {
        $items = $psiJson['lighthouseResult']['audits']['resource-summary']['details']['items'] ?? [];
        if (is_array($items) && !empty($items)) {
            $out = [];
            foreach ($items as $it) {
                $type = (string) ($it['resourceType'] ?? 'other');
                $out[$type] = [
                    'label' => (string) ($it['label'] ?? ucfirst($type)),
                    'requests' => (int) ($it['requestCount'] ?? 0),
                    'kb' => round(((float) ($it['transferSize'] ?? 0)) / 1024, 1),
                ];
            }
            return $out;
        }

        // Fallback summary from live HTML diagnostics
        $diag = is_array($fallbackAudit->diagnostics) ? $fallbackAudit->diagnostics : [];
        return [
            'document' => ['label' => 'HTML Document', 'requests' => 1, 'kb' => (float) ($diag['html_size_kb'] ?? 0)],
            'script' => ['label' => 'Head Scripts', 'requests' => (int) ($diag['blocking_head_scripts'] ?? 0), 'kb' => 0],
            'stylesheet' => ['label' => 'Stylesheets', 'requests' => (int) ($diag['stylesheets_count'] ?? 0), 'kb' => 0],
            'image' => ['label' => 'Images', 'requests' => (int) ($diag['total_images'] ?? 0), 'kb' => 0],
        ];
    }

    private function extractOffendingAssets(?array $psiJson): array
    {
        $audits = $psiJson['lighthouseResult']['audits'] ?? [];
        if (!is_array($audits) || empty($audits)) {
            return [
                'lcp_element' => null,
                'cls_elements' => [],
                'render_blocking' => [],
                'heavy_images' => [],
                'unused_js' => [],
                'unused_css' => [],
                'third_parties' => [],
            ];
        }

        // 1. Exact LCP Element
        $lcpEl = null;
        $lcpItems = $audits['largest-contentful-paint-element']['details']['items'] ?? [];
        if (is_array($lcpItems) && !empty($lcpItems)) {
            $firstNode = $lcpItems[0]['node'] ?? ($lcpItems[0]['items'][0]['node'] ?? null);
            if (is_array($firstNode)) {
                $snippet = (string) ($firstNode['snippet'] ?? '');
                $imgUrl = null;
                if (preg_match('/src=["\']([^"\']+)["\']/i', $snippet, $m)) {
                    $imgUrl = $m[1];
                }
                $lcpEl = [
                    'selector' => (string) ($firstNode['selector'] ?? ''),
                    'snippet' => mb_substr($snippet, 0, 350),
                    'label' => (string) ($firstNode['nodeLabel'] ?? 'LCP Element'),
                    'image_url' => $imgUrl,
                ];
            }
        }

        // 2. CLS Shifting Elements
        $clsElements = [];
        foreach (array_slice($audits['layout-shift-elements']['details']['items'] ?? [], 0, 6) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $node = $it['node'] ?? [];
            $clsElements[] = [
                'selector' => (string) ($node['selector'] ?? ''),
                'snippet' => mb_substr((string) ($node['snippet'] ?? ''), 0, 220),
                'score' => isset($it['score']) ? round((float) $it['score'], 4) : 0,
            ];
        }

        // 3. Render-Blocking CSS/JS
        $renderBlocking = [];
        foreach (array_slice($audits['render-blocking-resources']['details']['items'] ?? [], 0, 10) as $it) {
            if (!empty($it['url'])) {
                $renderBlocking[] = [
                    'url' => (string) $it['url'],
                    'kb' => round(((float) ($it['totalBytes'] ?? 0)) / 1024, 1),
                    'wasted_ms' => (int) round((float) ($it['wastedMs'] ?? 0)),
                ];
            }
        }

        // 4. Heavy / Unoptimized / Next-Gen Images (deduplicated across image audits)
        $imgMap = [];
        foreach (['modern-image-formats', 'uses-optimized-images', 'uses-responsive-images', 'offscreen-images'] as $imgAuditKey) {
            foreach (array_slice($audits[$imgAuditKey]['details']['items'] ?? [], 0, 10) as $it) {
                $u = (string) ($it['url'] ?? '');
                if ($u === '') {
                    continue;
                }
                $wastedKb = round(((float) ($it['wastedBytes'] ?? 0)) / 1024, 1);
                $totalKb = round(((float) ($it['totalBytes'] ?? 0)) / 1024, 1);
                if (!isset($imgMap[$u]) || $wastedKb > $imgMap[$u]['wasted_kb']) {
                    $imgMap[$u] = [
                        'url' => $u,
                        'total_kb' => $totalKb,
                        'wasted_kb' => $wastedKb,
                        'wasted_ms' => (int) round((float) ($it['wastedMs'] ?? 0)),
                        'issue' => $imgAuditKey,
                    ];
                }
            }
        }
        $heavyImages = array_values($imgMap);
        usort($heavyImages, fn ($a, $b) => $b['wasted_kb'] <=> $a['wasted_kb']);
        $heavyImages = array_slice($heavyImages, 0, 12);

        // 5. Unused JS
        $unusedJs = [];
        foreach (array_slice($audits['unused-javascript']['details']['items'] ?? [], 0, 8) as $it) {
            if (!empty($it['url'])) {
                $unusedJs[] = [
                    'url' => (string) $it['url'],
                    'total_kb' => round(((float) ($it['totalBytes'] ?? 0)) / 1024, 1),
                    'wasted_kb' => round(((float) ($it['wastedBytes'] ?? 0)) / 1024, 1),
                ];
            }
        }

        // 6. Unused CSS
        $unusedCss = [];
        foreach (array_slice($audits['unused-css-rules']['details']['items'] ?? [], 0, 8) as $it) {
            if (!empty($it['url'])) {
                $unusedCss[] = [
                    'url' => (string) $it['url'],
                    'total_kb' => round(((float) ($it['totalBytes'] ?? 0)) / 1024, 1),
                    'wasted_kb' => round(((float) ($it['wastedBytes'] ?? 0)) / 1024, 1),
                ];
            }
        }

        // 7. Third-Party Impact
        $thirdParties = [];
        foreach (array_slice($audits['third-party-summary']['details']['items'] ?? [], 0, 8) as $it) {
            $entity = is_array($it['entity'] ?? null) ? ($it['entity']['text'] ?? 'Third Party') : (string) ($it['entity'] ?? 'Third Party');
            $thirdParties[] = [
                'entity' => $entity,
                'transfer_kb' => round(((float) ($it['transferSize'] ?? 0)) / 1024, 1),
                'blocking_ms' => (int) round((float) ($it['blockingTime'] ?? 0)),
                'main_thread_ms' => (int) round((float) ($it['mainThreadTime'] ?? 0)),
            ];
        }

        return [
            'lcp_element' => $lcpEl,
            'cls_elements' => $clsElements,
            'render_blocking' => $renderBlocking,
            'heavy_images' => $heavyImages,
            'unused_js' => $unusedJs,
            'unused_css' => $unusedCss,
            'third_parties' => $thirdParties,
        ];
    }

    private function detectPlatform(Website $website, ?array $psiJson, array $assets): string
    {
        $sitePlat = strtolower((string) ($website->platform ?? ''));
        if (str_contains($sitePlat, 'wordpress')) {
            return 'wordpress';
        }
        if (str_contains($sitePlat, 'shopify')) {
            return 'shopify';
        }

        $blob = strtolower(json_encode($assets) ?: '');
        if (str_contains($blob, '/wp-content/') || str_contains($blob, '/wp-includes/')) {
            return 'wordpress';
        }
        if (str_contains($blob, 'cdn.shopify.com')) {
            return 'shopify';
        }
        if (str_contains($blob, '/_next/static/')) {
            return 'nextjs';
        }

        return 'custom';
    }

    /**
     * Generate tailored, copy-paste & downloadable 1-Click Optimization Kits grounded in THIS site's exact offending assets.
     */
    private function buildOptimizationKit(
        string $targetUrl,
        string $domain,
        string $platform,
        array $assets,
        TechCwvAudit $mobileAudit
    ): array {
        $lcpImg = $assets['lcp_element']['image_url'] ?? ($assets['heavy_images'][0]['url'] ?? null);
        $origins = [];
        foreach (array_merge($assets['render_blocking'] ?? [], $assets['unused_js'] ?? []) as $item) {
            $host = parse_url((string) ($item['url'] ?? ''), PHP_URL_HOST);
            if ($host && !str_contains(strtolower($host), strtolower($domain))) {
                $origins["https://{$host}"] = true;
            }
        }
        $preconnectOrigins = array_slice(array_keys($origins), 0, 4);
        if (empty($preconnectOrigins)) {
            $preconnectOrigins = ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'];
        }

        // 1. Tailored HTML <head> Preload & Resource Hints
        $headLines = ["<!-- Web SEO AI Speed Boost: Paste inside <head> of {$domain} -->"];
        foreach ($preconnectOrigins as $orig) {
            $cross = str_contains($orig, 'gstatic') ? ' crossorigin' : '';
            $headLines[] = "<link rel=\"preconnect\" href=\"{$orig}\"{$cross}>";
        }
        if ($lcpImg) {
            $headLines[] = "<link rel=\"preload\" as=\"image\" href=\"{$lcpImg}\" fetchpriority=\"high\">";
        }
        foreach (array_slice($assets['render_blocking'] ?? [], 0, 3) as $rb) {
            if (str_ends_with(strtolower(parse_url($rb['url'], PHP_URL_PATH) ?? ''), '.js')) {
                $headLines[] = "<!-- Convert render-blocking script to defer: -->";
                $headLines[] = "<script src=\"{$rb['url']}\" defer></script>";
            }
        }
        $headSnippet = implode("\n", $headLines);

        // 2. Downloadable 1-File WordPress MU-Plugin (webseoai-speed-boost.php)
        $origPhpList = implode(', ', array_map(fn ($o) => "'{$o}'", $preconnectOrigins));
        $lcpPreloadPhp = $lcpImg
            ? "    echo '<link rel=\"preload\" as=\"image\" href=\"" . addslashes($lcpImg) . "\" fetchpriority=\"high\">' . \"\\n\";"
            : "    // Add your hero LCP image URL here to preload it above the fold.";

        $wpPlugin = <<<PHP
<?php
/**
 * Plugin Name: Web SEO AI Speed Boost ({$domain})
 * Description: Auto-generated performance optimizer: defers non-critical JS, preloads LCP image, preconnects external origins, lazy-loads offscreen media, and disables WP emoji bloat.
 * Version: 1.0.0
 * Place in: wp-content/mu-plugins/webseoai-speed-boost.php
 */
if (!defined('ABSPATH')) exit;

// 1. Add Preconnect & Hero LCP Preload Hints in <head>
add_action('wp_head', function () {
    foreach ([{$origPhpList}] as \$origin) {
        echo '<link rel="preconnect" href="' . esc_url(\$origin) . '" crossorigin>' . "\\n";
    }
{$lcpPreloadPhp}
}, 1);

// 2. Defer non-critical frontend JavaScript (safe: skips jQuery core & admin)
add_filter('script_loader_tag', function (\$tag, \$handle) {
    if (is_admin() || in_array(\$handle, ['jquery', 'jquery-core', 'jquery-migrate'], true)) {
        return \$tag;
    }
    if (strpos(\$tag, ' defer') === false && strpos(\$tag, ' async') === false) {
        return str_replace(' src=', ' defer src=', \$tag);
    }
    return \$tag;
}, 10, 2);

// 3. Disable WordPress Emoji scripts/styles (~18KB saved on every page)
add_action('init', function () {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
});

// 4. Enforce async decoding on all content images
add_filter('wp_get_attachment_image_attributes', function (\$attr) {
    \$attr['decoding'] = 'async';
    return \$attr;
});
PHP;

        // 3. Apache .htaccess Caching + Compression
        $htaccess = <<<HTACCESS
# Web SEO AI — Apache Speed & Caching Config ({$domain})
<IfModule mod_deflate.c>
  AddOutputFilterByType DEFLATE text/html text/plain text/css application/javascript application/json image/svg+xml font/woff2
</IfModule>

<IfModule mod_expires.c>
  ExpiresActive On
  ExpiresByType image/webp "access plus 1 year"
  ExpiresByType image/avif "access plus 1 year"
  ExpiresByType image/jpeg "access plus 1 year"
  ExpiresByType image/png "access plus 1 year"
  ExpiresByType image/svg+xml "access plus 1 year"
  ExpiresByType text/css "access plus 1 month"
  ExpiresByType application/javascript "access plus 1 month"
  ExpiresByType font/woff2 "access plus 1 year"
</IfModule>

<IfModule mod_headers.c>
  <FilesMatch "\.(webp|avif|jpg|jpeg|png|svg|woff2|css|js)$">
    Header set Cache-Control "public, max-age=31536000, immutable"
  </FilesMatch>
</IfModule>
HTACCESS;

        // 4. Nginx Performance Config
        $nginx = <<<NGINX
# Web SEO AI — Nginx Speed Config ({$domain})
gzip on;
gzip_vary on;
gzip_comp_level 6;
gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml font/woff2;

location ~* \.(?:webp|avif|jpg|jpeg|png|gif|ico|svg|woff2|css|js)$ {
    expires 365d;
    add_header Cache-Control "public, max-age=31536000, immutable";
    access_log off;
}
NGINX;

        // 5. Next.js Performance Config
        $nextjs = <<<TS
// Web SEO AI — next.config.ts Speed Optimization ({$domain})
import type { NextConfig } from 'next';

const nextConfig: NextConfig = {
  compress: true,
  images: {
    formats: ['image/avif', 'image/webp'],
    minimumCacheTTL: 31536000,
  },
  async headers() {
    return [
      {
        source: '/:all*(svg|jpg|jpeg|png|webp|avif|woff2)',
        headers: [{ key: 'Cache-Control', value: 'public, max-age=31536000, immutable' }],
      },
    ];
  },
};

export default nextConfig;
TS;

        // 6. Shopify Liquid Snippet
        $shopify = "{%- comment -%} Web SEO AI Speed Preload ({$domain}) — Include inside theme.liquid <head> {%- endcomment -%}\n" . $headSnippet;

        // 7. Cloudflare 1-Click Speed Checklist
        $cloudflareChecklist = [
            'Speed → Optimization → Auto Minify / Brotli: Enable Brotli compression.',
            'Speed → Optimization → Early Hints: Turn ON so preconnect/preload headers arrive before HTML.',
            'Caching → Configuration → Browser Cache TTL: Set to 1 month+ (or Respect Existing Headers).',
            'Rules → Cache Rules: Cache static HTML/assets at Edge to drop TTFB below 200ms (current mobile TTFB: ' . ($mobileAudit->ttfb_ms ? round($mobileAudit->ttfb_ms) . 'ms' : 'N/A') . ').',
            'Speed → Optimization → Polish (Pro): Enable Lossy + WebP automatic image conversion.',
        ];

        return [
            'detected_platform' => $platform,
            'head_preload_snippet' => $headSnippet,
            'wordpress_mu_plugin' => $wpPlugin,
            'apache_htaccess' => $htaccess,
            'nginx_config' => $nginx,
            'nextjs_config' => $nextjs,
            'shopify_liquid' => $shopify,
            'cloudflare_checklist' => $cloudflareChecklist,
        ];
    }

    private function buildOptimizationTasks(
        string $targetUrl,
        string $platform,
        TechCwvAudit $mobile,
        TechCwvAudit $desktop,
        array $assets
    ): array {
        $tasks = [];

        // 1. LCP Slow Task
        if ($mobile->lcp_ms !== null && $mobile->lcp_ms > 2500) {
            $lcpSec = round($mobile->lcp_ms / 1000, 2);
            $lcpImg = $assets['lcp_element']['image_url'] ?? null;
            $lcpCode = $lcpImg
                ? "<link rel=\"preload\" as=\"image\" href=\"{$lcpImg}\" fetchpriority=\"high\">\n<!-- On the hero <img> tag: -->\n<img src=\"{$lcpImg}\" fetchpriority=\"high\" loading=\"eager\" decoding=\"async\" width=\"1200\" height=\"675\" alt=\"Hero\">"
                : '<link rel="preload" as="image" href="/path-to-hero.webp" fetchpriority="high">';

            $tasks[] = [
                'issue_key' => 'optimize_lcp',
                'category' => 'lcp',
                'device' => ($desktop->lcp_ms !== null && $desktop->lcp_ms > 2500) ? 'both' : 'mobile',
                'severity' => $mobile->lcp_ms > 4000 ? 'critical' : 'high',
                'priority' => 'P1',
                'title' => "Reduce Largest Contentful Paint (Mobile LCP: {$lcpSec}s → Target ≤ 2.5s)",
                'summary' => "Your main above-the-fold content takes {$lcpSec}s to paint on mobile. Preloading the LCP asset, compressing hero images to WebP/AVIF, and removing render-blocking scripts will directly improve rankings & bounce rate.",
                'savings_ms' => max(300, (int) round($mobile->lcp_ms - 2200)),
                'savings_kb' => 0,
                'affected_resources' => $assets['lcp_element'] ? [$assets['lcp_element']] : [],
                'fix_steps' => [
                    $lcpImg ? "Preload your detected LCP image ({$lcpImg}) inside <head> with fetchpriority=\"high\"." : 'Identify the hero image/heading above the fold and preload it in <head>.',
                    'Remove `loading="lazy"` from the hero LCP image (only lazy-load below-the-fold images).',
                    'Compress the hero image to WebP/AVIF under 120 KB using our built-in Image Compressor tab.',
                    'Enable full-page CDN caching so initial server TTFB drops below 500ms.',
                ],
                'fix_code_snippet' => $lcpCode,
                'fix_code_language' => 'html',
            ];
        }

        // 2. Render-Blocking CSS/JS
        $rbList = $assets['render_blocking'] ?? [];
        if (!empty($rbList)) {
            $rbMs = (int) array_sum(array_column($rbList, 'wasted_ms'));
            $rbKb = (int) round(array_sum(array_column($rbList, 'kb')));
            $firstRb = $rbList[0]['url'] ?? '';
            $tasks[] = [
                'issue_key' => 'eliminate_render_blocking',
                'category' => 'css_fonts',
                'device' => 'both',
                'severity' => $rbMs >= 600 ? 'critical' : 'high',
                'priority' => 'P1',
                'title' => 'Eliminate ' . count($rbList) . " Render-Blocking Resource(s) (Save ~{$rbMs}ms)",
                'summary' => count($rbList) . " CSS/JS file(s) in <head> pause browser rendering before first paint, delaying both FCP and LCP.",
                'savings_ms' => max(150, $rbMs),
                'savings_kb' => $rbKb,
                'affected_resources' => array_slice($rbList, 0, 8),
                'fix_steps' => [
                    'Add `defer` to non-critical `<script>` tags in `<head>` (or install our auto-generated WordPress Speed Boost plugin from the Optimization Kit tab).',
                    'Load non-critical stylesheets asynchronously using `media="print" onload="this.media=\'all\'"`.',
                    'Inline critical above-the-fold CSS (< 14 KB) directly in `<head>`.',
                ],
                'fix_code_snippet' => $firstRb
                    ? "<!-- Load non-blocking CSS/JS: -->\n<link rel=\"stylesheet\" href=\"{$firstRb}\" media=\"print\" onload=\"this.media='all'\">"
                    : '<script src="/app.js" defer></script>',
                'fix_code_language' => 'html',
            ];
        }

        // 3. Heavy / Unoptimized Images
        $heavyImgs = $assets['heavy_images'] ?? [];
        if (!empty($heavyImgs)) {
            $imgKb = (int) round(array_sum(array_column($heavyImgs, 'wasted_kb')));
            $imgMs = (int) array_sum(array_column($heavyImgs, 'wasted_ms'));
            $tasks[] = [
                'issue_key' => 'optimize_images_webp',
                'category' => 'images',
                'device' => 'both',
                'severity' => $imgKb >= 300 ? 'critical' : 'high',
                'priority' => $imgKb >= 300 ? 'P1' : 'P2',
                'title' => 'Compress & Convert ' . count($heavyImgs) . " Heavy Image(s) to WebP/AVIF (Save ~{$imgKb} KB)",
                'summary' => "Serving oversized JPEG/PNG images wastes {$imgKb} KB of mobile bandwidth and slows page paint.",
                'savings_ms' => max(100, $imgMs),
                'savings_kb' => $imgKb,
                'affected_resources' => array_slice($heavyImgs, 0, 10),
                'fix_steps' => [
                    'Open the built-in "Image Compressor (WebP)" tab right here in Speed Optimizer.',
                    'Drop your heavy hero/banner PNG/JPEG images, convert to WebP at 80% quality (typically 50–75% smaller), and replace them on your site.',
                    'Add explicit `width`, `height`, and `loading="lazy"` on all below-the-fold images.',
                ],
                'fix_code_snippet' => "<picture>\n  <source srcset=\"/images/hero.avif\" type=\"image/avif\">\n  <source srcset=\"/images/hero.webp\" type=\"image/webp\">\n  <img src=\"/images/hero.jpg\" width=\"1200\" height=\"675\" loading=\"lazy\" decoding=\"async\" alt=\"Description\">\n</picture>",
                'fix_code_language' => 'html',
            ];
        }

        // 4. Unused JS / High Main-Thread Blocking Time (TBT / INP)
        $unusedJs = $assets['unused_js'] ?? [];
        $highTbt = ($mobile->tbt_ms !== null && $mobile->tbt_ms > 200) || ($mobile->inp_ms !== null && $mobile->inp_ms > 200);
        if (!empty($unusedJs) || $highTbt) {
            $jsKb = (int) round(array_sum(array_column($unusedJs, 'wasted_kb')));
            $tbtMs = (int) round((float) ($mobile->tbt_ms ?? $mobile->inp_ms ?? 0));
            $tasks[] = [
                'issue_key' => 'reduce_unused_js_tbt',
                'category' => 'inp_js',
                'device' => 'mobile',
                'severity' => $tbtMs > 500 || $jsKb > 200 ? 'critical' : 'high',
                'priority' => $tbtMs > 500 ? 'P1' : 'P2',
                'title' => "Reduce Unused JavaScript & Main-Thread Blocking (TBT: {$tbtMs}ms, Unused JS: {$jsKb} KB)",
                'summary' => 'Heavy JavaScript execution freezes the mobile main thread, hurting INP interactivity and Lighthouse Performance score.',
                'savings_ms' => max(150, (int) round($tbtMs * 0.6)),
                'savings_kb' => $jsKb,
                'affected_resources' => array_slice($unusedJs, 0, 8),
                'fix_steps' => [
                    'Code-split non-critical routes, modals, and sliders using dynamic `import()`.',
                    'Delay chat widgets, marketing pixels, and analytics until first user scroll/click.',
                    'Remove unused WordPress plugins or legacy jQuery libraries.',
                ],
                'fix_code_snippet' => "// Delay non-critical third-party script until first user interaction:\nconst loadDeferred = () => { /* inject chat/pixel script */ };\n['scroll', 'mousemove', 'touchstart'].forEach(ev => window.addEventListener(ev, loadDeferred, { once: true, passive: true }));",
                'fix_code_language' => 'javascript',
            ];
        }

        // 5. CLS Layout Shift Task
        if (($mobile->cls_score !== null && $mobile->cls_score > 0.1) || !empty($assets['cls_elements'])) {
            $clsVal = $mobile->cls_score ?? 0;
            if ($clsVal > 0.08) {
                $tasks[] = [
                    'issue_key' => 'fix_cls_layout_shifts',
                    'category' => 'cls',
                    'device' => 'both',
                    'severity' => $clsVal > 0.25 ? 'critical' : 'high',
                    'priority' => $clsVal > 0.25 ? 'P1' : 'P2',
                    'title' => "Eliminate Cumulative Layout Shifts (CLS: {$clsVal} → Target ≤ 0.10)",
                    'summary' => 'Visible page elements are shifting unexpectedly during load, hurting user experience and Google Core Web Vitals.',
                    'savings_ms' => 0,
                    'savings_kb' => 0,
                    'affected_resources' => array_slice($assets['cls_elements'] ?? [], 0, 6),
                    'fix_steps' => [
                        'Add explicit `width` and `height` attributes (or CSS `aspect-ratio`) to every `<img>`, `<iframe>`, and video.',
                        'Reserve fixed `min-height` containers for top banners, cookie bars, and dynamic embeds.',
                        'Add `font-display: swap;` to all `@font-face` declarations.',
                    ],
                    'fix_code_snippet' => "/* Prevent CLS on responsive images & banners */\nimg, video, iframe { max-width: 100%; height: auto; aspect-ratio: attr(width) / attr(height); }\n@font-face { font-family: 'BrandFont'; src: url('/fonts/brand.woff2') format('woff2'); font-display: swap; }",
                    'fix_code_language' => 'css',
                ];
            }
        }

        // 6. Slow Server TTFB & Caching
        if ($mobile->ttfb_ms !== null && $mobile->ttfb_ms > 600) {
            $ttfbMs = (int) round($mobile->ttfb_ms);
            $tasks[] = [
                'issue_key' => 'reduce_server_ttfb_caching',
                'category' => 'caching_ttfb',
                'device' => 'both',
                'severity' => $ttfbMs > 1200 ? 'critical' : 'high',
                'priority' => $ttfbMs > 1200 ? 'P1' : 'P2',
                'title' => "Reduce Slow Server Response Time (TTFB: {$ttfbMs}ms → Target ≤ 600ms)",
                'summary' => "Your server takes {$ttfbMs}ms before sending the first byte of HTML. Every extra millisecond of TTFB directly delays FCP and LCP.",
                'savings_ms' => max(200, $ttfbMs - 400),
                'savings_kb' => 0,
                'affected_resources' => [['url' => $targetUrl, 'ttfb_ms' => $ttfbMs]],
                'fix_steps' => [
                    'Enable full-page Edge CDN caching (Cloudflare Cache Rules / Vercel Edge / LiteSpeed Cache).',
                    'Deploy the Apache `.htaccess` or Nginx caching & Brotli/Gzip config from the 1-Click Optimization Kit tab.',
                    'Enable PHP OPcache + Redis object caching and optimize heavy homepage database queries.',
                ],
                'fix_code_snippet' => "Cache-Control: public, max-age=300, s-maxage=3600, stale-while-revalidate=86400",
                'fix_code_language' => 'http',
            ];
        }

        // 7. Third-Party Script Overhead
        $heavyThirdParties = array_values(array_filter(
            $assets['third_parties'] ?? [],
            fn ($tp) => ($tp['blocking_ms'] ?? 0) >= 100 || ($tp['transfer_kb'] ?? 0) >= 100
        ));
        if (!empty($heavyThirdParties)) {
            $tpMs = (int) array_sum(array_column($heavyThirdParties, 'blocking_ms'));
            $tpKb = (int) round(array_sum(array_column($heavyThirdParties, 'transfer_kb')));
            $tasks[] = [
                'issue_key' => 'optimize_third_party_scripts',
                'category' => 'third_party',
                'device' => 'mobile',
                'severity' => $tpMs >= 400 ? 'high' : 'medium',
                'priority' => 'P2',
                'title' => 'Trim Heavy Third-Party Scripts (' . count($heavyThirdParties) . " Providers, {$tpMs}ms Blocking)",
                'summary' => "External scripts (analytics, pixels, embeds, widgets) add {$tpKb} KB and {$tpMs}ms of blocking main-thread time.",
                'savings_ms' => max(100, (int) round($tpMs * 0.7)),
                'savings_kb' => $tpKb,
                'affected_resources' => array_slice($heavyThirdParties, 0, 8),
                'fix_steps' => [
                    'Audit Google Tag Manager and delete inactive marketing pixels or duplicate analytics tags.',
                    'Lazy-load YouTube/Maps iframes with `loading="lazy"` or a lightweight click-to-load facade.',
                    'Self-host Google Fonts (WOFF2) to eliminate extra third-party DNS/TLS handshakes.',
                ],
                'fix_code_snippet' => '<iframe src="https://maps.google.com/..." loading="lazy" width="600" height="400" title="Location Map"></iframe>',
                'fix_code_language' => 'html',
            ];
        }

        // 8. Unused CSS Cleanup
        $unusedCss = $assets['unused_css'] ?? [];
        $cssKb = (int) round(array_sum(array_column($unusedCss, 'wasted_kb')));
        if ($cssKb >= 30) {
            $tasks[] = [
                'issue_key' => 'purge_unused_css',
                'category' => 'css_fonts',
                'device' => 'both',
                'severity' => 'medium',
                'priority' => 'P3',
                'title' => "Purge {$cssKb} KB of Unused CSS Rules",
                'summary' => "Your stylesheets ship {$cssKb} KB of CSS rules not used on initial render.",
                'savings_ms' => 100,
                'savings_kb' => $cssKb,
                'affected_resources' => array_slice($unusedCss, 0, 8),
                'fix_steps' => [
                    'Enable CSS purging (Tailwind JIT / PurgeCSS / WP Rocket Remove Unused CSS).',
                    'Dequeue unused page-builder stylesheets on pages where those widgets are not used.',
                ],
                'fix_code_snippet' => null,
                'fix_code_language' => null,
            ];
        }

        // If site ran in live_html_diagnostics fallback mode (no PSI data), also include fallback opportunities
        if (empty($tasks) && !empty($mobile->opportunities)) {
            foreach (array_slice($mobile->opportunities, 0, 5) as $idx => $opp) {
                $tasks[] = [
                    'issue_key' => (string) ($opp['id'] ?? "diag_{$idx}"),
                    'category' => 'caching_ttfb',
                    'device' => 'both',
                    'severity' => (string) ($opp['severity'] ?? 'high'),
                    'priority' => ($opp['severity'] ?? '') === 'critical' ? 'P1' : 'P2',
                    'title' => mb_substr((string) ($opp['title'] ?? 'Optimize page speed'), 0, 250),
                    'summary' => (string) ($opp['description'] ?? 'Detected via live HTML speed diagnostics.'),
                    'savings_ms' => (int) ($opp['savings_ms'] ?? 0),
                    'savings_kb' => (int) round(((int) ($opp['savings_bytes'] ?? 0)) / 1024),
                    'affected_resources' => [],
                    'fix_steps' => is_array($opp['fix_steps'] ?? null) ? $opp['fix_steps'] : [],
                    'fix_code_snippet' => null,
                    'fix_code_language' => null,
                ];
            }
        }

        return $tasks;
    }

    private function buildPsiUrl(string $url, string $strategy, string $apiKey): string
    {
        $parts = [
            'url=' . urlencode($url),
            'strategy=' . urlencode($strategy),
            'category=performance',
            'category=seo',
            'category=accessibility',
            'category=best-practices',
        ];
        if ($apiKey !== '') {
            $parts[] = 'key=' . urlencode($apiKey);
        }
        return self::PSI_ENDPOINT . '?' . implode('&', $parts);
    }

    private function normalizeUrl(Website $website, ?string $raw): string
    {
        $clean = trim((string) ($raw ?? ''));
        if ($clean === '') {
            return $website->target_url ?: "https://{$website->domain}";
        }
        if (str_starts_with($clean, '/')) {
            return rtrim($website->target_url ?: "https://{$website->domain}", '/') . $clean;
        }
        return str_contains($clean, '://') ? $clean : "https://{$clean}";
    }
}
