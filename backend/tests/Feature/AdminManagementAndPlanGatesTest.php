<?php

namespace Tests\Feature;

use App\Models\AuditIssue;
use App\Models\AuditRun;
use App\Models\CrawlJob;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\SpeedTestRun;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminManagementAndPlanGatesTest extends TestCase
{
    use RefreshDatabase;

    private function createAdminUser(): array
    {
        $admin = User::factory()->create([
            'is_super_admin' => true,
            'status' => 'active',
        ]);
        $org = Organization::create([
            'name' => 'Techboloy HQ',
            'slug' => 'techboloy-hq',
            'billing_plan' => 'agency_internal',
        ]);
        OrganizationMember::create([
            'organization_id' => $org->id,
            'user_id' => $admin->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        return [$admin, $org];
    }

    public function test_new_public_signup_starts_on_free_plan_with_smart_gates(): void
    {
        // Seed an existing admin user so the next registration is a normal public user
        $this->createAdminUser();

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Free Founder',
            'email' => 'founder@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.current_organization.effective_plan_id', 'free');
        $res->assertJsonPath('data.current_organization.capabilities.speed_test', true);
        $res->assertJsonPath('data.current_organization.capabilities.speed_optimize', false);
        $res->assertJsonPath('data.current_organization.capabilities.audit_summary', true);
        $res->assertJsonPath('data.current_organization.capabilities.audit_detail_report', false);
        $res->assertJsonPath('data.current_organization.capabilities.ai_content_studio', false);
    }

    public function test_free_plan_allows_speed_test_and_audit_summary_but_blocks_optimize_and_detail_report(): void
    {
        [$admin] = $this->createAdminUser();

        $user = User::factory()->create(['is_super_admin' => false, 'status' => 'active']);
        $org = Organization::create([
            'name' => 'Free Workspace',
            'slug' => 'free-workspace',
            'billing_plan' => 'free',
        ]);
        OrganizationMember::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        $site = Website::create([
            'organization_id' => $org->id,
            'name' => 'My Startup',
            'domain' => 'mystartup.test',
            'target_url' => 'https://mystartup.test',
            'platform' => 'custom',
        ]);

        $crawl = CrawlJob::create([
            'organization_id' => $org->id,
            'website_id' => $site->id,
            'initiated_by' => $user->id,
            'status' => CrawlJob::STATUS_COMPLETED,
            'max_pages' => 25,
            'max_depth' => 2,
            'concurrency' => 2,
        ]);

        $auditRun = AuditRun::create([
            'organization_id' => $org->id,
            'website_id' => $site->id,
            'crawl_job_id' => $crawl->id,
            'overall_score' => 76,
            'technical_score' => 80,
            'content_score' => 70,
            'link_score' => 78,
            'indexing_score' => 85,
            'critical_count' => 2,
            'warning_count' => 5,
            'info_count' => 3,
            'created_at' => now(),
        ]);

        AuditIssue::create([
            'audit_run_id' => $auditRun->id,
            'website_id' => $site->id,
            'category' => 'technical',
            'severity' => 'critical',
            'issue_type' => 'missing_meta_description',
            'affected_url' => 'https://mystartup.test/',
            'explanation' => 'Homepage is missing meta description.',
            'recommended_fix' => 'Add a concise 150-char meta description.',
        ]);

        Sanctum::actingAs($user);
        $headers = ['X-Organization-Id' => (string) $org->id];

        // 1. Free plan CAN view latest audit summary
        $this->withHeaders($headers)
            ->getJson("/api/v1/websites/{$site->id}/audits/latest")
            ->assertOk()
            ->assertJsonPath('data.overall_score', 76);

        // 2. Free plan CAN run a Speed Test (skip external HTTP in unit test)
        $speedRes = $this->withHeaders($headers)
            ->postJson("/api/v1/websites/{$site->id}/speed/test", ['skip_external_http' => true]);
        $speedRes->assertCreated();
        $runId = $speedRes->json('data.id');

        // 3. Free plan CANNOT view detailed audit issues -> 402 PLAN_UPGRADE_REQUIRED
        $this->withHeaders($headers)
            ->getJson("/api/v1/audits/{$auditRun->id}/issues")
            ->assertStatus(402)
            ->assertJsonPath('error.code', 'PLAN_UPGRADE_REQUIRED')
            ->assertJsonPath('error.details.required_plan', 'starter');

        // 4. Free plan CANNOT run live speed auto-optimize -> 402 PLAN_UPGRADE_REQUIRED
        $this->withHeaders($headers)
            ->postJson("/api/v1/websites/{$site->id}/speed/auto-optimize/execute", [
                'channels' => ['hosted_speed_script'],
            ])
            ->assertStatus(402)
            ->assertJsonPath('error.code', 'PLAN_UPGRADE_REQUIRED')
            ->assertJsonPath('error.details.required_plan', 'agency_pro');

        // 5. Free plan CANNOT export Speed CSV -> 402
        $this->withHeaders($headers)
            ->getJson("/api/v1/websites/{$site->id}/speed/runs/{$runId}/export-csv")
            ->assertStatus(402)
            ->assertJsonPath('error.code', 'PLAN_UPGRADE_REQUIRED');

        // 6. Free plan CANNOT add a 2nd website -> 403 QUOTA_EXCEEDED
        $this->withHeaders($headers)
            ->postJson('/api/v1/websites', [
                'name' => 'Second Site',
                'domain' => 'second.test',
                'target_url' => 'https://second.test',
                'platform' => 'custom',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'QUOTA_EXCEEDED');

        // 7. Free plan CANNOT generate AI blog posts -> 402
        $this->withHeaders($headers)
            ->postJson("/api/v1/websites/{$site->id}/content/briefs", [
                'topic' => 'Best SEO Tips',
            ])
            ->assertStatus(402)
            ->assertJsonPath('error.code', 'PLAN_UPGRADE_REQUIRED');

        // Also seed a stale Subscription row to prove Admin 1-Click Plan Upgrade syncs it immediately!
        Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => 'free',
            'status' => 'active',
            'billing_cycle' => 'monthly',
        ]);

        // 8. Super Admin upgrades user to Starter Plan in 1 click
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/users/{$user->id}/plan", [
            'billing_plan' => 'starter',
            'note' => 'Upgraded via Admin panel',
        ])
            ->assertOk()
            ->assertJsonPath('data.new_plan', 'starter')
            ->assertJsonPath('data.capabilities.audit_detail_report', true)
            ->assertJsonPath('data.capabilities.speed_optimize', true);

        // 9. Immediately after Admin upgrade, user CAN access detailed audit issues!
        Sanctum::actingAs($user);
        $this->withHeaders($headers)
            ->getJson("/api/v1/audits/{$auditRun->id}/issues")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // 10. Super Admin inspects full 360° User Activity & Global Activity Feed
        Sanctum::actingAs($admin);
        $activityRes = $this->getJson("/api/v1/admin/users/{$user->id}/activity");
        $activityRes->assertOk();
        $activityRes->assertJsonPath('data.user.primary_plan', 'starter');
        $activityRes->assertJsonPath('data.summary.websites_count', 1);
        $activityRes->assertJsonPath('data.summary.audits_count', 1);
        $activityRes->assertJsonPath('data.summary.speed_tests_count', 1);
        $activityRes->assertJsonPath('data.websites.0.domain', 'mystartup.test');

        $globalRes = $this->getJson('/api/v1/admin/activity?category=all');
        $globalRes->assertOk();
        $this->assertGreaterThanOrEqual(2, count($globalRes->json('data.events')));
    }

    public function test_legacy_agency_pro_registration_setting_auto_migrates_to_free_plan(): void
    {
        $this->createAdminUser();

        // Simulate a legacy DB row stored before the Free Plan existed
        \App\Models\PlatformSetting::setValue('registration', [
            'allow_public_registration' => true,
            'default_signup_plan' => 'agency_pro',
        ]);

        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Legacy Fix User',
            'email' => 'legacyfix@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $res->assertCreated();
        $res->assertJsonPath('data.current_organization.effective_plan_id', 'free');
    }

    public function test_bkash_payment_request_submission_and_admin_approval_upgrades_plan(): void
    {
        [$admin] = $this->createAdminUser();

        $user = User::factory()->create(['is_super_admin' => false, 'status' => 'active']);
        $org = Organization::create([
            'name' => 'Dhaka Agency',
            'slug' => 'dhaka-agency',
            'billing_plan' => 'free',
        ]);
        OrganizationMember::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'role' => OrganizationMember::ROLE_OWNER,
        ]);

        Sanctum::actingAs($user);
        $headers = ['X-Organization-Id' => (string) $org->id];

        // 1. Check bKash payment config exposes receiver 01610296460
        $this->withHeaders($headers)
            ->getJson('/api/v1/billing/payment-config')
            ->assertOk()
            ->assertJsonPath('data.bkash_number', '01610296460');

        // 2. User submits bKash Send Money proof
        $subRes = $this->withHeaders($headers)
            ->postJson('/api/v1/billing/payment-requests', [
                'plan_id' => 'starter',
                'billing_cycle' => 'monthly',
                'sender_bkash_number' => '01712345678',
                'transaction_id' => 'BH99TEST01',
                'note' => 'Paid from personal bKash',
            ]);

        $subRes->assertCreated()
            ->assertJsonPath('data.request.status', 'pending')
            ->assertJsonPath('data.request.receiver_number', '01610296460')
            ->assertJsonPath('data.request.sender_bkash_number', '01712345678')
            ->assertJsonPath('data.request.transaction_id', 'BH99TEST01');

        $paymentId = $subRes->json('data.request.id');

        // 3. Duplicate TrxID is blocked
        $this->withHeaders($headers)
            ->postJson('/api/v1/billing/payment-requests', [
                'plan_id' => 'starter',
                'billing_cycle' => 'monthly',
                'sender_bkash_number' => '01712345678',
                'transaction_id' => 'BH99TEST01',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'DUPLICATE_TRANSACTION_ID');

        // 4. Super Admin sees pending payment & approves -> plan upgrades immediately!
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/payment-requests?status=pending')
            ->assertOk()
            ->assertJsonPath('data.counts.pending', 1);

        $this->postJson("/api/v1/admin/payment-requests/{$paymentId}/approve")
            ->assertOk()
            ->assertJsonPath('data.request.status', 'approved');

        $this->assertSame('starter', $org->fresh()->getEffectivePlanId());
    }

    public function test_standalone_admin_login_blocks_regular_users_and_supports_creating_new_admin(): void
    {
        [$admin] = $this->createAdminUser();
        $admin->update(['password' => \Illuminate\Support\Facades\Hash::make('AdminPass123')]);

        $regular = User::factory()->create([
            'email' => 'normal@example.com',
            'password' => \Illuminate\Support\Facades\Hash::make('UserPass123'),
            'is_super_admin' => false,
            'status' => 'active',
        ]);

        // 1. Regular user is rejected at /admin/auth/login
        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'normal@example.com',
            'password' => 'UserPass123',
        ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ADMIN_ACCESS_REQUIRED');

        // 2. Super Admin logs in with email + password
        $loginRes = $this->postJson('/api/v1/admin/auth/login', [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ]);
        $loginRes->assertOk()->assertJsonPath('data.admin.is_super_admin', true);
        $adminToken = $loginRes->json('data.token');

        // 3. Super Admin creates a brand-new Admin account
        $createRes = $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->postJson('/api/v1/admin/admins', [
                'name' => 'Second Admin',
                'email' => 'ops.admin@techboloy.com',
                'password' => 'OpsAdmin123',
                'is_super_admin' => true,
            ]);
        $createRes->assertCreated();

        // 4. Newly created Admin logs in independently at /admin/auth/login
        $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'ops.admin@techboloy.com',
            'password' => 'OpsAdmin123',
        ])
            ->assertOk()
            ->assertJsonPath('data.admin.email', 'ops.admin@techboloy.com')
            ->assertJsonPath('data.admin.is_super_admin', true);
    }
}
