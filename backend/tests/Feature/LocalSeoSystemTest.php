<?php

namespace Tests\Feature;

use App\Models\AiRecommendation;
use App\Models\CompetitorDomain;
use App\Models\ContentBrief;
use App\Models\CrawledPage;
use App\Models\CrawlJob;
use App\Models\LocalBusinessProfile;
use App\Models\LocalCitation;
use App\Models\LocalCompetitor;
use App\Models\LocalSeoGap;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LocalSeoSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Organization $org;
    private Website $website;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->org = Organization::create([
            'name' => 'Dhaka Local SEO Agency',
            'slug' => 'dhaka-local-' . uniqid(),
            'owner_id' => $this->user->id,
            'billing_plan' => 'agency_internal',
        ]);
        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->user->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        $this->website = Website::create([
            'organization_id' => $this->org->id,
            'name' => 'CareMate BD',
            'domain' => 'carematebd.com',
            'target_url' => 'https://carematebd.com',
            'target_country' => 'BD',
            'preferred_language' => 'en',
            'status' => 'active',
        ]);
    }

    private function authHeaders(?int $orgId = null): array
    {
        return [
            'X-Organization-Id' => (string) ($orgId ?? $this->org->id),
            'Accept' => 'application/json',
        ];
    }

    public function test_profile_crud_gbp_sync_and_local_business_schema_never_fabricates_rating(): void
    {
        // 1. Update profile without rating -> schema MUST NOT include aggregateRating
        $updateRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->putJson("/api/v1/websites/{$this->website->id}/local-seo/profile", [
                'business_name' => 'CareMate Home Healthcare',
                'schema_type' => 'MedicalBusiness',
                'primary_category' => 'Home Health Care Service',
                'secondary_categories' => ['Nursing Agency', 'Physiotherapy Center'],
                'street_address' => 'House 14, Road 11, Banani',
                'city' => 'Dhaka',
                'state_region' => 'Dhaka Division',
                'postal_code' => '1213',
                'country' => 'BD',
                'phone' => '+8801711000111',
                'email' => 'care@carematebd.com',
                'latitude' => 23.7937,
                'longitude' => 90.4066,
                'service_areas' => ['Banani', 'Gulshan', 'Dhanmondi'],
                'services_offered' => ['Home Nursing', 'Physiotherapy', 'Elder Care'],
                'opening_hours' => [
                    ['day' => 'Monday', 'opens' => '08:00', 'closes' => '22:00'],
                ],
            ]);

        $updateRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.profile.schema_type', 'MedicalBusiness')
            ->assertJsonPath('data.profile.city', 'Dhaka');

        $schemaNoRating = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->getJson("/api/v1/websites/{$this->website->id}/local-seo/schema");

        $schemaNoRating->assertOk()
            ->assertJsonPath('data.schema_object.@type', 'MedicalBusiness')
            ->assertJsonMissingPath('data.schema_object.aggregateRating');

        // 2. Sync GBP from live Serper /places -> populates verified rating & review count
        config()->set('competitors.providers.serper.api_key', 'test-serper-key');
        Http::fake([
            'https://google.serper.dev/places' => Http::response([
                'places' => [
                    [
                        'position' => 1,
                        'title' => 'CareMate Home Healthcare',
                        'website' => 'https://carematebd.com',
                        'address' => 'House 14, Road 11, Banani, Dhaka',
                        'phoneNumber' => '+8801711000111',
                        'rating' => 4.8,
                        'ratingCount' => 42,
                        'category' => 'Home Health Care Service',
                        'cid' => 'cid-caremate-123',
                        'latitude' => 23.7937,
                        'longitude' => 90.4066,
                    ],
                ],
            ], 200),
        ]);

        $syncRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/profile/sync-gbp");

        $syncRes->assertOk()
            ->assertJsonPath('data.synced', true)
            ->assertJsonPath('data.profile.gbp_review_count', 42)
            ->assertJsonPath('data.profile.gbp_verified', true);

        // Now schema SHOULD include verified aggregateRating
        $schemaWithRating = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->getJson("/api/v1/websites/{$this->website->id}/local-seo/schema");

        $schemaWithRating->assertOk()
            ->assertJsonPath('data.schema_object.aggregateRating.ratingValue', 4.8)
            ->assertJsonPath('data.schema_object.aggregateRating.reviewCount', 42);
    }

    public function test_competitor_local_gap_analysis_detects_gaps_and_pushes_to_action_plan_idempotently(): void
    {
        // Configure our business with weak reviews/categories so clear competitor gaps are found
        LocalBusinessProfile::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'business_name' => 'CareMate BD',
            'schema_type' => 'MedicalBusiness',
            'primary_category' => 'Home Health Care Service',
            'secondary_categories' => [],
            'street_address' => 'Road 11, Banani',
            'city' => 'Dhaka',
            'country' => 'BD',
            'phone' => '+8801711000111',
            'website_url' => 'https://carematebd.com',
            'gbp_rating' => 3.9,
            'gbp_review_count' => 8,
            'service_areas' => ['Banani', 'Gulshan', 'Uttara'],
            'services_offered' => ['Home Nursing', 'Physiotherapy'],
        ]);

        config()->set('competitors.providers.serper.api_key', 'test-serper-key');
        Http::fake([
            'https://google.serper.dev/places' => Http::response([
                'places' => [
                    [
                        'position' => 1,
                        'title' => 'Dhaka Prime Nursing Care',
                        'website' => 'https://dhakaprimenursing.com',
                        'address' => 'Gulshan 2, Dhaka',
                        'phoneNumber' => '+8801700000001',
                        'rating' => 4.9,
                        'ratingCount' => 165,
                        'category' => 'Home Health Care Service',
                        'cid' => 'rival-1',
                    ],
                    [
                        'position' => 2,
                        'title' => 'HealthBridge Home Care',
                        'website' => 'https://healthbridgebd.com',
                        'address' => 'Banani, Dhaka',
                        'phoneNumber' => '+8801700000002',
                        'rating' => 4.7,
                        'ratingCount' => 120,
                        'category' => 'Nursing Agency',
                        'cid' => 'rival-2',
                    ],
                    [
                        'position' => 3,
                        'title' => 'MediAssist Dhaka',
                        'website' => 'https://mediassistdhaka.com',
                        'address' => 'Dhanmondi, Dhaka',
                        'phoneNumber' => '+8801700000003',
                        'rating' => 4.6,
                        'ratingCount' => 95,
                        'category' => 'Physiotherapy Center',
                        'cid' => 'rival-3',
                    ],
                ],
            ], 200),
            'https://carematebd.com*' => Http::response('<html><head><title>CareMate Home</title></head><body><h1>Welcome</h1></body></html>', 200),
            'https://dhakaprimenursing.com*' => Http::response('<html><head><title>Dhaka Prime Nursing Care</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"LocalBusiness","name":"Dhaka Prime Nursing Care"}</script></head><body><iframe src="https://maps.google.com/maps?q=Dhaka"></iframe><a href="tel:+8801700000001">Call</a></body></html>', 200),
            '*' => Http::response('<html><head><title>Rival</title></head><body></body></html>', 200),
        ]);

        // Run competitor gap analysis with auto_push_action_plan = false first
        $analyzeRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/competitor-gaps/analyze", [
                'keyword' => 'home nursing service',
                'city' => 'Dhaka',
                'country' => 'BD',
                'auto_push_action_plan' => false,
                'skip_external_http' => false,
            ]);

        $analyzeRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.competitors_analyzed', 3)
            ->assertJsonPath('data.pushed_to_action_plan', 0);

        $this->assertGreaterThanOrEqual(4, $analyzeRes->json('data.gaps_found'));
        $this->assertDatabaseCount('local_competitors', 3);

        $gaps = LocalSeoGap::where('website_id', $this->website->id)->get();
        $gapKeys = $gaps->pluck('gap_key')->all();
        $this->assertContains('map_pack_top3_visibility', $gapKeys);
        $this->assertContains('google_reviews_velocity_gap', $gapKeys);
        $this->assertContains('google_star_rating_gap', $gapKeys);
        $this->assertContains('gbp_category_gap', $gapKeys);

        // Verify every gap includes concrete solution & numbered step-by-step plan
        foreach ($gaps as $g) {
            $this->assertNotEmpty($g->how_to_solve);
            $this->assertIsArray($g->step_by_step_plan);
            $this->assertGreaterThanOrEqual(2, count($g->step_by_step_plan));
        }

        // Push single gap to SEO Action Plan
        $firstGap = $gaps->first();
        $pushOne = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/gaps/{$firstGap->id}/push-action-plan");

        $pushOne->assertStatus(201)
            ->assertJsonPath('data.recommendation.category', 'local_seo');

        $firstRecId = $pushOne->json('data.recommendation.id');
        $this->assertNotNull($firstRecId);

        // Push ALL gaps to SEO Action Plan -> must NOT duplicate the already pushed gap
        $pushAll = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/gaps/push-all-action-plan");

        $pushAll->assertStatus(201);
        $this->assertEquals($gaps->count(), AiRecommendation::where('website_id', $this->website->id)->where('category', 'local_seo')->count());

        // Sending a gap to Content Studio creates a ContentBrief
        $briefRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/gaps/{$firstGap->id}/send-content-studio");

        $briefRes->assertStatus(201);
        $this->assertDatabaseHas('content_briefs', [
            'id' => $briefRes->json('data.brief.id'),
            'website_id' => $this->website->id,
        ]);
    }

    public function test_geogrid_scan_computes_solv_and_map_ranks(): void
    {
        LocalBusinessProfile::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'business_name' => 'CareMate BD',
            'city' => 'Dhaka',
            'country' => 'BD',
            'website_url' => 'https://carematebd.com',
        ]);

        config()->set('competitors.providers.serper.api_key', 'test-serper-key');
        Http::fake([
            'https://google.serper.dev/places' => Http::sequence()
                // Zone 1: Banani -> Rank #2 (in Top 3)
                ->push([
                    'places' => [
                        ['position' => 1, 'title' => 'Rival One', 'rating' => 4.8, 'ratingCount' => 50],
                        ['position' => 2, 'title' => 'CareMate BD', 'website' => 'https://carematebd.com', 'rating' => 4.7, 'ratingCount' => 40],
                    ],
                ], 200)
                // Zone 2: Gulshan -> Rank #5 (outside Top 3)
                ->push([
                    'places' => [
                        ['position' => 1, 'title' => 'Rival A'],
                        ['position' => 2, 'title' => 'Rival B'],
                        ['position' => 3, 'title' => 'Rival C'],
                        ['position' => 4, 'title' => 'Rival D'],
                        ['position' => 5, 'title' => 'CareMate BD', 'website' => 'https://carematebd.com'],
                    ],
                ], 200),
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/geogrid/scan", [
                'keyword' => 'home nursing',
                'areas' => ['Banani', 'Gulshan'],
                'country' => 'BD',
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.total_points', 2)
            ->assertJsonPath('data.top3_count', 1)
            ->assertJsonPath('data.solv_pct', 50)
            ->assertJsonPath('data.avg_map_rank', 3.5);
    }

    public function test_citations_nap_consistency_detects_exact_mismatches(): void
    {
        LocalBusinessProfile::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'business_name' => 'CareMate BD',
            'street_address' => 'House 14, Road 11, Banani',
            'city' => 'Dhaka',
            'country' => 'BD',
            'phone' => '+8801711000111',
        ]);

        // Seeding default BD citations
        $listRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->getJson("/api/v1/websites/{$this->website->id}/local-seo/citations");

        $listRes->assertOk();
        $items = $listRes->json('data.items');
        $this->assertNotEmpty($items);
        $firstId = $items[0]['id'];

        // Update with mismatched phone -> status automatically flips to 'mismatch' and flags 'phone'
        $mismatchRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->patchJson("/api/v1/websites/{$this->website->id}/local-seo/citations/{$firstId}", [
                'status' => 'listed',
                'found_name' => 'CareMate BD',
                'found_address' => 'House 14, Road 11, Banani',
                'found_phone' => '+8801999888777',
            ]);

        $mismatchRes->assertOk()
            ->assertJsonPath('data.status', 'mismatch')
            ->assertJsonPath('data.mismatch_fields.0', 'phone');

        // Fix phone -> becomes 'listed' with 100% NAP match
        $fixedRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->patchJson("/api/v1/websites/{$this->website->id}/local-seo/citations/{$firstId}", [
                'status' => 'listed',
                'found_name' => 'CareMate BD',
                'found_address' => 'House 14, Road 11, Banani',
                'found_phone' => '+8801711000111',
            ]);

        $fixedRes->assertOk()
            ->assertJsonPath('data.status', 'listed')
            ->assertJsonPath('data.nap_match_score', 100);
    }

    public function test_reviews_ai_reply_and_hyperlocal_landing_pages_studio_bridge(): void
    {
        LocalBusinessProfile::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'business_name' => 'CareMate BD',
            'primary_category' => 'Home Health Care Service',
            'city' => 'Dhaka',
            'country' => 'BD',
            'phone' => '+8801711000111',
        ]);

        // Log review & draft reply
        $revRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/reviews", [
                'source' => 'google',
                'reviewer_name' => 'Rafiq Hasan',
                'rating' => 5,
                'review_text' => 'Very punctual and professional nurse for my father in Banani!',
            ]);

        $revRes->assertStatus(201)
            ->assertJsonPath('data.sentiment', 'positive');

        $reviewId = $revRes->json('data.id');

        $replyRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/reviews/{$reviewId}/ai-reply");

        $replyRes->assertOk()
            ->assertJsonPath('data.reply_status', 'drafted');
        $this->assertNotEmpty($replyRes->json('data.ai_suggested_reply'));

        // Seed one existing crawled page covering Home Nursing in Banani
        $crawlJob = CrawlJob::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'status' => 'completed',
            'pages_crawled' => 1,
        ]);

        CrawledPage::create([
            'crawl_job_id' => $crawlJob->id,
            'website_id' => $this->website->id,
            'url' => 'https://carematebd.com/home-nursing-banani',
            'url_hash' => hash('sha256', 'https://carematebd.com/home-nursing-banani'),
            'status_code' => 200,
            'page_title' => 'Home Nursing in Banani | CareMate BD',
            'word_count' => 850,
            'crawled_at' => now(),
        ]);

        // Generate 2x2 matrix -> 1 covered (Home Nursing + Banani), 1 weak (Physiotherapy + Banani), 2 missing (Gulshan)
        $matrixRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/landing-pages/generate", [
                'services' => ['Home Nursing', 'Physiotherapy'],
                'areas' => ['Banani', 'Gulshan'],
            ]);

        $matrixRes->assertStatus(201)
            ->assertJsonPath('data.total_planned', 4)
            ->assertJsonPath('data.covered_count', 1)
            ->assertJsonPath('data.missing_count', 2);

        $missingPage = collect($matrixRes->json('data.items'))->firstWhere('coverage_status', 'missing');
        $this->assertNotNull($missingPage);

        // Send missing local landing page to Content Studio
        $studioRes = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/landing-pages/{$missingPage['id']}/send-content-studio");

        $studioRes->assertStatus(201);
        $this->assertDatabaseHas('content_briefs', [
            'id' => $studioRes->json('data.brief.id'),
            'website_id' => $this->website->id,
        ]);
    }

    public function test_tenant_isolation_and_viewer_rbac_enforcement(): void
    {
        // Viewer inside same org can read overview, but CANNOT run competitor gap analysis or edit profile
        $viewer = User::factory()->create();
        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $viewer->id,
            'role' => OrganizationMember::ROLE_VIEWER,
        ]);

        $this->actingAs($viewer)
            ->withHeaders($this->authHeaders())
            ->getJson("/api/v1/websites/{$this->website->id}/local-seo/overview")
            ->assertOk();

        $this->actingAs($viewer)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/competitor-gaps/analyze", [
                'keyword' => 'home nursing',
                'skip_external_http' => true,
            ])
            ->assertStatus(403);

        // User from another org gets 403 even on read
        $otherUser = User::factory()->create();
        $otherOrg = Organization::create([
            'name' => 'Other Org',
            'slug' => 'other-org-' . uniqid(),
            'owner_id' => $otherUser->id,
            'billing_plan' => 'free',
        ]);
        OrganizationMember::create([
            'organization_id' => $otherOrg->id,
            'user_id' => $otherUser->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        $this->actingAs($otherUser)
            ->withHeaders($this->authHeaders($otherOrg->id))
            ->getJson("/api/v1/websites/{$this->website->id}/local-seo/overview")
            ->assertStatus(403);
    }

    public function test_brand_name_query_and_dhaka_us_mismatch_auto_heals_enriches_tracked_rivals_and_recommends_exact_gbp_categories(): void
    {
        // Simulate exact user scenario: CareMate BD, empty primary category, Dhaka + wrong default US country, tracked rival caregiverservicebd.com
        LocalBusinessProfile::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'business_name' => 'CareMate BD',
            'schema_type' => 'LocalBusiness',
            'primary_category' => null,
            'secondary_categories' => [],
            'city' => 'Dhaka',
            'country' => 'US',
            'website_url' => 'https://carematebd.com',
        ]);

        CompetitorDomain::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'display_name' => 'caregiverservicebd.com',
            'domain' => 'caregiverservicebd.com',
            'is_active' => true,
        ]);

        config()->set('competitors.providers.serper.api_key', 'test-serper-key');
        Http::fake([
            'https://google.serper.dev/places' => Http::response([
                'places' => [
                    [
                        'position' => 1,
                        'title' => 'Caregiver Service BD',
                        'website' => 'https://caregiverservicebd.com',
                        'address' => 'Gulshan 1, Dhaka',
                        'phoneNumber' => '+8801700001111',
                        'rating' => 4.8,
                        'ratingCount' => 84,
                        'category' => 'Home health care service',
                        'cid' => 'cgbd-1',
                    ],
                    [
                        'position' => 2,
                        'title' => 'Dhaka Home Nursing Agency',
                        'website' => 'https://dhakahomenursing.com',
                        'address' => 'Banani, Dhaka',
                        'phoneNumber' => '+8801700002222',
                        'rating' => 4.7,
                        'ratingCount' => 55,
                        'category' => 'Nursing agency',
                        'cid' => 'dhn-2',
                    ],
                ],
            ], 200),
            'https://carematebd.com*' => Http::response('<html><head><title>CareMate BD - Home Caregiver & Nursing</title></head><body><h1>CareMate BD</h1></body></html>', 200),
            'https://caregiverservicebd.com*' => Http::response('<html><head><title>Caregiver Service in Dhaka</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"LocalBusiness","name":"Caregiver Service BD"}</script></head><body><iframe src="https://www.google.com/maps/embed?pb=1"></iframe><a href="tel:+8801700001111">Call</a></body></html>', 200),
            '*' => Http::response('<html><head><title>Nursing Dhaka</title></head><body></body></html>', 200),
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders($this->authHeaders())
            ->postJson("/api/v1/websites/{$this->website->id}/local-seo/competitor-gaps/analyze", [
                'keyword' => 'CareMate BD',
                'city' => 'Dhaka',
                'country' => 'US',
                'auto_push_action_plan' => true,
            ]);

        $res->assertOk()
            ->assertJsonPath('data.country', 'BD')
            ->assertJsonPath('data.keyword_auto_adjusted', true)
            ->assertJsonPath('data.category_advice.recommended_primary_category', 'Home health care service');

        // Verify tracked rival caregiverservicebd.com is enriched (no longer blank)
        $rival = LocalCompetitor::where('website_id', $this->website->id)
            ->where('domain', 'caregiverservicebd.com')
            ->first();
        $this->assertNotNull($rival);
        $this->assertEquals('Home health care service', $rival->primary_category);
        $this->assertEquals(84, $rival->review_count);
        $this->assertTrue((bool) $rival->has_local_schema);
        $this->assertTrue((bool) $rival->has_embedded_map);

        // Verify GBP Category Gap NEVER contains placeholder text and includes exact recommended categories & competitor breakdown
        $catGap = LocalSeoGap::where('website_id', $this->website->id)
            ->where('gap_key', 'gbp_category_gap')
            ->first();
        $this->assertNotNull($catGap);
        $this->assertStringNotContainsString('Primary GBP category not configured', $catGap->competitor_benchmark);
        $this->assertStringContainsString('Home health care service', $catGap->title);
        $this->assertStringContainsString('Home health care service', $catGap->how_to_solve);
        $this->assertEquals('Home health care service', $catGap->evidence['recommended_primary_category'] ?? null);
        $this->assertNotEmpty($catGap->evidence['recommended_secondary_categories'] ?? []);
        $this->assertNotEmpty($catGap->evidence['competitor_category_breakdown'] ?? []);
    }
}
