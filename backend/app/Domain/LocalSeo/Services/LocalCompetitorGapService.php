<?php

namespace App\Domain\LocalSeo\Services;

use App\Domain\Competitors\Support\CountryCatalog;
use App\Domain\ContentStudio\ContentStrategist;
use App\Models\AiRecommendation;
use App\Models\CompetitorDomain;
use App\Models\ContentBrief;
use App\Models\LocalBusinessProfile;
use App\Models\LocalCitation;
use App\Models\LocalCompetitor;
use App\Models\LocalLandingPage;
use App\Models\LocalSeoGap;
use App\Models\Website;

/**
 * Advanced Competitor Local SEO Analysis & Automated Fix Action Plan Engine.
 *
 * Benchmarks the target website against top Google Maps / Local Pack competitors across
 * 8 Local SEO ranking pillars, computes exact evidence-backed gaps with step-by-step fix playbooks,
 * and pushes ready-to-execute recommendations directly into the SEO Action Plan.
 */
class LocalCompetitorGapService
{
    public function __construct(
        private LocalPlacesProviderService $placesProvider,
        private LocalBusinessAuditService $auditService
    ) {
    }

    /**
     * Run a full Competitor Local SEO Benchmark + Gap Analysis and optionally auto-push to SEO Action Plan.
     */
    public function runCompetitorLocalAnalysis(
        Website $website,
        array $options = [],
        ?int $userId = null
    ): array {
        $profile = $this->auditService->getOrCreateProfile($website);
        $skipHttp = (bool) ($options['skip_external_http'] ?? false);

        $country = strtoupper(trim((string) ($options['country'] ?? $profile->country ?: ($website->target_country ?: 'US'))));
        $language = strtolower(trim((string) ($options['language'] ?? ($website->preferred_language ?: 'en'))));
        $city = trim((string) ($options['city'] ?? $profile->city ?: CountryCatalog::majorCity($country)));
        $primaryKeyword = trim((string) ($options['keyword'] ?? ($profile->primary_category ?: ($profile->services_offered[0] ?? $website->name))));
        $autoPushActionPlan = (bool) ($options['auto_push_action_plan'] ?? false);

        // 1. Refresh target site's own 15-point audit & live HTML signals
        $profile = $this->auditService->runAudit($website, $profile, $skipHttp);
        $targetSignals = is_array($profile->live_schema_audit) ? $profile->live_schema_audit : [];

        // 2. Discover & benchmark live Google Maps / Local Pack competitors
        $targetMapPosition = null;
        $placesDiscovered = [];
        $placesError = null;

        if (!$skipHttp) {
            $searchQuery = $city !== '' && !str_contains(strtolower($primaryKeyword), strtolower($city))
                ? "{$primaryKeyword} in {$city}"
                : $primaryKeyword;

            $placesRes = $this->placesProvider->searchPlaces(
                $website,
                $searchQuery,
                $country,
                $language,
                $city !== '' ? "{$city}, " . CountryCatalog::name($country) : CountryCatalog::name($country),
                $userId,
                (bool) ($options['force_refresh'] ?? false)
            );

            if ($placesRes['available'] ?? false) {
                $placesDiscovered = $placesRes['places'] ?? [];
            } else {
                $placesError = $placesRes['error'] ?? null;
            }
        }

        // Persist/update discovered Local Pack competitors + detect target's own position
        $competitorModels = [];
        foreach ($placesDiscovered as $pl) {
            $title = trim((string) ($pl['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            if ($this->placesProvider->matchesTargetBusiness($pl, $website, $profile->business_name)) {
                if ($targetMapPosition === null) {
                    $targetMapPosition = (int) ($pl['position'] ?? 1);
                }
                // Enrich target profile's verified GBP rating/reviews if found live
                $profileUpdates = [];
                if ($pl['rating'] !== null) {
                    $profileUpdates['gbp_rating'] = $pl['rating'];
                }
                if ($pl['rating_count'] !== null) {
                    $profileUpdates['gbp_review_count'] = $pl['rating_count'];
                }
                if (!empty($pl['cid']) && empty($profile->gbp_place_id)) {
                    $profileUpdates['gbp_place_id'] = $pl['cid'];
                    $profileUpdates['gbp_maps_url'] = $pl['maps_url'] ?? null;
                    $profileUpdates['gbp_verified'] = true;
                }
                if (!empty($profileUpdates)) {
                    $profile->update($profileUpdates);
                    $profile->refresh();
                }
                continue;
            }

            if (count($competitorModels) >= 8) {
                continue;
            }

            // Inspect top 3 competitors' live websites for LocalBusiness schema, map embed & NAP
            $compSignals = ['fetched' => false];
            if (!$skipHttp && count($competitorModels) < 3 && !empty($pl['website'])) {
                $compSignals = $this->placesProvider->inspectLocalOnPageSignals(
                    (string) $pl['website'],
                    $pl['phone'] ?? null,
                    $city,
                    $pl['address'] ?? null,
                    false
                );
            }

            $strengths = [];
            $weaknesses = [];
            if (($pl['position'] ?? 99) <= 3) {
                $strengths[] = "Ranks #" . $pl['position'] . " in Google Maps 3-Pack";
            }
            if (($pl['rating_count'] ?? 0) >= 30) {
                $strengths[] = "Strong review volume (" . $pl['rating_count'] . " reviews)";
            } elseif (($pl['rating_count'] ?? 0) < 10) {
                $weaknesses[] = "Low review count (" . ($pl['rating_count'] ?? 0) . " reviews)";
            }
            if (($pl['rating'] ?? 0) >= 4.6) {
                $strengths[] = "High star rating (" . $pl['rating'] . "★)";
            }
            if (!empty($compSignals['has_local_business_schema'])) {
                $strengths[] = "Has LocalBusiness JSON-LD schema";
            } elseif (!empty($compSignals['fetched'])) {
                $weaknesses[] = "Missing LocalBusiness JSON-LD schema";
            }
            if (!empty($compSignals['has_embedded_google_map'])) {
                $strengths[] = "Embeds Google Map on website";
            }

            $compModel = LocalCompetitor::updateOrCreate(
                [
                    'website_id' => $website->id,
                    'business_name' => mb_substr($title, 0, 250),
                ],
                [
                    'organization_id' => $website->organization_id,
                    'domain' => $pl['domain'] ? mb_substr((string) $pl['domain'], 0, 250) : null,
                    'website_url' => $pl['website'] ?? null,
                    'primary_category' => $pl['category'] ? mb_substr((string) $pl['category'], 0, 175) : null,
                    'address' => $pl['address'] ? mb_substr((string) $pl['address'], 0, 250) : null,
                    'city' => $city !== '' ? mb_substr($city, 0, 115) : null,
                    'phone' => $pl['phone'] ? mb_substr((string) $pl['phone'], 0, 55) : null,
                    'gbp_place_id' => $pl['cid'] ?? null,
                    'gbp_maps_url' => $pl['maps_url'] ?? null,
                    'rating' => $pl['rating'],
                    'review_count' => $pl['rating_count'],
                    'local_pack_appearances' => (($pl['position'] ?? 99) <= 3) ? 1 : 0,
                    'avg_map_position' => isset($pl['position']) ? (float) $pl['position'] : null,
                    'has_local_schema' => !empty($compSignals['fetched']) ? (bool) $compSignals['has_local_business_schema'] : null,
                    'has_embedded_map' => !empty($compSignals['fetched']) ? (bool) $compSignals['has_embedded_google_map'] : null,
                    'has_nap_on_site' => !empty($compSignals['fetched']) ? (bool) ($compSignals['phone_visible_on_page'] || $compSignals['address_visible_on_page']) : null,
                    'strengths' => $strengths,
                    'weaknesses' => $weaknesses,
                    'data_source' => 'serper_places',
                    'last_analyzed_at' => now(),
                ]
            );
            $competitorModels[] = $compModel;
        }

        // Also sync any manually tracked CompetitorDomain rivals if local_competitors is still sparse
        if (count($competitorModels) < 3) {
            $existingRivals = CompetitorDomain::where('website_id', $website->id)
                ->where('is_active', true)
                ->limit(5)
                ->get();

            foreach ($existingRivals as $rival) {
                $already = LocalCompetitor::where('website_id', $website->id)
                    ->where('domain', $rival->domain)
                    ->first();
                if ($already) {
                    $competitorModels[] = $already;
                    continue;
                }
                $compModel = LocalCompetitor::create([
                    'organization_id' => $website->organization_id,
                    'website_id' => $website->id,
                    'business_name' => $rival->name ?: $rival->domain,
                    'domain' => $rival->domain,
                    'website_url' => "https://{$rival->domain}",
                    'city' => $city !== '' ? $city : null,
                    'data_source' => 'tracked_competitor',
                    'last_analyzed_at' => now(),
                ]);
                $competitorModels[] = $compModel;
            }
        }

        // Load all active local competitors for benchmarking
        $allCompetitors = LocalCompetitor::where('website_id', $website->id)
            ->orderByRaw('CASE WHEN avg_map_position IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('avg_map_position')
            ->orderByDesc('review_count')
            ->limit(10)
            ->get();

        // 3. Compute comprehensive, evidence-backed Local SEO Gaps & Ready-to-Execute Fix Plans
        $gaps = $this->detectAndPersistLocalGaps(
            $website,
            $profile,
            $allCompetitors,
            $targetSignals,
            $targetMapPosition,
            $primaryKeyword,
            $city
        );

        // 4. Optionally auto-push critical & high priority gaps directly into SEO Action Plan
        $pushedCount = 0;
        if ($autoPushActionPlan) {
            $pushRes = $this->pushAllGapsToActionPlan($website, ['critical', 'high'], $userId);
            $pushedCount = $pushRes['pushed_count'];
        }

        return [
            'keyword_analyzed' => $primaryKeyword,
            'city' => $city,
            'country' => $country,
            'target_map_position' => $targetMapPosition,
            'competitors_analyzed' => $allCompetitors->count(),
            'competitors' => $allCompetitors,
            'gaps_found' => count($gaps),
            'critical_gaps' => collect($gaps)->where('severity', 'critical')->count(),
            'high_gaps' => collect($gaps)->where('severity', 'high')->count(),
            'pushed_to_action_plan' => $pushedCount,
            'places_error' => $placesError,
            'gaps' => $gaps,
            'profile' => $profile->fresh(),
        ];
    }

    /**
     * Evaluate all 8 Local SEO pillars against top local competitors and persist concrete gap blueprints.
     *
     * @return LocalSeoGap[]
     */
    private function detectAndPersistLocalGaps(
        Website $website,
        LocalBusinessProfile $profile,
        $competitors,
        array $targetSignals,
        ?int $targetMapPosition,
        string $primaryKeyword,
        string $city
    ): array {
        $detected = [];
        $topCompetitor = $competitors->first();
        $cityLabel = $city !== '' ? $city : CountryCatalog::name($profile->country ?: 'US');

        // ---- GAP 1: Google Maps 3-Pack Visibility ----
        if ($topCompetitor && ($targetMapPosition === null || $targetMapPosition > 3)) {
            $top3Names = $competitors->take(3)->pluck('business_name')->implode(', ');
            $detected[] = $this->upsertGap($website, 'map_pack_top3_visibility', [
                'local_competitor_id' => $topCompetitor->id,
                'gap_category' => 'map_pack_visibility',
                'severity' => 'critical',
                'priority' => 'P1',
                'title' => "Not Ranking in Google Maps 3-Pack for \"{$primaryKeyword}\" in {$cityLabel}",
                'your_current_state' => $targetMapPosition !== null
                    ? "Currently ranking #{$targetMapPosition} on Google Maps (outside the high-CTR Top 3 Local Pack)."
                    : "Not found in the Top 10 Google Maps Local Pack results for \"{$primaryKeyword} in {$cityLabel}\".",
                'competitor_benchmark' => "Top 3 Local Pack owned by: {$top3Names}" . ($topCompetitor->review_count ? " (leader has {$topCompetitor->review_count} reviews, {$topCompetitor->rating}★)." : '.'),
                'evidence' => [
                    'keyword' => $primaryKeyword,
                    'city' => $cityLabel,
                    'target_map_position' => $targetMapPosition,
                    'top_competitors' => $competitors->take(3)->map(fn ($c) => [
                        'name' => $c->business_name,
                        'position' => $c->avg_map_position,
                        'rating' => $c->rating,
                        'reviews' => $c->review_count,
                        'category' => $c->primary_category,
                    ])->values()->toArray(),
                ],
                'how_to_solve' => "Align your Google Business Profile primary category with top Local Pack leaders, link GBP to a city-optimized landing page, build steady monthly Google reviews mentioning \"{$primaryKeyword}\" & \"{$cityLabel}\", and publish weekly GBP updates with geo-relevant photos.",
                'step_by_step_plan' => [
                    "Verify your GBP primary category matches the top Local Pack category (" . ($topCompetitor->primary_category ?: $primaryKeyword) . ").",
                    "Link your GBP Website URL directly to a dedicated {$cityLabel} landing page containing your exact NAP and primary service H1.",
                    "Publish 1 Google Business Profile Post weekly highlighting {$primaryKeyword} services in {$cityLabel} + 3 real geo-relevant photos.",
                    "Build 5–10 consistent Tier-1 & local {$cityLabel} directory citations with 100% identical NAP.",
                    "Track weekly progress using the Local Geo-Grid Heatmap across key {$cityLabel} neighborhoods.",
                ],
                'expected_impact' => 'Capturing a Top-3 Google Maps slot typically drives 40%+ of high-intent local calls & direction requests.',
                'effort' => 'medium',
            ]);
        }

        // ---- GAP 2: Google Reviews Deficit vs Top Local Competitor ----
        $maxCompReviews = (int) ($competitors->max('review_count') ?? 0);
        $avgCompReviews = $competitors->whereNotNull('review_count')->isNotEmpty()
            ? (int) round((float) $competitors->whereNotNull('review_count')->avg('review_count'))
            : 0;
        $yourReviews = (int) ($profile->gbp_review_count ?? 0);

        if ($maxCompReviews > 0 && $yourReviews < max(15, (int) round($avgCompReviews * 0.8))) {
            $deficit = max(5, $maxCompReviews - $yourReviews);
            $monthlyTarget = max(4, (int) ceil($deficit / 6));
            $reviewLeader = $competitors->sortByDesc('review_count')->first();

            $detected[] = $this->upsertGap($website, 'google_reviews_velocity_gap', [
                'local_competitor_id' => $reviewLeader?->id,
                'gap_category' => 'reviews',
                'severity' => $deficit >= 30 ? 'critical' : 'high',
                'priority' => $deficit >= 30 ? 'P1' : 'P2',
                'title' => "Google Review Count Deficit ({$yourReviews} vs {$maxCompReviews} Leader Reviews)",
                'your_current_state' => $profile->gbp_review_count !== null
                    ? "{$yourReviews} verified Google reviews" . ($profile->gbp_rating ? " ({$profile->gbp_rating}★ avg)" : '') . '.'
                    : "No verified Google review count synced yet (0 recorded).",
                'competitor_benchmark' => "Top local competitor ({$reviewLeader->business_name}) has {$maxCompReviews} reviews ({$reviewLeader->rating}★); local competitor average is {$avgCompReviews} reviews.",
                'evidence' => [
                    'your_reviews' => $yourReviews,
                    'your_rating' => $profile->gbp_rating,
                    'leader_name' => $reviewLeader?->business_name,
                    'leader_reviews' => $maxCompReviews,
                    'leader_rating' => $reviewLeader?->rating,
                    'competitor_avg_reviews' => $avgCompReviews,
                    'monthly_target' => $monthlyTarget,
                ],
                'how_to_solve' => "Close the {$deficit}-review gap with a repeatable post-service SMS/WhatsApp review request workflow aiming for {$monthlyTarget}+ genuine Google reviews per month, and reply to 100% of reviews within 24 hours.",
                'step_by_step_plan' => [
                    "Copy your direct Google Business Profile short review link (g.page/r/.../review).",
                    "Send a polite WhatsApp/SMS review link within 2 hours of every completed service asking customers to mention the specific service & neighborhood.",
                    "Target {$monthlyTarget} new authentic reviews per month for the next 6 months to overtake {$reviewLeader->business_name}.",
                    "Reply to every review within 24 hours using our Local Reviews AI Reply Studio (naturally referencing service & {$cityLabel}).",
                ],
                'expected_impact' => "Closing the review deficit boosts Local Pack prominence and directly raises call/click conversion rates.",
                'effort' => 'low',
            ]);
        }

        // ---- GAP 3: Star Rating Trust Gap ----
        $avgCompRating = $competitors->whereNotNull('rating')->isNotEmpty()
            ? round((float) $competitors->whereNotNull('rating')->avg('rating'), 2)
            : null;
        if ($profile->gbp_rating !== null && $avgCompRating !== null && $profile->gbp_rating < ($avgCompRating - 0.25)) {
            $detected[] = $this->upsertGap($website, 'google_star_rating_gap', [
                'local_competitor_id' => $topCompetitor?->id,
                'gap_category' => 'reviews',
                'severity' => 'high',
                'priority' => 'P2',
                'title' => "Star Rating Below Local Market Average ({$profile->gbp_rating}★ vs {$avgCompRating}★)",
                'your_current_state' => "Current verified Google rating is {$profile->gbp_rating}★.",
                'competitor_benchmark' => "Local Map Pack competitors average {$avgCompRating}★.",
                'evidence' => ['your_rating' => $profile->gbp_rating, 'competitor_avg_rating' => $avgCompRating],
                'how_to_solve' => "Audit negative reviews for recurring service friction, respond empathetically with resolution steps, and systematically invite satisfied customers to share honest feedback to lift rating above {$avgCompRating}★.",
                'step_by_step_plan' => [
                    "Identify the top 3 recurring complaints in 1–3 star reviews and resolve operational root causes.",
                    "Publish professional, empathetic owner responses on every unresolved negative review.",
                    "Trigger review invites immediately after high-satisfaction customer milestones.",
                ],
                'expected_impact' => 'Crossing 4.5★+ unlocks Google\'s "4.5★ and up" Local Pack filter and improves click share.',
                'effort' => 'medium',
            ]);
        }

        // ---- GAP 4: GBP Primary / Secondary Category Gap ----
        $compCategories = $competitors->pluck('primary_category')
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->countBy()
            ->sortDesc();
        $yourCatsLower = array_map('strtolower', array_filter(array_merge(
            [$profile->primary_category ?? ''],
            is_array($profile->secondary_categories) ? $profile->secondary_categories : []
        )));
        $missingCategories = [];
        foreach ($compCategories as $catName => $freq) {
            if (!in_array(strtolower((string) $catName), $yourCatsLower, true)) {
                $missingCategories[] = ['category' => $catName, 'competitors_using' => $freq];
            }
        }
        if (!empty($missingCategories) || empty($profile->primary_category)) {
            $topMissing = array_slice($missingCategories, 0, 4);
            $catListStr = !empty($topMissing)
                ? implode(', ', array_map(fn ($m) => "{$m['category']} ({$m['competitors_using']} rival)", $topMissing))
                : 'Primary GBP category not configured';

            $detected[] = $this->upsertGap($website, 'gbp_category_gap', [
                'local_competitor_id' => $topCompetitor?->id,
                'gap_category' => 'categories',
                'severity' => empty($profile->primary_category) ? 'critical' : 'high',
                'priority' => empty($profile->primary_category) ? 'P1' : 'P2',
                'title' => empty($profile->primary_category)
                    ? 'Primary Google Business Profile Category Missing'
                    : 'Missing High-Ranking Competitor GBP Categories',
                'your_current_state' => $profile->primary_category
                    ? "Primary: {$profile->primary_category}; Secondary: " . (count($profile->secondary_categories ?? []) > 0 ? implode(', ', $profile->secondary_categories) : 'None')
                    : 'No primary or secondary GBP categories configured in Local Profile.',
                'competitor_benchmark' => "Ranking local competitors use: {$catListStr}.",
                'evidence' => ['missing_categories' => $topMissing, 'your_primary' => $profile->primary_category],
                'how_to_solve' => "Add the most relevant competitor-validated categories as your GBP Primary and Secondary categories (only categories that accurately represent real services you provide) and align dedicated website service pages to each category.",
                'step_by_step_plan' => [
                    "Open Google Business Profile Manager → Edit Profile → Business Category.",
                    "Set your highest-intent revenue category as Primary Category and add relevant missing categories ({$catListStr}) as Secondary Categories.",
                    "Add matching services under GBP Services tab with short keyword-relevant descriptions.",
                ],
                'expected_impact' => 'GBP Primary & Secondary categories are the #1 direct relevance factor for Local Pack eligibility.',
                'effort' => 'low',
            ]);
        }

        // ---- GAP 5: LocalBusiness JSON-LD Schema Gap ----
        $rivalsWithSchema = $competitors->where('has_local_schema', true)->count();
        $missingSchemaFields = is_array($targetSignals['schema_missing_fields'] ?? null) ? $targetSignals['schema_missing_fields'] : [];
        if (empty($targetSignals['has_local_business_schema']) || count($missingSchemaFields) >= 3) {
            $detected[] = $this->upsertGap($website, 'local_business_schema_gap', [
                'gap_category' => 'local_schema',
                'severity' => empty($targetSignals['has_local_business_schema']) ? 'critical' : 'medium',
                'priority' => empty($targetSignals['has_local_business_schema']) ? 'P1' : 'P2',
                'title' => empty($targetSignals['has_local_business_schema'])
                    ? 'Missing LocalBusiness JSON-LD Structured Data on Homepage'
                    : 'Incomplete LocalBusiness JSON-LD Schema Properties',
                'your_current_state' => empty($targetSignals['has_local_business_schema'])
                    ? 'No LocalBusiness (or subtype) JSON-LD schema detected on live homepage.'
                    : 'LocalBusiness schema found, but missing key properties: ' . implode(', ', $missingSchemaFields) . '.',
                'competitor_benchmark' => $rivalsWithSchema > 0
                    ? "{$rivalsWithSchema} top local competitor(s) already deploy LocalBusiness structured data."
                    : "Deploying complete {$profile->schema_type} JSON-LD gives an immediate entity advantage over local rivals.",
                'evidence' => [
                    'has_local_business_schema' => (bool) ($targetSignals['has_local_business_schema'] ?? false),
                    'detected_schema_types' => $targetSignals['detected_schema_types'] ?? [],
                    'missing_fields' => $missingSchemaFields,
                    'rivals_with_schema' => $rivalsWithSchema,
                ],
                'how_to_solve' => "Copy the validated {$profile->schema_type} JSON-LD snippet from the Schema Generator tab (complete with PostalAddress, GeoCoordinates, areaServed, openingHoursSpecification, and sameAs) and inject it into your homepage <head>.",
                'step_by_step_plan' => [
                    "Open the Local SEO → Schema Generator tab and verify your NAP, coordinates, hours, and service areas.",
                    "Copy the generated <script type=\"application/ld+json\"> block.",
                    "Paste it into your website's homepage <head> (or WordPress/Shopify theme header).",
                    "Validate with Google Rich Results Test and re-run the Live Audit to confirm green status.",
                ],
                'expected_impact' => 'Clarifies exact local entity, service area, and NAP trust signals directly to Google\'s Knowledge Graph.',
                'effort' => 'low',
            ]);
        }

        // ---- GAP 6: On-Page Local Geo Signals (City in Title/H1, Embedded Map, Clickable Phone/NAP) ----
        $missingOnPage = [];
        if (empty($targetSignals['city_in_title']) && empty($targetSignals['city_in_h1'])) {
            $missingOnPage[] = "Target city ({$cityLabel}) missing from Homepage Title & H1";
        }
        if (empty($targetSignals['has_embedded_google_map'])) {
            $missingOnPage[] = 'No embedded Google Map pin detected on website';
        }
        if (empty($targetSignals['phone_visible_on_page']) && empty($targetSignals['has_tel_link'])) {
            $missingOnPage[] = 'Clickable local phone number (tel: link) not detected on homepage';
        }
        if (!empty($missingOnPage)) {
            $detected[] = $this->upsertGap($website, 'onpage_local_geo_signals_gap', [
                'gap_category' => 'onpage_local_signals',
                'severity' => count($missingOnPage) >= 2 ? 'high' : 'medium',
                'priority' => 'P2',
                'title' => "Weak On-Page Local Geo Signals for {$cityLabel}",
                'your_current_state' => implode(' • ', $missingOnPage) . '.',
                'competitor_benchmark' => "Top-ranking local businesses reinforce their GBP landing page with exact city/service Title & H1 tags, visible footer NAP, clickable tel: CTA, and an embedded Google Maps pin.",
                'evidence' => [
                    'missing_signals' => $missingOnPage,
                    'page_title' => $targetSignals['page_title'] ?? null,
                    'h1_text' => $targetSignals['h1_text'] ?? null,
                ],
                'how_to_solve' => "Optimize your homepage/location page Title & H1 to naturally pair \"{$primaryKeyword}\" + \"{$cityLabel}\", place exact NAP with a clickable tel: button in your footer & contact section, and embed your official Google Maps pin.",
                'step_by_step_plan' => [
                    "Update Homepage/Location Title tag to: \"{$primaryKeyword} in {$cityLabel} | {$profile->business_name}\" (under 60 chars).",
                    "Include a clear H1 referencing both your core service and {$cityLabel}.",
                    "Place your exact canonical Name, Address, and clickable <a href=\"tel:...\"> phone number in the global footer.",
                    "Embed your official Google Maps Share → Embed iframe on the Contact/Location section.",
                ],
                'expected_impact' => 'Strengthens organic + Local Pack landing page relevance and increases mobile call conversions.',
                'effort' => 'low',
            ]);
        }

        // ---- GAP 7: NAP Consistency & Citation Directory Gap ----
        $citations = LocalCitation::where('website_id', $website->id)->get();
        $missingDirs = $citations->where('status', 'missing')->pluck('directory_name')->values()->toArray();
        $mismatchDirs = $citations->where('status', 'mismatch')->pluck('directory_name')->values()->toArray();
        $listedCount = $citations->where('status', 'listed')->count();

        if (!empty($mismatchDirs) || $listedCount < 5) {
            $severity = !empty($mismatchDirs) ? 'critical' : 'high';
            $detected[] = $this->upsertGap($website, 'citations_nap_consistency_gap', [
                'gap_category' => 'citations_nap',
                'severity' => $severity,
                'priority' => !empty($mismatchDirs) ? 'P1' : 'P2',
                'title' => !empty($mismatchDirs)
                    ? 'NAP Inconsistency Detected Across ' . count($mismatchDirs) . ' Directory Citation(s)'
                    : "Low Local Directory Citation Coverage ({$listedCount} Listed)",
                'your_current_state' => !empty($mismatchDirs)
                    ? 'NAP mismatches found on: ' . implode(', ', array_slice($mismatchDirs, 0, 5)) . ". Listed clean citations: {$listedCount}."
                    : "Only {$listedCount} verified local directory citations recorded; missing key directories (" . implode(', ', array_slice($missingDirs, 0, 5)) . ").",
                'competitor_benchmark' => "Established Local Pack leaders maintain 10–20+ consistent Tier-1 & regional directory citations with 100% matching Name, Address, and Phone.",
                'evidence' => [
                    'listed_count' => $listedCount,
                    'mismatched_directories' => $mismatchDirs,
                    'missing_directories' => array_slice($missingDirs, 0, 8),
                ],
                'how_to_solve' => "Fix every mismatched NAP listing first so Name, Street Address, and Phone match your canonical profile character-for-character, then submit to missing Tier-1 & local {$cityLabel} directories.",
                'step_by_step_plan' => [
                    "Standardize your exact canonical NAP string: {$profile->business_name} | " . ($profile->street_address ?: 'Set Address') . " | " . ($profile->phone ?: 'Set Phone') . ".",
                    !empty($mismatchDirs) ? "Update mismatched listings immediately on: " . implode(', ', array_slice($mismatchDirs, 0, 5)) . "." : "Claim & verify Google Business Profile, Bing Places, Apple Business Connect, Facebook, and LinkedIn.",
                    "Submit consistent profiles to top regional/industry directories tracked in the Citations & NAP tab.",
                    "Re-verify listing URLs and mark status as Listed once live.",
                ],
                'expected_impact' => 'Eliminates entity confusion in Google\'s local algorithm and builds authoritative local trust signals.',
                'effort' => 'medium',
            ]);
        }

        // ---- GAP 8: Hyper-Local Service × Neighborhood Landing Pages Gap ----
        $missingLocalPages = LocalLandingPage::where('website_id', $website->id)
            ->where('coverage_status', 'missing')
            ->limit(6)
            ->get();
        $serviceAreas = is_array($profile->service_areas) ? $profile->service_areas : [];
        if ($missingLocalPages->isNotEmpty() || count($serviceAreas) < 2) {
            $sampleTargets = $missingLocalPages->isNotEmpty()
                ? $missingLocalPages->pluck('target_keyword')->take(4)->implode(', ')
                : "neighborhood-specific pages around {$cityLabel}";

            $detected[] = $this->upsertGap($website, 'local_landing_pages_gap', [
                'gap_category' => 'local_landing_pages',
                'severity' => 'high',
                'priority' => 'P2',
                'title' => $missingLocalPages->isNotEmpty()
                    ? "{$missingLocalPages->count()} Missing Hyper-Local Service Area Landing Pages"
                    : "No Neighborhood / Service-Area Landing Pages Mapped for {$cityLabel}",
                'your_current_state' => $missingLocalPages->isNotEmpty()
                    ? "Uncovered local search targets: {$sampleTargets}."
                    : "Only " . count($serviceAreas) . " service area(s) configured; no dedicated neighborhood landing pages detected.",
                'competitor_benchmark' => "Top multi-area local competitors capture organic + Map Pack traffic across every major neighborhood with unique service-area landing pages.",
                'evidence' => [
                    'missing_pages_count' => $missingLocalPages->count(),
                    'sample_missing_keywords' => $missingLocalPages->pluck('target_keyword')->take(6)->toArray(),
                    'service_areas' => $serviceAreas,
                ],
                'how_to_solve' => "Create dedicated, genuinely unique local landing pages for each priority neighborhood (featuring local landmarks, area-specific FAQs, testimonials from nearby clients, embedded map, and LocalBusiness schema) — never thin duplicate doorway pages.",
                'step_by_step_plan' => [
                    "Add all priority service neighborhoods under Local SEO → Business Profile (e.g. top 4–8 areas around {$cityLabel}).",
                    "Generate the Service × Area matrix under Local SEO → Local Pages tab.",
                    "Click \"Send to Content Studio\" on your top P1 missing area pages to draft rich, unique content briefs.",
                    "Interlink all local area pages from your main Services hub and footer.",
                ],
                'expected_impact' => 'Expands both Local Pack proximity reach and high-converting "[service] in [neighborhood]" organic rankings.',
                'effort' => 'medium',
            ]);
        }

        return $detected;
    }

    /**
     * Push a single LocalSeoGap directly into the existing SEO Action Plan (`ai_recommendations`).
     */
    public function pushGapToActionPlan(Website $website, LocalSeoGap $gap, ?int $userId = null): AiRecommendation
    {
        if ($gap->saved_recommendation_id) {
            $existing = AiRecommendation::find($gap->saved_recommendation_id);
            if ($existing) {
                return $existing;
            }
        }

        $impact = match ($gap->severity) {
            'critical' => 9,
            'high' => 8,
            'medium' => 6,
            default => 4,
        };
        $confidence = 8;
        $effort = match ($gap->effort) {
            'low' => 3,
            'high' => 7,
            default => 5,
        };
        $risk = 2;

        $stepsText = '';
        if (is_array($gap->step_by_step_plan) && !empty($gap->step_by_step_plan)) {
            $numbered = [];
            foreach ($gap->step_by_step_plan as $idx => $step) {
                $numbered[] = ($idx + 1) . '. ' . $step;
            }
            $stepsText = "\n\nStep-by-Step Fix Plan:\n" . implode("\n", $numbered);
        }

        $rec = AiRecommendation::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'title' => '[Local SEO] ' . mb_substr($gap->title, 0, 235),
            'category' => 'local_seo',
            'affected_url' => $website->target_url ?: "https://{$website->domain}",
            'evidence' => [
                'gap_id' => $gap->id,
                'gap_category' => $gap->gap_category,
                'severity' => $gap->severity,
                'priority' => $gap->priority,
                'your_current_state' => $gap->your_current_state,
                'competitor_benchmark' => $gap->competitor_benchmark,
                'details' => $gap->evidence,
            ],
            'recommended_action' => $gap->how_to_solve . $stepsText,
            'reasoning_summary' => "Local SEO Competitor Gap — Current: {$gap->your_current_state} | Benchmark: {$gap->competitor_benchmark}",
            'expected_benefit' => $gap->expected_impact ?: 'Improves Google Maps 3-Pack visibility and local organic conversions.',
            'confidence_level' => 'high',
            'effort' => $gap->effort ?: 'medium',
            'risk_level' => 'low',
            'required_permissions' => 'editor',
            'verification_procedure' => "Complete all steps in the Local SEO fix plan, then re-run Local SEO Audit & Competitor Gap Scan to verify \"{$gap->title}\" is resolved.",
            'impact_score' => $impact,
            'confidence_score' => $confidence,
            'effort_score' => $effort,
            'risk_score' => $risk,
            'priority_score' => AiRecommendation::calculatePriority($impact, $confidence, $effort, $risk),
            'status' => AiRecommendation::STATUS_PROPOSED,
        ]);

        $gap->update(['saved_recommendation_id' => $rec->id]);
        return $rec;
    }

    /**
     * 1-Click Bulk Push ALL open Local SEO Gaps (optionally filtered by severity) to SEO Action Plan.
     */
    public function pushAllGapsToActionPlan(Website $website, ?array $severities = null, ?int $userId = null): array
    {
        $query = LocalSeoGap::where('website_id', $website->id)
            ->where('status', 'open')
            ->whereNull('saved_recommendation_id');

        if (!empty($severities)) {
            $query->whereIn('severity', $severities);
        }

        $gaps = $query->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->get();

        $created = [];
        foreach ($gaps as $gap) {
            $created[] = $this->pushGapToActionPlan($website, $gap, $userId);
        }

        return [
            'pushed_count' => count($created),
            'recommendations' => $created,
        ];
    }

    /**
     * Send a local landing page gap directly to Content Studio as a draft ContentBrief.
     */
    public function sendGapToContentStudio(Website $website, LocalSeoGap $gap, ?int $userId = null): ContentBrief
    {
        $strategist = new ContentStrategist($website);
        $brief = $strategist->generateBrief(
            $gap->title,
            'transactional',
            1500,
            $userId
        );

        $gap->update(['saved_brief_id' => $brief->id]);
        return $brief;
    }

    private function upsertGap(Website $website, string $gapKey, array $attrs): LocalSeoGap
    {
        $existing = LocalSeoGap::where('website_id', $website->id)
            ->where('gap_key', $gapKey)
            ->first();

        $payload = array_merge($attrs, [
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'gap_key' => $gapKey,
            'detected_at' => now(),
        ]);

        if ($existing) {
            // Preserve user's resolved/dismissed status and existing Action Plan link
            unset($payload['status']);
            $existing->update($payload);
            return $existing->fresh();
        }

        $payload['status'] = 'open';
        return LocalSeoGap::create($payload);
    }
}
