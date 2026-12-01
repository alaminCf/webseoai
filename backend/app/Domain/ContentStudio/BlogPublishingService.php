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
     */
    public static function resolveBrandKit(Website $website): array
    {
        $settings = is_array($website->settings) ? $website->settings : [];
        $brand = is_array($settings['content_branding'] ?? null) ? $settings['content_branding'] : [];
        $orgWl = $website->organization ? $website->organization->getWhiteLabelSettings() : [];

        // Try crawled favicon as automatic fallback logo if user hasn't uploaded one yet
        $autoFavicon = null;
        if (empty($brand['logo_url']) && empty($orgWl['logo_url'])) {
            try {
                $autoFavicon = CrawledPage::where('website_id', $website->id)
                    ->whereNotNull('favicon_url')
                    ->orderByDesc('id')
                    ->value('favicon_url');
            } catch (Throwable) {
                $autoFavicon = null;
            }
        }

        return [
            'brand_name' => trim((string) ($brand['brand_name'] ?? $website->name ?: ($orgWl['brand_name'] ?? $website->domain))),
            'logo_url' => $brand['logo_url'] ?? ($orgWl['logo_url'] ?? $autoFavicon),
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
     * Save updated Company Brand Kit into website.settings['content_branding'].
     */
    public function updateBrandKit(Website $website, array $payload): array
    {
        $settings = is_array($website->settings) ? $website->settings : [];
        $current = self::resolveBrandKit($website);

        $updated = [
            'brand_name' => mb_substr(trim((string) ($payload['brand_name'] ?? $current['brand_name'])), 0, 120),
            'logo_url' => array_key_exists('logo_url', $payload) ? ($payload['logo_url'] ?: null) : $current['logo_url'],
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
            $sessionClient = fn () => Http::withOptions(['cookies' => $cookieJar, 'allow_redirects' => ['max' => 5, 'track_redirects' => true]])
                ->withHeaders(['User-Agent' => $ua])
                ->timeout(20);

            // Step 1: Load login page & extract CSRF token + form action URL
            $getLogin = $sessionClient()->get($loginUrl);
            if (!$getLogin->successful()) {
                return ['success' => false, 'error' => "Could not open Admin Login page ({$loginUrl}) — HTTP {$getLogin->status()}."];
            }
            $loginHtml = $getLogin->body();
            $csrfToken = $this->extractCsrfToken($loginHtml, $cookieJar);
            $loginAction = $this->extractFormAction($loginHtml, $loginUrl, 'login') ?: $loginUrl;

            $loginPayload = [
                'email' => $username,
                'username' => $username,
                'password' => $password,
            ];
            if ($csrfToken !== '') {
                $loginPayload['_token'] = $csrfToken;
            }

            $postLogin = $sessionClient()
                ->asForm()
                ->withHeaders(array_filter([
                    'Referer' => $loginUrl,
                    'X-CSRF-TOKEN' => $csrfToken ?: null,
                ]))
                ->post($loginAction, $loginPayload);

            $postLoginBody = strtolower($postLogin->body());
            if (
                in_array($postLogin->status(), [401, 403, 419, 422], true)
                || str_contains($postLoginBody, 'these credentials do not match')
                || str_contains($postLoginBody, 'invalid email or password')
                || str_contains($postLoginBody, 'invalid credentials')
            ) {
                return ['success' => false, 'error' => 'Website Admin Panel rejected the username/email or password. Check credentials in My Websites → Integrations.'];
            }

            // Step 2: Resolve Admin Blog Create / Store Endpoint & fetch fresh CSRF token
            $candidateStoreUrl = $blogPostUrl;
            $freshCsrf = $this->extractCsrfToken($postLogin->body(), $cookieJar) ?: $csrfToken;

            if ($candidateStoreUrl === '') {
                // Auto-discover common Laravel/Admin blog routes
                foreach (["{$siteUrl}/admin/blogs/create", "{$siteUrl}/admin/blog/create", "{$siteUrl}/admin/posts/create", "{$siteUrl}/admin/blogs"] as $probe) {
                    $pRes = $sessionClient()->get($probe);
                    if ($pRes->successful() && !str_contains(strtolower($pRes->body()), 'name="password"')) {
                        $discoveredAction = $this->extractFormAction($pRes->body(), $probe, 'blog');
                        $candidateStoreUrl = $discoveredAction ?: preg_replace('#/create/?$#i', '', $probe);
                        $freshCsrf = $this->extractCsrfToken($pRes->body(), $cookieJar) ?: $freshCsrf;
                        break;
                    }
                }
            } else {
                // Fetch create/list page to harvest exact CSRF token (and form action if user gave /create URL)
                $csrfFetchUrl = str_ends_with(rtrim($candidateStoreUrl, '/'), '/create')
                    ? $candidateStoreUrl
                    : rtrim($candidateStoreUrl, '/') . '/create';
                $formPage = $sessionClient()->get($csrfFetchUrl);
                if (!$formPage->successful()) {
                    $formPage = $sessionClient()->get($candidateStoreUrl);
                }
                if ($formPage->successful()) {
                    $freshCsrf = $this->extractCsrfToken($formPage->body(), $cookieJar) ?: $freshCsrf;
                    if (str_ends_with(rtrim($candidateStoreUrl, '/'), '/create')) {
                        $formAction = $this->extractFormAction($formPage->body(), $candidateStoreUrl, 'blog');
                        $candidateStoreUrl = $formAction ?: preg_replace('#/create/?$#i', '', $candidateStoreUrl);
                    }
                }
            }

            if ($candidateStoreUrl === '') {
                return [
                    'success' => false,
                    'error' => 'Logged into your Admin Panel, but could not auto-detect the Admin Blog Post URL. Set "Admin Blog Post URL" (e.g. https://' . $website->domain . '/admin/blogs) in My Websites → Integrations.',
                ];
            }

            // Step 3: Submit Multipart Blog Post (HTML + SEO Meta + Schema + Branded 1200x630 Banner PNG!)
            $fields = $this->buildAdminBlogFields($article, $slug, $htmlBody, $publishStatus, $tagsCsv, $brandKit, $uploadBanner);
            if ($freshCsrf !== '') {
                $fields['_token'] = $freshCsrf;
            }

            $pubReq = $sessionClient()->withHeaders(array_filter([
                'Referer' => $candidateStoreUrl,
                'X-CSRF-TOKEN' => $freshCsrf ?: null,
                'Accept' => 'application/json, text/html, */*',
            ]));

            if ($decodedBanner !== null) {
                $fileName = "{$slug}-banner.{$decodedBanner['ext']}";
                $pubReq = $pubReq
                    ->attach('image', $decodedBanner['binary'], $fileName)
                    ->attach('featured_image', $decodedBanner['binary'], $fileName)
                    ->attach('banner', $decodedBanner['binary'], $fileName);
            } else {
                $pubReq = $pubReq->asForm();
            }

            $pubRes = $pubReq->post($candidateStoreUrl, $fields);

            if ($pubRes->status() >= 400) {
                return [
                    'success' => false,
                    'error' => "Admin Panel Blog Post endpoint ({$candidateStoreUrl}) returned HTTP {$pubRes->status()}: " . mb_substr(strip_tags((string) ($pubRes->json('message') ?? $pubRes->body())), 0, 240),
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
        bool $uploadBanner
    ): array {
        $isLive = $publishStatus === 'publish';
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
            'content' => $htmlBody,
            'body' => $htmlBody,
            'description' => $htmlBody,
            'content_markdown' => (string) $article->content_body,
            'json_ld_schema' => (string) ($article->json_ld_schema ?? ''),
            'status' => $isLive ? 'published' : 'draft',
            'is_published' => $isLive ? '1' : '0',
            'published' => $isLive ? '1' : '0',
            'banner_image_data' => $uploadBanner ? (string) ($article->banner_image_data ?? '') : '',
        ];
    }

    private function extractCsrfToken(string $html, CookieJar $cookieJar): string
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
        foreach ($cookieJar->toArray() as $c) {
            if (strtoupper((string) ($c['Name'] ?? '')) === 'XSRF-TOKEN' && !empty($c['Value'])) {
                return urldecode((string) $c['Value']);
            }
        }
        return '';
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
