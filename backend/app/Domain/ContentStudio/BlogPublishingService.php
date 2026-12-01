<?php

namespace App\Domain\ContentStudio;

use App\Models\AuditLog;
use App\Models\ContentArticle;
use App\Models\CrawledPage;
use App\Models\Website;
use App\Models\WebsiteIntegration;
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
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->get()
            ->keyBy('provider');

        $wp = $integrations->get(WebsiteIntegration::PROVIDER_WORDPRESS);
        $shopify = $integrations->get(WebsiteIntegration::PROVIDER_SHOPIFY);
        $webhook = $integrations->get(WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK);

        $wpCreds = $wp ? ($wp->getDecryptedCredentials() ?? []) : [];
        $shopifyCreds = $shopify ? ($shopify->getDecryptedCredentials() ?? []) : [];
        $webhookCreds = $webhook ? ($webhook->getDecryptedCredentials() ?? []) : [];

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
                    'name' => 'Custom Website / Headless Blog Webhook',
                    'connected' => (bool) $webhook,
                    'target' => $webhook ? ($webhookCreds['webhook_url'] ?? $webhookCreds['endpoint_url'] ?? 'Configured Webhook') : null,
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
            ->where('status', WebsiteIntegration::STATUS_CONNECTED)
            ->first();

        if (!$integration) {
            return ['success' => false, 'error' => 'Custom Blog Webhook is not connected yet. Connect Custom Webhook in My Websites → Integrations.'];
        }

        $creds = $integration->getDecryptedCredentials() ?? [];
        $webhookUrl = trim((string) ($creds['webhook_url'] ?? $creds['endpoint_url'] ?? ''));
        $secret = trim((string) ($creds['secret'] ?? $creds['signing_secret'] ?? ''));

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

        $headers = ['X-WebSeoAi-Event' => 'content_studio.blog_publish'];
        if ($secret !== '') {
            $headers['X-WebSeoAi-Signature'] = hash_hmac('sha256', json_encode($payload) ?: '', $secret);
        }

        try {
            $res = Http::withHeaders($headers)->timeout(20)->post($webhookUrl, $payload);
            if (!$res->successful()) {
                return ['success' => false, 'error' => "Webhook returned HTTP {$res->status()}: " . mb_substr($res->body(), 0, 240)];
            }

            $json = $res->json() ?? [];
            $siteUrl = rtrim((string) ($website->target_url ?: "https://{$website->domain}"), '/');
            $liveUrl = (string) ($json['url'] ?? $json['published_url'] ?? ($siteUrl . $brandKit['blog_base_path'] . '/' . $slug));
            $remoteId = (string) ($json['id'] ?? $json['post_id'] ?? "wh_{$article->id}");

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
