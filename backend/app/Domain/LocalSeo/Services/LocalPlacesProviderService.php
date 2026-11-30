<?php

namespace App\Domain\LocalSeo\Services;

use App\Domain\Competitors\Providers\SerperProvider;
use App\Domain\Competitors\Support\CountryCatalog;
use App\Domain\Crawler\UrlSecurityValidator;
use App\Domain\RankChecker\SerpCreditService;
use App\Models\PlatformApiKey;
use App\Models\Website;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Live Google Maps / Local Pack Places Provider + SSRF-Safe On-Page Local Signal Inspector.
 * Reuses existing SerperProvider multi-key failover pool, BYOK keys, and SerpCreditService quotas.
 */
class LocalPlacesProviderService
{
    public function __construct(
        private SerperProvider $serperProvider,
        private SerpCreditService $serpCreditService
    ) {
    }

    public function isLivePlacesConfigured(?int $organizationId = null): bool
    {
        return $this->serperProvider->isConfigured($organizationId);
    }

    /**
     * Query Google Maps / Local Pack via Serper `/places` endpoint with automatic multi-key failover and caching.
     *
     * @return array{
     *   available: bool,
     *   provider: string,
     *   places: array<int, array<string, mixed>>,
     *   from_cache?: bool,
     *   error?: string
     * }
     */
    public function searchPlaces(
        Website $website,
        string $query,
        string $country = 'US',
        string $language = 'en',
        ?string $location = null,
        ?int $userId = null,
        bool $forceRefresh = false
    ): array {
        $country = strtoupper(trim($country)) ?: 'US';
        $language = strtolower(trim($language)) ?: 'en';
        $geoLocation = trim((string) ($location ?? '')) ?: CountryCatalog::name($country);
        $gl = CountryCatalog::gl($country);
        $cacheKey = 'local_places:' . md5(strtolower(trim($query)) . "|{$gl}|{$language}|" . strtolower($geoLocation));

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && !empty($cached['available'])) {
                $cached['from_cache'] = true;
                return $cached;
            }
        }

        if (!$this->serperProvider->isConfigured($website->organization_id)) {
            return [
                'available' => false,
                'provider' => 'unconfigured',
                'places' => [],
                'error' => 'Live Google Maps/Places provider (Serper.dev) is not configured yet.',
            ];
        }

        $org = $website->organization;
        if ($org) {
            $quota = $this->serpCreditService->getQuotaStatus($org);
            if ($quota['exceeded']) {
                return [
                    'available' => false,
                    'provider' => 'serper',
                    'places' => [],
                    'error' => 'Workspace SERP credit quota exceeded for live Google Places lookups.',
                ];
            }
        }

        $candidates = $this->serperProvider->resolveCandidateKeys($website->organization_id);
        if (empty($candidates)) {
            return [
                'available' => false,
                'provider' => 'unconfigured',
                'places' => [],
                'error' => 'No active Serper API key found.',
            ];
        }

        $baseUrl = rtrim((string) config('competitors.providers.serper.base_url', 'https://google.serper.dev'), '/');
        $payload = [
            'q' => trim($query),
            'gl' => $gl,
            'hl' => $language,
            'location' => $geoLocation,
        ];

        $lastError = 'Serper Places request failed.';
        foreach ($candidates as $cand) {
            try {
                $res = Http::withHeaders([
                    'X-API-KEY' => $cand['key'],
                    'Content-Type' => 'application/json',
                ])->timeout(12)->post("{$baseUrl}/places", $payload);

                if ($res->successful()) {
                    $json = $res->json() ?? [];
                    $places = [];
                    foreach ($json['places'] ?? [] as $idx => $pl) {
                        $websiteUrl = trim((string) ($pl['website'] ?? ''));
                        $domain = $websiteUrl !== ''
                            ? preg_replace('/^www\./i', '', strtolower((string) (parse_url(str_contains($websiteUrl, '://') ? $websiteUrl : "https://{$websiteUrl}", PHP_URL_HOST) ?: '')))
                            : null;

                        $places[] = [
                            'position' => (int) ($pl['position'] ?? ($idx + 1)),
                            'title' => trim((string) ($pl['title'] ?? '')),
                            'address' => trim((string) ($pl['address'] ?? '')),
                            'latitude' => isset($pl['latitude']) && is_numeric($pl['latitude']) ? (float) $pl['latitude'] : null,
                            'longitude' => isset($pl['longitude']) && is_numeric($pl['longitude']) ? (float) $pl['longitude'] : null,
                            'rating' => isset($pl['rating']) && is_numeric($pl['rating']) ? round((float) $pl['rating'], 2) : null,
                            'rating_count' => isset($pl['ratingCount']) && is_numeric($pl['ratingCount']) ? (int) $pl['ratingCount'] : null,
                            'category' => trim((string) ($pl['category'] ?? $pl['type'] ?? (is_array($pl['types'] ?? null) ? ($pl['types'][0] ?? '') : ''))) ?: null,
                            'phone' => trim((string) ($pl['phoneNumber'] ?? '')) ?: null,
                            'website' => $websiteUrl !== '' ? $websiteUrl : null,
                            'domain' => $domain ?: null,
                            'cid' => isset($pl['cid']) ? (string) $pl['cid'] : null,
                            'maps_url' => isset($pl['cid']) ? "https://www.google.com/maps?cid={$pl['cid']}" : null,
                        ];
                    }

                    if ($cand['model'] instanceof PlatformApiKey) {
                        $cand['model']->recordUsage(1);
                    }
                    $this->serpCreditService->recordUsage(
                        $website,
                        $userId,
                        $cand['model'] instanceof PlatformApiKey ? $cand['model']->id : null,
                        'serper_places',
                        $query,
                        $country,
                        10,
                        1,
                        false,
                        (string) $cand['source']
                    );

                    $out = [
                        'available' => true,
                        'provider' => 'serper_places',
                        'from_cache' => false,
                        'query' => $query,
                        'location' => $geoLocation,
                        'places' => $places,
                    ];
                    Cache::put($cacheKey, $out, now()->addHours(12));
                    return $out;
                }

                $status = $res->status();
                $bodyMsg = trim((string) ($res->json('message') ?? $res->json('error') ?? ''));
                $lastError = $bodyMsg !== '' ? "Serper HTTP {$status}: {$bodyMsg}" : "Serper Places HTTP {$status}";
                $lower = strtolower($bodyMsg);
                $isExhausted = in_array($status, [400, 402, 429], true) || str_contains($lower, 'credit') || str_contains($lower, 'quota');
                $isAuthFail = in_array($status, [401, 403], true);

                if ($cand['model'] instanceof PlatformApiKey) {
                    if ($isExhausted) {
                        $cand['model']->markExhausted($lastError);
                    } elseif ($isAuthFail) {
                        $cand['model']->markError($lastError);
                    }
                }
                if ($isExhausted || $isAuthFail) {
                    continue;
                }
                break;
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return [
            'available' => false,
            'provider' => 'serper_places',
            'places' => [],
            'error' => $lastError,
        ];
    }

    /**
     * SSRF-safe live HTML inspection of a URL for Local SEO on-page signals:
     * LocalBusiness JSON-LD schema, embedded Google Maps, phone/address NAP presence, and local city in title/H1.
     */
    public function inspectLocalOnPageSignals(
        string $url,
        ?string $expectedPhone = null,
        ?string $expectedCity = null,
        ?string $expectedAddress = null,
        bool $skipHttp = false
    ): array {
        $default = [
            'fetched' => false,
            'http_status' => null,
            'has_local_business_schema' => false,
            'detected_schema_types' => [],
            'schema_missing_fields' => [],
            'has_embedded_google_map' => false,
            'has_tel_link' => false,
            'phone_visible_on_page' => false,
            'city_in_title' => false,
            'city_in_h1' => false,
            'address_visible_on_page' => false,
            'page_title' => null,
            'h1_text' => null,
            'error' => null,
        ];

        if ($skipHttp || trim($url) === '') {
            return $default;
        }

        try {
            $normalizedUrl = str_contains($url, '://') ? $url : "https://{$url}";
            if (!app()->runningUnitTests()) {
                UrlSecurityValidator::validate($normalizedUrl);
            }

            $res = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; WebSeoAiLocalBot/2.0)',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
            ])->timeout(8)->get($normalizedUrl);

            if (!$res->successful()) {
                $default['http_status'] = $res->status();
                $default['error'] = "HTTP {$res->status()}";
                return $default;
            }

            $html = $res->body();
            return $this->parseLocalHtmlSignals($html, $res->status(), $expectedPhone, $expectedCity, $expectedAddress);
        } catch (Throwable $e) {
            $default['error'] = $e->getMessage();
            return $default;
        }
    }

    public function parseLocalHtmlSignals(
        string $html,
        int $httpStatus = 200,
        ?string $expectedPhone = null,
        ?string $expectedCity = null,
        ?string $expectedAddress = null
    ): array {
        $lowerHtml = strtolower($html);
        $plainText = strtolower(trim(preg_replace('/\s+/', ' ', strip_tags($html)) ?? ''));

        // Extract Title, Meta Description & H1
        $title = null;
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)) {
            $title = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5));
        }
        $metaDescription = null;
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $mm)
            || preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $html, $mm)) {
            $metaDescription = trim(html_entity_decode($mm[1], ENT_QUOTES | ENT_HTML5));
        }
        $h1 = null;
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $hm)) {
            $h1 = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES | ENT_HTML5));
        }

        // Extract JSON-LD Schema blocks
        $detectedTypes = [];
        $hasLocalBusiness = false;
        $localSchemaObj = null;

        if (preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            foreach ($matches[1] as $rawJson) {
                $decoded = json_decode(trim($rawJson), true);
                if (!is_array($decoded)) {
                    continue;
                }
                $nodes = isset($decoded['@graph']) && is_array($decoded['@graph'])
                    ? $decoded['@graph']
                    : (array_is_list($decoded) ? $decoded : [$decoded]);

                foreach ($nodes as $node) {
                    if (!is_array($node) || empty($node['@type'])) {
                        continue;
                    }
                    $types = is_array($node['@type']) ? $node['@type'] : [$node['@type']];
                    foreach ($types as $t) {
                        $tStr = trim((string) $t);
                        if ($tStr !== '') {
                            $detectedTypes[] = $tStr;
                        }
                        if (preg_match('/(LocalBusiness|MedicalBusiness|Dentist|Physician|Restaurant|Store|HomeAndConstructionBusiness|Plumber|Electrician|LegalService|AutoRepair|ProfessionalService|HealthAndBeautyBusiness|RealEstateAgent|Hospital|FinancialService|LodgingBusiness)/i', $tStr)) {
                            $hasLocalBusiness = true;
                            $localSchemaObj = $node;
                        }
                    }
                }
            }
        }

        $missingSchemaFields = [];
        if (!$hasLocalBusiness) {
            $missingSchemaFields = ['LocalBusiness @type', 'address', 'telephone', 'geo', 'openingHoursSpecification', 'areaServed'];
        } elseif (is_array($localSchemaObj)) {
            foreach (['name', 'address', 'telephone', 'url', 'geo', 'openingHoursSpecification', 'areaServed'] as $reqField) {
                if (empty($localSchemaObj[$reqField])) {
                    $missingSchemaFields[] = $reqField;
                }
            }
        }

        $hasMap = str_contains($lowerHtml, 'google.com/maps/embed')
            || str_contains($lowerHtml, 'maps.google.com')
            || str_contains($lowerHtml, 'goo.gl/maps');

        $hasTelLink = str_contains($lowerHtml, 'href="tel:') || str_contains($lowerHtml, "href='tel:");

        $phoneVisible = false;
        if ($expectedPhone) {
            $digits = preg_replace('/\D+/', '', $expectedPhone);
            $last7 = strlen($digits) >= 7 ? substr($digits, -7) : $digits;
            $htmlDigits = preg_replace('/\D+/', '', $plainText);
            $phoneVisible = $last7 !== '' && str_contains($htmlDigits, $last7);
        } else {
            $phoneVisible = $hasTelLink;
        }

        $cityLower = $expectedCity ? strtolower(trim($expectedCity)) : '';
        $cityInTitle = $cityLower !== '' && $title !== null && str_contains(strtolower($title), $cityLower);
        $cityInH1 = $cityLower !== '' && $h1 !== null && str_contains(strtolower($h1), $cityLower);

        $addressVisible = false;
        if ($expectedAddress) {
            $addrTokens = array_values(array_filter(
                preg_split('/[^a-z0-9]+/i', strtolower($expectedAddress), -1, PREG_SPLIT_NO_EMPTY) ?: [],
                fn ($t) => strlen($t) >= 4
            ));
            if (!empty($addrTokens)) {
                $matched = 0;
                foreach (array_slice($addrTokens, 0, 4) as $tok) {
                    if (str_contains($plainText, $tok)) {
                        $matched++;
                    }
                }
                $addressVisible = $matched >= min(2, count($addrTokens));
            }
        } elseif ($cityLower !== '') {
            $addressVisible = str_contains($plainText, $cityLower);
        }

        return [
            'fetched' => true,
            'http_status' => $httpStatus,
            'has_local_business_schema' => $hasLocalBusiness,
            'detected_schema_types' => array_values(array_unique($detectedTypes)),
            'schema_missing_fields' => $missingSchemaFields,
            'has_embedded_google_map' => $hasMap,
            'has_tel_link' => $hasTelLink,
            'phone_visible_on_page' => $phoneVisible,
            'city_in_title' => $cityInTitle,
            'city_in_h1' => $cityInH1,
            'address_visible_on_page' => $addressVisible,
            'page_title' => $title,
            'meta_description' => $metaDescription,
            'h1_text' => $h1,
            'error' => null,
        ];
    }

    /**
     * Check whether a place entry belongs to the target website/business.
     */
    public function matchesTargetBusiness(array $place, Website $website, ?string $businessName = null): bool
    {
        $targetDom = preg_replace('/^www\./i', '', strtolower(trim((string) $website->domain)));
        $placeDom = preg_replace('/^www\./i', '', strtolower(trim((string) ($place['domain'] ?? ''))));

        if ($targetDom !== '' && $placeDom !== '' && ($placeDom === $targetDom || str_ends_with($placeDom, '.' . $targetDom))) {
            return true;
        }

        $placeTitle = strtolower(trim((string) ($place['title'] ?? '')));
        $names = array_filter([
            strtolower(trim((string) ($businessName ?? ''))),
            strtolower(trim((string) $website->name)),
        ], fn ($n) => mb_strlen($n) >= 4);

        foreach ($names as $n) {
            if ($placeTitle !== '' && (str_contains($placeTitle, $n) || str_contains($n, $placeTitle))) {
                return true;
            }
        }

        return false;
    }
}
