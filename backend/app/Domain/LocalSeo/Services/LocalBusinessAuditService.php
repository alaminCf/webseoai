<?php

namespace App\Domain\LocalSeo\Services;

use App\Domain\Competitors\Support\CountryCatalog;
use App\Models\LocalBusinessProfile;
use App\Models\LocalCitation;
use App\Models\LocalGeogridScan;
use App\Models\Website;

/**
 * Local Business Profile Manager, 15-Point GBP & Local Audit Engine,
 * LocalBusiness JSON-LD Schema Generator & Live Homepage Schema Validator.
 */
class LocalBusinessAuditService
{
    public const SCHEMA_SUBTYPES = [
        'LocalBusiness',
        'MedicalBusiness',
        'HomeAndConstructionBusiness',
        'HealthAndBeautyBusiness',
        'ProfessionalService',
        'Dentist',
        'Physician',
        'LegalService',
        'Plumber',
        'Electrician',
        'HVACBusiness',
        'Restaurant',
        'AutoRepair',
        'RealEstateAgent',
        'Store',
        'FinancialService',
    ];

    public function __construct(
        private LocalPlacesProviderService $placesProvider,
        private LocalBusinessCategoryAdvisor $categoryAdvisor
    ) {
    }

    /**
     * Retrieve or initialize the canonical LocalBusinessProfile for a website.
     */
    public function getOrCreateProfile(Website $website): LocalBusinessProfile
    {
        $existing = LocalBusinessProfile::where('website_id', $website->id)->first();
        if ($existing) {
            // Auto-heal mismatched default US country when city or domain clearly points to another country (e.g., Dhaka -> BD)
            $resolvedCountry = $this->categoryAdvisor->resolveCountry($existing->city, $website->domain, $existing->country);
            if ($resolvedCountry !== strtoupper((string) $existing->country)) {
                $existing->update(['country' => $resolvedCountry]);
                $existing->refresh();
            }
            return $existing;
        }

        $ctx = $website->contextProfile;
        $country = $this->categoryAdvisor->resolveCountry(null, $website->domain, $website->target_country ?: 'US');
        $majorCity = CountryCatalog::majorCity($country) ?: null;

        return LocalBusinessProfile::create([
            'organization_id' => $website->organization_id,
            'website_id' => $website->id,
            'business_name' => $website->name,
            'schema_type' => 'LocalBusiness',
            'country' => $country,
            'city' => $majorCity,
            'website_url' => $website->target_url ?: "https://{$website->domain}",
            'description' => $ctx?->business_description,
            'service_areas' => $majorCity ? [$majorCity] : [],
            'services_offered' => $ctx?->products_and_services
                ? array_slice(array_values(array_filter(array_map('trim', explode(',', (string) $ctx->products_and_services)))), 0, 8)
                : [],
        ]);
    }

    /**
     * Update canonical LocalBusinessProfile fields and immediately recalculate the 15-point audit checklist & health score.
     */
    public function updateProfile(Website $website, array $data): LocalBusinessProfile
    {
        $profile = $this->getOrCreateProfile($website);

        $fillable = [
            'business_name', 'schema_type', 'primary_category', 'secondary_categories',
            'street_address', 'city', 'state_region', 'postal_code', 'country',
            'phone', 'email', 'website_url', 'latitude', 'longitude',
            'service_areas', 'opening_hours', 'services_offered', 'price_range',
            'description', 'gbp_place_id', 'gbp_maps_url', 'gbp_rating',
            'gbp_review_count', 'gbp_verified', 'same_as_urls',
        ];

        $updates = [];
        foreach ($fillable as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }
        if (isset($updates['country'])) {
            $updates['country'] = strtoupper(trim((string) $updates['country'])) ?: 'US';
        }

        $profile->update($updates);
        return $this->runAudit($website, $profile->fresh(), true);
    }

    /**
     * Auto-sync verified Google Business Profile attributes from live Google Maps/Places via Serper.
     */
    public function syncGbpFromLivePlaces(Website $website, ?int $userId = null): array
    {
        $profile = $this->getOrCreateProfile($website);
        $city = $profile->city ?: CountryCatalog::majorCity($profile->country ?: 'US');
        $query = trim($profile->business_name . ($city ? " {$city}" : ''));

        $res = $this->placesProvider->searchPlaces(
            $website,
            $query,
            $profile->country ?: 'US',
            $website->preferred_language ?: 'en',
            $city ?: null,
            $userId,
            true
        );

        if (!($res['available'] ?? false)) {
            return [
                'synced' => false,
                'profile' => $profile,
                'error' => $res['error'] ?? 'Could not query Google Places.',
            ];
        }

        $matched = null;
        foreach ($res['places'] ?? [] as $pl) {
            if ($this->placesProvider->matchesTargetBusiness($pl, $website, $profile->business_name)) {
                $matched = $pl;
                break;
            }
        }

        if (!$matched) {
            return [
                'synced' => false,
                'found_in_places' => false,
                'candidates_seen' => count($res['places'] ?? []),
                'profile' => $profile,
                'message' => "Business \"{$profile->business_name}\" was not matched in Google Places for \"{$query}\". Verify your Google Business Profile listing is live or enter your exact GBP name and city.",
            ];
        }

        $updates = [
            'gbp_verified' => true,
            'last_gbp_sync_at' => now(),
        ];
        if (!empty($matched['category']) && empty($profile->primary_category)) {
            $updates['primary_category'] = $matched['category'];
        }
        if (!empty($matched['address']) && empty($profile->street_address)) {
            $updates['street_address'] = $matched['address'];
        }
        if (!empty($matched['phone']) && empty($profile->phone)) {
            $updates['phone'] = $matched['phone'];
        }
        if ($matched['latitude'] !== null) {
            $updates['latitude'] = $matched['latitude'];
        }
        if ($matched['longitude'] !== null) {
            $updates['longitude'] = $matched['longitude'];
        }
        if ($matched['rating'] !== null) {
            $updates['gbp_rating'] = $matched['rating'];
        }
        if ($matched['rating_count'] !== null) {
            $updates['gbp_review_count'] = $matched['rating_count'];
        }
        if (!empty($matched['cid'])) {
            $updates['gbp_place_id'] = $matched['cid'];
        }
        if (!empty($matched['maps_url'])) {
            $updates['gbp_maps_url'] = $matched['maps_url'];
        }

        $profile->update($updates);
        $audited = $this->runAudit($website, $profile->fresh(), false);

        return [
            'synced' => true,
            'found_in_places' => true,
            'matched_place' => $matched,
            'profile' => $audited,
        ];
    }

    /**
     * Run the 15-point Local SEO & GBP Completeness Audit + Live Homepage Local Signals Check.
     */
    public function runAudit(Website $website, ?LocalBusinessProfile $profile = null, bool $skipLiveHtml = false): LocalBusinessProfile
    {
        $profile = $profile ?? $this->getOrCreateProfile($website);

        $liveSignals = $profile->live_schema_audit ?? [];
        if (!$skipLiveHtml) {
            $targetUrl = $profile->website_url ?: ($website->target_url ?: "https://{$website->domain}");
            $liveSignals = $this->placesProvider->inspectLocalOnPageSignals(
                $targetUrl,
                $profile->phone,
                $profile->city,
                $profile->street_address,
                false
            );
        }

        // Citation consistency average
        $citations = LocalCitation::where('website_id', $website->id)->get();
        $listedCitations = $citations->where('status', 'listed')->count();
        $mismatchedCitations = $citations->where('status', 'mismatch')->count();

        // Latest GeoGrid SoLV
        $latestGrid = LocalGeogridScan::where('website_id', $website->id)->orderByDesc('scanned_at')->first();

        $checks = [
            $this->check('nap_name', 'Business Name Configured', !empty(trim((string) $profile->business_name)), 8, 'Core NAP identity matches official GBP title.'),
            $this->check('nap_address', 'Complete Street Address & City', !empty($profile->street_address) && !empty($profile->city), 9, 'Add full physical street address and city for Google Maps entity verification.'),
            $this->check('nap_phone', 'Local Phone Number Configured', !empty($profile->phone), 8, 'Use a consistent local area-code phone number across website & citations.'),
            $this->check('primary_category', 'Primary GBP Category Defined', !empty($profile->primary_category), 9, 'Choose the exact most specific Google Business Profile primary category.'),
            $this->check('secondary_categories', 'Secondary GBP Categories Added', is_array($profile->secondary_categories) && count($profile->secondary_categories) >= 2, 6, 'Add 2–4 relevant secondary categories to expand Local Pack query eligibility.'),
            $this->check('service_areas', 'Service Areas / Neighborhoods Defined', is_array($profile->service_areas) && count($profile->service_areas) >= 2, 7, 'Specify all key neighborhoods/cities served for hyper-local landing pages & schema.'),
            $this->check('services_list', 'Services Catalog Listed', is_array($profile->services_offered) && count($profile->services_offered) >= 3, 6, 'List at least 3 core local services to align GBP services & on-page H2s.'),
            $this->check('opening_hours', 'Business Opening Hours Configured', is_array($profile->opening_hours) && count($profile->opening_hours) >= 1, 5, 'Include accurate opening hours for Open-Now Local Pack filters & schema.'),
            $this->check('geo_coords', 'Geo Coordinates (Lat/Lng) Verified', $profile->latitude !== null && $profile->longitude !== null, 5, 'Add exact latitude & longitude for LocalBusiness GeoCoordinates JSON-LD.'),
            $this->check('gbp_verified', 'Google Business Profile Synced / Verified', (bool) $profile->gbp_verified || !empty($profile->gbp_place_id), 8, 'Sync or claim your verified Google Business Profile listing.'),
            $this->check('gbp_reviews', 'Healthy Google Reviews (10+ Reviews & 4.2+ Rating)', ($profile->gbp_review_count ?? 0) >= 10 && ($profile->gbp_rating ?? 0) >= 4.2, 8, 'Steady authentic Google reviews strongly influence Map Pack CTR & trust.'),
            $this->check('local_schema', 'LocalBusiness JSON-LD Live on Homepage', !empty($liveSignals['has_local_business_schema']), 7, 'Deploy valid LocalBusiness JSON-LD structured data on your homepage.'),
            $this->check('embedded_map', 'Google Map Embedded on Website', !empty($liveSignals['has_embedded_google_map']), 4, 'Embed your verified Google Maps pin on your Contact/Location page.'),
            $this->check('city_in_title', 'Target City Included in Homepage Title/H1', !empty($liveSignals['city_in_title']) || !empty($liveSignals['city_in_h1']), 5, 'Include your primary service + target city naturally in Homepage Title/H1.'),
            $this->check('citations_clean', 'Clean Citations (3+ Listed & Zero NAP Mismatches)', $listedCitations >= 3 && $mismatchedCitations === 0, 5, 'Maintain 100% identical Name, Address & Phone across top local directories.'),
        ];

        $earned = 0;
        $max = 0;
        foreach ($checks as $c) {
            $max += $c['weight'];
            if ($c['passed']) {
                $earned += $c['weight'];
            }
        }
        $healthScore = $max > 0 ? round(($earned / $max) * 100, 1) : 0.0;

        $profile->update([
            'local_health_score' => $healthScore,
            'audit_checklist' => $checks,
            'live_schema_audit' => $liveSignals,
            'last_audited_at' => now(),
        ]);

        return $profile->fresh();
    }

    /**
     * Generate production-ready Schema.org LocalBusiness JSON-LD strictly from verified profile fields.
     * NEVER fabricates aggregateRating when real rating/review count is missing.
     */
    public function generateLocalBusinessSchema(Website $website, ?LocalBusinessProfile $profile = null): array
    {
        $profile = $profile ?? $this->getOrCreateProfile($website);
        $schemaType = in_array($profile->schema_type, self::SCHEMA_SUBTYPES, true)
            ? $profile->schema_type
            : 'LocalBusiness';

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $schemaType,
            'name' => $profile->business_name ?: $website->name,
            'url' => $profile->website_url ?: ($website->target_url ?: "https://{$website->domain}"),
        ];

        if (!empty($profile->description)) {
            $schema['description'] = $profile->description;
        }
        if (!empty($profile->phone)) {
            $schema['telephone'] = $profile->phone;
        }
        if (!empty($profile->email)) {
            $schema['email'] = $profile->email;
        }
        if (!empty($profile->price_range)) {
            $schema['priceRange'] = $profile->price_range;
        }

        // PostalAddress
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $profile->street_address,
            'addressLocality' => $profile->city,
            'addressRegion' => $profile->state_region,
            'postalCode' => $profile->postal_code,
            'addressCountry' => $profile->country ?: 'US',
        ], fn ($v) => $v !== null && $v !== '');
        if (count($address) > 2) {
            $schema['address'] = $address;
        }

        // GeoCoordinates
        if ($profile->latitude !== null && $profile->longitude !== null) {
            $schema['geo'] = [
                '@type' => 'GeoCoordinates',
                'latitude' => $profile->latitude,
                'longitude' => $profile->longitude,
            ];
        }

        // areaServed
        if (is_array($profile->service_areas) && !empty($profile->service_areas)) {
            $schema['areaServed'] = array_values(array_map(fn ($area) => [
                '@type' => 'City',
                'name' => trim((string) $area),
            ], array_filter($profile->service_areas, fn ($a) => trim((string) $a) !== '')));
        }

        // openingHoursSpecification
        if (is_array($profile->opening_hours) && !empty($profile->opening_hours)) {
            $specs = [];
            foreach ($profile->opening_hours as $row) {
                if (is_array($row) && !empty($row['day']) && !empty($row['opens']) && !empty($row['closes'])) {
                    $specs[] = [
                        '@type' => 'OpeningHoursSpecification',
                        'dayOfWeek' => $row['day'],
                        'opens' => $row['opens'],
                        'closes' => $row['closes'],
                    ];
                }
            }
            if (!empty($specs)) {
                $schema['openingHoursSpecification'] = $specs;
            }
        }

        // hasOfferCatalog (Services)
        if (is_array($profile->services_offered) && !empty($profile->services_offered)) {
            $schema['hasOfferCatalog'] = [
                '@type' => 'OfferCatalog',
                'name' => ($profile->primary_category ?: $profile->business_name) . ' Services',
                'itemListElement' => array_values(array_map(fn ($srv) => [
                    '@type' => 'Offer',
                    'itemOffered' => [
                        '@type' => 'Service',
                        'name' => trim((string) $srv),
                    ],
                ], array_filter($profile->services_offered, fn ($s) => trim((string) $s) !== ''))),
            ];
        }

        // sameAs
        $sameAs = array_values(array_filter(
            array_merge(
                is_array($profile->same_as_urls) ? $profile->same_as_urls : [],
                !empty($profile->gbp_maps_url) ? [$profile->gbp_maps_url] : []
            ),
            fn ($u) => is_string($u) && filter_var(trim($u), FILTER_VALIDATE_URL)
        ));
        if (!empty($sameAs)) {
            $schema['sameAs'] = array_values(array_unique($sameAs));
        }

        // Strictly ONLY include aggregateRating when verified real rating & count exist
        if ($profile->gbp_rating !== null && ($profile->gbp_review_count ?? 0) > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $profile->gbp_rating, 1),
                'reviewCount' => (int) $profile->gbp_review_count,
            ];
        }

        $jsonLd = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $scriptTag = "<script type=\"application/ld+json\">\n{$jsonLd}\n</script>";

        return [
            'schema_object' => $schema,
            'json_ld' => $jsonLd,
            'script_tag' => $scriptTag,
            'live_audit' => $profile->live_schema_audit,
        ];
    }

    private function check(string $key, string $label, bool $passed, int $weight, string $guidance): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'passed' => $passed,
            'weight' => $weight,
            'guidance' => $guidance,
        ];
    }
}
