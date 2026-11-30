<?php

namespace Tests\Feature;

use App\Models\AiRecommendation;
use App\Models\ContentBrief;
use App\Models\CrawledPage;
use App\Models\CrawlJob;
use App\Models\InternalLinkSuggestion;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TechnicalOnPageSeoTest extends TestCase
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
            'name' => 'Tech SEO Agency',
            'slug' => 'tech-seo-' . uniqid(),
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

    private function headers(?int $orgId = null): array
    {
        return [
            'X-Organization-Id' => (string) ($orgId ?? $this->org->id),
            'Accept' => 'application/json',
        ];
    }

    public function test_core_web_vitals_psi_audit_honest_fallback_and_action_plan_push(): void
    {
        // 1. Live PSI v5 response
        Http::fake([
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed*' => Http::response([
                'lighthouseResult' => [
                    'finalDisplayedUrl' => 'https://carematebd.com/',
                    'lighthouseVersion' => '12.0.0',
                    'categories' => [
                        'performance' => ['score' => 0.62],
                        'seo' => ['score' => 0.91],
                        'accessibility' => ['score' => 0.88],
                        'best-practices' => ['score' => 0.95],
                    ],
                    'audits' => [
                        'largest-contentful-paint' => ['numericValue' => 3420],
                        'first-contentful-paint' => ['numericValue' => 1650],
                        'cumulative-layout-shift' => ['numericValue' => 0.08],
                        'total-blocking-time' => ['numericValue' => 280],
                        'speed-index' => ['numericValue' => 3100],
                        'server-response-time' => ['numericValue' => 450],
                        'render-blocking-resources' => [
                            'title' => 'Eliminate render-blocking resources',
                            'score' => 0.35,
                            'description' => 'Resources are blocking the first paint.',
                            'details' => [
                                'type' => 'opportunity',
                                'overallSavingsMs' => 840,
                                'overallSavingsBytes' => 48000,
                            ],
                        ],
                    ],
                ],
                'loadingExperience' => [
                    'overall_category' => 'AVERAGE',
                    'metrics' => [
                        'INTERACTION_TO_NEXT_PAINT' => ['percentile' => 190, 'category' => 'FAST'],
                        'LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 3100, 'category' => 'AVERAGE'],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/cwv/run", [
                'url' => 'https://carematebd.com',
                'strategy' => 'mobile',
                'force_refresh' => true,
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.data_source', 'pagespeed_insights_v5')
            ->assertJsonPath('data.performance_score', 62)
            ->assertJsonPath('data.seo_score', 91)
            ->assertJsonPath('data.cwv_status', 'needs_improvement')
            ->assertJsonPath('data.inp_ms', 190);

        $auditId = $res->json('data.id');

        // Push CWV audit to SEO Action Plan (idempotent)
        $pushRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/cwv/{$auditId}/push-action-plan");

        $pushRes->assertStatus(201)
            ->assertJsonPath('data.recommendation.category', 'technical');
    }

    public function test_core_web_vitals_honest_live_html_fallback_never_fabricates_lighthouse_scores(): void
    {
        Http::fake([
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'https://carematebd.com*' => Http::response('<html><head><script src="/app.js"></script><meta name="viewport" content="width=device-width"></head><body><img src="/hero.jpg"></body></html>', 200),
        ]);

        $fallbackRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/cwv/run", [
                'url' => 'https://carematebd.com/services',
                'strategy' => 'desktop',
                'force_refresh' => true,
            ]);

        $fallbackRes->assertStatus(201)
            ->assertJsonPath('data.data_source', 'live_html_diagnostics')
            ->assertJsonPath('data.performance_score', null)
            ->assertJsonPath('data.lcp_ms', null);
    }

    public function test_onpage_seo_grader_benchmarks_serp_rivals_extracts_missing_terms_and_pushes_fixes(): void
    {
        config()->set('competitors.providers.serper.api_key', 'test-serper-key');

        Http::fake([
            'https://carematebd.com*' => Http::response(
                '<html><head><title>CareMate Home</title><meta name="viewport" content="width=device-width"></head><body><h1>Welcome to CareMate</h1><p>We provide home nursing service for families.</p><img src="/nurse.jpg"></body></html>',
                200
            ),
            'https://google.serper.dev/search' => Http::response([
                'organic' => [
                    ['position' => 1, 'title' => 'Best Home Nursing Service Dhaka', 'link' => 'https://rival1.com/home-nursing'],
                    ['position' => 2, 'title' => '24/7 Home Nursing Care Dhaka', 'link' => 'https://rival2.com/nursing-dhaka'],
                ],
            ], 200),
            'https://rival1.com/*' => Http::response(
                '<html><head><title>Home Nursing Dhaka</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"Service","name":"Home Nursing"}</script></head><body><h1>Home Nursing Service Dhaka</h1><h2>Certified Caregiver & Postoperative Recovery</h2><p>' . str_repeat('Certified nurse postoperative patient monitoring medication management physiotherapy elderly companion care dhaka. ', 12) . '</p></body></html>',
                200
            ),
            'https://rival2.com/*' => Http::response(
                '<html><head><title>Nursing Care Dhaka</title></head><body><h1>24/7 Home Nursing Dhaka</h1><h2>Postoperative Medication Management & Physiotherapy</h2><p>' . str_repeat('Trained certified nurse postoperative patient monitoring medication management physiotherapy elder care dhaka. ', 12) . '</p></body></html>',
                200
            ),
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/onpage/analyze", [
                'url' => 'https://carematebd.com/home-nursing',
                'target_keyword' => 'home nursing service dhaka',
                'country' => 'BD',
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.data_source', 'live_html_and_serp')
            ->assertJsonPath('data.serp_benchmark.competitors_analyzed', 2);

        $missingTerms = collect($res->json('data.missing_semantic_terms'))->pluck('term')->all();
        $this->assertNotEmpty($missingTerms);
        $this->assertNotEmpty($res->json('data.recommended_rewrites.recommended_title'));
        $this->assertCount(16, $res->json('data.checklist'));

        $auditId = $res->json('data.id');

        // Push to SEO Action Plan
        $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/onpage/{$auditId}/push-action-plan")
            ->assertStatus(201)
            ->assertJsonPath('data.recommendation.category', 'content');

        // Send to Content Studio
        $studioRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/onpage/{$auditId}/send-content-studio")
            ->assertStatus(201);

        $this->assertDatabaseHas('content_briefs', [
            'id' => $studioRes->json('data.brief.id'),
            'website_id' => $this->website->id,
        ]);
    }

    public function test_internal_linking_optimizer_detects_orphans_and_pushes_to_action_plan(): void
    {
        $job = CrawlJob::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'status' => 'completed',
            'pages_crawled' => 3,
        ]);

        CrawledPage::create([
            'crawl_job_id' => $job->id,
            'website_id' => $this->website->id,
            'url' => 'https://carematebd.com/',
            'url_hash' => hash('sha256', 'https://carematebd.com/'),
            'status_code' => 200,
            'page_title' => 'CareMate BD — Home Nursing & Physiotherapy in Dhaka',
            'h1_tags' => ['Home Nursing & Caregiver Services'],
            'in_degree' => 5,
            'depth' => 0,
            'word_count' => 900,
            'internal_links' => ['https://carematebd.com/services'],
            'crawled_at' => now(),
        ]);

        CrawledPage::create([
            'crawl_job_id' => $job->id,
            'website_id' => $this->website->id,
            'url' => 'https://carematebd.com/home-nursing-dhaka',
            'url_hash' => hash('sha256', 'https://carematebd.com/home-nursing-dhaka'),
            'status_code' => 200,
            'page_title' => '24/7 Home Nursing Care in Dhaka | CareMate BD',
            'h1_tags' => ['24/7 Home Nursing Care in Dhaka'],
            'in_degree' => 0, // Orphan page!
            'depth' => 2,
            'word_count' => 750,
            'internal_links' => [],
            'crawled_at' => now(),
        ]);

        $scanRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/internal-links/scan");

        $scanRes->assertStatus(201)
            ->assertJsonPath('data.orphan_pages_found', 1);
        $this->assertGreaterThanOrEqual(1, $scanRes->json('data.suggestions_generated'));

        $suggestionId = $scanRes->json('data.items.0.id');

        $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/internal-links/{$suggestionId}/push-action-plan")
            ->assertStatus(201)
            ->assertJsonPath('data.recommendation.category', 'links');

        $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->patchJson("/api/v1/websites/{$this->website->id}/tech-onpage/internal-links/{$suggestionId}", [
                'status' => 'applied',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'applied');
    }

    public function test_universal_schema_builder_live_validator_and_robots_sitemap_simulator(): void
    {
        // 1. Build & save FAQPage JSON-LD
        $genRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/schemas/generate", [
                'schema_type' => 'FAQPage',
                'name' => 'Home Nursing FAQ',
                'payload' => [
                    'questions' => [
                        ['question' => 'Do you provide 24/7 home nurses in Dhaka?', 'answer' => 'Yes, certified nurses are available 24/7 across Dhaka.'],
                    ],
                ],
                'save' => true,
            ]);

        $genRes->assertStatus(201)
            ->assertJsonPath('data.schema_object.@type', 'FAQPage')
            ->assertJsonPath('data.schema_object.mainEntity.0.name', 'Do you provide 24/7 home nurses in Dhaka?');

        // 2. Validate live URL schemas & inspect robots.txt + XML sitemap
        Http::fake([
            'https://carematebd.com' => Http::response(
                '<html><head><script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"CareMate BD","url":"https://carematebd.com"}</script></head><body></body></html>',
                200
            ),
            'https://carematebd.com/robots.txt' => Http::response(
                "User-agent: *\nAllow: /\nDisallow: /wp-admin/\n\nUser-agent: GPTBot\nDisallow: /\n\nSitemap: https://carematebd.com/sitemap.xml",
                200
            ),
            'https://carematebd.com/sitemap.xml' => Http::response(
                '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://carematebd.com/</loc></url><url><loc>https://carematebd.com/home-nursing</loc></url></urlset>',
                200
            ),
        ]);

        $valRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/schemas/validate-url", [
                'url' => 'https://carematebd.com',
            ]);

        $valRes->assertOk()
            ->assertJsonPath('data.all_valid', true)
            ->assertJsonPath('data.schemas_found.0.type', 'Organization');

        // Robots simulator: Googlebot blocked on /wp-admin/
        $robGoogle = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/robots-sitemap/inspect", [
                'test_path' => '/wp-admin/edit.php',
                'user_agent' => 'Googlebot',
            ]);

        $robGoogle->assertOk()
            ->assertJsonPath('data.simulation.allowed', false)
            ->assertJsonPath('data.sitemap.valid', true)
            ->assertJsonPath('data.sitemap.urls_count', 2);

        // Robots simulator: GPTBot blocked on /
        $robGpt = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/robots-sitemap/inspect", [
                'test_path' => '/home-nursing',
                'user_agent' => 'GPTBot',
            ]);

        $robGpt->assertOk()
            ->assertJsonPath('data.simulation.allowed', false);
    }

    public function test_tenant_isolation_and_viewer_rbac_enforcement(): void
    {
        $viewer = User::factory()->create();
        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $viewer->id,
            'role' => OrganizationMember::ROLE_VIEWER,
        ]);

        $this->actingAs($viewer)
            ->withHeaders($this->headers())
            ->getJson("/api/v1/websites/{$this->website->id}/tech-onpage/overview")
            ->assertOk();

        $this->actingAs($viewer)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/tech-onpage/cwv/run", [
                'skip_external_http' => true,
            ])
            ->assertStatus(403);

        $otherUser = User::factory()->create();
        $otherOrg = Organization::create([
            'name' => 'Foreign Org',
            'slug' => 'foreign-org-' . uniqid(),
            'owner_id' => $otherUser->id,
            'billing_plan' => 'free',
        ]);
        OrganizationMember::create([
            'organization_id' => $otherOrg->id,
            'user_id' => $otherUser->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        $this->actingAs($otherUser)
            ->withHeaders($this->headers($otherOrg->id))
            ->getJson("/api/v1/websites/{$this->website->id}/tech-onpage/overview")
            ->assertStatus(403);
    }
}
