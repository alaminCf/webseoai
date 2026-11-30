<?php

namespace App\Domain\LocalSeo\Services;

use App\Domain\AI\AiManager;
use App\Domain\AI\SecurityPromptWrapper;
use App\Models\CompetitorDomain;
use App\Models\CrawledPage;
use App\Models\LocalBusinessProfile;
use App\Models\SearchPerformanceRecord;
use App\Models\Website;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Intelligent Google Business Profile (GBP) Category, Niche, Service Keyword & Geo Advisor.
 * Combines live Google Maps competitor categories, website HTML/content/GSC signals,
 * a curated Official GBP Category Taxonomy, and optional AI verification to give
 * exact, concrete GBP Primary & Secondary category recommendations (never generic placeholders).
 */
class LocalBusinessCategoryAdvisor
{
    /**
     * Curated Official Google Business Profile Category Taxonomy mapped by industry signal keywords.
     */
    private const INDUSTRY_TAXONOMY = [
        [
            'id' => 'home_healthcare',
            'signals' => ['caregiver', 'care giver', 'caremate', 'home care', 'homecare', 'home nursing', 'home health', 'elder care', 'elderly care', 'senior care', 'patient care', 'baby care', 'attendant', 'nursing service', 'home nurse', 'nanny', 'physiotherapy at home', 'post operative care'],
            'primary_category' => 'Home health care service',
            'secondary_categories' => ['Nursing agency', 'Aged care', 'Adult day care center', 'Physical therapy clinic'],
            'service_keyword' => 'home health care caregiver service',
            'schema_type' => 'MedicalBusiness',
            'reason' => 'Matches Google\'s exact primary GBP category for home nursing, caregiver, patient attendant, and elderly home care providers.',
        ],
        [
            'id' => 'dental',
            'signals' => ['dentist', 'dental', 'orthodont', 'root canal', 'teeth whitening', 'dental implant', 'braces', 'tooth', 'oral surgery'],
            'primary_category' => 'Dental clinic',
            'secondary_categories' => ['Dentist', 'Cosmetic dentist', 'Orthodontist', 'Emergency dental service'],
            'service_keyword' => 'dental clinic',
            'schema_type' => 'Dentist',
            'reason' => 'Google Maps 3-Pack for dental queries strongly prioritizes "Dental clinic" and "Dentist" as primary categories.',
        ],
        [
            'id' => 'medical_clinic',
            'signals' => ['clinic', 'hospital', 'doctor', 'physician', 'diagnostic', 'pathology', 'healthcare', 'medical center', 'health center', 'dermatolog', 'pediatric', 'cardiology', 'gynecolog'],
            'primary_category' => 'Medical clinic',
            'secondary_categories' => ['Doctor', 'Medical center', 'Diagnostic center', 'Walk-in clinic'],
            'service_keyword' => 'medical clinic',
            'schema_type' => 'MedicalBusiness',
            'reason' => 'Primary GBP category for outpatient medical clinics, specialist doctors, and healthcare centers.',
        ],
        [
            'id' => 'digital_marketing_seo',
            'signals' => ['seo', 'digital marketing', 'marketing agency', 'social media marketing', 'ppc', 'google ads', 'web design', 'web development', 'branding agency', 'lead generation'],
            'primary_category' => 'Internet marketing service',
            'secondary_categories' => ['Marketing agency', 'Advertising agency', 'Website designer', 'Business to business service'],
            'service_keyword' => 'digital marketing seo agency',
            'schema_type' => 'ProfessionalService',
            'reason' => 'Top-ranking SEO and digital marketing agencies consistently use "Internet marketing service" or "Marketing agency" as their primary GBP category.',
        ],
        [
            'id' => 'software_it',
            'signals' => ['software', 'app development', 'mobile app', 'it company', 'it services', 'saas', 'cloud consulting', 'cybersecurity', 'tech company', 'erp', 'software house'],
            'primary_category' => 'Software company',
            'secondary_categories' => ['Computer consultant', 'Website designer', 'Information services', 'Computer support and services'],
            'service_keyword' => 'software development company',
            'schema_type' => 'ProfessionalService',
            'reason' => 'Standard official GBP category for software development firms and IT service providers.',
        ],
        [
            'id' => 'plumber',
            'signals' => ['plumber', 'plumbing', 'drain cleaning', 'pipe repair', 'water heater', 'leak repair', 'sewer'],
            'primary_category' => 'Plumber',
            'secondary_categories' => ['Drainage service', 'Water damage restoration service', 'Heating contractor', 'Bathroom remodeler'],
            'service_keyword' => 'plumber service',
            'schema_type' => 'Plumber',
            'reason' => 'Exact high-intent primary GBP category for emergency and residential plumbing queries.',
        ],
        [
            'id' => 'electrician',
            'signals' => ['electrician', 'electrical', 'wiring', 'circuit breaker', 'generator repair', 'panel upgrade'],
            'primary_category' => 'Electrician',
            'secondary_categories' => ['Electrical installation service', 'Lighting contractor', 'Electrical repair shop'],
            'service_keyword' => 'electrician service',
            'schema_type' => 'Electrician',
            'reason' => 'Direct primary GBP match for residential and commercial electrical contractors.',
        ],
        [
            'id' => 'hvac_ac',
            'signals' => ['hvac', 'air conditioning', 'ac repair', 'ac service', 'heating', 'cooling', 'furnace', 'duct cleaning'],
            'primary_category' => 'HVAC contractor',
            'secondary_categories' => ['Air conditioning repair service', 'Air conditioning contractor', 'Heating contractor'],
            'service_keyword' => 'ac repair hvac service',
            'schema_type' => 'HVACBusiness',
            'reason' => 'Official primary category capturing both AC repair and full HVAC installation Map Pack queries.',
        ],
        [
            'id' => 'cleaning_pest',
            'signals' => ['cleaning service', 'house cleaning', 'deep cleaning', 'sofa cleaning', 'carpet cleaning', 'maid service', 'janitorial', 'pest control'],
            'primary_category' => 'House cleaning service',
            'secondary_categories' => ['Cleaning service', 'Commercial cleaning service', 'Carpet cleaning service', 'Window cleaning service'],
            'service_keyword' => 'home cleaning service',
            'schema_type' => 'HomeAndConstructionBusiness',
            'reason' => 'Matches the highest-volume local Map Pack category for residential and deep cleaning businesses.',
        ],
        [
            'id' => 'restaurant_cafe',
            'signals' => ['restaurant', 'cafe', 'coffee shop', 'bistro', 'bakery', 'biryani', 'pizza', 'burger', 'catering', 'dine in', 'food delivery'],
            'primary_category' => 'Restaurant',
            'secondary_categories' => ['Takeout restaurant', 'Delivery restaurant', 'Caterer', 'Cafe'],
            'service_keyword' => 'restaurant',
            'schema_type' => 'Restaurant',
            'reason' => 'Core Google Maps category for restaurants; pair with cuisine-specific or delivery secondary categories.',
        ],
        [
            'id' => 'legal',
            'signals' => ['lawyer', 'attorney', 'law firm', 'legal service', 'advocate', 'litigation', 'immigration law', 'corporate law', 'notary'],
            'primary_category' => 'Law firm',
            'secondary_categories' => ['Legal services', 'Attorney', 'Real estate attorney', 'Corporate office'],
            'service_keyword' => 'law firm lawyer',
            'schema_type' => 'LegalService',
            'reason' => 'Official GBP primary category for multi-practice law firms; add practice-area secondary categories.',
        ],
        [
            'id' => 'real_estate',
            'signals' => ['real estate', 'property', 'apartment', 'flat for sale', 'realtor', 'brokerage', 'housing', 'developer', 'condo'],
            'primary_category' => 'Real estate agency',
            'secondary_categories' => ['Real estate agent', 'Real estate developer', 'Property management company', 'Commercial real estate agency'],
            'service_keyword' => 'real estate agency',
            'schema_type' => 'RealEstateAgent',
            'reason' => 'Top Local Pack category for property sales, rentals, and real estate brokerages.',
        ],
        [
            'id' => 'salon_beauty',
            'signals' => ['salon', 'beauty parlor', 'parlour', 'spa', 'haircut', 'makeup', 'skincare', 'barber', 'nail salon', 'facial'],
            'primary_category' => 'Beauty salon',
            'secondary_categories' => ['Hair salon', 'Skin care clinic', 'Make-up artist', 'Spa'],
            'service_keyword' => 'beauty salon',
            'schema_type' => 'HealthAndBeautyBusiness',
            'reason' => 'Primary Google Maps category for beauty salons, parlors, and personal care studios.',
        ],
        [
            'id' => 'auto_repair',
            'signals' => ['auto repair', 'car repair', 'car service', 'mechanic', 'garage', 'car wash', 'tire', 'oil change', 'denting painting'],
            'primary_category' => 'Auto repair shop',
            'secondary_categories' => ['Car repair and maintenance service', 'Mechanic', 'Car wash', 'Auto electrical service'],
            'service_keyword' => 'car repair workshop',
            'schema_type' => 'AutoRepair',
            'reason' => 'Core Local Pack category for automotive repair workshops and vehicle maintenance centers.',
        ],
        [
            'id' => 'education_training',
            'signals' => ['academy', 'training center', 'coaching', 'ielts', 'course', 'school', 'tuition', 'learning center', 'institute', 'bootcamp'],
            'primary_category' => 'Training centre',
            'secondary_categories' => ['Educational institution', 'Coaching center', 'Learning center', 'Tutoring service'],
            'service_keyword' => 'training center',
            'schema_type' => 'LocalBusiness',
            'reason' => 'Primary GBP category for institutes, coaching centers, and professional training academies.',
        ],
        [
            'id' => 'accounting_finance',
            'signals' => ['accounting', 'tax consultant', 'chartered accountant', 'bookkeeping', 'audit firm', 'cpa', 'vat', 'financial advisor'],
            'primary_category' => 'Accounting firm',
            'secondary_categories' => ['Tax consultant', 'Accountant', 'Bookkeeping service', 'Financial consultant'],
            'service_keyword' => 'accounting tax consultant',
            'schema_type' => 'FinancialService',
            'reason' => 'Direct official GBP category for accounting, VAT/tax, and advisory practices.',
        ],
        [
            'id' => 'construction_interior',
            'signals' => ['interior design', 'architect', 'construction', 'renovation', 'remodeling', 'contractor', 'civil engineering', 'builder'],
            'primary_category' => 'Interior designer',
            'secondary_categories' => ['General contractor', 'Architecture firm', 'Remodeler', 'Construction company'],
            'service_keyword' => 'interior design construction',
            'schema_type' => 'HomeAndConstructionBusiness',
            'reason' => 'Official GBP category for interior design, renovation, and building contractors.',
        ],
        [
            'id' => 'travel_tour',
            'signals' => ['travel agency', 'tour operator', 'visa', 'air ticket', 'hajj', 'umrah', 'holiday package', 'hotel booking'],
            'primary_category' => 'Travel agency',
            'secondary_categories' => ['Tour operator', 'Visa consulting service', 'Airline ticket agency', 'Sightseeing tour agency'],
            'service_keyword' => 'travel agency',
            'schema_type' => 'LocalBusiness',
            'reason' => 'Official GBP category for travel agencies, visa processors, and tour operators.',
        ],
        [
            'id' => 'ecommerce_retail',
            'signals' => ['shop', 'store', 'boutique', 'fashion', 'clothing', 'furniture', 'electronics', 'grocery', 'pharmacy', 'mart', 'online store'],
            'primary_category' => 'Store',
            'secondary_categories' => ['Shopping center', 'Delivery service', 'Retail space rental agency'],
            'service_keyword' => 'local store',
            'schema_type' => 'Store',
            'reason' => 'Use your most specific product store category (e.g., Clothing store, Pharmacy, Furniture store) as Primary.',
        ],
    ];

    /**
     * Major city / neighborhood -> ISO-2 country code mapping to prevent geo mismatches
     * (e.g., Target City "Dhaka" paired with default Country "US").
     */
    private const CITY_TO_COUNTRY = [
        // Bangladesh
        'dhaka' => 'BD', 'chattogram' => 'BD', 'chittagong' => 'BD', 'sylhet' => 'BD', 'khulna' => 'BD',
        'rajshahi' => 'BD', 'barishal' => 'BD', 'barisal' => 'BD', 'rangpur' => 'BD', 'mymensingh' => 'BD',
        'cumilla' => 'BD', 'comilla' => 'BD', 'gazipur' => 'BD', 'narayanganj' => 'BD', 'savar' => 'BD',
        'gulshan' => 'BD', 'banani' => 'BD', 'dhanmondi' => 'BD', 'uttara' => 'BD', 'mirpur' => 'BD',
        'bashundhara' => 'BD', 'mohammadpur' => 'BD', 'motijheel' => 'BD', 'badda' => 'BD', 'baridhara' => 'BD',
        // India
        'mumbai' => 'IN', 'delhi' => 'IN', 'new delhi' => 'IN', 'bangalore' => 'IN', 'bengaluru' => 'IN',
        'kolkata' => 'IN', 'hyderabad' => 'IN', 'chennai' => 'IN', 'pune' => 'IN', 'ahmedabad' => 'IN',
        'jaipur' => 'IN', 'noida' => 'IN', 'gurugram' => 'IN', 'gurgaon' => 'IN',
        // UK
        'london' => 'GB', 'manchester' => 'GB', 'birmingham' => 'GB', 'leeds' => 'GB', 'glasgow' => 'GB',
        'liverpool' => 'GB', 'edinburgh' => 'GB', 'bristol' => 'GB',
        // Canada
        'toronto' => 'CA', 'vancouver' => 'CA', 'montreal' => 'CA', 'calgary' => 'CA', 'ottawa' => 'CA',
        // Australia
        'sydney' => 'AU', 'melbourne' => 'AU', 'brisbane' => 'AU', 'perth' => 'AU', 'adelaide' => 'AU',
        // UAE / Middle East
        'dubai' => 'AE', 'abu dhabi' => 'AE', 'sharjah' => 'AE', 'riyadh' => 'SA', 'jeddah' => 'SA', 'doha' => 'QA',
        // Southeast Asia
        'singapore' => 'SG', 'kuala lumpur' => 'MY', 'jakarta' => 'ID', 'bangkok' => 'TH', 'manila' => 'PH',
        // Pakistan
        'karachi' => 'PK', 'lahore' => 'PK', 'islamabad' => 'PK', 'rawalpindi' => 'PK',
        // US major cities
        'new york' => 'US', 'los angeles' => 'US', 'chicago' => 'US', 'houston' => 'US', 'miami' => 'US',
        'dallas' => 'US', 'austin' => 'US', 'seattle' => 'US', 'boston' => 'US', 'san francisco' => 'US',
        'atlanta' => 'US', 'denver' => 'US', 'phoenix' => 'US', 'philadelphia' => 'US',
    ];

    /**
     * Resolve the accurate ISO-2 country code using explicit city first, then domain TLD/suffix, then fallback.
     */
    public function resolveCountry(?string $city, ?string $domain, ?string $requestedCountry): string
    {
        $requested = strtoupper(trim((string) ($requestedCountry ?? '')));
        $cityClean = strtolower(trim((string) ($city ?? '')));

        if ($cityClean !== '') {
            // Exact match or prefix/word match (e.g. "Dhaka, Bangladesh" or "Banani, Dhaka")
            if (isset(self::CITY_TO_COUNTRY[$cityClean])) {
                return self::CITY_TO_COUNTRY[$cityClean];
            }
            foreach (self::CITY_TO_COUNTRY as $knownCity => $cc) {
                if (preg_match('/\b' . preg_quote($knownCity, '/') . '\b/i', $cityClean)) {
                    return $cc;
                }
            }
        }

        // Domain ccTLD or unambiguous country suffix check (only when requested is empty or default 'US')
        $domainLower = strtolower(trim((string) ($domain ?? '')));
        if ($domainLower !== '' && ($requested === '' || $requested === 'US')) {
            if (preg_match('/\.bd$|(?:^|[-.])bd\.com$|bd\.com$|bd\.org$|bd\.net$/i', $domainLower)) {
                return 'BD';
            }
            if (str_ends_with($domainLower, '.co.uk') || str_ends_with($domainLower, '.uk')) {
                return 'GB';
            }
            if (str_ends_with($domainLower, '.com.au') || str_ends_with($domainLower, '.au')) {
                return 'AU';
            }
            if (str_ends_with($domainLower, '.ca')) {
                return 'CA';
            }
            if (str_ends_with($domainLower, '.in') || str_ends_with($domainLower, '.co.in')) {
                return 'IN';
            }
            if (str_ends_with($domainLower, '.ae')) {
                return 'AE';
            }
            if (str_ends_with($domainLower, '.sg') || str_ends_with($domainLower, '.com.sg')) {
                return 'SG';
            }
            if (str_ends_with($domainLower, '.pk') || str_ends_with($domainLower, '.com.pk')) {
                return 'PK';
            }
        }

        return $requested !== '' ? $requested : 'US';
    }

    /**
     * Detect whether a provided search term is merely the business's own brand name rather than a local service keyword.
     */
    public function isBrandNameQuery(string $query, Website $website, LocalBusinessProfile $profile): bool
    {
        $qNorm = preg_replace('/[^a-z0-9]+/', '', strtolower(trim($query)));
        if ($qNorm === '') {
            return true;
        }

        $domRoot = preg_replace('/^www\./i', '', strtolower((string) $website->domain));
        $domRoot = explode('.', $domRoot)[0] ?? '';

        $brandCandidates = array_filter([
            preg_replace('/[^a-z0-9]+/', '', strtolower((string) $website->name)),
            preg_replace('/[^a-z0-9]+/', '', strtolower((string) $profile->business_name)),
            preg_replace('/[^a-z0-9]+/', '', $domRoot),
        ], fn ($v) => strlen((string) $v) >= 3);

        foreach ($brandCandidates as $brand) {
            if ($qNorm === $brand || str_contains($brand, $qNorm) || str_contains($qNorm, $brand)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build complete GBP category & local service keyword recommendations grounded in:
     * 1. Live Google Maps competitor categories (when available)
     * 2. Target website HTML (title, H1, meta description), WebsiteContextProfile, CrawledPages, GSC queries & tracked rivals
     * 3. Official Google Business Profile Category Taxonomy
     * 4. Optional AI verification (when an LLM provider is configured)
     *
     * @param Collection $competitors
     * @return array{
     *   recommended_primary_category: string,
     *   recommended_secondary_categories: array<int, string>,
     *   recommended_service_keyword: string,
     *   recommended_schema_type: string,
     *   recommendation_reason: string,
     *   recommendation_source: string,
     *   competitor_category_breakdown: array<int, array<string, mixed>>,
     *   competitor_top_categories: array<int, array{category: string, competitors_using: int}>
     * }
     */
    public function advise(
        Website $website,
        LocalBusinessProfile $profile,
        array $targetSignals = [],
        $competitors = null,
        ?string $userKeyword = null,
        ?int $userId = null
    ): array {
        $competitors = $competitors instanceof Collection ? $competitors : collect($competitors ?? []);

        // 1. Aggregate verified live Google Maps categories from benchmarked competitors
        $competitorCatCounts = $competitors->pluck('primary_category')
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->map(fn ($c) => trim((string) $c))
            ->countBy()
            ->sortDesc();

        $competitorTopCategories = [];
        foreach ($competitorCatCounts as $catName => $freq) {
            $competitorTopCategories[] = [
                'category' => (string) $catName,
                'competitors_using' => (int) $freq,
            ];
        }

        $competitorBreakdown = $competitors->map(function ($c) {
            return [
                'business_name' => $c->business_name,
                'domain' => $c->domain,
                'primary_category' => $c->primary_category,
                'rating' => $c->rating,
                'review_count' => $c->review_count,
                'map_position' => $c->avg_map_position,
                'has_local_schema' => $c->has_local_schema,
                'gbp_maps_url' => $c->gbp_maps_url,
                'data_source' => $c->data_source,
            ];
        })->values()->toArray();

        // 2. Collect real textual signals from target website, context profile, crawled pages, GSC & tracked rivals
        $corpus = $this->buildBusinessSignalCorpus($website, $profile, $targetSignals, $competitors, $userKeyword);

        // 3. Score Official GBP Industry Taxonomy against real signals
        $bestMatch = null;
        $bestScore = 0;
        foreach (self::INDUSTRY_TAXONOMY as $entry) {
            $score = 0;
            foreach ($entry['signals'] as $sig) {
                $sigLower = strtolower($sig);
                if (str_contains($corpus, $sigLower)) {
                    // Multi-word exact phrases score higher than single words
                    $score += str_contains($sigLower, ' ') ? 4 : 2;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $entry;
            }
        }

        // 4. Optional AI enrichment ONLY if taxonomy didn't get a high-confidence match and AI is configured
        $aiMatch = null;
        if ($bestScore < 4 && !app()->runningUnitTests()) {
            $aiMatch = $this->tryAiCategoryAdvice($website, $profile, $corpus, $competitorTopCategories, $userId);
        }

        // 5. Merge live competitor-validated GBP categories with official taxonomy / AI advice
        $recommendedPrimary = null;
        $recommendedSecondary = [];
        $recommendedKeyword = null;
        $recommendedSchema = $profile->schema_type ?: 'LocalBusiness';
        $reason = '';
        $source = 'niche_taxonomy';

        if (!empty($competitorTopCategories)) {
            $topCompCat = $competitorTopCategories[0]['category'];
            $topCompFreq = $competitorTopCategories[0]['competitors_using'];
            $recommendedPrimary = $topCompCat;
            $source = 'live_competitor_gbp';
            $reason = "Used by {$topCompFreq} top-ranking local Google Maps competitor(s) in your target market.";

            // Add remaining competitor categories as secondary
            foreach (array_slice($competitorTopCategories, 1, 4) as $cc) {
                $recommendedSecondary[] = $cc['category'];
            }
            // Supplement with taxonomy secondary categories if fewer than 3
            if ($bestMatch) {
                $recommendedSchema = $bestMatch['schema_type'];
                $recommendedKeyword = $bestMatch['service_keyword'];
                foreach (array_merge([$bestMatch['primary_category']], $bestMatch['secondary_categories']) as $taxCat) {
                    if (
                        strcasecmp($taxCat, $recommendedPrimary) !== 0
                        && !in_array(strtolower($taxCat), array_map('strtolower', $recommendedSecondary), true)
                        && count($recommendedSecondary) < 4
                    ) {
                        $recommendedSecondary[] = $taxCat;
                    }
                }
            }
        } elseif ($aiMatch && !empty($aiMatch['primary_category'])) {
            $recommendedPrimary = $aiMatch['primary_category'];
            $recommendedSecondary = $aiMatch['secondary_categories'] ?? [];
            $recommendedKeyword = $aiMatch['service_keyword'] ?? $aiMatch['primary_category'];
            $recommendedSchema = $aiMatch['schema_type'] ?? $recommendedSchema;
            $reason = $aiMatch['reason'] ?? 'AI-recommended official Google Business Profile category based on your website content & services.';
            $source = 'ai_website_analysis';
        } elseif ($bestMatch) {
            $recommendedPrimary = $bestMatch['primary_category'];
            $recommendedSecondary = $bestMatch['secondary_categories'];
            $recommendedKeyword = $bestMatch['service_keyword'];
            $recommendedSchema = $bestMatch['schema_type'];
            $reason = $bestMatch['reason'];
            $source = 'niche_taxonomy';
        } else {
            // Honest fallback derived from user's stated service or non-brand keyword
            $fallbackService = $this->extractNonBrandServiceHint($website, $profile, $userKeyword);
            $recommendedPrimary = $fallbackService ?: 'Local service provider (select your most specific official GBP category)';
            $recommendedSecondary = is_array($profile->services_offered) && !empty($profile->services_offered)
                ? array_slice($profile->services_offered, 0, 3)
                : ['Service establishment'];
            $recommendedKeyword = $fallbackService ?: ($profile->primary_category ?: $website->name);
            $reason = 'Inferred from your website profile. Verify the closest exact match inside Google Business Profile Manager\'s category picker.';
            $source = 'profile_fallback';
        }

        // Clean & deduplicate secondary categories
        $cleanSecondary = [];
        foreach ($recommendedSecondary as $sec) {
            $secTrim = trim((string) $sec);
            if ($secTrim === '' || strcasecmp($secTrim, (string) $recommendedPrimary) === 0) {
                continue;
            }
            if (!in_array(strtolower($secTrim), array_map('strtolower', $cleanSecondary), true)) {
                $cleanSecondary[] = $secTrim;
            }
        }

        // Determine best service search keyword (prefer user's non-brand keyword -> profile primary_category -> inferred keyword)
        $effectiveKeyword = null;
        if ($userKeyword && trim($userKeyword) !== '' && !$this->isBrandNameQuery($userKeyword, $website, $profile)) {
            $effectiveKeyword = trim($userKeyword);
        } elseif (!empty($profile->primary_category)) {
            $effectiveKeyword = trim((string) $profile->primary_category);
        } elseif (!empty($profile->services_offered) && is_array($profile->services_offered)) {
            $effectiveKeyword = trim((string) $profile->services_offered[0]);
        } else {
            $effectiveKeyword = $recommendedKeyword ?: ($recommendedPrimary ?: $website->name);
        }

        return [
            'recommended_primary_category' => (string) $recommendedPrimary,
            'recommended_secondary_categories' => array_slice($cleanSecondary, 0, 4),
            'recommended_service_keyword' => (string) $effectiveKeyword,
            'recommended_schema_type' => (string) $recommendedSchema,
            'recommendation_reason' => $reason,
            'recommendation_source' => $source,
            'competitor_category_breakdown' => $competitorBreakdown,
            'competitor_top_categories' => array_slice($competitorTopCategories, 0, 6),
        ];
    }

    private function buildBusinessSignalCorpus(
        Website $website,
        LocalBusinessProfile $profile,
        array $targetSignals,
        Collection $competitors,
        ?string $userKeyword
    ): string {
        $parts = [
            $website->name,
            $website->domain,
            $profile->business_name,
            $profile->primary_category,
            implode(' ', is_array($profile->secondary_categories) ? $profile->secondary_categories : []),
            implode(' ', is_array($profile->services_offered) ? $profile->services_offered : []),
            $profile->description,
            $targetSignals['page_title'] ?? '',
            $targetSignals['h1_text'] ?? '',
            $targetSignals['meta_description'] ?? '',
            implode(' ', is_array($targetSignals['detected_schema_types'] ?? null) ? $targetSignals['detected_schema_types'] : []),
            $userKeyword ?? '',
        ];

        $ctx = $website->contextProfile;
        if ($ctx) {
            $parts[] = $ctx->business_description;
            $parts[] = $ctx->products_and_services;
            $parts[] = $ctx->target_audience;
        }

        // Include tracked competitor domains/names (huge niche clue, e.g. caregiverservicebd.com!)
        foreach ($competitors as $c) {
            $parts[] = $c->business_name;
            $parts[] = $c->domain;
            $parts[] = $c->primary_category;
        }
        try {
            $trackedDomains = CompetitorDomain::where('website_id', $website->id)
                ->where('is_active', true)
                ->limit(6)
                ->get(['display_name', 'domain']);
            foreach ($trackedDomains as $td) {
                $parts[] = $td->display_name;
                $parts[] = $td->domain;
            }
        } catch (Throwable) {
            // Optional signal source
        }

        // Include top crawled page titles & GSC queries
        try {
            $crawled = CrawledPage::where('website_id', $website->id)
                ->where('status_code', 200)
                ->limit(8)
                ->get(['url', 'page_title']);
            foreach ($crawled as $cp) {
                $parts[] = $cp->page_title;
                $parts[] = str_replace(['-', '_', '/'], ' ', (string) parse_url((string) $cp->url, PHP_URL_PATH));
            }
        } catch (Throwable) {
            // Optional signal source
        }

        try {
            $topQueries = SearchPerformanceRecord::where('website_id', $website->id)
                ->orderByDesc('impressions')
                ->limit(10)
                ->pluck('query');
            foreach ($topQueries as $q) {
                $parts[] = $q;
            }
        } catch (Throwable) {
            // Optional signal source
        }

        $joined = strtolower(implode(' ', array_filter($parts, fn ($v) => is_string($v) && trim($v) !== '')));
        // Split camelCase / domain words softly while keeping raw tokens too
        $spaced = preg_replace('/[^a-z0-9]+/', ' ', $joined) ?? $joined;
        return $joined . ' ' . $spaced;
    }

    private function extractNonBrandServiceHint(Website $website, LocalBusinessProfile $profile, ?string $userKeyword): ?string
    {
        if ($userKeyword && !$this->isBrandNameQuery($userKeyword, $website, $profile)) {
            return trim($userKeyword);
        }
        if (!empty($profile->services_offered) && is_array($profile->services_offered)) {
            return trim((string) $profile->services_offered[0]);
        }
        $ctx = $website->contextProfile;
        if ($ctx && !empty($ctx->products_and_services)) {
            $firstLine = trim(explode(',', (string) $ctx->products_and_services)[0] ?? '');
            if ($firstLine !== '' && mb_strlen($firstLine) <= 60) {
                return $firstLine;
            }
        }
        return null;
    }

    private function tryAiCategoryAdvice(
        Website $website,
        LocalBusinessProfile $profile,
        string $corpus,
        array $competitorTopCategories,
        ?int $userId
    ): ?array {
        try {
            $ai = new AiManager(null, $website->organization, $website, $userId);
            $snippet = mb_substr(preg_replace('/\s+/', ' ', $corpus) ?? '', 0, 1200);
            $compStr = !empty($competitorTopCategories)
                ? json_encode($competitorTopCategories)
                : 'None found yet';

            $systemPrompt = 'You are an expert Local SEO & Google Business Profile specialist. Given website evidence, return ONLY valid JSON with exact official Google Business Profile category names: {"primary_category":"...","secondary_categories":["...","...","..."],"service_keyword":"...","schema_type":"LocalBusiness","reason":"..."}. Choose schema_type strictly from: LocalBusiness, MedicalBusiness, HomeAndConstructionBusiness, HealthAndBeautyBusiness, ProfessionalService, Dentist, Physician, LegalService, Plumber, Electrician, HVACBusiness, Restaurant, AutoRepair, RealEstateAgent, Store, FinancialService.';

            $userPrompt = SecurityPromptWrapper::wrapUntrustedContent(
                "Business: {$profile->business_name} ({$website->domain})\nCity: {$profile->city}\nCompetitor GBP Categories: {$compStr}\nWebsite Signals: {$snippet}",
                'local_seo_business_context'
            );

            $raw = trim($ai->generateText($systemPrompt, $userPrompt, 'local_seo_category_advisor', [
                'temperature' => 0.2,
                'max_tokens' => 350,
            ]));
            if (preg_match('/\{.*\}/s', $raw, $m)) {
                $decoded = json_decode($m[0], true);
                if (is_array($decoded) && !empty($decoded['primary_category'])) {
                    return [
                        'primary_category' => trim((string) $decoded['primary_category']),
                        'secondary_categories' => is_array($decoded['secondary_categories'] ?? null)
                            ? array_values(array_filter(array_map('trim', $decoded['secondary_categories'])))
                            : [],
                        'service_keyword' => trim((string) ($decoded['service_keyword'] ?? $decoded['primary_category'])),
                        'schema_type' => in_array($decoded['schema_type'] ?? '', LocalBusinessAuditService::SCHEMA_SUBTYPES, true)
                            ? $decoded['schema_type']
                            : 'LocalBusiness',
                        'reason' => trim((string) ($decoded['reason'] ?? '')),
                    ];
                }
            }
        } catch (Throwable) {
            // Gracefully fall back to deterministic taxonomy
        }

        return null;
    }
}
