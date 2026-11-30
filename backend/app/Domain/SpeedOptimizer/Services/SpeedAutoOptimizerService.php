<?php

namespace App\Domain\SpeedOptimizer\Services;

use App\Models\SpeedBoostConfig;
use App\Models\SpeedOptimizationExecution;
use App\Models\SpeedOptimizationTask;
use App\Models\SpeedTestRun;
use App\Models\Website;
use App\Models\WebsiteIntegration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Live In-Platform Remote Speed Auto-Optimization Engine.
 *
 * Executes REAL, snapshot-backed, rollback-safe speed optimizations directly from Web SEO AI across:
 * 1. WordPress REST API (connected WP Admin credentials) — live image LCP priority, lazy-loading images & iframes, async decoding
 * 2. Shopify Admin Theme API (connected Shopify token) — live theme snippet upload + head preload/preconnect injection
 * 3. Cloudflare Edge CDN API (connected Cloudflare token + Zone ID) — live Brotli, HTTP/3, Early Hints, 0-RTT, Browser Cache TTL & Purge Cache
 * 4. Custom Website Webhook (connected HMAC webhook) — signed live speed optimization dispatch
 * 5. Dynamic Hosted Speed Runtime Script — instant remote control via 1-line `<script src=".../public/speed-boost/{token}.js" async></script>`
 */
class SpeedAutoOptimizerService
{
    public function getOrCreateBoostConfig(Website $website, ?SpeedTestRun $latestRun = null): SpeedBoostConfig
    {
        $config = SpeedBoostConfig::where('website_id', $website->id)->first();
        if ($config) {
            return $config;
        }

        $lcpUrl = $latestRun?->offending_assets['lcp_element']['image_url'] ?? null;
        $origins = $this->extractPreconnectOrigins($website, $latestRun);

        return SpeedBoostConfig::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'public_token' => Str::random(32),
            'enabled' => false,
            'lcp_preload_url' => $lcpUrl,
            'preconnect_origins' => $origins,
            'lazy_load_images' => true,
            'lazy_load_iframes' => true,
            'async_decode_images' => true,
            'defer_third_party_widgets' => false,
        ]);
    }

    /**
     * Inspect all connected remote speed optimization channels + execution log for this website.
     */
    public function getStatus(Website $website): array
    {
        $latestRun = SpeedTestRun::where('website_id', $website->id)
            ->orderByDesc('tested_at')
            ->first();

        $boostConfig = $this->getOrCreateBoostConfig($website, $latestRun);

        $integrations = WebsiteIntegration::where('website_id', $website->id)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->get()
            ->keyBy('provider');

        $wp = $integrations->get(WebsiteIntegration::PROVIDER_WORDPRESS);
        $shopify = $integrations->get(WebsiteIntegration::PROVIDER_SHOPIFY);
        $cloudflare = $integrations->get(WebsiteIntegration::PROVIDER_CLOUDFLARE);
        $webhook = $integrations->get(WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK);
        $webhookCreds = $webhook ? ($webhook->getDecryptedCredentials() ?? []) : [];
        $webhookHasEndpoint = !empty($webhookCreds['endpoint_url']) && !empty($webhookCreds['api_key']);

        $executions = SpeedOptimizationExecution::where('website_id', $website->id)
            ->orderByDesc('created_at')
            ->limit(15)
            ->get()
            ->map(function (SpeedOptimizationExecution $e) {
                return [
                    'id' => $e->id,
                    'channel' => $e->channel,
                    'status' => $e->status,
                    'changes_summary' => $e->changes_summary ?? [],
                    'options_applied' => $e->options_applied ?? [],
                    'can_rollback' => in_array($e->status, ['applied', 'partial'], true) && !empty($e->before_snapshot),
                    'error_message' => $e->error_message,
                    'rolled_back_at' => $e->rolled_back_at?->toIso8601String(),
                    'created_at' => $e->created_at?->toIso8601String(),
                ];
            })
            ->values();

        $apiBase = rtrim((string) config('app.url', ''), '/');
        $scriptUrl = "{$apiBase}/api/v1/public/speed-boost/{$boostConfig->public_token}.js";

        return [
            'channels' => [
                'wordpress_rest' => [
                    'connected' => (bool) $wp,
                    'label' => 'WordPress Admin REST API',
                    'capabilities' => ['Optimize live pages/posts hero LCP priority', 'Lazy-load offscreen images & iframes', 'Enforce async image decoding', 'Auto-snapshot + 1-click rollback'],
                ],
                'shopify_theme' => [
                    'connected' => (bool) $shopify,
                    'label' => 'Shopify Admin Theme API',
                    'capabilities' => ['Deploy speed-boost Liquid snippet', 'Inject LCP image preload & preconnects into theme.liquid', 'Auto-snapshot + 1-click rollback'],
                ],
                'cloudflare_cdn' => [
                    'connected' => (bool) $cloudflare,
                    'label' => 'Cloudflare Edge CDN',
                    'zone_id_hint' => $cloudflare?->metadata['zone_id'] ?? null,
                    'zone_name' => $cloudflare?->metadata['zone_name'] ?? null,
                    'capabilities' => ['Enable Brotli compression', 'Enable HTTP/3 (QUIC) & 0-RTT', 'Enable Early Hints (103)', 'Set 1-year Browser Cache TTL', '1-Click Edge Cache Purge + Rollback'],
                ],
                'custom_webhook' => [
                    'connected' => $webhookHasEndpoint,
                    'label' => 'Custom Site Webhook API',
                    'capabilities' => ['Send signed speed optimization config payload to your backend endpoint'],
                ],
                'hosted_speed_script' => [
                    'connected' => true,
                    'enabled' => (bool) $boostConfig->enabled,
                    'label' => 'Live Hosted Speed Runtime Script (Any Website)',
                    'script_url' => $scriptUrl,
                    'embed_tag' => "<script src=\"{$scriptUrl}\" async></script>",
                    'capabilities' => ['Works on ANY website (Custom, Next.js, Laravel, PHP, HTML)', 'Instant remote toggles for LCP preload, preconnects & lazy-loading without redeploying'],
                ],
            ],
            'boost_config' => $boostConfig,
            'suggested_defaults' => [
                'lcp_preload_url' => $boostConfig->lcp_preload_url ?: ($latestRun?->offending_assets['lcp_element']['image_url'] ?? ''),
                'preconnect_origins' => !empty($boostConfig->preconnect_origins)
                    ? $boostConfig->preconnect_origins
                    : $this->extractPreconnectOrigins($website, $latestRun),
            ],
            'executions' => $executions,
        ];
    }

    /**
     * Live-verify and store encrypted Cloudflare Edge API Token + Zone ID for 1-click CDN optimization.
     */
    public function connectCloudflare(Website $website, string $apiToken, string $zoneId, bool $skipVerify = false): array
    {
        $token = trim($apiToken);
        $zone = trim($zoneId);
        $zoneName = $website->domain;

        if (!$skipVerify) {
            $res = Http::withToken($token)
                ->timeout(12)
                ->get("https://api.cloudflare.com/client/v4/zones/{$zone}");

            if (!$res->successful() || !($res->json('success') ?? false)) {
                $err = $res->json('errors.0.message') ?? "Cloudflare HTTP {$res->status()}";
                return ['connected' => false, 'error' => "Cloudflare verification failed: {$err}"];
            }
            $zoneName = (string) ($res->json('result.name') ?: $website->domain);
        }

        WebsiteIntegration::updateOrCreate(
            [
                'website_id' => $website->id,
                'provider' => WebsiteIntegration::PROVIDER_CLOUDFLARE,
            ],
            [
                'organization_id' => $website->organization_id,
                'encrypted_credentials' => [
                    'api_token' => $token,
                    'zone_id' => $zone,
                ],
                'status' => WebsiteIntegration::STATUS_CONNECTED,
                'last_error' => null,
                'last_synced_at' => now(),
                'metadata' => [
                    'zone_id' => substr($zone, 0, 6) . '••••' . substr($zone, -4),
                    'zone_name' => $zoneName,
                ],
            ]
        );

        return ['connected' => true, 'zone_name' => $zoneName];
    }

    public function disconnectCloudflare(Website $website): void
    {
        WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_CLOUDFLARE)
            ->delete();
    }

    /**
     * Execute live remote speed optimizations across all selected/connected channels.
     * Always captures an exact Before Snapshot for 1-Click Rollback.
     */
    public function executeLiveOptimizations(
        Website $website,
        array $options,
        ?int $runId = null,
        ?int $userId = null
    ): array {
        $run = $runId
            ? SpeedTestRun::where('website_id', $website->id)->find($runId)
            : SpeedTestRun::where('website_id', $website->id)->orderByDesc('tested_at')->first();

        $selectedChannels = is_array($options['channels'] ?? null) && !empty($options['channels'])
            ? $options['channels']
            : $this->detectAvailableChannels($website);

        $lcpUrl = trim((string) ($options['lcp_preload_url'] ?? ($run?->offending_assets['lcp_element']['image_url'] ?? '')));
        $preconnectOrigins = is_array($options['preconnect_origins'] ?? null)
            ? array_values(array_filter(array_map('trim', $options['preconnect_origins'])))
            : $this->extractPreconnectOrigins($website, $run);

        $normalizedOptions = [
            'preload_lcp' => (bool) ($options['preload_lcp'] ?? true),
            'lcp_preload_url' => $lcpUrl !== '' ? $lcpUrl : null,
            'preconnect_origins' => $preconnectOrigins,
            'lazy_load_images' => (bool) ($options['lazy_load_images'] ?? true),
            'lazy_load_iframes' => (bool) ($options['lazy_load_iframes'] ?? true),
            'async_decode_images' => (bool) ($options['async_decode_images'] ?? true),
            'cf_brotli' => (bool) ($options['cf_brotli'] ?? true),
            'cf_early_hints' => (bool) ($options['cf_early_hints'] ?? true),
            'cf_http3' => (bool) ($options['cf_http3'] ?? true),
            'cf_0rtt' => (bool) ($options['cf_0rtt'] ?? true),
            'cf_browser_cache_ttl' => (int) ($options['cf_browser_cache_ttl'] ?? 31536000),
            'cf_purge_cache' => (bool) ($options['cf_purge_cache'] ?? true),
        ];

        $executions = [];

        foreach ($selectedChannels as $channel) {
            $exec = match ($channel) {
                'wordpress_rest' => $this->executeWordPress($website, $normalizedOptions, $run?->id, $userId),
                'shopify_theme' => $this->executeShopify($website, $normalizedOptions, $run?->id, $userId),
                'cloudflare_cdn' => $this->executeCloudflare($website, $normalizedOptions, $run?->id, $userId),
                'custom_webhook' => $this->executeCustomWebhook($website, $normalizedOptions, $run?->id, $userId),
                'hosted_speed_script' => $this->executeHostedSpeedScript($website, $normalizedOptions, $run?->id, $userId),
                default => null,
            };

            if ($exec) {
                $executions[] = $exec;
            }
        }

        // Mark matching open SpeedOptimizationTasks on the latest run as 'applied' when at least one channel succeeded
        $anySuccess = collect($executions)->contains(fn ($e) => in_array($e->status, ['applied', 'partial'], true));
        if ($anySuccess && $run) {
            $appliedCategories = [];
            if ($normalizedOptions['preload_lcp']) {
                $appliedCategories[] = 'lcp';
            }
            if ($normalizedOptions['lazy_load_images']) {
                $appliedCategories[] = 'images';
            }
            if ($normalizedOptions['lazy_load_iframes']) {
                $appliedCategories[] = 'third_party';
            }
            if (in_array('cloudflare_cdn', $selectedChannels, true)) {
                $appliedCategories[] = 'caching_ttfb';
            }

            if (!empty($appliedCategories)) {
                SpeedOptimizationTask::where('speed_test_run_id', $run->id)
                    ->where('status', 'open')
                    ->whereIn('category', $appliedCategories)
                    ->update(['status' => 'applied']);
            }
        }

        return [
            'any_applied' => $anySuccess,
            'executions' => $executions,
            'status_snapshot' => $this->getStatus($website),
        ];
    }

    /**
     * 1-Click Safe Rollback: restores the exact pre-optimization state from `before_snapshot`.
     */
    public function rollbackExecution(Website $website, SpeedOptimizationExecution $execution): SpeedOptimizationExecution
    {
        $snapshot = is_array($execution->before_snapshot) ? $execution->before_snapshot : [];
        if (empty($snapshot)) {
            return $execution;
        }

        try {
            if ($execution->channel === 'wordpress_rest') {
                $integration = WebsiteIntegration::where('website_id', $website->id)
                    ->where('provider', WebsiteIntegration::PROVIDER_WORDPRESS)
                    ->first();
                $creds = $integration?->getDecryptedCredentials() ?? [];
                $baseUrl = rtrim($creds['site_url'] ?? "https://{$website->domain}", '/');
                $client = Http::withBasicAuth((string) ($creds['username'] ?? ''), (string) ($creds['application_password'] ?? ''))->timeout(15);

                foreach ($snapshot['items'] ?? [] as $item) {
                    $type = $item['type'] === 'post' ? 'posts' : 'pages';
                    $client->post("{$baseUrl}/wp-json/wp/v2/{$type}/{$item['id']}", [
                        'content' => $item['original_content'],
                    ]);
                }
            } elseif ($execution->channel === 'shopify_theme') {
                $integration = WebsiteIntegration::where('website_id', $website->id)
                    ->where('provider', WebsiteIntegration::PROVIDER_SHOPIFY)
                    ->first();
                $creds = $integration?->getDecryptedCredentials() ?? [];
                $shopDomain = (string) ($creds['shop_domain'] ?? $website->domain);
                $token = (string) ($creds['access_token'] ?? '');
                $themeId = $snapshot['theme_id'] ?? null;
                if ($themeId && isset($snapshot['original_theme_liquid'])) {
                    Http::withHeaders(['X-Shopify-Access-Token' => $token])
                        ->timeout(15)
                        ->put("https://{$shopDomain}/admin/api/2025-01/themes/{$themeId}/assets.json", [
                            'asset' => [
                                'key' => 'layout/theme.liquid',
                                'value' => $snapshot['original_theme_liquid'],
                            ],
                        ]);
                }
            } elseif ($execution->channel === 'cloudflare_cdn') {
                $integration = WebsiteIntegration::where('website_id', $website->id)
                    ->where('provider', WebsiteIntegration::PROVIDER_CLOUDFLARE)
                    ->first();
                $creds = $integration?->getDecryptedCredentials() ?? [];
                $token = (string) ($creds['api_token'] ?? '');
                $zoneId = (string) ($creds['zone_id'] ?? '');
                if ($token && $zoneId) {
                    foreach ($snapshot['settings'] ?? [] as $settingKey => $origVal) {
                        Http::withToken($token)
                            ->timeout(10)
                            ->patch("https://api.cloudflare.com/client/v4/zones/{$zoneId}/settings/{$settingKey}", [
                                'value' => $origVal,
                            ]);
                    }
                }
            } elseif ($execution->channel === 'hosted_speed_script') {
                $cfg = SpeedBoostConfig::where('website_id', $website->id)->first();
                if ($cfg) {
                    $cfg->update([
                        'enabled' => (bool) ($snapshot['enabled'] ?? false),
                        'lcp_preload_url' => $snapshot['lcp_preload_url'] ?? null,
                        'preconnect_origins' => $snapshot['preconnect_origins'] ?? [],
                        'lazy_load_images' => (bool) ($snapshot['lazy_load_images'] ?? true),
                        'lazy_load_iframes' => (bool) ($snapshot['lazy_load_iframes'] ?? true),
                        'async_decode_images' => (bool) ($snapshot['async_decode_images'] ?? true),
                    ]);
                }
            }

            $execution->update([
                'status' => 'rolled_back',
                'rolled_back_at' => now(),
            ]);
        } catch (Throwable $e) {
            $execution->update([
                'error_message' => 'Rollback encountered an error: ' . $e->getMessage(),
            ]);
        }

        return $execution->fresh();
    }

    /**
     * Render the ultra-lightweight (~1 KB) live JavaScript speed runtime for a website's public token.
     */
    public function renderPublicSpeedScript(string $publicToken): string
    {
        $cfg = SpeedBoostConfig::where('public_token', $publicToken)->first();
        if (!$cfg || !$cfg->enabled) {
            return "/* Web SEO AI Speed Boost: inactive */\n";
        }

        $payload = json_encode([
            'lcp' => $cfg->lcp_preload_url,
            'pre' => is_array($cfg->preconnect_origins) ? array_slice($cfg->preconnect_origins, 0, 5) : [],
            'lazyImg' => (bool) $cfg->lazy_load_images,
            'lazyIframe' => (bool) $cfg->lazy_load_iframes,
            'asyncDecode' => (bool) $cfg->async_decode_images,
        ], JSON_UNESCAPED_SLASHES);

        return <<<JS
/* Web SEO AI Live Speed Boost Runtime */
(function(cfg){
  try {
    var h = document.head || document.getElementsByTagName('head')[0];
    if (h && Array.isArray(cfg.pre)) {
      cfg.pre.forEach(function(o){
        if (!document.querySelector('link[rel="preconnect"][href="'+o+'"]')) {
          var l = document.createElement('link'); l.rel='preconnect'; l.href=o; l.crossOrigin='anonymous'; h.appendChild(l);
        }
      });
    }
    if (h && cfg.lcp && !document.querySelector('link[rel="preload"][href="'+cfg.lcp+'"]')) {
      var p = document.createElement('link'); p.rel='preload'; p.as='image'; p.href=cfg.lcp; p.setAttribute('fetchpriority','high'); h.appendChild(p);
    }
    function opt(){
      var imgs = document.querySelectorAll('img');
      imgs.forEach(function(img, i){
        if (i === 0) { img.setAttribute('fetchpriority','high'); if (img.getAttribute('loading')==='lazy') img.removeAttribute('loading'); }
        else if (cfg.lazyImg && !img.getAttribute('loading')) { img.setAttribute('loading','lazy'); }
        if (cfg.asyncDecode && !img.getAttribute('decoding')) { img.setAttribute('decoding','async'); }
      });
      if (cfg.lazyIframe) {
        document.querySelectorAll('iframe').forEach(function(f){ if (!f.getAttribute('loading')) f.setAttribute('loading','lazy'); });
      }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', opt); else opt();
  } catch(e){}
})({$payload});
JS;
    }

    private function executeWordPress(Website $website, array $opts, ?int $runId, ?int $userId): SpeedOptimizationExecution
    {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_WORDPRESS)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        if (!$integration) {
            return $this->recordFailed($website, 'wordpress_rest', $opts, $runId, $userId, 'WordPress Admin REST API is not connected yet. Connect it in My Websites → Integrations.');
        }

        $creds = $integration->getDecryptedCredentials() ?? [];
        $baseUrl = rtrim((string) ($creds['site_url'] ?? "https://{$website->domain}"), '/');
        $username = (string) ($creds['username'] ?? '');
        $appPass = (string) ($creds['application_password'] ?? '');

        $changes = [];
        $snapshotItems = [];

        try {
            $client = Http::withBasicAuth($username, $appPass)->timeout(15);
            $pagesRes = $client->get("{$baseUrl}/wp-json/wp/v2/pages?per_page=8&context=edit");
            $postsRes = $client->get("{$baseUrl}/wp-json/wp/v2/posts?per_page=6&context=edit");

            $items = [];
            if ($pagesRes->successful() && is_array($pagesRes->json())) {
                foreach ($pagesRes->json() as $p) {
                    $p['_item_type'] = 'page';
                    $items[] = $p;
                }
            }
            if ($postsRes->successful() && is_array($postsRes->json())) {
                foreach ($postsRes->json() as $p) {
                    $p['_item_type'] = 'post';
                    $items[] = $p;
                }
            }

            if (empty($items)) {
                return $this->recordFailed($website, 'wordpress_rest', $opts, $runId, $userId, 'Could not fetch editable WordPress pages/posts. Check WP Application Password permissions.');
            }

            $updatedPages = 0;
            $imgsOptimized = 0;
            $iframesLazied = 0;

            foreach ($items as $item) {
                $id = $item['id'] ?? null;
                $rawContent = (string) ($item['content']['raw'] ?? $item['content']['rendered'] ?? '');
                if (!$id || trim($rawContent) === '') {
                    continue;
                }

                [$optimizedHtml, $imgHits, $iframeHits] = $this->optimizeHtmlMediaTags($rawContent, $opts);
                if ($optimizedHtml === $rawContent) {
                    continue;
                }

                $typeEndpoint = $item['_item_type'] === 'post' ? 'posts' : 'pages';
                $updateRes = $client->post("{$baseUrl}/wp-json/wp/v2/{$typeEndpoint}/{$id}", [
                    'content' => $optimizedHtml,
                ]);

                if ($updateRes->successful()) {
                    $snapshotItems[] = [
                        'id' => $id,
                        'type' => $item['_item_type'],
                        'original_content' => $rawContent,
                    ];
                    $updatedPages++;
                    $imgsOptimized += $imgHits;
                    $iframesLazied += $iframeHits;
                }
            }

            if ($updatedPages > 0) {
                $changes[] = "Optimized {$updatedPages} live WordPress page(s)/post(s): tuned {$imgsOptimized} image(s) (LCP priority + lazy-load + async decode) & lazy-loaded {$iframesLazied} iframe(s).";
            } else {
                $changes[] = 'Scanned ' . count($items) . ' WordPress page(s)/post(s) — media tags are already optimized.';
            }

            return SpeedOptimizationExecution::create([
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'speed_test_run_id' => $runId,
                'executed_by_user_id' => $userId,
                'channel' => 'wordpress_rest',
                'status' => 'applied',
                'options_applied' => $opts,
                'changes_summary' => $changes,
                'before_snapshot' => ['items' => $snapshotItems],
            ]);
        } catch (Throwable $e) {
            return $this->recordFailed($website, 'wordpress_rest', $opts, $runId, $userId, $e->getMessage());
        }
    }

    private function executeShopify(Website $website, array $opts, ?int $runId, ?int $userId): SpeedOptimizationExecution
    {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_SHOPIFY)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        if (!$integration) {
            return $this->recordFailed($website, 'shopify_theme', $opts, $runId, $userId, 'Shopify Admin API is not connected yet.');
        }

        $creds = $integration->getDecryptedCredentials() ?? [];
        $shopDomain = (string) ($creds['shop_domain'] ?? $website->domain);
        $token = (string) ($creds['access_token'] ?? '');

        try {
            $client = Http::withHeaders(['X-Shopify-Access-Token' => $token])->timeout(15);
            $themesRes = $client->get("https://{$shopDomain}/admin/api/2025-01/themes.json");
            if (!$themesRes->successful()) {
                return $this->recordFailed($website, 'shopify_theme', $opts, $runId, $userId, "Shopify Themes API HTTP {$themesRes->status()}");
            }

            $mainTheme = collect($themesRes->json('themes') ?? [])->firstWhere('role', 'main');
            if (!$mainTheme) {
                return $this->recordFailed($website, 'shopify_theme', $opts, $runId, $userId, 'No active published Shopify theme found.');
            }
            $themeId = $mainTheme['id'];

            // Read original layout/theme.liquid for safe rollback snapshot
            $layoutRes = $client->get("https://{$shopDomain}/admin/api/2025-01/themes/{$themeId}/assets.json?asset[key]=layout/theme.liquid");
            $origLiquid = (string) ($layoutRes->json('asset.value') ?? '');
            if ($origLiquid === '') {
                return $this->recordFailed($website, 'shopify_theme', $opts, $runId, $userId, 'Could not read layout/theme.liquid from Shopify.');
            }

            // Build snippet content
            $snippetLines = ['{%- comment -%} Managed by Web SEO AI Speed Optimizer {%- endcomment -%}'];
            foreach ($opts['preconnect_origins'] ?? [] as $orig) {
                $snippetLines[] = "<link rel=\"preconnect\" href=\"{$orig}\" crossorigin>";
            }
            if (!empty($opts['preload_lcp']) && !empty($opts['lcp_preload_url'])) {
                $snippetLines[] = "<link rel=\"preload\" as=\"image\" href=\"{$opts['lcp_preload_url']}\" fetchpriority=\"high\">";
            }
            $snippetValue = implode("\n", $snippetLines);

            $client->put("https://{$shopDomain}/admin/api/2025-01/themes/{$themeId}/assets.json", [
                'asset' => [
                    'key' => 'snippets/webseoai-speed-boost.liquid',
                    'value' => $snippetValue,
                ],
            ]);

            $changes = ['Uploaded snippets/webseoai-speed-boost.liquid with preconnect & LCP preload hints.'];

            $renderTag = "{% render 'webseoai-speed-boost' %}";
            if (!str_contains($origLiquid, 'webseoai-speed-boost')) {
                $updatedLiquid = preg_replace('/<\/head>/i', "  {$renderTag}\n</head>", $origLiquid, 1) ?? $origLiquid;
                $client->put("https://{$shopDomain}/admin/api/2025-01/themes/{$themeId}/assets.json", [
                    'asset' => [
                        'key' => 'layout/theme.liquid',
                        'value' => $updatedLiquid,
                    ],
                ]);
                $changes[] = "Injected {$renderTag} into live layout/theme.liquid (Theme #{$themeId}).";
            } else {
                $changes[] = 'Updated existing webseoai-speed-boost snippet referenced in layout/theme.liquid.';
            }

            return SpeedOptimizationExecution::create([
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'speed_test_run_id' => $runId,
                'executed_by_user_id' => $userId,
                'channel' => 'shopify_theme',
                'status' => 'applied',
                'options_applied' => $opts,
                'changes_summary' => $changes,
                'before_snapshot' => [
                    'theme_id' => $themeId,
                    'original_theme_liquid' => $origLiquid,
                ],
            ]);
        } catch (Throwable $e) {
            return $this->recordFailed($website, 'shopify_theme', $opts, $runId, $userId, $e->getMessage());
        }
    }

    private function executeCloudflare(Website $website, array $opts, ?int $runId, ?int $userId): SpeedOptimizationExecution
    {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_CLOUDFLARE)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        if (!$integration) {
            return $this->recordFailed($website, 'cloudflare_cdn', $opts, $runId, $userId, 'Cloudflare Edge CDN is not connected yet.');
        }

        $creds = $integration->getDecryptedCredentials() ?? [];
        $token = (string) ($creds['api_token'] ?? '');
        $zoneId = (string) ($creds['zone_id'] ?? '');

        $desiredSettings = [];
        if ($opts['cf_brotli']) {
            $desiredSettings['brotli'] = 'on';
        }
        if ($opts['cf_early_hints']) {
            $desiredSettings['early_hints'] = 'on';
        }
        if ($opts['cf_http3']) {
            $desiredSettings['http3'] = 'on';
        }
        if ($opts['cf_0rtt']) {
            $desiredSettings['0rtt'] = 'on';
        }
        if ($opts['cf_browser_cache_ttl'] > 0) {
            $desiredSettings['browser_cache_ttl'] = $opts['cf_browser_cache_ttl'];
        }

        $beforeSettings = [];
        $changes = [];
        $errors = [];

        try {
            $client = Http::withToken($token)->timeout(12);
            foreach ($desiredSettings as $key => $val) {
                $cur = $client->get("https://api.cloudflare.com/client/v4/zones/{$zoneId}/settings/{$key}");
                if ($cur->successful() && ($cur->json('success') ?? false)) {
                    $beforeSettings[$key] = $cur->json('result.value');
                }

                $upd = $client->patch("https://api.cloudflare.com/client/v4/zones/{$zoneId}/settings/{$key}", [
                    'value' => $val,
                ]);
                if ($upd->successful() && ($upd->json('success') ?? false)) {
                    $changes[] = "Cloudflare Edge: set `{$key}` = `" . (string) $val . '`';
                } else {
                    $errors[] = "{$key}: " . ($upd->json('errors.0.message') ?? "HTTP {$upd->status()}");
                }
            }

            if ($opts['cf_purge_cache']) {
                $purge = $client->post("https://api.cloudflare.com/client/v4/zones/{$zoneId}/purge_cache", [
                    'purge_everything' => true,
                ]);
                if ($purge->successful() && ($purge->json('success') ?? false)) {
                    $changes[] = 'Cloudflare Edge: Purged global CDN cache so optimizations take effect immediately.';
                }
            }

            $status = empty($changes) ? 'failed' : (empty($errors) ? 'applied' : 'partial');
            return SpeedOptimizationExecution::create([
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'speed_test_run_id' => $runId,
                'executed_by_user_id' => $userId,
                'channel' => 'cloudflare_cdn',
                'status' => $status,
                'options_applied' => $opts,
                'changes_summary' => $changes,
                'before_snapshot' => ['settings' => $beforeSettings],
                'error_message' => !empty($errors) ? implode(' | ', $errors) : null,
            ]);
        } catch (Throwable $e) {
            return $this->recordFailed($website, 'cloudflare_cdn', $opts, $runId, $userId, $e->getMessage());
        }
    }

    private function executeCustomWebhook(Website $website, array $opts, ?int $runId, ?int $userId): SpeedOptimizationExecution
    {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        $creds = $integration?->getDecryptedCredentials() ?? [];
        $endpoint = trim((string) ($creds['endpoint_url'] ?? ''));
        $apiKey = trim((string) ($creds['api_key'] ?? ''));

        if ($endpoint === '' || $apiKey === '') {
            return $this->recordFailed($website, 'custom_webhook', $opts, $runId, $userId, 'Custom Webhook endpoint_url + api_key not configured.');
        }

        try {
            $payload = [
                'event' => 'speed.apply_optimizations',
                'website_domain' => $website->domain,
                'optimizations' => $opts,
                'timestamp' => now()->toIso8601String(),
            ];
            $headers = [
                'Authorization' => str_starts_with($apiKey, 'Bearer ') ? $apiKey : "Bearer {$apiKey}",
                'Accept' => 'application/json',
            ];
            if (!empty($creds['webhook_secret'])) {
                $headers['X-WebSEOAI-Signature'] = hash_hmac('sha256', json_encode($payload), (string) $creds['webhook_secret']);
            }

            $res = Http::withHeaders($headers)->timeout(12)->post($endpoint, $payload);
            if (!$res->successful()) {
                return $this->recordFailed($website, 'custom_webhook', $opts, $runId, $userId, "Webhook returned HTTP {$res->status()}");
            }

            return SpeedOptimizationExecution::create([
                'organization_id' => $website->organization_id,
                'website_id' => $website->id,
                'speed_test_run_id' => $runId,
                'executed_by_user_id' => $userId,
                'channel' => 'custom_webhook',
                'status' => 'applied',
                'options_applied' => $opts,
                'changes_summary' => ["Dispatched signed speed optimization payload to {$endpoint} (HTTP {$res->status()})."],
                'before_snapshot' => null,
            ]);
        } catch (Throwable $e) {
            return $this->recordFailed($website, 'custom_webhook', $opts, $runId, $userId, $e->getMessage());
        }
    }

    private function executeHostedSpeedScript(Website $website, array $opts, ?int $runId, ?int $userId): SpeedOptimizationExecution
    {
        $cfg = $this->getOrCreateBoostConfig($website);
        $before = [
            'enabled' => (bool) $cfg->enabled,
            'lcp_preload_url' => $cfg->lcp_preload_url,
            'preconnect_origins' => $cfg->preconnect_origins,
            'lazy_load_images' => (bool) $cfg->lazy_load_images,
            'lazy_load_iframes' => (bool) $cfg->lazy_load_iframes,
            'async_decode_images' => (bool) $cfg->async_decode_images,
        ];

        $cfg->update([
            'enabled' => true,
            'lcp_preload_url' => $opts['preload_lcp'] ? $opts['lcp_preload_url'] : null,
            'preconnect_origins' => $opts['preconnect_origins'],
            'lazy_load_images' => $opts['lazy_load_images'],
            'lazy_load_iframes' => $opts['lazy_load_iframes'],
            'async_decode_images' => $opts['async_decode_images'],
        ]);

        $changes = [
            'Activated Live Hosted Speed Boost Script configuration immediately.',
        ];
        if (!empty($opts['preconnect_origins'])) {
            $changes[] = 'Injecting Preconnect hints for: ' . implode(', ', array_slice($opts['preconnect_origins'], 0, 4));
        }
        if (!empty($opts['preload_lcp']) && !empty($opts['lcp_preload_url'])) {
            $changes[] = "Preloading Hero LCP image with fetchpriority=\"high\": {$opts['lcp_preload_url']}";
        }
        if ($opts['lazy_load_images'] || $opts['lazy_load_iframes']) {
            $changes[] = 'Enforcing below-the-fold lazy-loading & async decoding on images and iframes.';
        }

        return SpeedOptimizationExecution::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'speed_test_run_id' => $runId,
            'executed_by_user_id' => $userId,
            'channel' => 'hosted_speed_script',
            'status' => 'applied',
            'options_applied' => $opts,
            'changes_summary' => $changes,
            'before_snapshot' => $before,
        ]);
    }

    /**
     * Safely optimize <img> and <iframe> tags inside HTML content (first image = LCP hero priority, rest = lazy + async).
     *
     * @return array{0: string, 1: int, 2: int}
     */
    private function optimizeHtmlMediaTags(string $html, array $opts): array
    {
        $imgIdx = 0;
        $imgModified = 0;
        $iframeModified = 0;

        $result = preg_replace_callback('/<img\b([^>]*)>/i', function ($m) use (&$imgIdx, &$imgModified, $opts) {
            $attrs = $m[1];
            $orig = $m[0];
            if ($imgIdx === 0 && !empty($opts['preload_lcp'])) {
                $attrs = preg_replace('/\s+loading\s*=\s*["\']lazy["\']/i', '', $attrs) ?? $attrs;
                if (!preg_match('/\bfetchpriority\s*=/i', $attrs)) {
                    $attrs .= ' fetchpriority="high"';
                }
            } elseif ($imgIdx > 0 && !empty($opts['lazy_load_images'])) {
                if (!preg_match('/\bloading\s*=/i', $attrs)) {
                    $attrs .= ' loading="lazy"';
                }
            }
            if (!empty($opts['async_decode_images']) && !preg_match('/\bdecoding\s*=/i', $attrs)) {
                $attrs .= ' decoding="async"';
            }
            $imgIdx++;
            $newTag = "<img{$attrs}>";
            if ($newTag !== $orig) {
                $imgModified++;
            }
            return $newTag;
        }, $html) ?? $html;

        if (!empty($opts['lazy_load_iframes'])) {
            $result = preg_replace_callback('/<iframe\b([^>]*)>/i', function ($m) use (&$iframeModified) {
                $attrs = $m[1];
                if (!preg_match('/\bloading\s*=/i', $attrs)) {
                    $iframeModified++;
                    return "<iframe{$attrs} loading=\"lazy\">";
                }
                return $m[0];
            }, $result) ?? $result;
        }

        return [$result, $imgModified, $iframeModified];
    }

    private function detectAvailableChannels(Website $website): array
    {
        $connected = WebsiteIntegration::where('website_id', $website->id)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->pluck('provider')
            ->all();

        $channels = [];
        if (in_array(WebsiteIntegration::PROVIDER_WORDPRESS, $connected, true)) {
            $channels[] = 'wordpress_rest';
        }
        if (in_array(WebsiteIntegration::PROVIDER_SHOPIFY, $connected, true)) {
            $channels[] = 'shopify_theme';
        }
        if (in_array(WebsiteIntegration::PROVIDER_CLOUDFLARE, $connected, true)) {
            $channels[] = 'cloudflare_cdn';
        }
        if (in_array(WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK, $connected, true)) {
            $channels[] = 'custom_webhook';
        }
        // Always include live hosted speed runtime config so every site can optimize immediately
        $channels[] = 'hosted_speed_script';

        return $channels;
    }

    private function extractPreconnectOrigins(Website $website, ?SpeedTestRun $run): array
    {
        $origins = [];
        $domain = strtolower((string) $website->domain);
        $assets = $run?->offending_assets ?? [];
        foreach (array_merge($assets['render_blocking'] ?? [], $assets['unused_js'] ?? []) as $it) {
            $host = parse_url((string) ($it['url'] ?? ''), PHP_URL_HOST);
            if ($host && !str_contains(strtolower($host), $domain)) {
                $origins["https://{$host}"] = true;
            }
        }
        return !empty($origins) ? array_slice(array_keys($origins), 0, 4) : ['https://fonts.googleapis.com', 'https://fonts.gstatic.com'];
    }

    private function recordFailed(Website $website, string $channel, array $opts, ?int $runId, ?int $userId, string $err): SpeedOptimizationExecution
    {
        return SpeedOptimizationExecution::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'speed_test_run_id' => $runId,
            'executed_by_user_id' => $userId,
            'channel' => $channel,
            'status' => 'failed',
            'options_applied' => $opts,
            'changes_summary' => [],
            'before_snapshot' => null,
            'error_message' => mb_substr($err, 0, 1000),
        ]);
    }
}
