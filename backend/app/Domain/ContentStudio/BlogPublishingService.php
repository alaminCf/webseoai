<?php

namespace App\Domain\ContentStudio;

use App\Models\AuditLog;
use App\Models\ContentArticle;
use App\Models\CrawledPage;
use App\Models\Website;
use App\Models\WebsiteIntegration;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Manages Website Brand Kit (Company Logo, Colors, Blog Path),
 * Markdown → Publication HTML rendering, and Permission-Gated 1-Click Live Blog Publishing
 * to WordPress REST API, Shopify Blogs API, and Custom Headless Webhooks.
 */
class BlogPublishingService
{
    /**
     * Resolve effective Company Brand Kit for a website (for Branded Blog Banners & Live Preview).
     * Automatically discovers the website's real original logo and caches a CORS-free base64 data URI
     * so HTML5 <canvas> renders the authentic logo with zero cross-origin failures.
     */
    public static function resolveBrandKit(Website $website, bool $autoDiscoverLogo = true): array
    {
        $settings = is_array($website->settings) ? $website->settings : [];
        $brand = is_array($settings['content_branding'] ?? null) ? $settings['content_branding'] : [];
        $orgWl = $website->organization ? $website->organization->getWhiteLabelSettings() : [];

        $logoUrl = $brand['logo_url'] ?? ($orgWl['logo_url'] ?? null);
        $logoDataUri = $brand['logo_data_uri'] ?? null;

        // If user uploaded a data:image/... URI directly into logo_url, treat it as CORS-free logo_data_uri too
        if (is_string($logoUrl) && str_starts_with($logoUrl, 'data:image/')) {
            $logoDataUri = $logoUrl;
        }

        // Auto-discover the website's real header/JSON-LD logo & proxy to CORS-free data URI once (outside unit tests)
        $isGenericFavicon = is_string($logoUrl) && (str_contains($logoUrl, 'google.com/s2/favicons') || str_ends_with(strtolower($logoUrl), '/favicon.ico'));
        if ($autoDiscoverLogo && !app()->runningUnitTests() && (empty($logoDataUri) || empty($logoUrl) || $isGenericFavicon)) {
            $discovered = self::discoverAndProxyWebsiteLogo($website, false);
            if (!empty($discovered['logo_url'])) {
                $logoUrl = $discovered['logo_url'];
            }
            if (!empty($discovered['logo_data_uri'])) {
                $logoDataUri = $discovered['logo_data_uri'];
            }
        }

        // Fallback to crawled favicon only if discovery produced nothing
        if (empty($logoUrl)) {
            try {
                $logoUrl = CrawledPage::where('website_id', $website->id)
                    ->whereNotNull('favicon_url')
                    ->orderByDesc('id')
                    ->value('favicon_url');
            } catch (Throwable) {
                $logoUrl = null;
            }
        }

        return [
            'brand_name' => trim((string) ($brand['brand_name'] ?? $website->name ?: ($orgWl['brand_name'] ?? $website->domain))),
            'logo_url' => $logoUrl,
            'logo_data_uri' => $logoDataUri,
            'primary_color' => (string) ($brand['primary_color'] ?? ($orgWl['primary_color'] ?? '#10b981')),
            'accent_color' => (string) ($brand['accent_color'] ?? '#3b82f6'),
            'background_color' => (string) ($brand['background_color'] ?? '#09090b'),
            'author_name' => trim((string) ($brand['author_name'] ?? ($website->name . ' Editorial Team'))),
            'blog_base_path' => '/' . trim((string) ($brand['blog_base_path'] ?? '/blog'), '/'),
            'default_banner_template' => (string) ($brand['default_banner_template'] ?? 'editorial_dark'),
            'tagline' => trim((string) ($brand['tagline'] ?? '')),
        ];
    }

    /**
     * Fetch the website homepage server-side, extract its REAL original logo (<img class="...logo...">,
     * JSON-LD Organization logo, og:logo, apple-touch-icon), and download it into a CORS-free base64 Data URI.
     */
    public static function discoverAndProxyWebsiteLogo(Website $website, bool $forceRefresh = false): array
    {
        $settings = is_array($website->settings) ? $website->settings : [];
        $brand = is_array($settings['content_branding'] ?? null) ? $settings['content_branding'] : [];

        // Avoid hammering remote site repeatedly if we already tried recently (unless forced)
        if (!$forceRefresh && !empty($brand['logo_discovered_at']) && !empty($brand['logo_data_uri'])) {
            return [
                'logo_url' => $brand['logo_url'] ?? null,
                'logo_data_uri' => $brand['logo_data_uri'] ?? null,
            ];
        }

        $targetUrl = rtrim((string) ($website->target_url ?: "https://{$website->domain}"), '/');
        $canonicalUrl = preg_replace('#^https?://www\.#i', 'https://', $targetUrl) ?: $targetUrl;
        $logoUrl = null;
        $logoDataUri = null;

        try {
            $existingUrl = trim((string) ($brand['logo_url'] ?? ''));
            $isUsableExisting = $existingUrl !== ''
                && !str_contains($existingUrl, 'google.com/s2/favicons')
                && !str_ends_with(strtolower($existingUrl), '/favicon.ico');

            if (!$forceRefresh && $isUsableExisting) {
                $logoUrl = $existingUrl;
                $logoDataUri = str_starts_with($existingUrl, 'data:image/')
                    ? $existingUrl
                    : self::fetchImageAsDataUri($existingUrl);
            }

            if (empty($logoDataUri)) {
                $res = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiBrandBot/2.0)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ])->timeout(10)->get($canonicalUrl);

                if (!$res->successful() && $canonicalUrl !== $targetUrl) {
                    $res = Http::withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiBrandBot/2.0)'])
                        ->timeout(10)->get($targetUrl);
                }

                if ($res->successful()) {
                    $candidates = self::extractLogoCandidatesFromHtml($res->body(), $canonicalUrl);
                    foreach ($candidates as $candUrl) {
                        $dataUri = self::fetchImageAsDataUri($candUrl);
                        if ($dataUri !== null) {
                            $logoUrl = $candUrl;
                            $logoDataUri = $dataUri;
                            break;
                        }
                    }
                }
            }

            if ($logoUrl || $logoDataUri) {
                $brand['logo_url'] = $logoUrl ?? ($brand['logo_url'] ?? null);
                $brand['logo_data_uri'] = $logoDataUri ?? ($brand['logo_data_uri'] ?? null);
                $brand['logo_discovered_at'] = now()->toIso8601String();
                $settings['content_branding'] = $brand;
                $website->update(['settings' => $settings]);
            }
        } catch (Throwable) {
            // Non-fatal; banner falls back cleanly
        }

        return [
            'logo_url' => $logoUrl,
            'logo_data_uri' => $logoDataUri,
        ];
    }

    /**
     * Extract prioritized original logo URL candidates from a website's homepage HTML.
     */
    public static function extractLogoCandidatesFromHtml(string $html, string $baseUrl): array
    {
        $parsed = parse_url($baseUrl);
        $origin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
        $resolve = static function (string $raw) use ($origin, $baseUrl): ?string {
            $u = html_entity_decode(trim($raw), ENT_QUOTES);
            if ($u === '' || str_starts_with($u, 'data:')) {
                return null;
            }
            if (str_starts_with($u, '//')) {
                return 'https:' . $u;
            }
            if (str_starts_with($u, '/')) {
                return $origin . $u;
            }
            if (!preg_match('#^https?://#i', $u)) {
                return rtrim($baseUrl, '/') . '/' . ltrim($u, '/');
            }
            return $u;
        };

        $ranked = [];

        // Priority 1: <img> tags with "logo" in class, id, alt, or src
        if (preg_match_all('/<img\b[^>]*>/i', $html, $imgMatches)) {
            foreach ($imgMatches[0] as $tag) {
                if (!preg_match('/src=["\']([^"\']+)["\']/i', $tag, $srcM)) {
                    continue;
                }
                $src = $resolve($srcM[1]);
                if (!$src) {
                    continue;
                }
                $lowerTag = strtolower($tag);
                $lowerSrc = strtolower($src);
                $score = 0;
                if (preg_match('/(brand-?logo|site-?logo|header-?logo|navbar-?brand|logo-?img)/i', $lowerTag)) {
                    $score += 100;
                } elseif (str_contains($lowerTag, 'logo') || str_contains($lowerSrc, 'logo')) {
                    $score += 75;
                } else {
                    continue;
                }
                if (preg_match('/\.(png|webp|svg)(\?|$)/i', $lowerSrc)) {
                    $score += 20;
                }
                if (str_contains($lowerTag, 'footer')) {
                    $score -= 15;
                }
                if (preg_match('/(white|dark|light|mono)/i', $lowerSrc)) {
                    $score -= 5;
                }
                $ranked[$src] = max($ranked[$src] ?? 0, $score);
            }
        }

        // Priority 2: Schema.org JSON-LD "logo": { "url": "..." } or "logo": "https://..."
        if (preg_match_all('/"logo"\s*:\s*(?:\{[^}]*"url"\s*:\s*"([^"]+)"|"([^"]+)")/i', $html, $ldMatches, PREG_SET_ORDER)) {
            foreach ($ldMatches as $m) {
                $raw = str_replace('\/', '/', $m[1] !== '' ? $m[1] : ($m[2] ?? ''));
                $src = $resolve($raw);
                if ($src) {
                    $ranked[$src] = max($ranked[$src] ?? 0, 90);
                }
            }
        }

        // Priority 3: apple-touch-icon / og:logo / png icon
        if (preg_match_all('/<link[^>]+rel=["\'][^"\']*(?:apple-touch-icon|icon)[^"\']*["\'][^>]*>/i', $html, $linkMatches)) {
            foreach ($linkMatches[0] as $tag) {
                if (preg_match('/href=["\']([^"\']+)["\']/i', $tag, $hrefM)) {
                    $src = $resolve($hrefM[1]);
                    if ($src) {
                        $score = str_contains(strtolower($tag), 'apple-touch-icon') ? 55 : 35;
                        $ranked[$src] = max($ranked[$src] ?? 0, $score);
                    }
                }
            }
        }

        arsort($ranked);
        return array_slice(array_keys($ranked), 0, 6);
    }

    /**
     * Download an image URL server-side and return a browser-safe CORS-free base64 Data URI.
     */
    public static function fetchImageAsDataUri(string $url): ?string
    {
        if (str_starts_with($url, 'data:image/')) {
            return $url;
        }
        try {
            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiBrandBot/2.0)',
                'Accept' => 'image/png,image/webp,image/svg+xml,image/jpeg,image/*,*/*;q=0.8',
            ])->timeout(10)->get($url);

            if (!$res->successful()) {
                return null;
            }
            $body = $res->body();
            if ($body === '' || strlen($body) > 1500000) {
                return null;
            }
            $ct = strtolower(trim(explode(';', (string) $res->header('Content-Type'))[0] ?? ''));
            if (!str_starts_with($ct, 'image/')) {
                if (str_starts_with(ltrim($body), '<svg')) {
                    $ct = 'image/svg+xml';
                } elseif (str_starts_with($body, "\x89PNG")) {
                    $ct = 'image/png';
                } elseif (str_starts_with($body, "\xFF\xD8")) {
                    $ct = 'image/jpeg';
                } elseif (str_starts_with($body, 'RIFF') && str_contains(substr($body, 0, 16), 'WEBP')) {
                    $ct = 'image/webp';
                } else {
                    return null;
                }
            }
            return "data:{$ct};base64," . base64_encode($body);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Save updated Company Brand Kit into website.settings['content_branding'].
     */
    public function updateBrandKit(Website $website, array $payload): array
    {
        $settings = is_array($website->settings) ? $website->settings : [];
        $current = self::resolveBrandKit($website, false);

        $newLogoUrl = array_key_exists('logo_url', $payload) ? ($payload['logo_url'] ?: null) : $current['logo_url'];
        $newLogoDataUri = $current['logo_data_uri'] ?? null;

        if (array_key_exists('logo_url', $payload)) {
            if (empty($newLogoUrl)) {
                $newLogoDataUri = null;
            } elseif (str_starts_with((string) $newLogoUrl, 'data:image/')) {
                $newLogoDataUri = (string) $newLogoUrl;
            } elseif (!app()->runningUnitTests()) {
                $newLogoDataUri = self::fetchImageAsDataUri((string) $newLogoUrl);
            }
        }

        $updated = [
            'brand_name' => mb_substr(trim((string) ($payload['brand_name'] ?? $current['brand_name'])), 0, 120),
            'logo_url' => $newLogoUrl,
            'logo_data_uri' => $newLogoDataUri,
            'primary_color' => $this->sanitizeHexColor($payload['primary_color'] ?? $current['primary_color'], '#10b981'),
            'accent_color' => $this->sanitizeHexColor($payload['accent_color'] ?? $current['accent_color'], '#3b82f6'),
            'background_color' => $this->sanitizeHexColor($payload['background_color'] ?? $current['background_color'], '#09090b'),
            'author_name' => mb_substr(trim((string) ($payload['author_name'] ?? $current['author_name'])), 0, 100),
            'blog_base_path' => '/' . trim((string) ($payload['blog_base_path'] ?? $current['blog_base_path']), '/'),
            'default_banner_template' => in_array($payload['default_banner_template'] ?? '', ['editorial_dark', 'modern_split', 'bold_magazine', 'minimal_grid'], true)
                ? $payload['default_banner_template']
                : $current['default_banner_template'],
            'tagline' => mb_substr(trim((string) ($payload['tagline'] ?? $current['tagline'])), 0, 160),
        ];

        $settings['content_branding'] = $updated;
        $website->update(['settings' => $settings]);

        return $updated;
    }

    /**
     * List all connected blog publishing channels for this website.
     */
    public function getPublishingChannels(Website $website): array
    {
        $integrations = WebsiteIntegration::where('website_id', $website->id)
            ->whereIn('status', [WebsiteIntegration::STATUS_CONNECTED, WebsiteIntegration::STATUS_PENDING])
            ->get()
            ->keyBy('provider');

        $wp = $integrations->get(WebsiteIntegration::PROVIDER_WORDPRESS);
        $shopify = $integrations->get(WebsiteIntegration::PROVIDER_SHOPIFY);
        $webhook = $integrations->get(WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK);

        $wpCreds = $wp ? ($wp->getDecryptedCredentials() ?? []) : [];
        $shopifyCreds = $shopify ? ($shopify->getDecryptedCredentials() ?? []) : [];
        $webhookCreds = $webhook ? ($webhook->getDecryptedCredentials() ?? []) : [];

        $isAdminLogin = $webhook && (
            ($webhookCreds['auth_type'] ?? '') === 'admin_login'
            || (!empty($webhookCreds['username']) && !empty($webhookCreds['password']))
        );

        $customTarget = null;
        if ($webhook) {
            if ($isAdminLogin) {
                $blogEp = trim((string) ($webhookCreds['blog_post_url'] ?? ''));
                $loginEp = trim((string) ($webhookCreds['login_url'] ?? "https://{$website->domain}/admin"));
                $userLabel = (string) ($webhookCreds['username'] ?? 'admin');
                $customTarget = "Admin Login ({$userLabel}) → " . ($blogEp !== '' ? $blogEp : $loginEp);
            } else {
                $customTarget = (string) ($webhookCreds['webhook_url'] ?? $webhookCreds['endpoint_url'] ?? 'Configured Webhook');
            }
        }

        return [
            'brand_kit' => self::resolveBrandKit($website),
            'channels' => [
                [
                    'id' => 'wordpress_rest',
                    'name' => 'WordPress Blog (REST API)',
                    'connected' => (bool) $wp,
                    'target' => $wp ? ($wpCreds['site_url'] ?? "https://{$website->domain}") . '/wp-json/wp/v2/posts' : null,
                    'supports_banner_upload' => true,
                    'supports_seo_meta' => true,
                    'supports_draft_and_live' => true,
                ],
                [
                    'id' => 'shopify_blog',
                    'name' => 'Shopify Store Blog (Admin API)',
                    'connected' => (bool) $shopify,
                    'target' => $shopify ? ($shopifyCreds['shop_domain'] ?? $website->domain) . ' / Blogs' : null,
                    'supports_banner_upload' => true,
                    'supports_seo_meta' => true,
                    'supports_draft_and_live' => true,
                ],
                [
                    'id' => 'custom_webhook',
                    'name' => $isAdminLogin ? 'Website Admin Panel (Auto-Login Blog Publish)' : 'Custom Website Admin Login / Blog Webhook',
                    'connected' => (bool) $webhook,
                    'auth_type' => $isAdminLogin ? 'admin_login' : ($webhook ? 'api_key' : null),
                    'target' => $customTarget,
                    'supports_banner_upload' => true,
                    'supports_seo_meta' => true,
                    'supports_draft_and_live' => true,
                ],
            ],
            'any_connected' => (bool) ($wp || $shopify || $webhook),
        ];
    }

    /**
     * Execute Permission-Gated 1-Click Live Blog Post Publish directly onto the user's connected website!
     */
    public function publishArticle(
        Website $website,
        ContentArticle $article,
        string $channel,
        array $options,
        int $userId,
        ?Request $request = null
    ): array {
        $publishStatus = ($options['publish_status'] ?? 'publish') === 'draft' ? 'draft' : 'publish';
        $includeSchema = (bool) ($options['include_schema'] ?? true);
        $uploadBanner = (bool) ($options['upload_banner'] ?? true);

        $htmlBody = self::markdownToHtml((string) $article->content_body);
        if ($includeSchema && !empty($article->json_ld_schema)) {
            $htmlBody .= "\n<script type=\"application/ld+json\">\n{$article->json_ld_schema}\n</script>";
        }

        $result = match ($channel) {
            'wordpress_rest' => $this->publishToWordPress($website, $article, $htmlBody, $publishStatus, $uploadBanner),
            'shopify_blog' => $this->publishToShopify($website, $article, $htmlBody, $publishStatus, $uploadBanner),
            'custom_webhook' => $this->publishToWebhook($website, $article, $htmlBody, $publishStatus, $uploadBanner),
            default => ['success' => false, 'error' => "Unsupported publishing channel: {$channel}"],
        };

        $logs = is_array($article->publish_logs) ? $article->publish_logs : [];
        $logs[] = [
            'channel' => $channel,
            'publish_status' => $publishStatus,
            'success' => (bool) ($result['success'] ?? false),
            'published_url' => $result['published_url'] ?? null,
            'remote_post_id' => $result['remote_post_id'] ?? null,
            'featured_media_uploaded' => (bool) ($result['banner_uploaded'] ?? false),
            'error' => $result['error'] ?? null,
            'published_by_user_id' => $userId,
            'timestamp' => now()->toIso8601String(),
        ];

        if ($result['success'] ?? false) {
            $updateData = [
                'published_url' => $result['published_url'] ?? $article->published_url,
                'published_channel' => $channel,
                'remote_post_id' => isset($result['remote_post_id']) ? mb_substr((string) $result['remote_post_id'], 0, 115) : $article->remote_post_id,
                'publish_logs' => array_slice($logs, -15),
                'reviewed_by' => $article->reviewed_by ?: $userId,
                'reviewed_at' => $article->reviewed_at ?: now(),
            ];

            if ($publishStatus === 'publish') {
                $updateData['status'] = ContentArticle::STATUS_PUBLISHED;
                $updateData['published_at'] = now();
            } else {
                $updateData['status'] = ContentArticle::STATUS_READY_FOR_PUBLISH;
            }

            $article->update($updateData);

            AuditLog::record(
                $website->organization_id,
                $userId,
                'content_studio.article_published',
                $article,
                null,
                [
                    'channel' => $channel,
                    'publish_status' => $publishStatus,
                    'published_url' => $result['published_url'] ?? null,
                ],
                $request
            );
        } else {
            $article->update(['publish_logs' => array_slice($logs, -15)]);
        }

        return array_merge($result, [
            'article' => $article->fresh()->load('brief', 'author:id,name', 'reviewer:id,name', 'revisions.editor:id,name'),
        ]);
    }

    private function publishToWordPress(
        Website $website,
        ContentArticle $article,
        string $htmlBody,
        string $publishStatus,
        bool $uploadBanner
    ): array {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_WORDPRESS)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        if (!$integration) {
            return ['success' => false, 'error' => 'WordPress REST API is not connected yet. Connect WordPress in My Websites → Integrations first.'];
        }

        $creds = $integration->getDecryptedCredentials() ?? [];
        $baseUrl = rtrim((string) ($creds['site_url'] ?? "https://{$website->domain}"), '/');
        $username = (string) ($creds['username'] ?? '');
        $appPass = (string) ($creds['application_password'] ?? '');

        if ($username === '' || $appPass === '') {
            return ['success' => false, 'error' => 'WordPress username or Application Password is missing in website integration credentials.'];
        }

        try {
            $client = Http::withBasicAuth($username, $appPass)->timeout(20);
            $featuredMediaId = null;
            $bannerUploaded = false;

            // 1. Upload Branded Blog Banner directly to WordPress Media Library
            if ($uploadBanner && !empty($article->banner_image_data)) {
                $decoded = $this->decodeImageDataUri((string) $article->banner_image_data);
                if ($decoded !== null) {
                    $slug = Str::slug($article->slug ?: $article->title ?: 'blog-banner');
                    $filename = "{$slug}-banner.{$decoded['ext']}";
                    $mediaRes = $client
                        ->withHeaders([
                            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                            'Content-Type' => $decoded['mime'],
                        ])
                        ->withBody($decoded['binary'], $decoded['mime'])
                        ->post("{$baseUrl}/wp-json/wp/v2/media");

                    if ($mediaRes->successful() && $mediaRes->json('id')) {
                        $featuredMediaId = (int) $mediaRes->json('id');
                        $bannerUploaded = true;
                        // Set SEO alt text on uploaded banner
                        $client->post("{$baseUrl}/wp-json/wp/v2/media/{$featuredMediaId}", [
                            'alt_text' => $article->title,
                            'title' => $article->title,
                        ]);
                    }
                }
            }

            // 2. Create or update WordPress Blog Post
            $payload = [
                'title' => $article->title,
                'slug' => $article->slug ?: Str::slug($article->title),
                'content' => $htmlBody,
                'excerpt' => (string) ($article->meta_description ?? ''),
                'status' => $publishStatus,
                'meta' => [
                    '_yoast_wpseo_title' => $article->title,
                    '_yoast_wpseo_metadesc' => (string) ($article->meta_description ?? ''),
                    'rank_math_title' => $article->title,
                    'rank_math_description' => (string) ($article->meta_description ?? ''),
                    'rank_math_focus_keyword' => (string) ($article->target_keyword ?? ''),
                ],
            ];
            if ($featuredMediaId) {
                $payload['featured_media'] = $featuredMediaId;
            }

            $endpoint = ($article->published_channel === 'wordpress_rest' && !empty($article->remote_post_id))
                ? "{$baseUrl}/wp-json/wp/v2/posts/{$article->remote_post_id}"
                : "{$baseUrl}/wp-json/wp/v2/posts";

            $postRes = $client->post($endpoint, $payload);

            // Retry without `meta` if WP rejects unregistered custom meta keys
            if (!$postRes->successful() && in_array($postRes->status(), [400, 403], true)) {
                unset($payload['meta']);
                $postRes = $client->post($endpoint, $payload);
            }

            if (!$postRes->successful()) {
                return [
                    'success' => false,
                    'error' => "WordPress API HTTP {$postRes->status()}: " . mb_substr((string) ($postRes->json('message') ?? $postRes->body()), 0, 260),
                ];
            }

            $remoteId = (string) ($postRes->json('id') ?? '');
            $liveUrl = (string) ($postRes->json('link') ?? "{$baseUrl}/" . ($article->slug ?: Str::slug($article->title)));

            return [
                'success' => true,
                'channel' => 'wordpress_rest',
                'publish_status' => $publishStatus,
                'remote_post_id' => $remoteId,
                'published_url' => $liveUrl,
                'banner_uploaded' => $bannerUploaded,
                'featured_media_id' => $featuredMediaId,
                'message' => $publishStatus === 'publish'
                    ? "Published live to WordPress blog at {$liveUrl}"
                    : "Saved as WordPress Draft (Post #{$remoteId})",
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'WordPress publish failed: ' . $e->getMessage()];
        }
    }

    private function publishToShopify(
        Website $website,
        ContentArticle $article,
        string $htmlBody,
        string $publishStatus,
        bool $uploadBanner
    ): array {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_SHOPIFY)
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        if (!$integration) {
            return ['success' => false, 'error' => 'Shopify Admin API is not connected yet. Connect Shopify in My Websites → Integrations first.'];
        }

        $creds = $integration->getDecryptedCredentials() ?? [];
        $shopDomain = (string) ($creds['shop_domain'] ?? $website->domain);
        $token = (string) ($creds['access_token'] ?? '');
        if ($token === '') {
            return ['success' => false, 'error' => 'Shopify Admin access token is missing.'];
        }

        try {
            $client = Http::withHeaders(['X-Shopify-Access-Token' => $token])->timeout(20);
            $blogsRes = $client->get("https://{$shopDomain}/admin/api/2025-01/blogs.json");
            if (!$blogsRes->successful()) {
                return ['success' => false, 'error' => "Shopify Blogs API HTTP {$blogsRes->status()}"];
            }

            $blogs = $blogsRes->json('blogs') ?? [];
            $primaryBlog = $blogs[0] ?? null;
            if (!$primaryBlog) {
                return ['success' => false, 'error' => 'No Shopify blog exists in this store yet. Create a blog (e.g. News) in Shopify Admin first.'];
            }

            $blogId = $primaryBlog['id'];
            $blogHandle = $primaryBlog['handle'] ?? 'news';
            $brandKit = self::resolveBrandKit($website);

            $articlePayload = [
                'title' => $article->title,
                'author' => $brandKit['author_name'] ?: $website->name,
                'handle' => $article->slug ?: Str::slug($article->title),
                'body_html' => $htmlBody,
                'summary_html' => (string) ($article->meta_description ?? ''),
                'tags' => implode(', ', is_array($article->tags) ? $article->tags : array_filter([$article->target_keyword])),
                'published' => $publishStatus === 'publish',
            ];

            $bannerUploaded = false;
            if ($uploadBanner && !empty($article->banner_image_data)) {
                $decoded = $this->decodeImageDataUri((string) $article->banner_image_data);
                if ($decoded !== null) {
                    $articlePayload['image'] = [
                        'attachment' => $decoded['base64'],
                        'alt' => $article->title,
                    ];
                    $bannerUploaded = true;
                }
            }

            $res = ($article->published_channel === 'shopify_blog' && !empty($article->remote_post_id))
                ? $client->put("https://{$shopDomain}/admin/api/2025-01/blogs/{$blogId}/articles/{$article->remote_post_id}.json", ['article' => $articlePayload])
                : $client->post("https://{$shopDomain}/admin/api/2025-01/blogs/{$blogId}/articles.json", ['article' => $articlePayload]);

            if (!$res->successful()) {
                return ['success' => false, 'error' => "Shopify Article API HTTP {$res->status()}: " . mb_substr($res->body(), 0, 260)];
            }

            $created = $res->json('article') ?? [];
            $remoteId = (string) ($created['id'] ?? '');
            $handle = (string) ($created['handle'] ?? $articlePayload['handle']);
            $liveUrl = "https://{$website->domain}/blogs/{$blogHandle}/{$handle}";

            return [
                'success' => true,
                'channel' => 'shopify_blog',
                'publish_status' => $publishStatus,
                'remote_post_id' => $remoteId,
                'published_url' => $liveUrl,
                'banner_uploaded' => $bannerUploaded,
                'message' => $publishStatus === 'publish'
                    ? "Published live to Shopify Blog at {$liveUrl}"
                    : "Saved as hidden draft in Shopify Blog (#{$remoteId})",
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Shopify publish failed: ' . $e->getMessage()];
        }
    }

    private function publishToWebhook(
        Website $website,
        ContentArticle $article,
        string $htmlBody,
        string $publishStatus,
        bool $uploadBanner
    ): array {
        $integration = WebsiteIntegration::where('website_id', $website->id)
            ->where('provider', WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK)
            ->whereIn('status', [WebsiteIntegration::STATUS_CONNECTED, WebsiteIntegration::STATUS_PENDING])
            ->first();

        if (!$integration) {
            return ['success' => false, 'error' => 'Custom Website Admin Login / Blog Webhook is not connected yet. Connect it in My Websites → Integrations first.'];
        }

        $creds = $integration->getDecryptedCredentials() ?? [];

        // Route 1: Automated Website Admin Panel Login (Username/Email + Password + Session/CSRF or Bearer Token!)
        if (($creds['auth_type'] ?? '') === 'admin_login' || (!empty($creds['username']) && !empty($creds['password']))) {
            return $this->publishViaAdminPanelLogin($website, $integration, $creds, $article, $htmlBody, $publishStatus, $uploadBanner);
        }

        // Route 2: Direct API Key / Signed Webhook Endpoint
        $webhookUrl = trim((string) ($creds['webhook_url'] ?? $creds['endpoint_url'] ?? ''));
        $apiKey = trim((string) ($creds['api_key'] ?? ''));
        $authHeader = trim((string) ($creds['auth_header'] ?? 'Authorization')) ?: 'Authorization';
        $secret = trim((string) ($creds['secret'] ?? $creds['webhook_secret'] ?? $creds['signing_secret'] ?? ''));

        if ($webhookUrl === '') {
            return ['success' => false, 'error' => 'Webhook endpoint URL is missing in integration credentials.'];
        }

        $brandKit = self::resolveBrandKit($website);
        $slug = $article->slug ?: Str::slug($article->title);
        $payload = [
            'event' => 'content_studio.blog_publish',
            'website_domain' => $website->domain,
            'publish_status' => $publishStatus,
            'article' => [
                'id' => $article->id,
                'remote_post_id' => $article->remote_post_id,
                'title' => $article->title,
                'slug' => $slug,
                'target_keyword' => $article->target_keyword,
                'meta_description' => $article->meta_description,
                'category' => $article->category,
                'tags' => $article->tags ?? [],
                'author' => $brandKit['author_name'],
                'content_markdown' => $article->content_body,
                'content_html' => $htmlBody,
                'banner_image_data' => $uploadBanner ? $article->banner_image_data : null,
                'json_ld_schema' => $article->json_ld_schema,
                'published_at' => now()->toIso8601String(),
            ],
        ];

        $headers = ['X-WebSeoAi-Event' => 'content_studio.blog_publish', 'Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers[$authHeader] = strcasecmp($authHeader, 'Authorization') === 0
                ? (str_starts_with($apiKey, 'Bearer ') ? $apiKey : "Bearer {$apiKey}")
                : $apiKey;
        }
        if ($secret !== '') {
            $headers['X-WebSeoAi-Signature'] = hash_hmac('sha256', json_encode($payload) ?: '', $secret);
        }

        try {
            $res = Http::withHeaders($headers)->timeout(25)->post($webhookUrl, $payload);
            if (!$res->successful()) {
                return ['success' => false, 'error' => "Webhook returned HTTP {$res->status()}: " . mb_substr($res->body(), 0, 240)];
            }

            $json = $res->json() ?? [];
            $siteUrl = rtrim((string) ($website->target_url ?: "https://{$website->domain}"), '/');
            $liveUrl = (string) ($json['url'] ?? $json['published_url'] ?? ($siteUrl . $brandKit['blog_base_path'] . '/' . $slug));
            $remoteId = (string) ($json['id'] ?? $json['post_id'] ?? "wh_{$article->id}");

            $integration->update(['status' => WebsiteIntegration::STATUS_CONNECTED, 'last_error' => null, 'last_synced_at' => now()]);

            return [
                'success' => true,
                'channel' => 'custom_webhook',
                'publish_status' => $publishStatus,
                'remote_post_id' => $remoteId,
                'published_url' => $liveUrl,
                'banner_uploaded' => $uploadBanner && !empty($article->banner_image_data),
                'message' => "Delivered blog post to your website webhook ({$liveUrl})",
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Webhook publish failed: ' . $e->getMessage()];
        }
    }

    /**
     * Universal Website Admin Panel Auto-Login & Blog Publisher:
     * Authenticates with the website's Admin Panel (both Session/CSRF Blade panels like Laravel
     * and JSON Bearer Token Admin APIs) using saved encrypted Admin Username/Email & Password,
     * then submits the complete SEO blog post + 1200x630 Branded Banner PNG file upload!
     */
    private function publishViaAdminPanelLogin(
        Website $website,
        WebsiteIntegration $integration,
        array $creds,
        ContentArticle $article,
        string $htmlBody,
        string $publishStatus,
        bool $uploadBanner
    ): array {
        $siteUrl = rtrim((string) ($website->target_url ?: "https://{$website->domain}"), '/');
        $loginUrl = trim((string) ($creds['login_url'] ?? "{$siteUrl}/admin/login"));
        $blogPostUrl = trim((string) ($creds['blog_post_url'] ?? ''));
        $username = trim((string) ($creds['username'] ?? ''));
        $password = (string) ($creds['password'] ?? '');

        if ($username === '' || $password === '') {
            return ['success' => false, 'error' => 'Website Admin Username/Email or Password is missing. Update it in My Websites → Integrations.'];
        }

        $brandKit = self::resolveBrandKit($website);
        $slug = $article->slug ?: Str::slug($article->title);
        $tagsCsv = implode(', ', is_array($article->tags) ? $article->tags : array_filter([(string) $article->target_keyword]));
        $decodedBanner = ($uploadBanner && !empty($article->banner_image_data))
            ? $this->decodeImageDataUri((string) $article->banner_image_data)
            : null;

        try {
            $cookieJar = new CookieJar();
            $ua = 'Mozilla/5.0 (compatible; WebSeoAiAdminPublisher/2.0)';

            // CASE A: JSON API Login Endpoint (e.g. /api/admin/login or /api/login)
            if (str_contains(strtolower($loginUrl), '/api/')) {
                $loginRes = Http::withHeaders(['Accept' => 'application/json', 'User-Agent' => $ua])
                    ->timeout(20)
                    ->post($loginUrl, [
                        'email' => $username,
                        'username' => $username,
                        'password' => $password,
                    ]);

                if (!$loginRes->successful()) {
                    return ['success' => false, 'error' => "Website Admin API login failed (HTTP {$loginRes->status()}): " . mb_substr((string) ($loginRes->json('message') ?? $loginRes->body()), 0, 200)];
                }

                $token = (string) ($loginRes->json('token') ?? $loginRes->json('access_token') ?? $loginRes->json('data.token') ?? $loginRes->json('data.access_token') ?? '');
                if ($token === '') {
                    return ['success' => false, 'error' => 'Admin API login succeeded but returned no Bearer token (`token` or `access_token`).'];
                }

                $targetEndpoint = $blogPostUrl !== '' ? $blogPostUrl : "{$siteUrl}/api/admin/blogs";
                $apiReq = Http::withToken($token)
                    ->withHeaders(['Accept' => 'application/json', 'User-Agent' => $ua])
                    ->timeout(25);

                $fields = $this->buildAdminBlogFields($article, $slug, $htmlBody, $publishStatus, $tagsCsv, $brandKit, $uploadBanner);
                if ($decodedBanner !== null) {
                    $fileName = "{$slug}-banner.{$decodedBanner['ext']}";
                    $apiReq = $apiReq
                        ->attach('image', $decodedBanner['binary'], $fileName)
                        ->attach('featured_image', $decodedBanner['binary'], $fileName)
                        ->attach('banner', $decodedBanner['binary'], $fileName);
                }

                $pubRes = $apiReq->post($targetEndpoint, $fields);
                if (!$pubRes->successful()) {
                    return ['success' => false, 'error' => "Admin Blog API rejected post (HTTP {$pubRes->status()}): " . mb_substr((string) ($pubRes->json('message') ?? $pubRes->body()), 0, 240)];
                }

                $json = $pubRes->json() ?? [];
                $liveUrl = (string) ($json['url'] ?? $json['published_url'] ?? $json['data']['url'] ?? ($siteUrl . $brandKit['blog_base_path'] . '/' . $slug));
                $remoteId = (string) ($json['id'] ?? $json['post_id'] ?? $json['data']['id'] ?? "admin_{$article->id}");

                $integration->update(['status' => WebsiteIntegration::STATUS_CONNECTED, 'last_error' => null, 'last_synced_at' => now()]);

                return [
                    'success' => true,
                    'channel' => 'custom_webhook',
                    'publish_status' => $publishStatus,
                    'remote_post_id' => $remoteId,
                    'published_url' => $liveUrl,
                    'banner_uploaded' => $decodedBanner !== null,
                    'message' => "Logged into Admin API & published blog post at {$liveUrl}",
                ];
            }

            // CASE B: Standard Web Admin Panel Login (Laravel Blade / PHP Session + CSRF CookieJar)
            // 1) Align www. vs apex host between login_url & blog_post_url so host-only session cookies ALWAYS match!
            if ($blogPostUrl !== '') {
                $loginUrl = $this->alignWwwHost($loginUrl, $blogPostUrl);
            }

            $sessionClient = fn () => Http::withOptions(['cookies' => $cookieJar, 'allow_redirects' => ['max' => 5, 'track_redirects' => true]])
                ->withHeaders(['User-Agent' => $ua])
                ->timeout(20);

            // Step 1: Load login page (with automatic /admin/login 404 -> /login fallback!)
            $getLogin = $sessionClient()->get($loginUrl);
            if ($getLogin->status() === 404 && preg_match('#/admin/login/?$#i', $loginUrl)) {
                $fallbackLoginUrl = preg_replace('#/admin/login/?$#i', '/login', $loginUrl);
                $fallbackRes = $sessionClient()->get($fallbackLoginUrl);
                if ($fallbackRes->successful()) {
                    $loginUrl = $fallbackLoginUrl;
                    $getLogin = $fallbackRes;
                }
            }
            if (!$getLogin->successful()) {
                return ['success' => false, 'error' => "Could not open Admin Login page ({$loginUrl}) — HTTP {$getLogin->status()}."];
            }

            $loginEffectiveUrl = $this->resolveEffectiveUrl($getLogin, $loginUrl);
            $loginHtml = $getLogin->body();
            $csrfToken = $this->extractHtmlCsrfToken($loginHtml);
            $xsrfCookie = $this->extractXsrfCookie($cookieJar, $loginEffectiveUrl);
            $loginAction = $this->extractFormAction($loginHtml, $loginEffectiveUrl, 'login') ?: $loginEffectiveUrl;
            $loginAction = $this->alignWwwHost($loginAction, $loginEffectiveUrl);
            $loginOrigin = $this->extractOrigin($loginAction);

            $loginPayload = [
                'email' => $username,
                'username' => $username,
                'password' => $password,
                'remember' => '1',
            ];
            if ($csrfToken !== '') {
                $loginPayload['_token'] = $csrfToken;
            }

            $postLogin = $sessionClient()
                ->asForm()
                ->withHeaders(array_filter([
                    'Origin' => $loginOrigin ?: null,
                    'Referer' => $loginEffectiveUrl,
                    'X-CSRF-TOKEN' => $csrfToken !== '' ? $csrfToken : null,
                    'X-XSRF-TOKEN' => ($csrfToken === '' && $xsrfCookie !== '') ? $xsrfCookie : null,
                ]))
                ->post($loginAction, $loginPayload);

            $postLoginHtml = $postLogin->body();
            $postLoginBody = strtolower($postLoginHtml);
            $postLoginFinalUrl = $this->resolveEffectiveUrl($postLogin, $loginAction);
            $extractedLoginErr = $this->extractHtmlErrorMessage($postLoginHtml);

            if (
                in_array($postLogin->status(), [401, 403, 419, 422], true)
                || str_contains($postLoginBody, 'do not match')
                || str_contains($postLoginBody, 'invalid email or password')
                || str_contains($postLoginBody, 'invalid credentials')
                || str_contains($postLoginBody, 'incorrect password')
                || $this->isLoginPageHtml($postLoginHtml, $postLoginFinalUrl)
            ) {
                $reason = $extractedLoginErr !== ''
                    ? $extractedLoginErr
                    : 'Invalid email/password or login form rejected credentials';
                return [
                    'success' => false,
                    'error' => "Website Admin Login failed ({$loginAction}): {$reason}. Please check Admin Login URL, Email, and Password in Connect Website Admin Login.",
                ];
            }

            // Step 2: Keep ALL post-login requests on the exact authenticated host so Laravel session + CSRF stay 100% intact!
            $candidateStoreUrl = $blogPostUrl !== '' ? $this->alignWwwHost($blogPostUrl, $postLoginFinalUrl) : '';
            $freshCsrf = $this->extractHtmlCsrfToken($postLoginHtml);
            $formHtml = '';
            $formPageUrl = $postLoginFinalUrl;

            if ($candidateStoreUrl === '') {
                // Auto-discover common Laravel/Admin blog routes
                $baseOrigin = $this->extractOrigin($postLoginFinalUrl) ?: $siteUrl;
                foreach (["{$baseOrigin}/admin/blogs/create", "{$baseOrigin}/admin/blog/create", "{$baseOrigin}/admin/posts/create", "{$baseOrigin}/admin/blogs"] as $probe) {
                    $pRes = $sessionClient()->get($probe);
                    $pFinal = $this->resolveEffectiveUrl($pRes, $probe);
                    if ($pRes->successful() && !$this->isLoginPageHtml($pRes->body(), $pFinal)) {
                        $formHtml = $pRes->body();
                        $formPageUrl = $pFinal;
                        $discoveredAction = $this->extractFormAction($formHtml, $pFinal, 'blog');
                        $candidateStoreUrl = $discoveredAction ?: preg_replace('#/create/?$#i', '', $pFinal);
                        $candidateStoreUrl = $this->alignWwwHost($candidateStoreUrl, $pFinal);
                        $freshCsrf = $this->extractHtmlCsrfToken($formHtml) ?: $freshCsrf;
                        break;
                    }
                }
            } else {
                // Fetch create/list page to harvest fresh post-login CSRF token & confirm authenticated admin session
                $csrfFetchUrl = str_ends_with(rtrim($candidateStoreUrl, '/'), '/create')
                    ? $candidateStoreUrl
                    : rtrim($candidateStoreUrl, '/') . '/create';
                $formPage = $sessionClient()->get($csrfFetchUrl);
                $formFinalUrl = $this->resolveEffectiveUrl($formPage, $csrfFetchUrl);

                if (!$formPage->successful()) {
                    $formPage = $sessionClient()->get($candidateStoreUrl);
                    $formFinalUrl = $this->resolveEffectiveUrl($formPage, $candidateStoreUrl);
                }

                if ($formPage->successful()) {
                    if ($this->isLoginPageHtml($formPage->body(), $formFinalUrl)) {
                        return [
                            'success' => false,
                            'error' => "Logged into {$loginAction}, but accessing {$candidateStoreUrl} redirected back to Login ({$formFinalUrl}). Verify that `{$username}` has Admin role and that Login URL & Blog Post URL use the same domain.",
                        ];
                    }
                    $formHtml = $formPage->body();
                    $formPageUrl = $formFinalUrl;
                    $freshCsrf = $this->extractHtmlCsrfToken($formHtml) ?: $freshCsrf;
                    if (str_ends_with(rtrim($candidateStoreUrl, '/'), '/create')) {
                        $formAction = $this->extractFormAction($formHtml, $formFinalUrl, 'blog');
                        $candidateStoreUrl = $formAction ?: preg_replace('#/create/?$#i', '', $candidateStoreUrl);
                    }
                    $candidateStoreUrl = $this->alignWwwHost($candidateStoreUrl, $formFinalUrl);
                }
            }

            if ($candidateStoreUrl === '') {
                return [
                    'success' => false,
                    'error' => 'Logged into your Admin Panel, but could not auto-detect the Admin Blog Post URL. Set "Admin Blog Post URL" (e.g. https://' . $website->domain . '/admin/blogs) in My Websites → Integrations.',
                ];
            }

            // Step 3: Submit Multipart Blog Post (Clean Markdown for Markdown/Blade panels OR HTML for WYSIWYG panels + 1200x630 Banner PNG!)
            $prefersHtmlEditor = $formHtml !== '' && $this->detectWysiwygHtmlEditor($formHtml);
            $fields = $this->buildAdminBlogFields($article, $slug, $htmlBody, $publishStatus, $tagsCsv, $brandKit, $uploadBanner, $prefersHtmlEditor);
            if ($formHtml !== '') {
                $fields = $this->adaptFieldsToAdminForm($fields, $formHtml, $publishStatus, (string) ($article->category ?? ''));
            }

            $storeXsrfCookie = $this->extractXsrfCookie($cookieJar, $candidateStoreUrl);
            if ($freshCsrf !== '') {
                $fields['_token'] = $freshCsrf;
            }

            $storeOrigin = $this->extractOrigin($candidateStoreUrl);
            $pubReq = $sessionClient()->withHeaders(array_filter([
                'Origin' => $storeOrigin ?: null,
                'Referer' => $formPageUrl ?: $candidateStoreUrl,
                'X-CSRF-TOKEN' => $freshCsrf !== '' ? $freshCsrf : null,
                'X-XSRF-TOKEN' => ($freshCsrf === '' && $storeXsrfCookie !== '') ? $storeXsrfCookie : null,
                'Accept' => 'application/json, text/html, */*',
            ]));

            if ($decodedBanner !== null) {
                $fileName = "{$slug}-banner.{$decodedBanner['ext']}";
                $detectedFileInputs = $formHtml !== '' ? $this->extractFileInputNames($formHtml) : [];
                // Keep multipart payload lean (under PHP 2M/8M post_max_size): attach ONLY detected form file inputs,
                // or fallback to the two standard names ('image', 'featured_image') when no form HTML was found.
                $fileInputs = !empty($detectedFileInputs)
                    ? $detectedFileInputs
                    : ['image', 'featured_image'];
                if ($formHtml !== '' && !str_contains(strtolower($formHtml), 'banner_image_data')) {
                    unset($fields['banner_image_data']);
                }
                foreach ($fileInputs as $inputName) {
                    $pubReq = $pubReq->attach($inputName, $decodedBanner['binary'], $fileName);
                }
            } else {
                $pubReq = $pubReq->asForm();
            }

            $pubRes = $pubReq->post($candidateStoreUrl, $fields);
            $pubFinalUrl = $this->resolveEffectiveUrl($pubRes, $candidateStoreUrl);

            if ($pubRes->status() >= 400) {
                $msg = (string) ($pubRes->json('message') ?? '');
                $validationErrors = $pubRes->json('errors');
                if (is_array($validationErrors) && !empty($validationErrors)) {
                    $flat = [];
                    foreach ($validationErrors as $field => $errs) {
                        $flat[] = $field . ': ' . (is_array($errs) ? implode(', ', $errs) : (string) $errs);
                    }
                    $msg = trim($msg . ' (' . implode(' | ', $flat) . ')');
                }
                if ($msg === '') {
                    $msg = $this->extractHtmlErrorMessage($pubRes->body()) ?: strip_tags($pubRes->body());
                }
                return [
                    'success' => false,
                    'error' => "Admin Panel Blog Post endpoint ({$candidateStoreUrl}) returned HTTP {$pubRes->status()}: " . mb_substr($msg, 0, 320),
                ];
            }

            if ($this->isLoginPageHtml($pubRes->body(), $pubFinalUrl)) {
                return [
                    'success' => false,
                    'error' => "Admin Panel redirected the blog publish request back to Login ({$pubFinalUrl}). Check Admin role permissions for `{$username}`.",
                ];
            }

            $json = $pubRes->json();
            $liveUrl = is_array($json)
                ? (string) ($json['url'] ?? $json['published_url'] ?? $json['data']['url'] ?? ($siteUrl . $brandKit['blog_base_path'] . '/' . $slug))
                : ($siteUrl . $brandKit['blog_base_path'] . '/' . $slug);
            $remoteId = is_array($json)
                ? (string) ($json['id'] ?? $json['post_id'] ?? $json['data']['id'] ?? "admin_{$article->id}")
                : "admin_{$article->id}";

            $integration->update(['status' => WebsiteIntegration::STATUS_CONNECTED, 'last_error' => null, 'last_synced_at' => now()]);

            return [
                'success' => true,
                'channel' => 'custom_webhook',
                'publish_status' => $publishStatus,
                'remote_post_id' => $remoteId,
                'published_url' => $liveUrl,
                'banner_uploaded' => $decodedBanner !== null,
                'message' => $publishStatus === 'publish'
                    ? "Logged into Admin Panel & published live blog post at {$liveUrl}"
                    : "Logged into Admin Panel & saved blog draft via {$candidateStoreUrl}",
            ];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Admin Panel auto-publish failed: ' . $e->getMessage()];
        }
    }

    private function buildAdminBlogFields(
        ContentArticle $article,
        string $slug,
        string $htmlBody,
        string $publishStatus,
        string $tagsCsv,
        array $brandKit,
        bool $uploadBanner,
        bool $preferHtml = false
    ): array {
        $isLive = $publishStatus === 'publish';
        $cleanMarkdown = $this->cleanMarkdownForAdminPanel((string) $article->content_body);
        $cleanHtml = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $htmlBody) ?? $htmlBody;
        $cleanHtml = trim($cleanHtml);
        $primaryContent = $preferHtml ? $cleanHtml : $cleanMarkdown;

        return [
            'title' => (string) $article->title,
            'slug' => $slug,
            'meta_title' => (string) $article->title,
            'meta_description' => (string) ($article->meta_description ?? ''),
            'excerpt' => (string) ($article->meta_description ?? ''),
            'short_description' => (string) ($article->meta_description ?? ''),
            'target_keyword' => (string) ($article->target_keyword ?? ''),
            'focus_keyword' => (string) ($article->target_keyword ?? ''),
            'category' => (string) ($article->category ?? 'Guides & Insights'),
            'tags' => $tagsCsv,
            'author' => (string) ($brandKit['author_name'] ?? ''),
            'content' => $primaryContent,
            'body' => $primaryContent,
            'description' => $primaryContent,
            'content_markdown' => $cleanMarkdown,
            'content_html' => $cleanHtml,
            'json_ld_schema' => (string) ($article->json_ld_schema ?? ''),
            'status' => $isLive ? 'published' : 'draft',
            'is_published' => $isLive ? '1' : '0',
            'published' => $isLive ? '1' : '0',
            'banner_image_data' => $uploadBanner ? (string) ($article->banner_image_data ?? '') : '',
        ];
    }

    /**
     * Detect whether the target Admin Panel blog create form embeds a rich HTML WYSIWYG editor
     * (TinyMCE, CKEditor, Quill, Trix, Summernote, Froala). Plain Blade/Markdown textareas return false
     * so we send clean Markdown (preventing Str::markdown / e() from escaping <p><h2> into literal text!).
     */
    private function detectWysiwygHtmlEditor(string $formHtml): bool
    {
        $lower = strtolower($formHtml);
        foreach (['tinymce', 'ckeditor', 'quill', 'trix-editor', 'summernote', 'froala', 'suneditor', 'data-editor="html"'] as $sig) {
            if (str_contains($lower, $sig)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalize Markdown for clean rendering on Markdown-based website blogs (e.g. Laravel Str::markdown
     * or custom Blade Markdown converters):
     * - Strips leading `# H1` duplicate title (website blog page already renders <h1>$post->title</h1>)
     * - Strips raw `<script>` blocks, standalone `---` rules, and outer `*italic*` wrappers
     * - Deduplicates repeated `## Frequently Asked Questions` blocks
     */
    private function cleanMarkdownForAdminPanel(string $markdown): string
    {
        $md = str_replace(["\r\n", "\r"], "\n", trim($markdown));
        $md = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $md) ?? $md;

        // Strip leading single-# H1 line (duplicated above cover image by website template)
        $md = preg_replace('/\A#\s+[^\n]+\n*/', '', $md) ?? $md;

        // Strip standalone horizontal rule lines (`---` or `***`)
        $md = preg_replace('/^\s*(?:-{3,}|\*{3,})\s*$/m', '', $md) ?? $md;

        // Unwrap full-paragraph single-asterisk *italic* lines (minimal parsers print literal *)
        $md = preg_replace('/^\*([^*\n][^\n]*?)\*$/m', '$1', $md) ?? $md;

        // Deduplicate accidental second "## Frequently Asked Questions" section
        $faqMatches = [];
        if (preg_match_all('/^##\s+Frequently Asked Questions\b/im', $md, $faqMatches, PREG_OFFSET_CAPTURE) && count($faqMatches[0]) > 1) {
            $secondOffset = (int) $faqMatches[0][1][1];
            $md = rtrim(substr($md, 0, $secondOffset));
        }

        // Collapse 3+ blank lines to clean double newlines
        $md = preg_replace("/\n{3,}/", "\n\n", $md) ?? $md;
        return trim($md);
    }

    /**
     * Extract ONLY plain (unencrypted) CSRF tokens from HTML form inputs or meta tags.
     * Never returns the encrypted Laravel XSRF-TOKEN cookie (which belongs strictly in X-XSRF-TOKEN).
     */
    private function extractHtmlCsrfToken(string $html): string
    {
        if (preg_match('/<input[^>]+name=["\']_token["\'][^>]+value=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<input[^>]+value=["\']([^"\']+)["\'][^>]+name=["\']_token["\']/i', $html, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/<meta[^>]+name=["\']csrf-token["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']csrf-token["\']/i', $html, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/<input[^>]+name=["\']csrfmiddlewaretoken["\'][^>]+value=["\']([^"\']+)["\']/i', $html, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    /**
     * Extract the URL-decoded XSRF-TOKEN cookie matching the exact target host for X-XSRF-TOKEN header.
     */
    private function extractXsrfCookie(CookieJar $cookieJar, string $targetUrl): string
    {
        $targetHost = strtolower((string) (parse_url($targetUrl, PHP_URL_HOST) ?? ''));
        $fallback = '';
        foreach ($cookieJar->toArray() as $c) {
            if (strtoupper((string) ($c['Name'] ?? '')) !== 'XSRF-TOKEN' || empty($c['Value'])) {
                continue;
            }
            $val = urldecode((string) $c['Value']);
            $cookieDomain = ltrim(strtolower((string) ($c['Domain'] ?? '')), '.');
            if ($targetHost !== '' && ($cookieDomain === $targetHost || str_ends_with($targetHost, '.' . $cookieDomain))) {
                return $val;
            }
            $fallback = $val;
        }
        return $fallback;
    }

    private function extractFormAction(string $html, string $currentUrl, string $hint): ?string
    {
        if (!preg_match_all('/<form[^>]+action=["\']([^"\']+)["\'][^>]*>/i', $html, $matches)) {
            return null;
        }
        $parsedBase = parse_url($currentUrl);
        $origin = ($parsedBase['scheme'] ?? 'https') . '://' . ($parsedBase['host'] ?? '') . (isset($parsedBase['port']) ? ':' . $parsedBase['port'] : '');

        $best = null;
        foreach ($matches[1] as $raw) {
            $action = html_entity_decode(trim($raw), ENT_QUOTES);
            if ($action === '' || $action === '#') {
                continue;
            }
            if (str_starts_with($action, '/')) {
                $action = $origin . $action;
            } elseif (!preg_match('#^https?://#i', $action)) {
                $action = rtrim($currentUrl, '/') . '/' . ltrim($action, '/');
            }
            if ($best === null) {
                $best = $action;
            }
            if (str_contains(strtolower($action), $hint)) {
                return $action;
            }
        }
        return $best;
    }

    /**
     * Align `www.` vs apex host between two URLs pointing at the same domain so host-only
     * session cookies (e.g. Laravel `caremate-bd-session`) are ALWAYS sent on subsequent requests.
     */
    private function alignWwwHost(string $url, string $referenceUrl): string
    {
        $u = parse_url($url);
        $r = parse_url($referenceUrl);
        $uHost = strtolower((string) ($u['host'] ?? ''));
        $rHost = strtolower((string) ($r['host'] ?? ''));

        if ($uHost === '' || $rHost === '' || $uHost === $rHost) {
            return $url;
        }

        $uApex = preg_replace('/^www\./i', '', $uHost);
        $rApex = preg_replace('/^www\./i', '', $rHost);
        if ($uApex !== $rApex) {
            return $url;
        }

        $scheme = $r['scheme'] ?? ($u['scheme'] ?? 'https');
        $port = isset($u['port']) ? ':' . $u['port'] : '';
        $path = $u['path'] ?? '';
        $query = isset($u['query']) ? '?' . $u['query'] : '';
        return "{$scheme}://{$r['host']}{$port}{$path}{$query}";
    }

    private function extractOrigin(string $url): string
    {
        $p = parse_url($url);
        if (empty($p['host'])) {
            return '';
        }
        $scheme = $p['scheme'] ?? 'https';
        $port = isset($p['port']) ? ':' . $p['port'] : '';
        return "{$scheme}://{$p['host']}{$port}";
    }

    private function resolveEffectiveUrl($response, string $fallback): string
    {
        if (method_exists($response, 'effectiveUri') && $response->effectiveUri()) {
            return (string) $response->effectiveUri();
        }
        $history = $response->header('X-Guzzle-Redirect-History');
        if (is_string($history) && trim($history) !== '') {
            $parts = array_filter(array_map('trim', explode(',', $history)));
            if (!empty($parts)) {
                return (string) end($parts);
            }
        }
        return $fallback;
    }

    private function isLoginPageHtml(string $html, string $effectiveUrl): bool
    {
        $lower = strtolower($html);
        $hasPasswordInput = (bool) preg_match('/<input[^>]+name=["\']password["\']/i', $html)
            || (bool) preg_match('/<input[^>]+type=["\']password["\']/i', $html);

        if (!$hasPasswordInput) {
            return false;
        }

        $path = strtolower((string) (parse_url($effectiveUrl, PHP_URL_PATH) ?? ''));
        if (preg_match('#/(login|signin|sign-in|admin/login)/?$#i', $path)) {
            return true;
        }

        // Also detect login form by its <form action=".../login">
        return (bool) preg_match('/<form[^>]+action=["\'][^"\']*\/login["\']/i', $lower);
    }

    private function extractHtmlErrorMessage(string $html): string
    {
        $patterns = [
            '/<(?:span|div|p|li)[^>]+class=["\'][^"\']*(?:form-error|invalid-feedback|alert-danger|error-message|text-danger)[^"\']*["\'][^>]*>(.*?)<\/(?:span|div|p|li)>/is',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $m)) {
                $clean = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES)));
                if ($clean !== '' && mb_strlen($clean) <= 220) {
                    return $clean;
                }
            }
        }
        return '';
    }

    private function extractFileInputNames(string $html): array
    {
        $names = [];
        if (preg_match_all('/<input[^>]+type=["\']file["\'][^>]*>/i', $html, $tags)) {
            foreach ($tags[0] as $tag) {
                if (preg_match('/name=["\']([a-zA-Z0-9_\-]+)["\']/i', $tag, $m)) {
                    $names[] = $m[1];
                }
            }
        }
        return array_values(array_unique($names));
    }

    private function adaptFieldsToAdminForm(array $fields, string $formHtml, string $publishStatus, string $categoryName): array
    {
        $isLive = $publishStatus === 'publish';

        // Match <select name="status"> option values if form uses specific enum strings (e.g. publish/published/active/1)
        if (preg_match('/<select[^>]+name=["\']status["\'][^>]*>(.*?)<\/select>/is', $formHtml, $selMatch)) {
            if (preg_match_all('/<option[^>]+value=["\']([^"\']*)["\'][^>]*>/i', $selMatch[1], $opts)) {
                $values = array_values(array_filter(array_map('trim', $opts[1]), fn ($v) => $v !== ''));
                $preferred = $isLive
                    ? ['published', 'publish', 'active', 'live', '1']
                    : ['draft', 'unpublished', 'inactive', '0'];
                foreach ($preferred as $cand) {
                    foreach ($values as $v) {
                        if (strtolower($v) === $cand) {
                            $fields['status'] = $v;
                            break 2;
                        }
                    }
                }
            }
        }

        // Match <select name="category_id"> or <select name="category"> options
        foreach (['category_id', 'category'] as $catField) {
            if (preg_match('/<select[^>]+name=["\']' . $catField . '["\'][^>]*>(.*?)<\/select>/is', $formHtml, $catSel)) {
                if (preg_match_all('/<option[^>]+value=["\']([^"\']+)["\'][^>]*>(.*?)<\/option>/is', $catSel[1], $catOpts, PREG_SET_ORDER)) {
                    $matchedVal = null;
                    $firstValidVal = null;
                    $needle = strtolower(trim($categoryName));
                    foreach ($catOpts as $opt) {
                        $val = trim($opt[1]);
                        $label = strtolower(trim(strip_tags($opt[2])));
                        if ($val === '') {
                            continue;
                        }
                        if ($firstValidVal === null) {
                            $firstValidVal = $val;
                        }
                        if ($needle !== '' && (str_contains($label, $needle) || str_contains($needle, $label) || str_contains(strtolower($val), $needle))) {
                            $matchedVal = $val;
                            break;
                        }
                    }
                    if (($matchedVal ?? $firstValidVal) !== null) {
                        $fields[$catField] = $matchedVal ?? $firstValidVal;
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * Clean, publication-grade Markdown → HTML converter for CMS publishing.
     */
    public static function markdownToHtml(string $markdown): string
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($markdown)) ?: [];
        $html = [];
        $inUl = false;
        $inOl = false;

        $closeLists = function () use (&$html, &$inUl, &$inOl) {
            if ($inUl) {
                $html[] = '</ul>';
                $inUl = false;
            }
            if ($inOl) {
                $html[] = '</ol>';
                $inOl = false;
            }
        };

        $inlineFormat = function (string $text): string {
            $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            // Links [label](url)
            $escaped = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s\)]+|\/[^\s\)]+)\)/i', '<a href="$2">$1</a>', $escaped) ?? $escaped;
            // Bold & Italic
            $escaped = preg_replace('/\*\*([^\*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
            $escaped = preg_replace('/\*([^\*]+)\*/', '<em>$1</em>', $escaped) ?? $escaped;
            $escaped = preg_replace('/`([^`]+)`/', '<code>$1</code>', $escaped) ?? $escaped;
            return $escaped;
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                $closeLists();
                continue;
            }
            if ($line === '---' || $line === '***') {
                $closeLists();
                $html[] = '<hr />';
                continue;
            }
            if (preg_match('/^###\s+(.+)$/', $line, $m)) {
                $closeLists();
                $html[] = '<h3>' . $inlineFormat($m[1]) . '</h3>';
                continue;
            }
            if (preg_match('/^##\s+(.+)$/', $line, $m)) {
                $closeLists();
                $html[] = '<h2>' . $inlineFormat($m[1]) . '</h2>';
                continue;
            }
            if (preg_match('/^#\s+(.+)$/', $line, $m)) {
                // Skip duplicate H1 in CMS body since CMS renders post title as H1
                $closeLists();
                continue;
            }
            if (preg_match('/^>\s+(.+)$/', $line, $m)) {
                $closeLists();
                $html[] = '<blockquote><p>' . $inlineFormat($m[1]) . '</p></blockquote>';
                continue;
            }
            if (preg_match('/^[\-\*]\s+(.+)$/', $line, $m)) {
                if ($inOl) {
                    $html[] = '</ol>';
                    $inOl = false;
                }
                if (!$inUl) {
                    $html[] = '<ul>';
                    $inUl = true;
                }
                $html[] = '<li>' . $inlineFormat($m[1]) . '</li>';
                continue;
            }
            if (preg_match('/^\d+\.\s+(.+)$/', $line, $m)) {
                if ($inUl) {
                    $html[] = '</ul>';
                    $inUl = false;
                }
                if (!$inOl) {
                    $html[] = '<ol>';
                    $inOl = true;
                }
                $html[] = '<li>' . $inlineFormat($m[1]) . '</li>';
                continue;
            }

            $closeLists();
            $html[] = '<p>' . $inlineFormat($line) . '</p>';
        }

        $closeLists();
        return implode("\n", $html);
    }

    private function decodeImageDataUri(string $dataUri): ?array
    {
        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/is', trim($dataUri), $m)) {
            return null;
        }
        $ext = strtolower($m[1]) === 'jpg' ? 'jpeg' : strtolower($m[1]);
        $binary = base64_decode($m[2], true);
        if ($binary === false || strlen($binary) < 64) {
            return null;
        }

        return [
            'mime' => "image/{$ext}",
            'ext' => $ext === 'jpeg' ? 'jpg' : $ext,
            'base64' => $m[2],
            'binary' => $binary,
        ];
    }

    private function sanitizeHexColor(?string $color, string $fallback): string
    {
        $c = trim((string) $color);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : $fallback;
    }
}
