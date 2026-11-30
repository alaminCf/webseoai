<?php

namespace App\Domain\LocalSeo\Services;

use App\Domain\AI\AiManager;
use App\Domain\AI\SecurityPromptWrapper;
use App\Domain\Competitors\Support\CountryCatalog;
use App\Domain\ContentStudio\ContentStrategist;
use App\Models\ContentBrief;
use App\Models\CrawledPage;
use App\Models\LocalBusinessProfile;
use App\Models\LocalCitation;
use App\Models\LocalGeogridScan;
use App\Models\LocalLandingPage;
use App\Models\LocalReview;
use App\Models\Website;
use Illuminate\Support\Str;

/**
 * Local SEO Growth Engine:
 * 1. Local Map Pack Geo-Grid Heatmap Scanner
 * 2. NAP Consistency & Citations Directory Manager
 * 3. Customer Reviews Intelligence & AI Reply Studio
 * 4. Hyper-Local Service × Area Landing Page Planner & Content Studio Bridge
 */
class LocalGrowthEngineService
{
    public function __construct(
        private LocalPlacesProviderService $placesProvider,
        private LocalBusinessAuditService $auditService
    ) {
    }

    /* ========================================================================
     * 1. LOCAL MAP PACK GEO-GRID HEATMAP SCANNER
     * ======================================================================== */

    public function runGeoGridScan(
        Website $website,
        string $keyword,
        array $areas = [],
        ?string $country = null,
        ?string $language = null,
        ?int $userId = null,
        bool $skipExternalHttp = false
    ): LocalGeogridScan {
        $profile = $this->auditService->getOrCreateProfile($website);
        $country = strtoupper(trim((string) ($country ?: ($profile->country ?: ($website->target_country ?: 'US')))));
        $language = strtolower(trim((string) ($language ?: ($website->preferred_language ?: 'en'))));
        $centerCity = $profile->city ?: CountryCatalog::majorCity($country);

        $cleanAreas = array_values(array_unique(array_filter(array_map('trim', $areas))));
        if (empty($cleanAreas)) {
            $cleanAreas = is_array($profile->service_areas) && !empty($profile->service_areas)
                ? array_values(array_unique(array_filter(array_map('trim', $profile->service_areas))))
                : $this->defaultNeighborhoodsForCountry($country, $centerCity);
        }
        // Cap at 9 grid neighborhoods per scan to keep credit usage & latency crisp
        $cleanAreas = array_slice($cleanAreas, 0, 9);

        $gridPoints = [];
        $rankedPositions = [];
        $top3Count = 0;

        foreach ($cleanAreas as $area) {
            $locationLabel = ($centerCity && !str_contains(strtolower($area), strtolower($centerCity)))
                ? "{$area}, {$centerCity}, " . CountryCatalog::name($country)
                : "{$area}, " . CountryCatalog::name($country);

            $query = trim("{$keyword} {$area}");
            $mapRank = null;
            $topCompetitors = [];
            $status = 'not_ranked';
            $error = null;

            if (!$skipExternalHttp) {
                $res = $this->placesProvider->searchPlaces(
                    $website,
                    $query,
                    $country,
                    $language,
                    $locationLabel,
                    $userId,
                    false
                );

                if ($res['available'] ?? false) {
                    foreach ($res['places'] ?? [] as $pl) {
                        if ($mapRank === null && $this->placesProvider->matchesTargetBusiness($pl, $website, $profile->business_name)) {
                            $mapRank = (int) ($pl['position'] ?? 1);
                        }
                        if (count($topCompetitors) < 3) {
                            $topCompetitors[] = [
                                'position' => (int) ($pl['position'] ?? 0),
                                'title' => (string) ($pl['title'] ?? ''),
                                'rating' => $pl['rating'],
                                'reviews' => $pl['rating_count'],
                                'is_target' => $this->placesProvider->matchesTargetBusiness($pl, $website, $profile->business_name),
                            ];
                        }
                    }
                    if ($mapRank !== null) {
                        $rankedPositions[] = $mapRank;
                        if ($mapRank <= 3) {
                            $top3Count++;
                            $status = 'top3';
                        } elseif ($mapRank <= 7) {
                            $status = 'mid';
                        } else {
                            $status = 'low';
                        }
                    }
                } else {
                    $status = 'unavailable';
                    $error = $res['error'] ?? 'Live Google Places unavailable';
                }
            } else {
                $status = 'unavailable';
            }

            $gridPoints[] = [
                'area' => $area,
                'query' => $query,
                'location' => $locationLabel,
                'map_rank' => $mapRank,
                'in_local_pack' => $mapRank !== null && $mapRank <= 3,
                'status' => $status,
                'top_competitors' => $topCompetitors,
                'error' => $error,
            ];
        }

        $total = count($gridPoints);
        $solv = $total > 0 ? round(($top3Count / $total) * 100, 1) : 0.0;
        $avgRank = !empty($rankedPositions) ? round(array_sum($rankedPositions) / count($rankedPositions), 1) : null;

        return LocalGeogridScan::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'keyword' => mb_substr(trim($keyword), 0, 250),
            'country' => $country,
            'language' => $language,
            'center_city' => $centerCity ? mb_substr($centerCity, 0, 115) : null,
            'grid_points' => $gridPoints,
            'solv_pct' => $solv,
            'avg_map_rank' => $avgRank,
            'top3_count' => $top3Count,
            'total_points' => $total,
            'data_source' => $skipExternalHttp ? 'offline' : 'serper_places',
            'scanned_at' => now(),
        ]);
    }

    /* ========================================================================
     * 2. NAP CONSISTENCY & LOCAL CITATIONS DIRECTORY MANAGER
     * ======================================================================== */

    public function ensureDefaultCitations(Website $website): array
    {
        $profile = $this->auditService->getOrCreateProfile($website);
        $country = strtoupper($profile->country ?: ($website->target_country ?: 'US'));

        $defaults = [
            ['name' => 'Google Business Profile', 'url' => 'https://business.google.com', 'tier' => 'tier1'],
            ['name' => 'Bing Places for Business', 'url' => 'https://www.bingplaces.com', 'tier' => 'tier1'],
            ['name' => 'Apple Business Connect', 'url' => 'https://businessconnect.apple.com', 'tier' => 'tier1'],
            ['name' => 'Facebook Business Page', 'url' => 'https://www.facebook.com/pages/create', 'tier' => 'tier1'],
            ['name' => 'LinkedIn Company Page', 'url' => 'https://www.linkedin.com/company/setup/new/', 'tier' => 'tier1'],
            ['name' => 'Yelp Business', 'url' => 'https://biz.yelp.com', 'tier' => 'tier1'],
            ['name' => 'Trustpilot', 'url' => 'https://business.trustpilot.com', 'tier' => 'tier2'],
            ['name' => 'Foursquare / Swarm', 'url' => 'https://foursquare.com', 'tier' => 'tier2'],
            ['name' => 'Hotfrog', 'url' => 'https://www.hotfrog.com', 'tier' => 'tier2'],
            ['name' => 'YellowPages', 'url' => 'https://www.yellowpages.com', 'tier' => 'tier2'],
        ];

        if ($country === 'BD') {
            $defaults[] = ['name' => 'Bangladesh Yellow Pages (bdyellowpages.net)', 'url' => 'https://www.bdyellowpages.net', 'tier' => 'local'];
            $defaults[] = ['name' => 'Bangladesh Trade Info (bdtradeinfo.com)', 'url' => 'https://www.bdtradeinfo.com', 'tier' => 'local'];
            $defaults[] = ['name' => 'Bikroy Business Directory', 'url' => 'https://bikroy.com', 'tier' => 'local'];
        } elseif ($country === 'GB') {
            $defaults[] = ['name' => 'Yell.com', 'url' => 'https://www.yell.com', 'tier' => 'local'];
            $defaults[] = ['name' => 'Thomson Local', 'url' => 'https://www.thomsonlocal.com', 'tier' => 'local'];
        } elseif ($country === 'SG') {
            $defaults[] = ['name' => 'SG Yellow Pages', 'url' => 'https://www.yellowpages.com.sg', 'tier' => 'local'];
            $defaults[] = ['name' => 'Streetdirectory Singapore', 'url' => 'https://www.streetdirectory.com', 'tier' => 'local'];
        } elseif ($country === 'AU') {
            $defaults[] = ['name' => 'TrueLocal Australia', 'url' => 'https://www.truelocal.com.au', 'tier' => 'local'];
            $defaults[] = ['name' => 'Yellow Pages Australia', 'url' => 'https://www.yellowpages.com.au', 'tier' => 'local'];
        }

        foreach ($defaults as $d) {
            LocalCitation::firstOrCreate(
                [
                    'website_id' => $website->id,
                    'directory_name' => $d['name'],
                ],
                [
                    'organization_id' => $website->organization_id,
                    'directory_url' => $d['url'],
                    'directory_tier' => $d['tier'],
                    'country' => $country,
                    'status' => ($d['name'] === 'Google Business Profile' && $profile->gbp_verified) ? 'listed' : 'missing',
                    'listing_url' => ($d['name'] === 'Google Business Profile') ? $profile->gbp_maps_url : null,
                    'found_name' => ($d['name'] === 'Google Business Profile' && $profile->gbp_verified) ? $profile->business_name : null,
                    'found_address' => ($d['name'] === 'Google Business Profile' && $profile->gbp_verified) ? $profile->street_address : null,
                    'found_phone' => ($d['name'] === 'Google Business Profile' && $profile->gbp_verified) ? $profile->phone : null,
                    'nap_match_score' => ($d['name'] === 'Google Business Profile' && $profile->gbp_verified) ? 100 : null,
                ]
            );
        }

        return $this->getCitationsSummary($website);
    }

    public function getCitationsSummary(Website $website): array
    {
        $items = LocalCitation::where('website_id', $website->id)
            ->orderByRaw("CASE directory_tier WHEN 'tier1' THEN 1 WHEN 'local' THEN 2 WHEN 'industry' THEN 3 ELSE 4 END")
            ->orderBy('directory_name')
            ->get();

        $listed = $items->where('status', 'listed')->count();
        $mismatch = $items->where('status', 'mismatch')->count();
        $missing = $items->where('status', 'missing')->count();
        $pending = $items->where('status', 'pending')->count();
        $scored = $items->whereNotNull('nap_match_score');
        $napConsistencyPct = $scored->isNotEmpty()
            ? round((float) $scored->avg('nap_match_score'), 1)
            : ($listed > 0 ? 100.0 : null);

        return [
            'summary' => [
                'total' => $items->count(),
                'listed' => $listed,
                'mismatch' => $mismatch,
                'missing' => $missing,
                'pending' => $pending,
                'nap_consistency_pct' => $napConsistencyPct,
            ],
            'items' => $items,
        ];
    }

    public function saveCitation(Website $website, array $data, ?LocalCitation $citation = null): LocalCitation
    {
        $profile = $this->auditService->getOrCreateProfile($website);

        $foundName = isset($data['found_name']) ? trim((string) $data['found_name']) : ($citation?->found_name ?? null);
        $foundAddr = isset($data['found_address']) ? trim((string) $data['found_address']) : ($citation?->found_address ?? null);
        $foundPhone = isset($data['found_phone']) ? trim((string) $data['found_phone']) : ($citation?->found_phone ?? null);

        $napEval = $this->evaluateNapMatch($profile, $foundName, $foundAddr, $foundPhone);
        $status = (string) ($data['status'] ?? ($citation?->status ?? 'missing'));
        if ($status === 'listed' && !empty($napEval['mismatch_fields'])) {
            $status = 'mismatch';
        }

        $attrs = [
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'directory_name' => trim((string) ($data['directory_name'] ?? $citation?->directory_name)),
            'directory_url' => $data['directory_url'] ?? $citation?->directory_url,
            'directory_tier' => $data['directory_tier'] ?? ($citation?->directory_tier ?? 'tier2'),
            'country' => strtoupper((string) ($data['country'] ?? ($profile->country ?: 'US'))),
            'status' => $status,
            'listing_url' => $data['listing_url'] ?? $citation?->listing_url,
            'found_name' => $foundName ?: null,
            'found_address' => $foundAddr ?: null,
            'found_phone' => $foundPhone ?: null,
            'nap_match_score' => $napEval['score'],
            'mismatch_fields' => $napEval['mismatch_fields'],
            'notes' => $data['notes'] ?? $citation?->notes,
            'last_checked_at' => now(),
        ];

        if ($citation) {
            $citation->update($attrs);
            return $citation->fresh();
        }

        return LocalCitation::updateOrCreate(
            ['website_id' => $website->id, 'directory_name' => $attrs['directory_name']],
            $attrs
        );
    }

    private function evaluateNapMatch(LocalBusinessProfile $profile, ?string $foundName, ?string $foundAddr, ?string $foundPhone): array
    {
        $checked = 0;
        $matched = 0;
        $mismatches = [];

        if ($foundName !== null && $foundName !== '' && !empty($profile->business_name)) {
            $checked++;
            if (strtolower(preg_replace('/\s+/', ' ', $foundName)) === strtolower(preg_replace('/\s+/', ' ', $profile->business_name))) {
                $matched++;
            } else {
                $mismatches[] = 'name';
            }
        }

        if ($foundAddr !== null && $foundAddr !== '' && !empty($profile->street_address)) {
            $checked++;
            $a1 = preg_replace('/[^a-z0-9]/', '', strtolower($foundAddr));
            $a2 = preg_replace('/[^a-z0-9]/', '', strtolower($profile->street_address));
            if ($a1 !== '' && $a2 !== '' && (str_contains($a1, $a2) || str_contains($a2, $a1))) {
                $matched++;
            } else {
                $mismatches[] = 'address';
            }
        }

        if ($foundPhone !== null && $foundPhone !== '' && !empty($profile->phone)) {
            $checked++;
            $p1 = preg_replace('/\D+/', '', $foundPhone);
            $p2 = preg_replace('/\D+/', '', $profile->phone);
            $tail1 = strlen($p1) >= 7 ? substr($p1, -7) : $p1;
            $tail2 = strlen($p2) >= 7 ? substr($p2, -7) : $p2;
            if ($tail1 !== '' && $tail1 === $tail2) {
                $matched++;
            } else {
                $mismatches[] = 'phone';
            }
        }

        return [
            'score' => $checked > 0 ? (int) round(($matched / $checked) * 100) : null,
            'mismatch_fields' => $mismatches,
        ];
    }

    /* ========================================================================
     * 3. CUSTOMER REVIEWS INTELLIGENCE & AI REPLY STUDIO
     * ======================================================================== */

    public function createReview(Website $website, array $data): LocalReview
    {
        $rating = max(1, min(5, (int) ($data['rating'] ?? 5)));
        $text = trim((string) ($data['review_text'] ?? ''));
        $sentiment = $rating >= 4 ? 'positive' : ($rating === 3 ? 'neutral' : 'negative');

        return LocalReview::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'source' => (string) ($data['source'] ?? 'google'),
            'reviewer_name' => mb_substr(trim((string) ($data['reviewer_name'] ?? 'Customer')), 0, 175),
            'rating' => $rating,
            'review_text' => $text !== '' ? $text : null,
            'review_date' => $data['review_date'] ?? now()->toDateString(),
            'sentiment' => $sentiment,
            'topics' => $this->extractReviewTopics($text),
            'reply_status' => 'pending',
        ]);
    }

    public function generateAiReviewReply(Website $website, LocalReview $review, ?int $userId = null): LocalReview
    {
        $profile = $this->auditService->getOrCreateProfile($website);
        $ai = new AiManager(null, $website->organization, $website, $userId);

        $city = $profile->city ?: CountryCatalog::name($profile->country ?: 'US');
        $service = $profile->primary_category ?: ($profile->services_offered[0] ?? 'service');

        $systemPrompt = <<<SYS
You are a Local Reputation & Customer Experience Manager writing a genuine, warm, professional business owner reply to a customer review.
Rules:
- Keep reply concise (2–4 sentences), human, and appreciative.
- Naturally weave in the business name, primary service, and city once (NEVER keyword-stuff).
- If rating <= 3, apologize sincerely, show accountability, and invite offline resolution via phone/email without being defensive.
SYS;

        $userPrompt = "Business: {$profile->business_name}\n"
            . "City: {$city}\n"
            . "Primary Service: {$service}\n"
            . "Phone: " . ($profile->phone ?: 'our support team') . "\n"
            . "Rating: {$review->rating}/5\n"
            . SecurityPromptWrapper::wrapUntrusted("Reviewer: {$review->reviewer_name}\nReview: " . ($review->review_text ?: '(No text, rating only)'), 'customer_review');

        $reply = trim($ai->generateText($systemPrompt, $userPrompt, 'local_review_reply'));
        if ($reply === '' || str_contains(strtolower($reply), 'deterministic')) {
            if ($review->rating >= 4) {
                $reply = "Thank you so much, {$review->reviewer_name}, for your {$review->rating}-star review! Our entire team at {$profile->business_name} is thrilled to support clients with reliable {$service} in {$city}. We truly appreciate your trust and look forward to helping you again anytime.";
            } else {
                $reply = "Thank you for sharing your feedback, {$review->reviewer_name}. We sincerely apologize that your experience with {$profile->business_name} did not meet expectations. Please reach out directly at " . ($profile->phone ?: ($profile->email ?: 'our support line')) . " so our {$city} management team can make this right promptly.";
            }
        }

        $review->update([
            'ai_suggested_reply' => $reply,
            'reply_status' => 'drafted',
        ]);

        return $review->fresh();
    }

    /* ========================================================================
     * 4. HYPER-LOCAL SERVICE × AREA LANDING PAGE PLANNER & CONTENT STUDIO
     * ======================================================================== */

    public function generateLocalLandingPages(Website $website, array $services = [], array $areas = []): array
    {
        $profile = $this->auditService->getOrCreateProfile($website);

        $cleanServices = array_values(array_unique(array_filter(array_map('trim', $services))));
        if (empty($cleanServices)) {
            $cleanServices = is_array($profile->services_offered) && !empty($profile->services_offered)
                ? array_slice($profile->services_offered, 0, 5)
                : array_filter([$profile->primary_category ?: $website->name]);
        }

        $cleanAreas = array_values(array_unique(array_filter(array_map('trim', $areas))));
        if (empty($cleanAreas)) {
            $cleanAreas = is_array($profile->service_areas) && !empty($profile->service_areas)
                ? array_slice($profile->service_areas, 0, 8)
                : $this->defaultNeighborhoodsForCountry($profile->country ?: 'US', $profile->city);
        }

        $crawledPages = CrawledPage::where('website_id', $website->id)
            ->limit(200)
            ->get(['url', 'page_title']);

        $createdOrUpdated = [];
        foreach (array_slice($cleanServices, 0, 5) as $sIdx => $srv) {
            foreach (array_slice($cleanAreas, 0, 8) as $aIdx => $area) {
                $targetKw = trim("{$srv} in {$area}");
                $slug = '/' . Str::slug("{$srv}-{$area}");
                $title = mb_substr(ucwords($srv) . " in {$area} | {$profile->business_name}", 0, 250);

                // Check existing crawled inventory for coverage
                $matchUrl = null;
                $coverage = 'missing';
                $srvLower = strtolower($srv);
                $srvSlug = Str::slug($srv);
                $areaLower = strtolower($area);
                $areaSlug = Str::slug($area);

                foreach ($crawledPages as $cp) {
                    $uLower = strtolower((string) $cp->url);
                    $tLower = strtolower((string) ($cp->page_title ?? ''));
                    $hasArea = str_contains($uLower, $areaLower) || ($areaSlug !== '' && str_contains($uLower, $areaSlug)) || str_contains($tLower, $areaLower);
                    if ($hasArea) {
                        $matchUrl = $cp->url;
                        $hasService = str_contains($uLower, $srvLower) || ($srvSlug !== '' && str_contains($uLower, $srvSlug)) || str_contains($tLower, $srvLower);
                        $coverage = $hasService ? 'covered' : 'weak';
                        break;
                    }
                }

                $priority = ($sIdx === 0 && $aIdx < 3 && $coverage === 'missing') ? 'P1' : ($coverage === 'missing' ? 'P2' : 'P3');

                $page = LocalLandingPage::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'suggested_slug' => $slug,
                    ],
                    [
                        'organization_id' => $website->organization_id,
                        'service_name' => mb_substr($srv, 0, 175),
                        'target_area' => mb_substr($area, 0, 175),
                        'target_keyword' => mb_substr($targetKw, 0, 250),
                        'suggested_title' => $title,
                        'existing_page_url' => $matchUrl,
                        'coverage_status' => $coverage,
                        'priority' => $priority,
                        'local_angle_notes' => "Include {$area}-specific response times, local landmarks/coverage boundaries, nearby client reviews, embedded Google Map, FAQPage + {$profile->schema_type} JSON-LD.",
                    ]
                );
                $createdOrUpdated[] = $page;
            }
        }

        return [
            'total_planned' => count($createdOrUpdated),
            'missing_count' => collect($createdOrUpdated)->where('coverage_status', 'missing')->count(),
            'covered_count' => collect($createdOrUpdated)->where('coverage_status', 'covered')->count(),
            'items' => LocalLandingPage::where('website_id', $website->id)
                ->orderByRaw("CASE coverage_status WHEN 'missing' THEN 1 WHEN 'weak' THEN 2 ELSE 3 END")
                ->orderBy('priority')
                ->get(),
        ];
    }

    public function sendLandingPageToContentStudio(Website $website, LocalLandingPage $page, ?int $userId = null): ContentBrief
    {
        $strategist = new ContentStrategist($website);
        $brief = $strategist->generateBrief(
            $page->target_keyword,
            'transactional',
            1500,
            $userId
        );

        $brief->update([
            'suggested_title' => $page->suggested_title,
            'secondary_keywords' => array_values(array_unique(array_merge(
                [
                    "{$page->service_name} near {$page->target_area}",
                    "best {$page->service_name} {$page->target_area}",
                    "{$page->service_name} cost in {$page->target_area}",
                ],
                is_array($brief->secondary_keywords) ? $brief->secondary_keywords : []
            ))),
        ]);

        $page->update(['saved_brief_id' => $brief->id]);
        return $brief->fresh();
    }

    private function extractReviewTopics(string $text): array
    {
        $lower = strtolower($text);
        $topics = [];
        $map = [
            'pricing' => ['price', 'cost', 'affordable', 'expensive', 'fee', 'charge'],
            'punctuality' => ['on time', 'fast', 'quick', 'late', 'delay', 'prompt'],
            'professionalism' => ['professional', 'polite', 'friendly', 'rude', 'caring', 'respectful'],
            'quality' => ['quality', 'excellent', 'great', 'poor', 'bad', 'best', 'trusted'],
            'communication' => ['responsive', 'communication', 'support', 'helpful', 'call'],
        ];
        foreach ($map as $topic => $terms) {
            foreach ($terms as $t) {
                if (str_contains($lower, $t)) {
                    $topics[] = $topic;
                    break;
                }
            }
        }
        return $topics;
    }

    private function defaultNeighborhoodsForCountry(string $country, ?string $city): array
    {
        $cityLower = strtolower(trim((string) $city));
        if ($country === 'BD' || $cityLower === 'dhaka') {
            return ['Gulshan', 'Banani', 'Dhanmondi', 'Uttara', 'Mirpur', 'Bashundhara'];
        }
        if ($country === 'SG') {
            return ['Orchard', 'Tampines', 'Jurong East', 'Woodlands', 'Bedok', 'Bukit Timah'];
        }
        if ($country === 'GB') {
            return ['Central London', 'Westminster', 'Camden', 'Kensington', 'Canary Wharf', 'Greenwich'];
        }
        return array_filter([$city ?: 'Downtown', 'Northside', 'Southside', 'Eastside', 'Westside']);
    }
}
