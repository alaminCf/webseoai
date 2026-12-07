<?php

namespace Tests\Feature;

use App\Models\CompetitorContentGap;
use App\Models\CompetitorKeyword;
use App\Models\ContentArticle;
use App\Models\CrawledPage;
use App\Models\CrawlJob;
use App\Models\KiKeyword;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SearchPerformanceRecord;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteIntegration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContentStudioProTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $editor;
    private Organization $org;
    private Website $website;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->editor = User::factory()->create();

        $this->org = Organization::create([
            'name' => 'CareMate Studio Org',
            'slug' => 'caremate-studio-org',
            'billing_plan' => 'agency',
        ]);

        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->owner->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->editor->id,
            'role' => OrganizationMember::ROLE_EDITOR,
        ]);

        $this->website = Website::create([
            'organization_id' => $this->org->id,
            'name' => 'CareMate BD',
            'domain' => 'carematebd.com',
            'target_url' => 'https://carematebd.com',
            'platform' => Website::PLATFORM_WORDPRESS,
            'target_country' => 'BD',
            'preferred_language' => 'en',
        ]);
    }

    private function headers(): array
    {
        return ['X-Organization-Id' => (string) $this->org->id];
    }

    public function test_keyword_opportunities_aggregates_competitor_gaps_keyword_intel_and_gsc(): void
    {
        CompetitorContentGap::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'topic' => 'Post-Surgery Home Nursing Checklist',
            'suggested_title' => 'Post-Surgery Home Nursing Checklist for Dhaka Families',
            'primary_keyword' => 'post surgery home nursing dhaka',
            'secondary_keywords' => ['home nurse after surgery', 'recovery care at home'],
            'search_intent' => 'informational',
            'rationale' => 'Top local competitors publish detailed recovery checklists.',
            'priority' => 'high',
            'status' => 'open',
        ]);

        CompetitorKeyword::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'keyword' => 'elderly caregiver cost in dhaka',
            'country' => 'BD',
            'language' => 'en',
            'search_volume' => 1900,
            'keyword_difficulty' => 28,
            'search_intent' => 'commercial',
            'competitor_positions' => ['rivalcare.com' => 2, 'dhakamed.com' => 4],
            'gap_type' => CompetitorKeyword::GAP_MISSING,
            'opportunity_score' => 88.5,
            'last_updated_at' => now(),
        ]);

        KiKeyword::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'keyword' => '24 hour home nurse banani',
            'normalized_keyword' => '24 hour home nurse banani',
            'country' => 'BD',
            'language' => 'en',
            'search_volume' => 880,
            'keyword_difficulty' => 22,
            'search_intent' => 'transactional',
            'opportunity_score' => 81.0,
        ]);

        SearchPerformanceRecord::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'property_id' => 'sc-domain:carematebd.com',
            'date' => now()->subDays(2)->toDateString(),
            'page' => 'https://carematebd.com/services',
            'query' => 'physiotherapy at home gulshan',
            'country' => 'BGD',
            'device' => 'MOBILE',
            'clicks' => 5,
            'impressions' => 320,
            'ctr' => 0.0156,
            'position' => 11.4,
        ]);

        $res = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->getJson("/api/v1/websites/{$this->website->id}/content/keyword-opportunities");

        $res->assertStatus(200)
            ->assertJsonPath('data.total_opportunities', 4)
            ->assertJsonPath('data.counts_by_source.competitor_content_gap', 1)
            ->assertJsonPath('data.counts_by_source.competitor_keyword', 1)
            ->assertJsonPath('data.counts_by_source.keyword_intelligence', 1)
            ->assertJsonPath('data.counts_by_source.gsc_refresh', 1);
    }

    public function test_brand_kit_and_one_click_natural_blog_generation_with_seo_and_banner(): void
    {
        // Save company brand kit with logo & brand colors
        $kitRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->putJson("/api/v1/websites/{$this->website->id}/content/brand-kit", [
                'brand_name' => 'CareMate BD',
                'logo_url' => 'https://carematebd.com/logo.png',
                'primary_color' => '#10b981',
                'accent_color' => '#0ea5e9',
                'author_name' => 'Dr. Farhana Rahman',
                'blog_base_path' => '/blog',
                'default_banner_template' => 'modern_split',
            ]);

        $kitRes->assertStatus(200)
            ->assertJsonPath('data.brand_name', 'CareMate BD')
            ->assertJsonPath('data.logo_url', 'https://carematebd.com/logo.png')
            ->assertJsonPath('data.default_banner_template', 'modern_split');

        // Seed a crawled page for automatic internal link weaving
        $job = CrawlJob::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'status' => CrawlJob::STATUS_COMPLETED,
            'pages_crawled' => 1,
        ]);
        CrawledPage::create([
            'crawl_job_id' => $job->id,
            'website_id' => $this->website->id,
            'url' => 'https://carematebd.com/home-nursing',
            'url_hash' => hash('sha256', 'https://carematebd.com/home-nursing'),
            'status_code' => 200,
            'page_title' => '24/7 Home Nursing Services in Dhaka',
            'word_count' => 700,
        ]);

        // 1-Click generate full natural blog from a competitor keyword
        $genRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/content/generate-blog", [
                'keyword' => 'elderly caregiver cost in dhaka',
                'search_intent' => 'commercial',
                'target_word_count' => 600,
                'source_type' => 'competitor_keyword',
                'skip_live_serp' => true,
            ]);

        $genRes->assertStatus(201)
            ->assertJsonPath('data.article.status', ContentArticle::STATUS_DRAFT)
            ->assertJsonPath('data.article.banner_config.logo_url', 'https://carematebd.com/logo.png')
            ->assertJsonPath('data.article.banner_config.template', 'modern_split');

        $articleId = $genRes->json('data.article.id');
        $body = (string) $genRes->json('data.article.content_body');
        $this->assertStringNotContainsString('Deterministic studio analysis complete', $body);
        $this->assertStringContainsString('## ', $body);
        $this->assertGreaterThanOrEqual(450, (int) $genRes->json('data.article.word_count'));
        $this->assertGreaterThanOrEqual(80, (int) $genRes->json('data.article.seo_score'));
        $this->assertNotEmpty($genRes->json('data.article.json_ld_schema'));
        $this->assertGreaterThan(85, (int) $genRes->json('data.article.naturalness_score'));
        $this->assertEquals('elderly_care', $genRes->json('data.article.banner_config.graphic_theme'));

        // Save custom rendered banner image & run AI Assist (humanize + inject links)
        $fakePngDataUri = 'data:image/png;base64,' . base64_encode(str_repeat('PNGDATA1234567890', 10));
        $bannerRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$articleId}/banner", [
                'banner_config' => ['template' => 'editorial_dark', 'headline' => 'Elderly Caregiver Cost in Dhaka'],
                'banner_image_data' => $fakePngDataUri,
            ]);
        $bannerRes->assertStatus(200)
            ->assertJsonPath('data.banner_image_data', $fakePngDataUri);

        $assistRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$articleId}/assist", [
                'action' => 'inject_links',
            ]);
        $assistRes->assertStatus(200);
        $this->assertStringContainsString('https://carematebd.com/home-nursing', (string) $assistRes->json('data.article.content_body'));

        // Live SEO evaluation endpoint
        $evalRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$articleId}/evaluate-seo", [
                'title' => 'Elderly Caregiver Cost in Dhaka: Honest 2026 Breakdown',
                'meta_description' => 'Compare elderly caregiver cost in Dhaka with transparent daily and monthly pricing, nurse qualifications, and a family checklist.',
                'content_body' => $assistRes->json('data.article.content_body'),
                'target_keyword' => 'elderly caregiver cost in dhaka',
            ]);
        $evalRes->assertStatus(200)
            ->assertJsonStructure(['data' => ['seo_score', 'naturalness_score', 'checklist', 'semantic_terms']]);
    }

    public function test_permission_gated_one_click_publish_to_wordpress_shopify_and_webhook(): void
    {
        $fakePngDataUri = 'data:image/png;base64,' . base64_encode(str_repeat('FAKEBANNERIMAGEBYTES', 12));

        $article = ContentArticle::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'created_by' => $this->owner->id,
            'title' => 'Elderly Caregiver Cost in Dhaka: Complete Guide',
            'slug' => 'elderly-caregiver-cost-in-dhaka',
            'target_keyword' => 'elderly caregiver cost in dhaka',
            'meta_description' => 'Transparent guide to elderly caregiver cost in Dhaka.',
            'content_body' => "## Monthly Caregiver Rates\n\nReal practical guidance for families.\n\n## Frequently Asked Questions\n\n### How much does a caregiver cost?\nRates vary by shift.",
            'word_count' => 28,
            'search_intent' => 'commercial',
            'category' => 'Buyer Guides',
            'tags' => ['elderly care', 'dhaka'],
            'banner_image_data' => $fakePngDataUri,
            'json_ld_schema' => '{"@context":"https://schema.org","@type":"BlogPosting"}',
            'status' => ContentArticle::STATUS_APPROVED,
            'version' => 1,
        ]);

        // 1. Editor without publish permission is blocked (403)
        $this->actingAs($this->editor)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$article->id}/publish", [
                'permission_granted' => true,
                'channel' => 'wordpress_rest',
            ])->assertStatus(403);

        // 2. Owner without explicit permission_granted = true is blocked (422)
        $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$article->id}/publish", [
                'permission_granted' => false,
                'channel' => 'wordpress_rest',
            ])->assertStatus(422);

        // 3. Connect WordPress & verify 1-Click live publish uploads banner + creates live post
        WebsiteIntegration::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'provider' => WebsiteIntegration::PROVIDER_WORDPRESS,
            'status' => WebsiteIntegration::STATUS_CONNECTED,
            'encrypted_credentials' => [
                'site_url' => 'https://carematebd.com',
                'username' => 'admin',
                'application_password' => 'xxxx-xxxx-xxxx',
            ],
        ]);

        Http::fake([
            'https://carematebd.com/wp-json/wp/v2/media' => Http::response(['id' => 901, 'source_url' => 'https://carematebd.com/wp-content/uploads/banner.png'], 201),
            'https://carematebd.com/wp-json/wp/v2/media/901' => Http::response(['id' => 901], 200),
            'https://carematebd.com/wp-json/wp/v2/posts' => Http::response([
                'id' => 442,
                'link' => 'https://carematebd.com/blog/elderly-caregiver-cost-in-dhaka/',
                'status' => 'publish',
            ], 201),
        ]);

        $pubRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$article->id}/publish", [
                'permission_granted' => true,
                'channel' => 'wordpress_rest',
                'publish_status' => 'publish',
                'include_schema' => true,
                'upload_banner' => true,
            ]);

        $pubRes->assertStatus(201)
            ->assertJsonPath('data.success', true)
            ->assertJsonPath('data.banner_uploaded', true)
            ->assertJsonPath('data.featured_media_id', 901)
            ->assertJsonPath('data.published_url', 'https://carematebd.com/blog/elderly-caregiver-cost-in-dhaka/')
            ->assertJsonPath('data.article.status', ContentArticle::STATUS_PUBLISHED);

        // 4. Calendar endpoint reflects published article
        $calRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->getJson("/api/v1/websites/{$this->website->id}/content/calendar");

        $calRes->assertStatus(200)
            ->assertJsonPath('data.counts.published', 1);
    }

    public function test_custom_website_admin_panel_auto_login_csrf_and_multipart_blog_publish(): void
    {
        $fakePngDataUri = 'data:image/png;base64,' . base64_encode(str_repeat('CAREBANNERPNG1234', 12));

        $article = ContentArticle::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'created_by' => $this->owner->id,
            'title' => 'Best Caregiver Service in Dhaka: Trusted Guide',
            'slug' => 'best-caregiver-service-in-dhaka',
            'target_keyword' => 'best caregiver service in dhaka',
            'meta_description' => 'Find the best caregiver service in Dhaka with verified staff.',
            'content_body' => "## Why Families Trust Home Care\n\nPractical caregiver guide.",
            'word_count' => 10,
            'search_intent' => 'commercial',
            'category' => 'Care & Wellness',
            'tags' => ['caregiver', 'dhaka'],
            'banner_image_data' => $fakePngDataUri,
            'json_ld_schema' => '{"@context":"https://schema.org","@type":"BlogPosting"}',
            'status' => ContentArticle::STATUS_APPROVED,
            'version' => 1,
        ]);

        // Save encrypted Custom Website Admin Login credentials (with login_url + blog_post_url)
        WebsiteIntegration::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'provider' => WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK,
            'status' => WebsiteIntegration::STATUS_PENDING,
            'encrypted_credentials' => [
                'auth_type' => 'admin_login',
                'username' => 'admin@carematebd.com',
                'password' => 'SecretAdminPass!',
                'login_url' => 'https://carematebd.com/admin/login',
                'blog_post_url' => 'https://carematebd.com/admin/blogs',
            ],
        ]);

        // Verify publishing channels list surfaces Admin Login channel as ready/connected
        $chRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->getJson("/api/v1/websites/{$this->website->id}/content/publishing-channels");

        $chRes->assertStatus(200)
            ->assertJsonPath('data.any_connected', true)
            ->assertJsonPath('data.channels.2.connected', true)
            ->assertJsonPath('data.channels.2.auth_type', 'admin_login');

        // Fake Laravel Admin Login (GET login form -> POST login -> GET create form -> POST multipart blog)
        Http::fake([
            'https://carematebd.com/admin/login' => Http::sequence()
                ->push('<form method="POST" action="/admin/login"><input type="hidden" name="_token" value="csrf_login_123"><input name="email"><input name="password"></form>', 200)
                ->push('<html><body>Admin Dashboard</body></html>', 200),
            'https://carematebd.com/admin/blogs/create' => Http::response('<form method="POST" action="/admin/blogs"><input type="hidden" name="_token" value="csrf_blog_456"></form>', 200),
            'https://carematebd.com/admin/blogs' => Http::response([
                'id' => 77,
                'url' => 'https://carematebd.com/blog/best-caregiver-service-in-dhaka',
            ], 201),
        ]);

        $pubRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$article->id}/publish", [
                'permission_granted' => true,
                'channel' => 'custom_webhook',
                'publish_status' => 'publish',
                'include_schema' => true,
                'upload_banner' => true,
            ]);

        $pubRes->assertStatus(201)
            ->assertJsonPath('data.success', true)
            ->assertJsonPath('data.banner_uploaded', true)
            ->assertJsonPath('data.remote_post_id', '77')
            ->assertJsonPath('data.published_url', 'https://carematebd.com/blog/best-caregiver-service-in-dhaka')
            ->assertJsonPath('data.article.status', ContentArticle::STATUS_PUBLISHED);
    }

    public function test_admin_panel_login_aligns_www_host_and_falls_back_from_404_admin_login_to_login(): void
    {
        $fakePngDataUri = 'data:image/png;base64,' . base64_encode(str_repeat('CAREBANNERPNG9999', 12));

        $article = ContentArticle::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'created_by' => $this->owner->id,
            'title' => 'Elderly Home Care in Dhaka',
            'slug' => 'elderly-home-care-in-dhaka',
            'target_keyword' => 'elderly home care in dhaka',
            'meta_description' => 'Trusted elderly home care services in Dhaka.',
            'content_body' => "## Complete Guide\n\nTrusted care.",
            'word_count' => 8,
            'search_intent' => 'commercial',
            'category' => 'Elder Care',
            'tags' => ['elder care'],
            'banner_image_data' => $fakePngDataUri,
            'status' => ContentArticle::STATUS_APPROVED,
            'version' => 1,
        ]);

        // Mismatched www. login_url + /admin/login (which 404s on CareMate BD) vs apex blog_post_url
        WebsiteIntegration::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'provider' => WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK,
            'status' => WebsiteIntegration::STATUS_PENDING,
            'encrypted_credentials' => [
                'auth_type' => 'admin_login',
                'username' => 'contact@carematebd.com',
                'password' => 'CareMateSecret!',
                'login_url' => 'https://www.carematebd.com/admin/login',
                'blog_post_url' => 'https://carematebd.com/admin/blogs',
            ],
        ]);

        Http::fake([
            'https://carematebd.com/admin/login' => Http::response('Not Found', 404),
            'https://carematebd.com/login' => Http::sequence()
                ->push('<form method="POST" action="https://carematebd.com/login"><input type="hidden" name="_token" value="tok_1"><input name="email"><input type="password" name="password"></form>', 200)
                ->push('<html><body>Welcome Admin Dashboard</body></html>', 200),
            'https://carematebd.com/admin/blogs/create' => Http::response(
                '<form method="POST" action="https://carematebd.com/admin/blogs">'
                . '<input type="hidden" name="_token" value="tok_2">'
                . '<select name="category_id"><option value="3">Elder Care</option></select>'
                . '<input type="file" name="cover_photo">'
                . '</form>',
                200
            ),
            'https://carematebd.com/admin/blogs' => Http::response([
                'id' => 91,
                'url' => 'https://carematebd.com/blog/elderly-home-care-in-dhaka',
            ], 201),
        ]);

        $pubRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$article->id}/publish", [
                'permission_granted' => true,
                'channel' => 'custom_webhook',
                'publish_status' => 'publish',
                'include_schema' => true,
                'upload_banner' => true,
            ]);

        $pubRes->assertStatus(201)
            ->assertJsonPath('data.success', true)
            ->assertJsonPath('data.remote_post_id', '91')
            ->assertJsonPath('data.published_url', 'https://carematebd.com/blog/elderly-home-care-in-dhaka');

        // Plain Blade/Markdown admin forms must receive clean Markdown in `content` (never raw <p>/<h2>/<script> tags that Str::markdown escapes!)
        Http::assertSent(function ($request) {
            if ($request->url() !== 'https://carematebd.com/admin/blogs' || $request->method() !== 'POST') {
                return false;
            }
            $contentField = null;
            foreach ($request->data() as $part) {
                if (is_array($part) && ($part['name'] ?? '') === 'content') {
                    $contentField = (string) ($part['contents'] ?? '');
                }
            }
            return $contentField !== null
                && str_contains($contentField, '## Complete Guide')
                && !str_contains($contentField, '<p>')
                && !str_contains($contentField, '<script');
        });
    }

    public function test_admin_panel_login_surfaces_exact_credential_error_instead_of_401(): void
    {
        $article = ContentArticle::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'created_by' => $this->owner->id,
            'title' => 'Nursing Care Test',
            'slug' => 'nursing-care-test',
            'target_keyword' => 'nursing care',
            'content_body' => '## Guide',
            'word_count' => 2,
            'status' => ContentArticle::STATUS_APPROVED,
            'version' => 1,
        ]);

        WebsiteIntegration::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'provider' => WebsiteIntegration::PROVIDER_CUSTOM_WEBHOOK,
            'status' => WebsiteIntegration::STATUS_PENDING,
            'encrypted_credentials' => [
                'auth_type' => 'admin_login',
                'username' => 'contact@carematebd.com',
                'password' => 'WrongPassword!',
                'login_url' => 'https://carematebd.com/login',
                'blog_post_url' => 'https://carematebd.com/admin/blogs',
            ],
        ]);

        Http::fake([
            'https://carematebd.com/login' => Http::sequence()
                ->push('<form method="POST" action="https://carematebd.com/login"><input type="hidden" name="_token" value="tok_1"><input name="email"><input type="password" name="password"></form>', 200)
                ->push('<form method="POST" action="https://carematebd.com/login"><span class="form-error">The provided credentials do not match our records.</span><input type="password" name="password"></form>', 200),
        ]);

        $pubRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/content/articles/{$article->id}/publish", [
                'permission_granted' => true,
                'channel' => 'custom_webhook',
                'publish_status' => 'publish',
                'include_schema' => false,
                'upload_banner' => false,
            ]);

        $pubRes->assertStatus(422);
        $this->assertStringContainsString('The provided credentials do not match our records.', (string) $pubRes->json('error.message'));
    }

    public function test_original_logo_discovery_and_topic_specific_banner_artwork_endpoints(): void
    {
        $fakePngBytes = "\x89PNG\r\n\x1a\n" . str_repeat('LOGOPNGDATA', 20);
        Http::fake([
            'https://carematebd.com' => Http::response(
                '<html><head></head><body><header><img src="/images/logo.png" class="brand-logo-img" alt="CareMate BD"></header></body></html>',
                200
            ),
            'https://carematebd.com/images/logo.png' => Http::response($fakePngBytes, 200, ['Content-Type' => 'image/png']),
        ]);

        $logoRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/content/refresh-brand-logo");

        $logoRes->assertStatus(200)
            ->assertJsonPath('data.logo_url', 'https://carematebd.com/images/logo.png');
        $this->assertStringStartsWith('data:image/png;base64,', (string) $logoRes->json('data.logo_data_uri'));

        // Verify different blog topics receive distinct graphic_theme & color palettes
        $elderRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/content/generate-banner-artwork", [
                'title' => 'Best Elderly Caregiver Service in Dhaka',
                'keyword' => 'elderly caregiver dhaka',
                'category' => 'Elderly Care',
            ]);
        $elderRes->assertStatus(200)
            ->assertJsonPath('data.graphic_theme', 'elderly_care')
            ->assertJsonPath('data.palette.primary', '#0d9488');

        $babyRes = $this->actingAs($this->owner)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/content/generate-banner-artwork", [
                'title' => 'How Working Parents Choose a Safe Trained Nanny',
                'keyword' => 'baby nanny dhaka',
                'category' => 'Child Care',
            ]);
        $babyRes->assertStatus(200)
            ->assertJsonPath('data.graphic_theme', 'baby_nanny')
            ->assertJsonPath('data.palette.primary', '#f43f5e');
    }
}
