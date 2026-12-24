<?php

namespace App\Domain\Websites;

use App\Domain\ContentStudio\BlogPublishingService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Probes a live website homepage safely (SSRF-guarded) and returns:
 * - Live HTTP status, TTFB latency (ms), SSL/HTTPS, Server header, HTML size (KB)
 * - Iframe embeddability check (X-Frame-Options & CSP frame-ancestors)
 * - Real original logo URL, favicon, OG image, title, H1, description, nav items
 * - Auto-detected CMS/framework (WordPress, Shopify, Laravel, Next.js, etc.)
 * - Real rendered homepage screenshot URL (Microlink headless Chromium fallback when iframe is blocked)
 */
class WebsitePreviewService
{
    public function inspect(string $rawUrl, bool $forceRefresh = false): array
    {
        $normalizedUrl = $this->normalizeUrl($rawUrl);
        if ($normalizedUrl === null) {
            return [
                'reachable' => false,
                'error' => 'Please enter a valid public HTTP/HTTPS domain or URL.',
            ];
        }

        $parsed = parse_url($normalizedUrl);
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if (!$this->isPublicHost($host)) {
            return [
                'reachable' => false,
                'error' => 'Private or local network hosts cannot be previewed.',
            ];
        }

        $cacheKey = 'website_live_preview:v2:' . sha1($normalizedUrl);
        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $result = $this->performLiveProbe($normalizedUrl, $host);
        Cache::put($cacheKey, $result, now()->addMinutes($result['reachable'] ? 10 : 2));

        return $result;
    }

    private function performLiveProbe(string $url, string $host): array
    {
        $start = microtime(true);
        $base = [
            'reachable' => false,
            'url' => $url,
            'final_url' => $url,
            'domain' => preg_replace('/^www\./i', '', $host),
            'ssl' => str_starts_with(strtolower($url), 'https://'),
            'http_status' => null,
            'ttfb_ms' => null,
            'html_kb' => null,
            'server' => null,
            'platform_detected' => 'custom',
            'iframe_allowed' => false,
            'title' => null,
            'description' => null,
            'h1' => null,
            'theme_color' => null,
            'logo_url' => null,
            'favicon_url' => "https://www.google.com/s2/favicons?domain={$host}&sz=128",
            'og_image' => null,
            'screenshot_url' => null,
            'mobile_screenshot_url' => null,
            'nav_items' => [],
            'metrics' => [
                'images_count' => 0,
                'scripts_count' => 0,
                'stylesheets_count' => 0,
                'has_viewport' => false,
                'has_schema_ld' => false,
            ],
            'checked_at' => now()->toIso8601String(),
        ];

        try {
            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 WebSeoAiPreview/2.0',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])->withOptions([
                'allow_redirects' => ['max' => 5, 'track_redirects' => true],
            ])->timeout(10)->get($url);

            $ttfbMs = (int) round((microtime(true) - $start) * 1000);
            $html = $res->body();
            $effectiveUrl = $url;
            if (method_exists($res, 'effectiveUri') && $res->effectiveUri()) {
                $effectiveUrl = (string) $res->effectiveUri();
            }

            $xfo = strtolower(trim((string) $res->header('X-Frame-Options')));
            $csp = strtolower((string) $res->header('Content-Security-Policy'));
            $blocksFrame = false;
            if ($xfo !== '' && (str_contains($xfo, 'deny') || str_contains($xfo, 'sameorigin'))) {
                $blocksFrame = true;
            }
            if (preg_match('/frame-ancestors\s+([^;]+)/i', $csp, $fa)) {
                $policy = trim($fa[1]);
                if (!str_contains($policy, '*') && !str_contains($policy, 'webseoai.techboloy.com')) {
                    $blocksFrame = true;
                }
            }

            $base['reachable'] = $res->status() >= 200 && $res->status() < 400;
            $base['final_url'] = $effectiveUrl;
            $base['ssl'] = str_starts_with(strtolower($effectiveUrl), 'https://');
            $base['http_status'] = $res->status();
            $base['ttfb_ms'] = $ttfbMs;
            $base['html_kb'] = round(strlen($html) / 1024, 1);
            $base['server'] = trim((string) ($res->header('Server') ?: $res->header('X-Powered-By') ?: '')) ?: null;
            $base['iframe_allowed'] = $base['reachable'] && !$blocksFrame;

            if ($html !== '') {
                $base['title'] = $this->extractTagContent($html, 'title');
                $base['description'] = $this->extractMetaContent($html, 'description')
                    ?: $this->extractMetaProperty($html, 'og:description');
                $base['h1'] = $this->extractTagContent($html, 'h1');
                $base['theme_color'] = $this->extractMetaContent($html, 'theme-color');
                $base['og_image'] = $this->resolveUrl(
                    $this->extractMetaProperty($html, 'og:image') ?: $this->extractMetaContent($html, 'twitter:image'),
                    $effectiveUrl
                );

                $logoCandidates = BlogPublishingService::extractLogoCandidatesFromHtml($html, $effectiveUrl);
                if (!empty($logoCandidates)) {
                    $base['logo_url'] = $logoCandidates[0];
                }

                $base['platform_detected'] = $this->detectPlatform($html, $res->headers());
                $base['nav_items'] = $this->extractNavItems($html);
                $base['metrics'] = [
                    'images_count' => preg_match_all('/<img\b/i', $html) ?: 0,
                    'scripts_count' => preg_match_all('/<script\b/i', $html) ?: 0,
                    'stylesheets_count' => preg_match_all('/<link[^>]+rel=["\']stylesheet["\']/i', $html) ?: 0,
                    'has_viewport' => (bool) preg_match('/<meta[^>]+name=["\']viewport["\']/i', $html),
                    'has_schema_ld' => (bool) preg_match('/application\/ld\+json/i', $html),
                ];
            }

            // Fetch real headless screenshot URL via Microlink (especially valuable when site blocks iframes or for card thumbnails)
            if ($base['reachable'] && !app()->runningUnitTests()) {
                $shots = $this->fetchMicrolinkScreenshots($effectiveUrl);
                $base['screenshot_url'] = $shots['desktop'];
                $base['mobile_screenshot_url'] = $shots['mobile'];
            }
        } catch (Throwable $e) {
            $base['error'] = 'Could not reach website: ' . mb_substr($e->getMessage(), 0, 160);
        }

        return $base;
    }

    /**
     * Fetch live headless Chromium screenshot URL from Microlink (non-blocking, graceful fallback).
     *
     * @return array{desktop: ?string, mobile: ?string}
     */
    private function fetchMicrolinkScreenshots(string $url): array
    {
        $desktop = null;
        try {
            $res = Http::timeout(7)->get('https://api.microlink.io/', [
                'url' => $url,
                'screenshot' => 'true',
                'meta' => 'false',
                'viewport.width' => 1440,
                'viewport.height' => 900,
            ]);
            if ($res->successful() && $res->json('status') === 'success') {
                $shotUrl = $res->json('data.screenshot.url');
                if (is_string($shotUrl) && str_starts_with($shotUrl, 'https://')) {
                    $desktop = $shotUrl;
                }
            }
        } catch (Throwable) {
            // Non-blocking fallback
        }

        return [
            'desktop' => $desktop,
            'mobile' => null,
        ];
    }

    private function normalizeUrl(string $raw): ?string
    {
        $u = trim($raw);
        if ($u === '') {
            return null;
        }
        if (!preg_match('#^https?://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        if (!filter_var($u, FILTER_VALIDATE_URL)) {
            return null;
        }
        $p = parse_url($u);
        if (empty($p['host']) || !str_contains((string) $p['host'], '.')) {
            return null;
        }
        $scheme = strtolower((string) ($p['scheme'] ?? 'https'));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $port = isset($p['port']) ? ':' . $p['port'] : '';
        $path = $p['path'] ?? '/';
        return "{$scheme}://{$p['host']}{$port}{$path}";
    }

    private function isPublicHost(string $host): bool
    {
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return (bool) filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }
        if (app()->runningUnitTests()) {
            return true;
        }
        $ip = gethostbyname($host);
        if ($ip === $host) {
            return true;
        }
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function extractTagContent(string $html, string $tag): ?string
    {
        if (preg_match("/<{$tag}\b[^>]*>(.*?)<\/{$tag}>/is", $html, $m)) {
            $clean = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES)));
            return $clean !== '' ? mb_substr($clean, 0, 180) : null;
        }
        return null;
    }

    private function extractMetaContent(string $html, string $name): ?string
    {
        $q = preg_quote($name, '/');
        if (preg_match('/<meta[^>]+name=["\']' . $q . '["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']' . $q . '["\']/i', $html, $m)) {
            $clean = trim(html_entity_decode($m[1], ENT_QUOTES));
            return $clean !== '' ? mb_substr($clean, 0, 240) : null;
        }
        return null;
    }

    private function extractMetaProperty(string $html, string $prop): ?string
    {
        $q = preg_quote($prop, '/');
        if (preg_match('/<meta[^>]+property=["\']' . $q . '["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']' . $q . '["\']/i', $html, $m)) {
            $clean = trim(html_entity_decode($m[1], ENT_QUOTES));
            return $clean !== '' ? mb_substr($clean, 0, 400) : null;
        }
        return null;
    }

    private function extractNavItems(string $html): array
    {
        $items = [];
        if (preg_match('/<nav\b[^>]*>(.*?)<\/nav>/is', $html, $navMatch)) {
            if (preg_match_all('/<a\b[^>]*>(.*?)<\/a>/is', $navMatch[1], $links)) {
                foreach ($links[1] as $raw) {
                    $txt = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($raw), ENT_QUOTES)));
                    if ($txt !== '' && mb_strlen($txt) >= 2 && mb_strlen($txt) <= 22) {
                        $items[] = $txt;
                    }
                    if (count($items) >= 6) {
                        break;
                    }
                }
            }
        }
        return array_values(array_unique($items));
    }

    /**
     * Strict structural tech-stack detection (headers, asset paths, framework runtimes, <meta generator>).
     * Never matches plain prose words like "WordPress" in portfolio/blog body copy.
     */
    private function detectPlatform(string $html, array $headers): string
    {
        $lower = strtolower($html);
        $headerStr = strtolower(json_encode($headers) ?: '');

        // 1. Next.js (App Router or Pages Router)
        if (
            str_contains($headerStr, 'next-router-state-tree')
            || str_contains($headerStr, 'x-nextjs-')
            || str_contains($headerStr, 'next.js')
            || str_contains($lower, '/_next/static/')
            || str_contains($lower, '__next_data__')
            || str_contains($lower, 'self.__next_f')
            || str_contains($lower, 'data-precedence="next"')
        ) {
            return 'Next.js';
        }

        // 2. Nuxt
        if (str_contains($lower, '/_nuxt/') || str_contains($lower, '__nuxt__')) {
            return 'Nuxt';
        }

        // 3. WordPress (strict asset/generator/API signatures only)
        if (
            str_contains($lower, '/wp-content/')
            || str_contains($lower, '/wp-includes/')
            || str_contains($headerStr, 'wp-json')
            || preg_match('/<meta[^>]+name=["\']generator["\'][^>]+content=["\'][^"\']*wordpress/i', $html)
        ) {
            return 'WordPress';
        }

        // 4. Shopify
        if (
            str_contains($lower, 'cdn.shopify.com')
            || str_contains($lower, 'shopify.theme')
            || str_contains($headerStr, 'x-shopid')
        ) {
            return 'Shopify';
        }

        // 5. Laravel (Blade / Livewire / Inertia / Sanctum session cookies)
        if (
            str_contains($headerStr, 'laravel_session')
            || (str_contains($headerStr, 'xsrf-token') && str_contains($headerStr, '-session='))
            || str_contains($lower, 'livewire')
            || (str_contains($lower, 'name="csrf-token"') && str_contains($headerStr, 'xsrf-token'))
        ) {
            return 'Laravel';
        }

        // 6. Webflow / Wix / Squarespace / Ghost
        if (str_contains($lower, 'data-wf-site=') || preg_match('/<meta[^>]+generator[^>]+webflow/i', $html)) {
            return 'Webflow';
        }
        if (str_contains($lower, 'static.wixstatic.com') || preg_match('/<meta[^>]+generator[^>]+wix/i', $html)) {
            return 'Wix';
        }
        if (str_contains($lower, 'static1.squarespace.com')) {
            return 'Squarespace';
        }
        if (preg_match('/<meta[^>]+generator[^>]+ghost/i', $html)) {
            return 'Ghost';
        }

        // 7. Astro / SvelteKit / Angular / React / Vue
        if (str_contains($lower, '/_astro/') || str_contains($lower, '<astro-island')) {
            return 'Astro';
        }
        if (str_contains($lower, '/_app/immutable/') || str_contains($lower, '__sveltekit')) {
            return 'SvelteKit';
        }
        if (str_contains($lower, 'ng-version="')) {
            return 'Angular';
        }
        if (str_contains($lower, 'data-reactroot') || (str_contains($lower, 'id="root"') && str_contains($lower, 'type="module"'))) {
            return 'React / Vite';
        }
        if (str_contains($lower, 'data-v-') && str_contains($lower, 'id="app"')) {
            return 'Vue.js';
        }

        // 8. PHP / Static HTML5
        if (str_contains($headerStr, 'php/')) {
            return 'PHP';
        }

        return 'Custom Web';
    }

    private function resolveUrl(?string $raw, string $baseUrl): ?string
    {
        if (!$raw) {
            return null;
        }
        $u = trim($raw);
        if ($u === '' || str_starts_with($u, 'data:')) {
            return null;
        }
        if (str_starts_with($u, '//')) {
            return 'https:' . $u;
        }
        if (str_starts_with($u, '/')) {
            $p = parse_url($baseUrl);
            $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
            return $origin . $u;
        }
        if (!preg_match('#^https?://#i', $u)) {
            return rtrim($baseUrl, '/') . '/' . ltrim($u, '/');
        }
        return $u;
    }
}
