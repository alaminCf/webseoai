<?php

namespace Tests\Feature;

use App\Models\AiRecommendation;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SpeedOptimizationTask;
use App\Models\SpeedTestRun;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteIntegration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SpeedOptimizerTest extends TestCase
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
            'name' => 'Speed Lab Agency',
            'slug' => 'speed-lab-' . uniqid(),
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
            'platform' => 'wordpress',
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

    private function fakePsiPayload(int $perf, float $lcp, float $cls, float $ttfb, float $tbt = 420): array
    {
        return [
            'lighthouseResult' => [
                'finalDisplayedUrl' => 'https://carematebd.com/',
                'lighthouseVersion' => '12.0.0',
                'categories' => [
                    'performance' => ['score' => $perf / 100],
                    'seo' => ['score' => 0.92],
                    'accessibility' => ['score' => 0.86],
                    'best-practices' => ['score' => 0.90],
                ],
                'audits' => [
                    'largest-contentful-paint' => ['numericValue' => $lcp],
                    'first-contentful-paint' => ['numericValue' => 1900],
                    'cumulative-layout-shift' => ['numericValue' => $cls],
                    'total-blocking-time' => ['numericValue' => $tbt],
                    'speed-index' => ['numericValue' => 3600],
                    'server-response-time' => ['numericValue' => $ttfb],
                    'resource-summary' => [
                        'details' => [
                            'items' => [
                                ['resourceType' => 'image', 'label' => 'Image', 'requestCount' => 14, 'transferSize' => 980000],
                                ['resourceType' => 'script', 'label' => 'Script', 'requestCount' => 12, 'transferSize' => 410000],
                                ['resourceType' => 'stylesheet', 'label' => 'Stylesheet', 'requestCount' => 5, 'transferSize' => 120000],
                            ],
                        ],
                    ],
                    'largest-contentful-paint-element' => [
                        'details' => [
                            'items' => [
                                [
                                    'node' => [
                                        'selector' => 'img.hero-banner',
                                        'nodeLabel' => 'Hero Banner Image',
                                        'snippet' => '<img class="hero-banner" src="https://carematebd.com/wp-content/uploads/hero.jpg">',
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'render-blocking-resources' => [
                        'details' => [
                            'items' => [
                                ['url' => 'https://carematebd.com/wp-content/themes/main.css', 'totalBytes' => 85000, 'wastedMs' => 640],
                                ['url' => 'https://cdn.example.com/widget.js', 'totalBytes' => 45000, 'wastedMs' => 320],
                            ],
                        ],
                    ],
                    'modern-image-formats' => [
                        'details' => [
                            'items' => [
                                ['url' => 'https://carematebd.com/wp-content/uploads/hero.jpg', 'totalBytes' => 520000, 'wastedBytes' => 390000, 'wastedMs' => 750],
                            ],
                        ],
                    ],
                    'unused-javascript' => [
                        'details' => [
                            'items' => [
                                ['url' => 'https://carematebd.com/wp-content/plugins/slider.js', 'totalBytes' => 280000, 'wastedBytes' => 210000],
                            ],
                        ],
                    ],
                    'third-party-summary' => [
                        'details' => [
                            'items' => [
                                ['entity' => ['text' => 'Google Tag Manager'], 'transferSize' => 145000, 'blockingTime' => 230, 'mainThreadTime' => 380],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    public function test_dual_device_speed_test_generates_detailed_report_optimization_kit_tasks_action_plan_and_csv(): void
    {
        Http::fake([
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed*strategy=mobile*' => Http::response($this->fakePsiPayload(46, 4300, 0.19, 890, 420), 200),
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed*strategy=desktop*' => Http::response($this->fakePsiPayload(78, 2200, 0.04, 480, 110), 200),
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/speed/test", [
                'url' => 'https://carematebd.com',
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.mobile_score', 46)
            ->assertJsonPath('data.desktop_score', 78)
            ->assertJsonPath('data.platform_detected', 'wordpress')
            ->assertJsonPath('data.cwv_mobile_status', 'poor')
            ->assertJsonPath('data.cwv_desktop_status', 'good');

        $runId = $res->json('data.id');
        $this->assertGreaterThanOrEqual(5, $res->json('data.issues_count'));
        $this->assertStringContainsString('hero.jpg', (string) $res->json('data.optimization_kit.head_preload_snippet'));
        $this->assertStringContainsString('Web SEO AI Speed Boost', (string) $res->json('data.optimization_kit.wordpress_mu_plugin'));

        // Push ALL open speed tasks to SEO Action Plan
        $pushAll = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/speed/runs/{$runId}/push-all-action-plan");

        $pushAll->assertStatus(201);
        $this->assertGreaterThanOrEqual(5, $pushAll->json('data.pushed_count'));
        $this->assertEquals(
            $pushAll->json('data.pushed_count'),
            AiRecommendation::where('website_id', $this->website->id)->where('category', 'technical')->count()
        );

        // Update task status
        $taskId = $res->json('data.tasks.0.id');
        $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->patchJson("/api/v1/websites/{$this->website->id}/speed/tasks/{$taskId}", ['status' => 'applied'])
            ->assertOk()
            ->assertJsonPath('data.status', 'applied');

        // Export detailed CSV report
        $csvRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->get("/api/v1/websites/{$this->website->id}/speed/runs/{$runId}/export-csv");

        $csvRes->assertOk();
        $this->assertStringContainsString('Web SEO AI — Detailed Website Speed Optimization Report', $csvRes->getContent());
    }

    public function test_tenant_isolation_and_viewer_rbac_for_speed_optimizer(): void
    {
        $viewer = User::factory()->create();
        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $viewer->id,
            'role' => OrganizationMember::ROLE_VIEWER,
        ]);

        $this->actingAs($viewer)
            ->withHeaders($this->headers())
            ->getJson("/api/v1/websites/{$this->website->id}/speed/overview")
            ->assertOk();

        $this->actingAs($viewer)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/speed/test", ['skip_external_http' => true])
            ->assertStatus(403);

        $otherUser = User::factory()->create();
        $otherOrg = Organization::create([
            'name' => 'Other Agency',
            'slug' => 'other-speed-' . uniqid(),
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
            ->getJson("/api/v1/websites/{$this->website->id}/speed/overview")
            ->assertStatus(403);
    }

    public function test_live_in_platform_auto_optimize_wordpress_cloudflare_hosted_script_and_rollback(): void
    {
        // Connect WordPress Admin REST credentials
        WebsiteIntegration::create([
            'organization_id' => $this->org->id,
            'website_id' => $this->website->id,
            'provider' => WebsiteIntegration::PROVIDER_WORDPRESS,
            'encrypted_credentials' => [
                'site_url' => 'https://carematebd.com',
                'username' => 'admin',
                'application_password' => 'xxxx-xxxx-xxxx',
            ],
            'status' => WebsiteIntegration::STATUS_CONNECTED,
        ]);

        Http::fake([
            // Cloudflare zone verify + settings read/write + purge
            'https://api.cloudflare.com/client/v4/zones/cfzone1234567890' => Http::response([
                'success' => true,
                'result' => ['id' => 'cfzone1234567890', 'name' => 'carematebd.com'],
            ], 200),
            'https://api.cloudflare.com/client/v4/zones/cfzone1234567890/settings/*' => Http::response([
                'success' => true,
                'result' => ['value' => 'off'],
            ], 200),
            'https://api.cloudflare.com/client/v4/zones/cfzone1234567890/purge_cache' => Http::response([
                'success' => true,
            ], 200),
            // WordPress pages/posts read & live update
            'https://carematebd.com/wp-json/wp/v2/pages*' => Http::response([
                [
                    'id' => 10,
                    'content' => [
                        'raw' => '<img src="/hero.jpg" loading="lazy"><img src="/team.jpg"><iframe src="https://maps.google.com/embed"></iframe>',
                    ],
                ],
            ], 200),
            'https://carematebd.com/wp-json/wp/v2/posts*' => Http::response([], 200),
        ]);

        // 1. Connect Cloudflare Edge CDN directly inside Speed Optimizer
        $cfRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/speed/auto-optimize/cloudflare", [
                'api_token' => 'cf-live-token-1234567890',
                'zone_id' => 'cfzone1234567890',
            ]);
        $cfRes->assertStatus(201)->assertJsonPath('data.connected', true);

        // 2. Execute Live Speed Optimizations across WordPress + Cloudflare + Hosted Speed Script
        $execRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/speed/auto-optimize/execute", [
                'channels' => ['wordpress_rest', 'cloudflare_cdn', 'hosted_speed_script'],
                'preload_lcp' => true,
                'lcp_preload_url' => 'https://carematebd.com/hero.webp',
                'preconnect_origins' => ['https://fonts.googleapis.com'],
                'lazy_load_images' => true,
                'lazy_load_iframes' => true,
                'async_decode_images' => true,
                'cf_brotli' => true,
                'cf_early_hints' => true,
                'cf_http3' => true,
                'cf_purge_cache' => true,
            ]);

        $execRes->assertStatus(201)->assertJsonPath('data.any_applied', true);
        $executions = collect($execRes->json('data.executions'));
        $this->assertCount(3, $executions);

        $wpExec = $executions->firstWhere('channel', 'wordpress_rest');
        $cfExec = $executions->firstWhere('channel', 'cloudflare_cdn');
        $this->assertEquals('applied', $wpExec['status']);
        $this->assertEquals('applied', $cfExec['status']);

        // 3. Verify live hosted Speed Boost public JS script returns configured LCP preload & preconnect
        $token = $execRes->json('data.status_snapshot.boost_config.public_token');
        $scriptRes = $this->get("/api/v1/public/speed-boost/{$token}.js");
        $scriptRes->assertOk();
        $this->assertStringContainsString('https://carematebd.com/hero.webp', $scriptRes->getContent());
        $this->assertStringContainsString('fetchpriority', $scriptRes->getContent());

        // 4. Verify 1-Click Rollback restores pre-optimization snapshot cleanly
        $rbRes = $this->actingAs($this->user)
            ->withHeaders($this->headers())
            ->postJson("/api/v1/websites/{$this->website->id}/speed/auto-optimize/executions/{$wpExec['id']}/rollback");

        $rbRes->assertOk()->assertJsonPath('data.status', 'rolled_back');
    }
}
