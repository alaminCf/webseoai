<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsitePreviewTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->org = Organization::create([
            'name' => 'Preview Test Org',
            'slug' => 'preview-test-org',
            'billing_plan' => 'agency',
        ]);
        OrganizationMember::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->user->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);
    }

    public function test_live_website_preview_extracts_homepage_metadata_logo_and_iframe_flag(): void
    {
        Http::fake([
            'https://carematebd.com/' => Http::response(
                '<!DOCTYPE html><html><head>'
                . '<title>CareMate BD — Trusted Caregivers</title>'
                . '<meta name="description" content="Trusted home caregivers in Dhaka.">'
                . '<meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<meta property="og:image" content="https://carematebd.com/images/hero.jpg">'
                . '<script type="application/ld+json">{"@type":"Organization"}</script>'
                . '</head><body>'
                . '<header><img src="/images/logo.png" class="brand-logo-img" alt="CareMate">'
                . '<nav><a href="/services">Services</a><a href="/caregivers">Caregivers</a><a href="/blog">Blog</a></nav></header>'
                . '<h1>Find Verified Home Caregivers</h1>'
                . '<img src="/a.jpg"><img src="/b.jpg">'
                . '</body></html>',
                200,
                ['Server' => 'LiteSpeed']
            ),
        ]);

        $res = $this->actingAs($this->user)
            ->withHeaders(['X-Organization-Id' => (string) $this->org->id])
            ->getJson('/api/v1/websites/preview?url=carematebd.com');

        $res->assertStatus(200)
            ->assertJsonPath('data.reachable', true)
            ->assertJsonPath('data.domain', 'carematebd.com')
            ->assertJsonPath('data.iframe_allowed', true)
            ->assertJsonPath('data.logo_url', 'https://carematebd.com/images/logo.png')
            ->assertJsonPath('data.h1', 'Find Verified Home Caregivers')
            ->assertJsonPath('data.server', 'LiteSpeed')
            ->assertJsonPath('data.metrics.images_count', 3)
            ->assertJsonPath('data.metrics.has_schema_ld', true);
    }

    public function test_live_website_preview_detects_x_frame_options_and_blocks_private_hosts(): void
    {
        Http::fake([
            'https://locked-site.example/' => Http::response(
                '<html><head><title>Locked Bank</title></head><body><h1>Secure Portal</h1></body></html>',
                200,
                ['X-Frame-Options' => 'DENY']
            ),
        ]);

        $locked = $this->actingAs($this->user)
            ->withHeaders(['X-Organization-Id' => (string) $this->org->id])
            ->getJson('/api/v1/websites/preview?url=https://locked-site.example/');

        $locked->assertStatus(200)
            ->assertJsonPath('data.reachable', true)
            ->assertJsonPath('data.iframe_allowed', false);

        $ssrf = $this->actingAs($this->user)
            ->withHeaders(['X-Organization-Id' => (string) $this->org->id])
            ->getJson('/api/v1/websites/preview?url=http://127.0.0.1/admin');

        $ssrf->assertStatus(200)
            ->assertJsonPath('data.reachable', false);
    }

    public function test_detects_nextjs_accurately_even_when_body_mentions_wordpress_and_detects_laravel(): void
    {
        Http::fake([
            'https://ceo.techboloy.com/' => Http::response(
                '<!DOCTYPE html><html><head><link rel="stylesheet" href="/_next/static/css/app.css" data-precedence="next"/></head>'
                . '<body><h1>Entrepreneur & Founder</h1><p>I build Next.js, Laravel, and WordPress websites.</p><script>self.__next_f.push([1,"x"])</script></body></html>',
                200,
                ['Vary' => 'rsc, next-router-state-tree', 'Server' => 'LiteSpeed']
            ),
            'https://laravel-app.example/' => Http::response(
                '<!DOCTYPE html><html><head><meta name="csrf-token" content="abc123"></head><body><h1>Care Platform</h1></body></html>',
                200,
                ['Set-Cookie' => ['XSRF-TOKEN=abc; path=/', 'caremate-bd-session=xyz; path=/']]
            ),
        ]);

        $nextRes = $this->actingAs($this->user)
            ->withHeaders(['X-Organization-Id' => (string) $this->org->id])
            ->getJson('/api/v1/websites/preview?url=https://ceo.techboloy.com/');

        $nextRes->assertStatus(200)
            ->assertJsonPath('data.platform_detected', 'Next.js');

        $laravelRes = $this->actingAs($this->user)
            ->withHeaders(['X-Organization-Id' => (string) $this->org->id])
            ->getJson('/api/v1/websites/preview?url=https://laravel-app.example/');

        $laravelRes->assertStatus(200)
            ->assertJsonPath('data.platform_detected', 'Laravel');
    }
}
