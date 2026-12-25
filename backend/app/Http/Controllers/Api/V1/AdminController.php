<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Competitors\Providers\SerperProvider;
use App\Domain\RankChecker\SerpCreditService;
use App\Http\Controllers\Controller;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\AuditRun;
use App\Models\ContentArticle;
use App\Models\CrawlJob;
use App\Models\GlobalSerpCache;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\PaymentRequest;
use App\Models\PlatformApiKey;
use App\Models\PlatformSetting;
use App\Models\SerpCreditUsage;
use App\Models\SpeedTestRun;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteIntegration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private SerpCreditService $serpCreditService)
    {
    }

    /**
     * Standalone Super Admin Portal Login (email + password, strictly requires Super Admin role).
     */
    public function adminLogin(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::whereRaw('LOWER(email) = ?', [$validated['email']])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            if ($user && $user->isSuperAdmin() && $user->auth_provider === 'google') {
                return $this->error(
                    'This Super Admin account was created via Google Sign-In. Please set a password in Profile Settings first (or ask another Super Admin to set one).',
                    'ADMIN_PASSWORD_NOT_SET',
                    null,
                    401
                );
            }

            return $this->error('Invalid admin email or password.', 'INVALID_CREDENTIALS', null, 401);
        }

        if ($user->isSuspended()) {
            return $this->error('This administrator account is suspended.', 'ACCOUNT_SUSPENDED', null, 403);
        }

        if (!$user->isSuperAdmin()) {
            return $this->error('Access denied. This portal is restricted to platform Super Administrators.', 'ADMIN_ACCESS_REQUIRED', null, 403);
        }

        $token = $user->createToken('admin-portal-token')->plainTextToken;

        $orgId = $user->memberships()->value('organization_id');
        if ($orgId) {
            AuditLog::record((int) $orgId, $user->id, 'admin.logged_in', $user, null, ['email' => $user->email], $request);
        }

        PaymentRequest::ensureTableExists();
        $pendingPaymentsCount = PaymentRequest::where('status', PaymentRequest::STATUS_PENDING)->count();

        return $this->success([
            'admin' => $user->toProfileArray(),
            'token' => $token,
            'pending_payments_count' => $pendingPaymentsCount,
        ]);
    }

    /**
     * Verify current standalone Admin Portal session.
     */
    public function adminMe(Request $request): JsonResponse
    {
        PaymentRequest::ensureTableExists();
        $user = $request->user();
        $pendingPaymentsCount = PaymentRequest::where('status', PaymentRequest::STATUS_PENDING)->count();

        return $this->success([
            'admin' => $user->toProfileArray(),
            'pending_payments_count' => $pendingPaymentsCount,
        ]);
    }

    /**
     * Logout from standalone Admin Portal.
     */
    public function adminLogout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();
        return $this->success(['message' => 'Signed out of Super Admin Portal.']);
    }

    /**
     * List all Super Admin accounts.
     */
    public function listAdmins(): JsonResponse
    {
        $admins = User::orderBy('id')
            ->get()
            ->filter(fn (User $u) => $u->isSuperAdmin())
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'avatar_url' => $u->avatar_url,
                'auth_provider' => $u->auth_provider ?? ($u->google_id ? 'google' : 'email'),
                'explicit_super_admin' => (bool) $u->is_super_admin,
                'status' => $u->status ?? 'active',
                'created_at' => $u->created_at?->toIso8601String(),
            ])
            ->values();

        return $this->success(['admins' => $admins]);
    }

    /**
     * Create a new Admin User (or normal user with a chosen plan) directly from the Admin Portal.
     */
    public function createAdminUser(Request $request): JsonResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'is_super_admin' => ['sometimes', 'boolean'],
            'billing_plan' => ['sometimes', Rule::in(['free', 'starter', 'agency_pro', 'enterprise', 'agency_internal'])],
            'organization_name' => ['nullable', 'string', 'max:255'],
        ]);

        $isAdmin = (bool) ($validated['is_super_admin'] ?? true);
        $plan = $validated['billing_plan'] ?? ($isAdmin ? 'agency_internal' : 'free');

        return DB::transaction(function () use ($validated, $isAdmin, $plan, $request) {
            $newUser = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'auth_provider' => 'email',
                'is_super_admin' => $isAdmin,
                'status' => 'active',
                'email_verified_at' => now(),
            ]);

            $orgName = !empty($validated['organization_name'])
                ? trim($validated['organization_name'])
                : ($isAdmin ? "{$newUser->name} (Admin Workspace)" : "{$newUser->name}'s Workspace");

            $org = Organization::create([
                'name' => $orgName,
                'slug' => (Str::slug($orgName) ?: 'workspace') . '-' . strtolower(Str::random(6)),
                'billing_plan' => $plan,
            ]);

            OrganizationMember::create([
                'organization_id' => $org->id,
                'user_id' => $newUser->id,
                'role' => OrganizationMember::ROLE_OWNER,
            ]);

            AuditLog::record(
                $org->id,
                $request->user()->id,
                $isAdmin ? 'admin.created_admin' : 'admin.created_user',
                $newUser,
                null,
                [
                    'email' => $newUser->email,
                    'is_super_admin' => $isAdmin,
                    'plan' => $plan,
                    'created_by' => $request->user()->email,
                ],
                $request
            );

            return $this->success([
                'message' => $isAdmin
                    ? "Super Admin account created for {$newUser->email}."
                    : "User account created for {$newUser->email} ({$plan}).",
                'user' => $newUser->toProfileArray(),
                'organization' => $org->toClientSummaryArray(OrganizationMember::ROLE_OWNER),
            ], null, 201);
        });
    }

    /**
     * Reset/set password for any Admin or platform user from the Super Admin Portal.
     */
    public function resetUserPassword(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
        ]);

        $updates = [
            'password' => Hash::make($validated['password']),
        ];
        if ($user->auth_provider === 'google') {
            $updates['auth_provider'] = 'google+email';
        }
        $user->update($updates);

        $orgId = $user->memberships()->value('organization_id') ?? $request->user()->memberships()->value('organization_id');
        if ($orgId) {
            AuditLog::record(
                (int) $orgId,
                $request->user()->id,
                'admin.reset_password',
                $user,
                null,
                ['target_email' => $user->email, 'reset_by' => $request->user()->email],
                $request
            );
        }

        return $this->success([
            'message' => "Password updated for {$user->email}. They can now sign in with email & password.",
        ]);
    }

    /**
     * List all bKash payment upgrade requests across all workspaces for Admin verification.
     */
    public function listPaymentRequests(Request $request): JsonResponse
    {
        PaymentRequest::ensureTableExists();

        $status = trim((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('search', ''));

        $query = PaymentRequest::with([
            'user:id,name,email,avatar_url',
            'organization:id,name,billing_plan',
            'organization.subscription',
            'reviewer:id,name,email',
        ])->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
          ->orderByDesc('id');

        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_id', 'LIKE', "%{$search}%")
                    ->orWhere('sender_bkash_number', 'LIKE', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%"))
                    ->orWhereHas('organization', fn ($oq) => $oq->where('name', 'LIKE', "%{$search}%"));
            });
        }

        $items = $query->limit(200)->get()->map(fn (PaymentRequest $pr) => $pr->toApiArray())->values();

        return $this->success([
            'requests' => $items,
            'counts' => [
                'pending' => PaymentRequest::where('status', PaymentRequest::STATUS_PENDING)->count(),
                'approved' => PaymentRequest::where('status', PaymentRequest::STATUS_APPROVED)->count(),
                'rejected' => PaymentRequest::where('status', PaymentRequest::STATUS_REJECTED)->count(),
                'total' => PaymentRequest::count(),
            ],
        ]);
    }

    /**
     * Approve a bKash payment request and immediately upgrade the user's workspace plan.
     */
    public function approvePaymentRequest(Request $request, PaymentRequest $paymentRequest): JsonResponse
    {
        PaymentRequest::ensureTableExists();

        if ($paymentRequest->status === PaymentRequest::STATUS_APPROVED) {
            return $this->error('This payment request is already approved.', 'ALREADY_APPROVED', null, 422);
        }

        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:400'],
        ]);

        $org = Organization::find($paymentRequest->organization_id);
        if (!$org) {
            return $this->error('Target workspace not found.', 'WORKSPACE_NOT_FOUND', null, 404);
        }

        $adminNote = trim((string) ($validated['admin_note'] ?? '')) ?: "Verified bKash TrxID {$paymentRequest->transaction_id}";

        DB::transaction(function () use ($paymentRequest, $org, $adminNote, $request) {
            $this->applyOrganizationPlanChange($org, $paymentRequest->plan_id, $request->user(), $request, $adminNote);

            $paymentRequest->update([
                'status' => PaymentRequest::STATUS_APPROVED,
                'admin_note' => $adminNote,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            AuditLog::record(
                $org->id,
                $request->user()->id,
                'admin.payment_approved',
                $paymentRequest,
                null,
                [
                    'payment_request_id' => $paymentRequest->id,
                    'plan_id' => $paymentRequest->plan_id,
                    'amount_bdt' => $paymentRequest->amount_bdt,
                    'sender_bkash_number' => $paymentRequest->sender_bkash_number,
                    'transaction_id' => $paymentRequest->transaction_id,
                ],
                $request
            );
        });

        $fresh = $paymentRequest->fresh()->load(['user:id,name,email,avatar_url', 'organization:id,name,billing_plan', 'reviewer:id,name,email']);

        return $this->success([
            'message' => "Payment approved! {$org->name} has been upgraded to {$fresh->toApiArray()['plan_name']}.",
            'request' => $fresh->toApiArray(),
        ]);
    }

    /**
     * Reject a bKash payment request with an optional reason shown to the user.
     */
    public function rejectPaymentRequest(Request $request, PaymentRequest $paymentRequest): JsonResponse
    {
        PaymentRequest::ensureTableExists();

        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:400'],
        ]);

        $reason = trim((string) ($validated['admin_note'] ?? '')) ?: 'Could not verify bKash Transaction ID. Please double-check and resubmit.';

        $paymentRequest->update([
            'status' => PaymentRequest::STATUS_REJECTED,
            'admin_note' => $reason,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        AuditLog::record(
            $paymentRequest->organization_id,
            $request->user()->id,
            'admin.payment_rejected',
            $paymentRequest,
            null,
            [
                'payment_request_id' => $paymentRequest->id,
                'transaction_id' => $paymentRequest->transaction_id,
                'reason' => $reason,
            ],
            $request
        );

        $fresh = $paymentRequest->fresh()->load(['user:id,name,email,avatar_url', 'organization:id,name,billing_plan', 'reviewer:id,name,email']);

        return $this->success([
            'message' => 'Payment request marked as rejected.',
            'request' => $fresh->toApiArray(),
        ]);
    }

    /**
     * Platform-wide Super Admin KPI overview, credit telemetry, and recent activity.
     */
    public function overview(): JsonResponse
    {
        $monthStart = now()->startOfMonth();
        $todayStart = now()->startOfDay();

        $totalUsers = User::count();
        $activeUsers = User::where('status', '!=', 'suspended')->orWhereNull('status')->count();
        $suspendedUsers = User::where('status', 'suspended')->count();
        $totalOrgs = Organization::count();
        $totalWebsites = Website::count();
        $verifiedWebsites = Website::where('verification_status', Website::VERIFICATION_VERIFIED)->count();

        $poolKeys = PlatformApiKey::where('provider', 'serper')->orderBy('priority')->orderBy('id')->get();
        $activePoolKeys = $poolKeys->where('status', PlatformApiKey::STATUS_ACTIVE)->count();
        $exhaustedPoolKeys = $poolKeys->where('status', PlatformApiKey::STATUS_EXHAUSTED)->count();
        $poolTotalCapacity = (int) $poolKeys->where('status', PlatformApiKey::STATUS_ACTIVE)->sum('monthly_limit');
        $poolTotalUsed = (int) $poolKeys->where('status', PlatformApiKey::STATUS_ACTIVE)->sum('credits_used');
        $poolRemaining = max(0, $poolTotalCapacity - $poolTotalUsed);

        $hasLegacyKey = SerperProvider::resolvePlatformSharedApiKey() !== '';
        $hasEnvKey = SerperProvider::resolveEnvApiKey() !== '';

        $creditsToday = (int) SerpCreditUsage::where('cache_hit', false)
            ->where('created_at', '>=', $todayStart)
            ->sum('credits_used');
        $creditsMonth = (int) SerpCreditUsage::where('cache_hit', false)
            ->where('created_at', '>=', $monthStart)
            ->sum('credits_used');
        $totalChecksMonth = (int) SerpCreditUsage::where('created_at', '>=', $monthStart)->count();
        $cacheHitsMonth = (int) SerpCreditUsage::where('cache_hit', true)
            ->where('created_at', '>=', $monthStart)
            ->count();
        $cacheHitRate = $totalChecksMonth > 0 ? round(($cacheHitsMonth / $totalChecksMonth) * 100, 1) : 0.0;

        $activeCacheEntries = GlobalSerpCache::where('expires_at', '>', now())->count();
        $totalCreditsSaved = (int) GlobalSerpCache::sum('credits_saved');

        $recentUsers = User::latest()->limit(8)->get()->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'avatar_url' => $u->avatar_url,
            'auth_provider' => $u->auth_provider ?? 'email',
            'is_super_admin' => $u->isSuperAdmin(),
            'status' => $u->status ?? 'active',
            'created_at' => $u->created_at?->toIso8601String(),
        ]);

        $topWorkspaces = SerpCreditUsage::selectRaw('organization_id, SUM(CASE WHEN cache_hit = false THEN credits_used ELSE 0 END) as credits_used, COUNT(*) as total_checks, SUM(CASE WHEN cache_hit = true THEN 1 ELSE 0 END) as cache_hits')
            ->where('created_at', '>=', $monthStart)
            ->groupBy('organization_id')
            ->orderByDesc('credits_used')
            ->limit(8)
            ->get()
            ->map(function ($row) {
                $org = Organization::find($row->organization_id);
                return [
                    'organization_id' => $row->organization_id,
                    'organization_name' => $org?->name ?? 'Deleted Workspace',
                    'billing_plan' => $org?->billing_plan ?? 'starter',
                    'credits_used' => (int) $row->credits_used,
                    'total_checks' => (int) $row->total_checks,
                    'cache_hits' => (int) $row->cache_hits,
                ];
            });

        $totalAudits = AuditRun::count();
        $totalSpeedTests = SpeedTestRun::count();
        $totalArticles = ContentArticle::count();
        $publishedArticles = ContentArticle::where('status', ContentArticle::STATUS_PUBLISHED)->count();
        PaymentRequest::ensureTableExists();
        $pendingPaymentsCount = PaymentRequest::where('status', PaymentRequest::STATUS_PENDING)->count();
        $approvedPaymentsBdt = (int) PaymentRequest::where('status', PaymentRequest::STATUS_APPROVED)->sum('amount_bdt');

        $planBreakdown = Organization::with('subscription')->get()
            ->groupBy(fn (Organization $org) => $org->getEffectivePlanId())
            ->map(fn ($group) => $group->count())
            ->toArray();

        return $this->success([
            'kpis' => [
                'total_users' => $totalUsers,
                'active_users' => $activeUsers,
                'suspended_users' => $suspendedUsers,
                'total_organizations' => $totalOrgs,
                'total_websites' => $totalWebsites,
                'verified_websites' => $verifiedWebsites,
                'total_audits' => $totalAudits,
                'total_speed_tests' => $totalSpeedTests,
                'total_articles' => $totalArticles,
                'published_articles' => $publishedArticles,
                'pending_payments_count' => $pendingPaymentsCount,
                'approved_payments_bdt' => $approvedPaymentsBdt,
                'active_pool_keys' => $activePoolKeys,
                'exhausted_pool_keys' => $exhaustedPoolKeys,
                'pool_capacity' => $poolTotalCapacity,
                'pool_used' => $poolTotalUsed,
                'pool_remaining' => $poolRemaining,
                'has_legacy_key' => $hasLegacyKey,
                'has_env_key' => $hasEnvKey,
                'serp_credits_today' => $creditsToday,
                'serp_credits_month' => $creditsMonth,
                'serp_checks_month' => $totalChecksMonth,
                'cache_hits_month' => $cacheHitsMonth,
                'cache_hit_rate_pct' => $cacheHitRate,
                'active_cache_entries' => $activeCacheEntries,
                'total_credits_saved' => $totalCreditsSaved,
            ],
            'plan_breakdown' => [
                'free' => (int) ($planBreakdown['free'] ?? 0),
                'starter' => (int) ($planBreakdown['starter'] ?? 0),
                'agency_pro' => (int) ($planBreakdown['agency_pro'] ?? 0),
                'enterprise' => (int) ($planBreakdown['enterprise'] ?? 0),
                'agency_internal' => (int) ($planBreakdown['agency_internal'] ?? 0),
            ],
            'recent_users' => $recentUsers,
            'top_workspaces' => $topWorkspaces,
        ]);
    }

    /**
     * List all platform SERP API keys in the Multi-Key Auto-Failover Pool.
     */
    public function listSerpKeys(): JsonResponse
    {
        $keys = PlatformApiKey::where('provider', 'serper')
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->map(fn (PlatformApiKey $k) => $k->toAdminArray());

        $legacyIntegration = SerperProvider::resolvePlatformSharedIntegration();

        return $this->success([
            'keys' => $keys,
            'env_key_configured' => SerperProvider::resolveEnvApiKey() !== '',
            'legacy_key_available' => $legacyIntegration !== null,
            'legacy_key_hint' => $legacyIntegration?->metadata['key_hint'] ?? null,
        ]);
    }

    /**
     * Verify and add a new Serper.dev API key to the Multi-Key Failover Pool.
     */
    public function addSerpKey(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'min:2', 'max:120'],
            'api_key' => ['required', 'string', 'min:10', 'max:250'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:999'],
            'monthly_limit' => ['nullable', 'integer', 'min:100', 'max:10000000'],
            'skip_verify' => ['nullable', 'boolean'],
        ]);

        $rawKey = trim($validated['api_key']);
        if (empty($validated['skip_verify'])) {
            $serper = new SerperProvider();
            $check = $serper->verifyApiKey($rawKey);
            if (!($check['valid'] ?? false)) {
                return $this->error(
                    $check['error'] ?? 'Could not verify this Serper.dev API key.',
                    'SERPER_KEY_INVALID',
                    null,
                    422
                );
            }
        }

        $hint = strlen($rawKey) >= 4 ? '••••' . substr($rawKey, -4) : '••••';
        $nextPriority = (int) ($validated['priority'] ?? ((PlatformApiKey::max('priority') ?? 0) + 10));

        $key = PlatformApiKey::create([
            'provider' => 'serper',
            'label' => trim($validated['label']),
            'encrypted_key' => PlatformApiKey::encryptKey($rawKey),
            'key_hint' => $hint,
            'priority' => $nextPriority,
            'status' => PlatformApiKey::STATUS_ACTIVE,
            'monthly_limit' => (int) ($validated['monthly_limit'] ?? 2500),
            'credits_used' => 0,
            'total_requests' => 0,
            'created_by_user_id' => $request->user()->id,
        ]);

        return $this->success([
            'message' => "Added \"{$key->label}\" to the Multi-Key Failover Pool.",
            'key' => $key->toAdminArray(),
        ], null, 201);
    }

    /**
     * Import the existing agency_internal or server env Serper key into the managed Multi-Key Pool.
     */
    public function importLegacySerpKey(Request $request): JsonResponse
    {
        $rawKey = SerperProvider::resolvePlatformSharedApiKey();
        $label = 'Primary Serper Key (Imported)';
        if ($rawKey === '') {
            $rawKey = SerperProvider::resolveEnvApiKey();
            $label = 'Server Env Serper Key (Imported)';
        }

        if ($rawKey === '') {
            return $this->error('No existing legacy or environment Serper key found to import.', 'NO_LEGACY_KEY', null, 404);
        }

        // Prevent duplicate import
        foreach (PlatformApiKey::where('provider', 'serper')->get() as $existing) {
            if ($existing->getDecryptedKey() === $rawKey) {
                return $this->error('This Serper key is already in your Multi-Key Pool.', 'ALREADY_IMPORTED', null, 422);
            }
        }

        $hint = strlen($rawKey) >= 4 ? '••••' . substr($rawKey, -4) : '••••';

        $key = PlatformApiKey::create([
            'provider' => 'serper',
            'label' => $label,
            'encrypted_key' => PlatformApiKey::encryptKey($rawKey),
            'key_hint' => $hint,
            'priority' => 1,
            'status' => PlatformApiKey::STATUS_ACTIVE,
            'monthly_limit' => 2500,
            'credits_used' => 0,
            'total_requests' => 0,
            'created_by_user_id' => $request->user()->id,
        ]);

        return $this->success([
            'message' => 'Imported existing Serper key into the Multi-Key Pool.',
            'key' => $key->toAdminArray(),
        ], null, 201);
    }

    /**
     * Update a pool key's label, priority, monthly limit, status, or reset exhausted counter.
     */
    public function updateSerpKey(Request $request, PlatformApiKey $key): JsonResponse
    {
        $validated = $request->validate([
            'label' => ['sometimes', 'string', 'min:2', 'max:120'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:999'],
            'monthly_limit' => ['sometimes', 'integer', 'min:100', 'max:10000000'],
            'status' => ['sometimes', Rule::in([
                PlatformApiKey::STATUS_ACTIVE,
                PlatformApiKey::STATUS_DISABLED,
                PlatformApiKey::STATUS_EXHAUSTED,
            ])],
            'reset_usage' => ['sometimes', 'boolean'],
        ]);

        $updates = [];
        foreach (['label', 'priority', 'monthly_limit', 'status'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updates[$field] = $validated[$field];
            }
        }

        if (!empty($validated['reset_usage'])) {
            $updates['credits_used'] = 0;
            $updates['status'] = PlatformApiKey::STATUS_ACTIVE;
            $updates['exhausted_at'] = null;
            $updates['last_error'] = null;
        } elseif (($updates['status'] ?? null) === PlatformApiKey::STATUS_ACTIVE) {
            $updates['exhausted_at'] = null;
            $updates['last_error'] = null;
        }

        $key->update($updates);

        return $this->success([
            'message' => 'API key settings updated.',
            'key' => $key->fresh()->toAdminArray(),
        ]);
    }

    /**
     * Remove a key from the Multi-Key Pool.
     */
    public function deleteSerpKey(PlatformApiKey $key): JsonResponse
    {
        $label = $key->label;
        $key->delete();

        return $this->success([
            'message' => "Removed \"{$label}\" from the Multi-Key Pool.",
        ]);
    }

    /**
     * Get DataForSEO v3 platform-wide credentials status (for Search Volume, KD, CPC & Backlinks).
     */
    public function getDataForSeo(): JsonResponse
    {
        $creds = \App\Domain\Competitors\Providers\DataForSeoProvider::resolveCredentials();
        $dbRow = PlatformApiKey::where('provider', 'dataforseo')
            ->where('status', PlatformApiKey::STATUS_ACTIVE)
            ->orderBy('priority')
            ->orderBy('id')
            ->first();

        return $this->success([
            'configured' => $creds['login'] !== '' && $creds['password'] !== '',
            'source' => $creds['source'],
            'login_hint' => $creds['login'] !== '' ? $creds['login'] : null,
            'updated_at' => $dbRow?->updated_at?->toIso8601String(),
            'last_error' => $dbRow?->last_error,
        ]);
    }

    /**
     * Live-verify and save encrypted platform-wide DataForSEO v3 credentials.
     */
    public function saveDataForSeo(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'min:3', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:255'],
            'skip_verify' => ['nullable', 'boolean'],
        ]);

        $login = trim($validated['login']);
        $password = trim($validated['password']);
        $balance = null;

        if (empty($validated['skip_verify'])) {
            $provider = new \App\Domain\Competitors\Providers\DataForSeoProvider();
            $check = $provider->verifyCredentials($login, $password);
            if (!($check['valid'] ?? false)) {
                return $this->error(
                    $check['error'] ?? 'Could not verify DataForSEO credentials.',
                    'DATAFORSEO_INVALID',
                    null,
                    422
                );
            }
            $balance = $check['balance'] ?? null;
        }

        // Replace any existing active admin DataForSEO row cleanly
        PlatformApiKey::where('provider', 'dataforseo')->delete();

        $key = PlatformApiKey::create([
            'provider' => 'dataforseo',
            'label' => 'DataForSEO v3 Platform Account',
            'encrypted_key' => PlatformApiKey::encryptKey(json_encode([
                'login' => $login,
                'password' => $password,
            ])),
            'key_hint' => $login,
            'priority' => 1,
            'status' => PlatformApiKey::STATUS_ACTIVE,
            'monthly_limit' => 100000,
            'credits_used' => 0,
            'total_requests' => 0,
            'created_by_user_id' => $request->user()->id,
        ]);

        return $this->success([
            'message' => 'DataForSEO v3 verified and activated across all workspaces (Search Volume, KD, CPC & Backlinks unlocked).',
            'configured' => true,
            'source' => 'admin_panel',
            'login_hint' => $login,
            'balance' => $balance,
            'key_id' => $key->id,
        ], null, 201);
    }

    /**
     * Disconnect Admin Panel DataForSEO v3 credentials.
     */
    public function deleteDataForSeo(): JsonResponse
    {
        PlatformApiKey::where('provider', 'dataforseo')->delete();

        return $this->success([
            'message' => 'DataForSEO credentials disconnected.',
            'configured' => \App\Domain\Competitors\Providers\DataForSeoProvider::resolveCredentials()['login'] !== '',
        ]);
    }

    /**
     * Get platform-wide Google PageSpeed Insights v5 API key status (FREE — 25,000 queries/day).
     */
    public function getPageSpeed(): JsonResponse
    {
        $resolved = \App\Domain\TechnicalSeo\Services\CoreWebVitalsService::resolveApiKey();
        $dbRow = PlatformApiKey::where('provider', 'pagespeed')
            ->where('status', PlatformApiKey::STATUS_ACTIVE)
            ->orderBy('priority')
            ->orderBy('id')
            ->first();

        return $this->success([
            'configured' => $resolved['key'] !== '',
            'source' => $resolved['source'],
            'key_hint' => $dbRow?->key_hint ?: ($resolved['source'] === 'env' ? 'ENV (PAGESPEED_API_KEY)' : null),
            'total_requests' => $dbRow?->total_requests ?? 0,
            'updated_at' => $dbRow?->updated_at?->toIso8601String(),
        ]);
    }

    /**
     * Live-verify and save encrypted Google PageSpeed Insights v5 API key.
     */
    public function savePageSpeed(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => ['required', 'string', 'min:15', 'max:255'],
            'skip_verify' => ['nullable', 'boolean'],
        ]);

        $rawKey = trim($validated['api_key']);
        if (empty($validated['skip_verify'])) {
            $cwv = new \App\Domain\TechnicalSeo\Services\CoreWebVitalsService();
            $check = $cwv->verifyApiKey($rawKey);
            if (!($check['valid'] ?? false)) {
                return $this->error(
                    $check['error'] ?? 'Could not verify Google PageSpeed Insights API key.',
                    'PAGESPEED_KEY_INVALID',
                    null,
                    422
                );
            }
        }

        PlatformApiKey::where('provider', 'pagespeed')->delete();

        $hint = substr($rawKey, 0, 6) . '••••' . substr($rawKey, -4);
        $key = PlatformApiKey::create([
            'provider' => 'pagespeed',
            'label' => 'Google PageSpeed Insights v5 (Free)',
            'encrypted_key' => PlatformApiKey::encryptKey($rawKey),
            'key_hint' => $hint,
            'priority' => 1,
            'status' => PlatformApiKey::STATUS_ACTIVE,
            'monthly_limit' => 750000,
            'credits_used' => 0,
            'total_requests' => 0,
            'created_by_user_id' => $request->user()->id,
        ]);

        return $this->success([
            'message' => 'Google PageSpeed Insights API key verified and activated across all workspaces (Live Lighthouse & Core Web Vitals unlocked)!',
            'configured' => true,
            'source' => 'admin_panel',
            'key_hint' => $hint,
            'key_id' => $key->id,
        ], null, 201);
    }

    /**
     * Disconnect Admin Panel Google PageSpeed Insights API key.
     */
    public function deletePageSpeed(): JsonResponse
    {
        PlatformApiKey::where('provider', 'pagespeed')->delete();
        $resolved = \App\Domain\TechnicalSeo\Services\CoreWebVitalsService::resolveApiKey();

        return $this->success([
            'message' => 'Google PageSpeed Insights key disconnected.',
            'configured' => $resolved['key'] !== '',
        ]);
    }

    /**
     * Get all platform settings (plan quotas, smart cache config, registration controls).
     */
    public function getSettings(): JsonResponse
    {
        return $this->success([
            'settings' => PlatformSetting::getAllMerged(),
            'cache_stats' => [
                'active_entries' => GlobalSerpCache::where('expires_at', '>', now())->count(),
                'total_entries' => GlobalSerpCache::count(),
                'total_hits' => (int) GlobalSerpCache::sum('hit_count'),
                'total_credits_saved' => (int) GlobalSerpCache::sum('credits_saved'),
            ],
        ]);
    }

    /**
     * Update platform settings from the Super Admin Control Panel.
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'serp_quotas' => ['sometimes', 'array'],
            'serp_quotas.*.daily' => ['required_with:serp_quotas', 'integer', 'min:0', 'max:999999'],
            'serp_quotas.*.monthly' => ['required_with:serp_quotas', 'integer', 'min:0', 'max:9999999'],
            'serp_cache' => ['sometimes', 'array'],
            'serp_cache.enabled' => ['sometimes', 'boolean'],
            'serp_cache.ttl_hours' => ['sometimes', 'integer', 'min:0', 'max:168'],
            'serp_cache.default_depth' => ['sometimes', 'integer', Rule::in([20, 30, 50, 100])],
            'registration' => ['sometimes', 'array'],
            'registration.allow_public_registration' => ['sometimes', 'boolean'],
            'registration.default_signup_plan' => ['sometimes', Rule::in(['free', 'starter', 'agency_pro', 'enterprise'])],
            'payment' => ['sometimes', 'array'],
            'payment.bkash_number' => ['sometimes', 'string', 'min:10', 'max:25'],
            'payment.bkash_type' => ['sometimes', 'string', 'max:60'],
            'payment.usd_to_bdt_rate' => ['sometimes', 'integer', 'min:50', 'max:500'],
        ]);

        foreach (['serp_quotas', 'serp_cache', 'registration', 'payment'] as $section) {
            if (isset($validated[$section])) {
                $merged = array_replace_recursive(PlatformSetting::getValue($section), $validated[$section]);
                if ($section === 'registration') {
                    $merged['free_tier_default_applied'] = true;
                }
                PlatformSetting::setValue($section, $merged);
            }
        }

        return $this->success([
            'message' => 'Platform settings saved and applied live.',
            'settings' => PlatformSetting::getAllMerged(),
        ]);
    }

    /**
     * Flush all Smart Cross-User SERP Cache entries immediately.
     */
    public function flushCache(): JsonResponse
    {
        $deleted = GlobalSerpCache::count();
        GlobalSerpCache::query()->delete();

        return $this->success([
            'message' => "Flushed {$deleted} cached SERP entries.",
            'deleted' => $deleted,
        ]);
    }

    /**
     * List all platform users with search, workspace count, website count, and status.
     */
    public function listUsers(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $planFilter = trim((string) $request->query('plan', ''));

        $query = User::with(['memberships.organization.subscription'])
            ->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%");
            });
        }

        $users = $query->limit(200)->get()->map(function (User $u) {
            $validMemberships = $u->memberships->filter(fn ($m) => $m->organization !== null)->values();
            $primaryMembership = $validMemberships->firstWhere('role', OrganizationMember::ROLE_OWNER)
                ?? $validMemberships->first();
            $primaryOrg = $primaryMembership?->organization;
            $primaryPlan = $primaryOrg ? $primaryOrg->getEffectivePlan() : ['id' => 'free', 'name' => 'Free Plan'];

            $orgIds = $validMemberships->pluck('organization_id')->unique()->values();
            $userWebsites = $orgIds->isNotEmpty()
                ? Website::whereIn('organization_id', $orgIds)->orderByDesc('created_at')->get(['id', 'name', 'domain', 'platform', 'health_score'])
                : collect();

            $auditsCount = $orgIds->isNotEmpty() ? AuditRun::whereIn('organization_id', $orgIds)->count() : 0;
            $speedTestsCount = $orgIds->isNotEmpty() ? SpeedTestRun::whereIn('organization_id', $orgIds)->count() : 0;
            $articlesCount = $orgIds->isNotEmpty() ? ContentArticle::whereIn('organization_id', $orgIds)->count() : 0;
            $lastAuditLog = AuditLog::where('user_id', $u->id)->orderByDesc('created_at')->first();

            $authActions = ['user.registered', 'user.registered_google', 'user.logged_in', 'user.logged_in_google'];
            $firstAuthLog = AuditLog::where('user_id', $u->id)
                ->whereIn('action', $authActions)
                ->orderBy('created_at')
                ->first();
            $lastAuthLog = AuditLog::where('user_id', $u->id)
                ->whereIn('action', $authActions)
                ->orderByDesc('created_at')
                ->first();
            $totalLogins = max(
                1,
                AuditLog::where('user_id', $u->id)->whereIn('action', $authActions)->count()
            );

            return [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'avatar_url' => $u->avatar_url,
                'job_title' => $u->job_title,
                'auth_provider' => $u->auth_provider ?? ($u->google_id ? 'google' : 'email'),
                'google_connected' => !empty($u->google_id),
                'is_super_admin' => $u->isSuperAdmin(),
                'explicit_super_admin' => (bool) $u->is_super_admin,
                'status' => $u->status ?? 'active',
                'primary_org_id' => $primaryOrg?->id,
                'primary_org_name' => $primaryOrg?->name,
                'primary_plan' => $primaryPlan['id'] ?? 'free',
                'primary_plan_name' => $primaryPlan['name'] ?? 'Free Plan',
                'workspaces_count' => $orgIds->count(),
                'websites_count' => $userWebsites->count(),
                'website_domains' => $userWebsites->take(4)->pluck('domain')->values(),
                'audits_count' => $auditsCount,
                'speed_tests_count' => $speedTestsCount,
                'articles_count' => $articlesCount,
                'first_login_at' => ($firstAuthLog?->created_at ?? $u->created_at)?->toIso8601String(),
                'last_login_at' => ($lastAuthLog?->created_at ?? $u->created_at)?->toIso8601String(),
                'total_logins' => $totalLogins,
                'last_active_at' => $lastAuditLog?->created_at?->toIso8601String() ?? $u->updated_at?->toIso8601String(),
                'workspaces' => $validMemberships->map(fn ($m) => [
                    'id' => $m->organization->id,
                    'name' => $m->organization->name,
                    'plan' => $m->organization->getEffectivePlanId(),
                    'plan_name' => $m->organization->getEffectivePlan()['name'] ?? 'Free Plan',
                    'role' => $m->role,
                ])->values(),
                'created_at' => $u->created_at?->toIso8601String(),
            ];
        });

        if ($planFilter !== '' && $planFilter !== 'all') {
            $users = $users->filter(fn ($u) => $u['primary_plan'] === $planFilter)->values();
        }

        return $this->success(['users' => $users->values()]);
    }

    /**
     * 1-Click Super Admin Plan Upgrade/Downgrade directly for a user's workspace.
     */
    public function updateUserPlan(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'billing_plan' => ['required', Rule::in(['free', 'starter', 'agency_pro', 'enterprise', 'agency_internal'])],
            'organization_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);

        $membershipQuery = OrganizationMember::with('organization')
            ->where('user_id', $user->id);

        if (!empty($validated['organization_id'])) {
            $membershipQuery->where('organization_id', (int) $validated['organization_id']);
        } else {
            $membershipQuery->orderByRaw("CASE WHEN role = 'owner' THEN 0 ELSE 1 END");
        }

        $membership = $membershipQuery->first();
        $organization = $membership?->organization;

        if (!$organization) {
            return $this->error('No workspace found for this user.', 'WORKSPACE_NOT_FOUND', null, 404);
        }

        $oldPlan = $organization->getEffectivePlanId();
        $newPlan = $validated['billing_plan'];

        $this->applyOrganizationPlanChange($organization, $newPlan, $request->user(), $request, $validated['note'] ?? null);

        $effective = $organization->fresh()->getEffectivePlan();

        return $this->success([
            'message' => "Updated {$user->name}'s workspace ({$organization->name}) from {$oldPlan} to {$effective['name']}.",
            'organization_id' => $organization->id,
            'old_plan' => $oldPlan,
            'new_plan' => $effective['id'] ?? $newPlan,
            'new_plan_name' => $effective['name'] ?? $newPlan,
            'capabilities' => $organization->fresh()->getCapabilities(),
        ]);
    }

    /**
     * Full 360° User Inspector: workspaces, connected websites, audits, speed tests, AI articles & timeline.
     */
    public function userActivity(Request $request, User $user): JsonResponse
    {
        $user->load(['memberships.organization.subscription']);
        $validMemberships = $user->memberships->filter(fn ($m) => $m->organization !== null)->values();
        $orgIds = $validMemberships->pluck('organization_id')->unique()->values();

        $websites = $orgIds->isNotEmpty()
            ? Website::whereIn('organization_id', $orgIds)->with('organization:id,name')->orderByDesc('created_at')->get()
            : collect();

        $websiteIds = $websites->pluck('id')->values();
        $websiteById = $websites->keyBy('id');

        $integrationsBySite = $websiteIds->isNotEmpty()
            ? WebsiteIntegration::whereIn('website_id', $websiteIds)
                ->where('status', WebsiteIntegration::STATUS_CONNECTED)
                ->get()
                ->groupBy('website_id')
            : collect();

        $auditCountsBySite = $websiteIds->isNotEmpty()
            ? AuditRun::selectRaw('website_id, COUNT(*) as cnt')->whereIn('website_id', $websiteIds)->groupBy('website_id')->pluck('cnt', 'website_id')
            : collect();
        $speedCountsBySite = $websiteIds->isNotEmpty()
            ? SpeedTestRun::selectRaw('website_id, COUNT(*) as cnt')->whereIn('website_id', $websiteIds)->groupBy('website_id')->pluck('cnt', 'website_id')
            : collect();
        $articleCountsBySite = $websiteIds->isNotEmpty()
            ? ContentArticle::selectRaw('website_id, COUNT(*) as cnt')->whereIn('website_id', $websiteIds)->groupBy('website_id')->pluck('cnt', 'website_id')
            : collect();

        $formattedWebsites = $websites->map(function (Website $w) use ($integrationsBySite, $auditCountsBySite, $speedCountsBySite, $articleCountsBySite) {
            $providers = ($integrationsBySite->get($w->id) ?? collect())->pluck('provider')->all();
            return [
                'id' => $w->id,
                'name' => $w->name,
                'domain' => $w->domain,
                'target_url' => $w->target_url,
                'platform' => $w->platform,
                'organization_id' => $w->organization_id,
                'organization_name' => $w->organization?->name ?? 'Workspace',
                'verification_status' => $w->verification_status,
                'health_score' => $w->health_score,
                'gsc_connected' => in_array(WebsiteIntegration::PROVIDER_GSC, $providers, true),
                'ga4_connected' => in_array(WebsiteIntegration::PROVIDER_GA4, $providers, true),
                'cms_connected' => count(array_intersect($providers, ['wordpress_rest', 'shopify_graphql', 'custom_webhook'])) > 0,
                'connected_providers' => $providers,
                'audits_count' => (int) ($auditCountsBySite[$w->id] ?? 0),
                'speed_tests_count' => (int) ($speedCountsBySite[$w->id] ?? 0),
                'articles_count' => (int) ($articleCountsBySite[$w->id] ?? 0),
                'last_crawled_at' => $w->last_crawled_at?->toIso8601String(),
                'created_at' => $w->created_at?->toIso8601String(),
            ];
        })->values();

        // Recent Speed Tests
        $speedRuns = $orgIds->isNotEmpty()
            ? SpeedTestRun::whereIn('organization_id', $orgIds)
                ->with('website:id,name,domain')
                ->orderByDesc('tested_at')
                ->limit(30)
                ->get()
            : collect();

        // Recent Technical Audits
        $audits = $orgIds->isNotEmpty()
            ? AuditRun::whereIn('organization_id', $orgIds)
                ->with('website:id,name,domain')
                ->orderByDesc('created_at')
                ->limit(30)
                ->get()
            : collect();

        // Recent AI Content Articles
        $articles = $orgIds->isNotEmpty()
            ? ContentArticle::whereIn('organization_id', $orgIds)
                ->with('website:id,name,domain')
                ->orderByDesc('created_at')
                ->limit(30)
                ->get()
            : collect();

        // Audit Logs for this user or their workspaces
        $auditLogs = AuditLog::with('user:id,name,email', 'organization:id,name')
            ->where(function ($q) use ($user, $orgIds) {
                $q->where('user_id', $user->id);
                if ($orgIds->isNotEmpty()) {
                    $q->orWhereIn('organization_id', $orgIds);
                }
            })
            ->orderByDesc('created_at')
            ->limit(80)
            ->get();

        // Build unified chronological timeline
        $timeline = collect();

        foreach ($auditLogs as $log) {
            $siteId = is_array($log->new_values) ? ($log->new_values['website_id'] ?? null) : null;
            if (!$siteId && $log->auditable_type === Website::class) {
                $siteId = $log->auditable_id;
            }
            $site = $siteId ? $websiteById->get((int) $siteId) : null;
            $domain = $site?->domain ?? (is_array($log->new_values) ? ($log->new_values['domain'] ?? null) : null);

            $timeline->push([
                'id' => 'log-' . $log->id,
                'category' => $this->categorizeAction($log->action),
                'action' => $log->action,
                'label' => $this->humanizeAction($log->action),
                'detail' => $this->describeAuditLog($log, $domain),
                'domain' => $domain,
                'organization_name' => $log->organization?->name,
                'meta' => $log->new_values,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);
        }

        // Also include SpeedTestRuns that weren't logged in AuditLog (legacy runs)
        $loggedSpeedIds = $auditLogs
            ->where('action', 'speed.tested')
            ->pluck('auditable_id')
            ->filter()
            ->all();

        foreach ($speedRuns as $run) {
            if (in_array($run->id, $loggedSpeedIds, true)) {
                continue;
            }
            $timeline->push([
                'id' => 'speed-' . $run->id,
                'category' => 'speed',
                'action' => 'speed.tested',
                'label' => 'Ran Website Speed Test',
                'detail' => sprintf(
                    '%s — Mobile %s/100 • Desktop %s/100 (%d tasks)',
                    $run->domain ?: ($run->website?->domain ?? $run->url),
                    $run->mobile_score ?? 'N/A',
                    $run->desktop_score ?? 'N/A',
                    $run->issues_count ?? 0
                ),
                'domain' => $run->domain ?: $run->website?->domain,
                'organization_name' => $websiteById->get($run->website_id)?->organization?->name,
                'meta' => [
                    'mobile_score' => $run->mobile_score,
                    'desktop_score' => $run->desktop_score,
                    'url' => $run->url,
                ],
                'created_at' => ($run->tested_at ?? $run->created_at)?->toIso8601String(),
            ]);
        }

        // Include AuditRuns
        foreach ($audits as $a) {
            $timeline->push([
                'id' => 'audit-' . $a->id,
                'category' => 'audits',
                'action' => 'audit.completed',
                'label' => 'Completed Site Technical Audit',
                'detail' => sprintf(
                    '%s — Health Score %d/100 (%d critical, %d warnings)',
                    $a->website?->domain ?? 'Website',
                    $a->overall_score ?? 0,
                    $a->critical_count ?? 0,
                    $a->warning_count ?? 0
                ),
                'domain' => $a->website?->domain,
                'organization_name' => $websiteById->get($a->website_id)?->organization?->name,
                'meta' => [
                    'overall_score' => $a->overall_score,
                    'critical_count' => $a->critical_count,
                    'warning_count' => $a->warning_count,
                ],
                'created_at' => $a->created_at?->toIso8601String(),
            ]);
        }

        // Always include the user's 1st Account Opened / Joined Platform milestone in the timeline
        $hasRegistrationLog = $auditLogs->contains(
            fn (AuditLog $l) => (int) $l->user_id === (int) $user->id
                && in_array($l->action, ['user.registered', 'user.registered_google'], true)
        );

        if (!$hasRegistrationLog && $user->created_at) {
            $providerLabel = $user->google_id ? 'Google Sign-In' : 'Email & Password';
            $timeline->push([
                'id' => 'signup-' . $user->id,
                'category' => 'auth',
                'action' => $user->google_id ? 'user.registered_google' : 'user.registered',
                'label' => '1st Account Opened (Joined Platform)',
                'detail' => "{$user->email} • Signed up via {$providerLabel}",
                'domain' => null,
                'organization_name' => $validMemberships->first()?->organization?->name,
                'meta' => ['auth_provider' => $user->auth_provider ?? ($user->google_id ? 'google' : 'email')],
                'created_at' => $user->created_at->toIso8601String(),
            ]);
        }

        $authActions = ['user.registered', 'user.registered_google', 'user.logged_in', 'user.logged_in_google'];
        $firstAuthLog = AuditLog::where('user_id', $user->id)
            ->whereIn('action', $authActions)
            ->orderBy('created_at')
            ->first();
        $lastAuthLog = AuditLog::where('user_id', $user->id)
            ->whereIn('action', $authActions)
            ->orderByDesc('created_at')
            ->first();
        $totalLogins = max(
            1,
            AuditLog::where('user_id', $user->id)->whereIn('action', $authActions)->count()
        );

        $sortedTimeline = $timeline
            ->sortByDesc(fn ($item) => $item['created_at'] ?? '')
            ->take(100)
            ->values();

        $totalAiTokens = $orgIds->isNotEmpty()
            ? (int) AiUsageLog::whereIn('organization_id', $orgIds)->sum('total_tokens')
            : 0;

        $primaryMembership = $validMemberships->firstWhere('role', OrganizationMember::ROLE_OWNER)
            ?? $validMemberships->first();
        $primaryOrg = $primaryMembership?->organization;

        return $this->success([
            'user' => array_merge($user->toProfileArray(), [
                'explicit_super_admin' => (bool) $user->is_super_admin,
                'primary_org_id' => $primaryOrg?->id,
                'primary_plan' => $primaryOrg ? $primaryOrg->getEffectivePlanId() : 'free',
                'primary_plan_name' => $primaryOrg ? ($primaryOrg->getEffectivePlan()['name'] ?? 'Free Plan') : 'Free Plan',
                'first_signup_at' => $user->created_at?->toIso8601String(),
                'first_login_at' => ($firstAuthLog?->created_at ?? $user->created_at)?->toIso8601String(),
                'last_login_at' => ($lastAuthLog?->created_at ?? $user->created_at)?->toIso8601String(),
                'first_login_ip' => $firstAuthLog?->ip_address,
                'last_login_ip' => $lastAuthLog?->ip_address,
                'total_logins' => $totalLogins,
            ]),
            'summary' => [
                'workspaces_count' => $validMemberships->count(),
                'websites_count' => $formattedWebsites->count(),
                'audits_count' => $orgIds->isNotEmpty() ? AuditRun::whereIn('organization_id', $orgIds)->count() : 0,
                'speed_tests_count' => $orgIds->isNotEmpty() ? SpeedTestRun::whereIn('organization_id', $orgIds)->count() : 0,
                'articles_count' => $orgIds->isNotEmpty() ? ContentArticle::whereIn('organization_id', $orgIds)->count() : 0,
                'published_articles_count' => $orgIds->isNotEmpty()
                    ? ContentArticle::whereIn('organization_id', $orgIds)->where('status', ContentArticle::STATUS_PUBLISHED)->count()
                    : 0,
                'ai_tokens_used' => $totalAiTokens,
            ],
            'workspaces' => $validMemberships->map(function ($m) {
                $org = $m->organization;
                $plan = $org->getEffectivePlan();
                return [
                    'id' => $org->id,
                    'name' => $org->name,
                    'slug' => $org->slug,
                    'role' => $m->role,
                    'billing_plan' => $org->billing_plan,
                    'effective_plan_id' => $plan['id'] ?? 'free',
                    'effective_plan_name' => $plan['name'] ?? 'Free Plan',
                    'websites_count' => $org->websites()->where('is_archived', false)->count(),
                    'members_count' => $org->members()->count(),
                ];
            })->values(),
            'websites' => $formattedWebsites,
            'timeline' => $sortedTimeline,
            'speed_runs' => $speedRuns->map(fn (SpeedTestRun $r) => [
                'id' => $r->id,
                'website_id' => $r->website_id,
                'domain' => $r->domain ?: $r->website?->domain,
                'url' => $r->url,
                'mobile_score' => $r->mobile_score,
                'desktop_score' => $r->desktop_score,
                'issues_count' => $r->issues_count,
                'tested_at' => ($r->tested_at ?? $r->created_at)?->toIso8601String(),
            ])->values(),
            'audits' => $audits->map(fn (AuditRun $a) => [
                'id' => $a->id,
                'website_id' => $a->website_id,
                'domain' => $a->website?->domain,
                'overall_score' => $a->overall_score,
                'technical_score' => $a->technical_score,
                'content_score' => $a->content_score,
                'critical_count' => $a->critical_count,
                'warning_count' => $a->warning_count,
                'pages_analyzed' => (int) (($a->summary_stats['total_pages_crawled'] ?? 0)),
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values(),
            'articles' => $articles->map(fn (ContentArticle $art) => [
                'id' => $art->id,
                'website_id' => $art->website_id,
                'domain' => $art->website?->domain,
                'title' => $art->title,
                'target_keyword' => $art->target_keyword,
                'status' => $art->status,
                'word_count' => $art->word_count,
                'seo_score' => $art->seo_score,
                'published_url' => $art->published_url,
                'published_at' => $art->published_at?->toIso8601String(),
                'created_at' => $art->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    /**
     * Global Platform Activity History across ALL users & websites (filterable by category & search).
     */
    public function globalActivity(Request $request): JsonResponse
    {
        $category = trim((string) $request->query('category', 'all'));
        $search = strtolower(trim((string) $request->query('search', '')));
        $limit = min(150, max(10, (int) $request->query('limit', 80)));

        $websitesById = Website::all(['id', 'name', 'domain', 'organization_id'])->keyBy('id');

        $events = collect();

        // 1. AuditLog entries (logins, registrations, website connects, verifications, crawls, blogs, plan upgrades)
        $logs = AuditLog::with(['user:id,name,email,avatar_url', 'organization:id,name,billing_plan'])
            ->orderByDesc('created_at')
            ->limit(150)
            ->get();

        $loggedSpeedIds = [];

        foreach ($logs as $log) {
            if ($log->action === 'speed.tested' && $log->auditable_id) {
                $loggedSpeedIds[] = $log->auditable_id;
            }
            $siteId = is_array($log->new_values) ? ($log->new_values['website_id'] ?? null) : null;
            if (!$siteId && $log->auditable_type === Website::class) {
                $siteId = $log->auditable_id;
            }
            $site = $siteId ? $websitesById->get((int) $siteId) : null;
            $domain = $site?->domain ?? (is_array($log->new_values) ? ($log->new_values['domain'] ?? null) : null);

            $events->push([
                'id' => 'log-' . $log->id,
                'category' => $this->categorizeAction($log->action),
                'action' => $log->action,
                'label' => $this->humanizeAction($log->action),
                'detail' => $this->describeAuditLog($log, $domain),
                'user' => $log->user ? [
                    'id' => $log->user->id,
                    'name' => $log->user->name,
                    'email' => $log->user->email,
                    'avatar_url' => $log->user->avatar_url,
                ] : null,
                'organization' => $log->organization ? [
                    'id' => $log->organization->id,
                    'name' => $log->organization->name,
                    'plan' => $log->organization->billing_plan,
                ] : null,
                'domain' => $domain,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);
        }

        // 2. Recent Speed Tests (fill in any historical runs not in AuditLog)
        $speedRuns = SpeedTestRun::with(['website:id,name,domain,organization_id', 'website.organization:id,name,billing_plan'])
            ->orderByDesc('tested_at')
            ->limit(60)
            ->get();

        foreach ($speedRuns as $run) {
            if (in_array($run->id, $loggedSpeedIds, true)) {
                continue;
            }
            $org = $run->website?->organization;
            $owner = $org ? OrganizationMember::with('user:id,name,email,avatar_url')
                ->where('organization_id', $org->id)
                ->where('role', OrganizationMember::ROLE_OWNER)
                ->first()?->user : null;

            $domain = $run->domain ?: $run->website?->domain;
            $events->push([
                'id' => 'speed-' . $run->id,
                'category' => 'speed',
                'action' => 'speed.tested',
                'label' => 'Ran Website Speed Test',
                'detail' => sprintf(
                    '%s — Mobile %s/100 • Desktop %s/100 (%d tasks)',
                    $domain ?: $run->url,
                    $run->mobile_score ?? 'N/A',
                    $run->desktop_score ?? 'N/A',
                    $run->issues_count ?? 0
                ),
                'user' => $owner ? [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'email' => $owner->email,
                    'avatar_url' => $owner->avatar_url,
                ] : null,
                'organization' => $org ? [
                    'id' => $org->id,
                    'name' => $org->name,
                    'plan' => $org->billing_plan,
                ] : null,
                'domain' => $domain,
                'created_at' => ($run->tested_at ?? $run->created_at)?->toIso8601String(),
            ]);
        }

        // 3. Recent Completed Audits
        $audits = AuditRun::with(['website:id,name,domain,organization_id', 'organization:id,name,billing_plan'])
            ->orderByDesc('created_at')
            ->limit(60)
            ->get();

        foreach ($audits as $a) {
            $owner = $a->organization_id ? OrganizationMember::with('user:id,name,email,avatar_url')
                ->where('organization_id', $a->organization_id)
                ->where('role', OrganizationMember::ROLE_OWNER)
                ->first()?->user : null;

            $events->push([
                'id' => 'audit-' . $a->id,
                'category' => 'audits',
                'action' => 'audit.completed',
                'label' => 'Completed Site Audit',
                'detail' => sprintf(
                    '%s — Health %d/100 (%d critical, %d warnings)',
                    $a->website?->domain ?? 'Website',
                    $a->overall_score ?? 0,
                    $a->critical_count ?? 0,
                    $a->warning_count ?? 0
                ),
                'user' => $owner ? [
                    'id' => $owner->id,
                    'name' => $owner->name,
                    'email' => $owner->email,
                    'avatar_url' => $owner->avatar_url,
                ] : null,
                'organization' => $a->organization ? [
                    'id' => $a->organization->id,
                    'name' => $a->organization->name,
                    'plan' => $a->organization->billing_plan,
                ] : null,
                'domain' => $a->website?->domain,
                'created_at' => $a->created_at?->toIso8601String(),
            ]);
        }

        // 4. Include 1st Account Opened (Joined Platform) events for any user missing a registration AuditLog
        $loggedRegUserIds = $logs
            ->whereIn('action', ['user.registered', 'user.registered_google'])
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->all();

        $recentSignups = User::with('memberships.organization')
            ->orderByDesc('created_at')
            ->limit(60)
            ->get();

        foreach ($recentSignups as $u) {
            if (in_array($u->id, $loggedRegUserIds, true) || !$u->created_at) {
                continue;
            }
            $primaryOrg = $u->memberships->first()?->organization;
            $providerLabel = $u->google_id ? 'Google Sign-In' : 'Email & Password';
            $events->push([
                'id' => 'signup-' . $u->id,
                'category' => 'auth',
                'action' => $u->google_id ? 'user.registered_google' : 'user.registered',
                'label' => '1st Account Opened (Joined Platform)',
                'detail' => "{$u->email} • Signed up via {$providerLabel}",
                'user' => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'avatar_url' => $u->avatar_url,
                ],
                'organization' => $primaryOrg ? [
                    'id' => $primaryOrg->id,
                    'name' => $primaryOrg->name,
                    'plan' => $primaryOrg->billing_plan,
                ] : null,
                'domain' => null,
                'created_at' => $u->created_at->toIso8601String(),
            ]);
        }

        $filtered = $events
            ->when($category !== '' && $category !== 'all', fn ($c) => $c->where('category', $category))
            ->when($search !== '', function ($c) use ($search) {
                return $c->filter(function ($ev) use ($search) {
                    $haystack = strtolower(implode(' ', [
                        $ev['label'] ?? '',
                        $ev['detail'] ?? '',
                        $ev['action'] ?? '',
                        $ev['domain'] ?? '',
                        $ev['user']['name'] ?? '',
                        $ev['user']['email'] ?? '',
                        $ev['organization']['name'] ?? '',
                    ]));
                    return str_contains($haystack, $search);
                });
            })
            ->sortByDesc(fn ($e) => $e['created_at'] ?? '')
            ->take($limit)
            ->values();

        return $this->success([
            'events' => $filtered,
            'total' => $filtered->count(),
        ]);
    }

    /**
     * Update a user's status (active / suspended) or Super Admin privilege.
     */
    public function updateUser(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'suspended'])],
            'is_super_admin' => ['sometimes', 'boolean'],
        ]);

        if ((int) $user->id === (int) $request->user()->id) {
            if (($validated['status'] ?? null) === 'suspended') {
                return $this->error('You cannot suspend your own Super Admin account.', 'SELF_ACTION_BLOCKED', null, 422);
            }
            if (array_key_exists('is_super_admin', $validated) && !$validated['is_super_admin']) {
                return $this->error('You cannot remove Super Admin privileges from yourself.', 'SELF_ACTION_BLOCKED', null, 422);
            }
        }

        $updates = [];
        if (array_key_exists('status', $validated)) {
            $updates['status'] = $validated['status'];
            if ($validated['status'] === 'suspended') {
                $user->tokens()->delete(); // Immediately revoke active API tokens
            }
        }
        if (array_key_exists('is_super_admin', $validated)) {
            $updates['is_super_admin'] = (bool) $validated['is_super_admin'];
        }

        $user->update($updates);

        return $this->success([
            'message' => "Updated user {$user->name}.",
            'user' => $user->fresh()->toProfileArray(),
        ]);
    }

    /**
     * Permanently delete a user account (Super Admin only; self-deletion blocked).
     */
    public function deleteUser(Request $request, User $user): JsonResponse
    {
        if ((int) $user->id === (int) $request->user()->id) {
            return $this->error('You cannot delete your own account from Admin Panel.', 'SELF_ACTION_BLOCKED', null, 422);
        }

        $email = $user->email;
        $user->tokens()->delete();
        $user->delete();

        return $this->success([
            'message' => "Deleted user {$email}.",
        ]);
    }

    /**
     * List all workspaces/organizations with plan, websites, members, and real-time SERP usage.
     */
    public function listOrganizations(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = Organization::with('subscription')
            ->withCount(['websites', 'members'])
            ->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('slug', 'LIKE', "%{$search}%");
            });
        }

        $orgs = $query->limit(200)->get()->map(function (Organization $org) {
            $ownerMembership = OrganizationMember::with('user')
                ->where('organization_id', $org->id)
                ->where('role', OrganizationMember::ROLE_OWNER)
                ->first();

            $quota = $this->serpCreditService->getQuotaStatus($org);

            return [
                'id' => $org->id,
                'name' => $org->name,
                'slug' => $org->slug,
                'billing_plan' => $org->getEffectivePlanId(),
                'plan_name' => $org->getEffectivePlan()['name'] ?? 'Free Plan',
                'websites_count' => (int) $org->websites_count,
                'members_count' => (int) $org->members_count,
                'owner' => $ownerMembership?->user ? [
                    'id' => $ownerMembership->user->id,
                    'name' => $ownerMembership->user->name,
                    'email' => $ownerMembership->user->email,
                ] : null,
                'serp_quota' => $quota,
                'serp_quota_override' => $org->settings['serp_quota_override'] ?? null,
                'created_at' => $org->created_at?->toIso8601String(),
            ];
        });

        return $this->success(['organizations' => $orgs]);
    }

    /**
     * Update a workspace's billing plan, custom SERP quota override, or reset its monthly SERP usage.
     */
    public function updateOrganization(Request $request, Organization $organization): JsonResponse
    {
        $validated = $request->validate([
            'billing_plan' => ['sometimes', Rule::in(['free', 'starter', 'agency_pro', 'enterprise', 'agency_internal'])],
            'serp_quota_override' => ['sometimes', 'nullable', 'array'],
            'serp_quota_override.daily' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'serp_quota_override.monthly' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'reset_serp_usage' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);

        if (isset($validated['billing_plan'])) {
            $this->applyOrganizationPlanChange(
                $organization,
                $validated['billing_plan'],
                $request->user(),
                $request,
                $validated['note'] ?? null
            );
        }

        if (array_key_exists('serp_quota_override', $validated)) {
            $settings = is_array($organization->settings) ? $organization->settings : [];
            if ($validated['serp_quota_override'] === null || empty(array_filter($validated['serp_quota_override'], fn ($v) => $v !== null))) {
                unset($settings['serp_quota_override']);
            } else {
                $settings['serp_quota_override'] = [
                    'daily' => isset($validated['serp_quota_override']['daily']) ? (int) $validated['serp_quota_override']['daily'] : null,
                    'monthly' => isset($validated['serp_quota_override']['monthly']) ? (int) $validated['serp_quota_override']['monthly'] : null,
                ];
            }
            $organization->settings = $settings;
            $organization->save();
        }

        if (!empty($validated['reset_serp_usage'])) {
            SerpCreditUsage::where('organization_id', $organization->id)
                ->where('created_at', '>=', now()->startOfMonth())
                ->delete();
        }

        $freshOrg = $organization->fresh();
        $effectivePlan = $freshOrg->getEffectivePlan();

        return $this->success([
            'message' => "Updated workspace \"{$freshOrg->name}\" ({$effectivePlan['name']}).",
            'organization' => [
                'id' => $freshOrg->id,
                'name' => $freshOrg->name,
                'billing_plan' => $freshOrg->getEffectivePlanId(),
                'plan_name' => $effectivePlan['name'] ?? 'Free Plan',
                'serp_quota' => $this->serpCreditService->getQuotaStatus($freshOrg),
                'serp_quota_override' => $freshOrg->settings['serp_quota_override'] ?? null,
            ],
        ]);
    }

    /**
     * Atomically update both organizations.billing_plan and any active Subscription row so
     * Admin plan upgrades take effect immediately across all capability checks.
     */
    private function applyOrganizationPlanChange(
        Organization $organization,
        string $newPlan,
        User $adminUser,
        Request $request,
        ?string $note = null
    ): void {
        $oldPlan = $organization->getEffectivePlanId();
        $organization->billing_plan = $newPlan;
        $organization->save();

        // Keep any existing Subscription row synchronized so getEffectivePlan() never reads a stale tier
        if ($organization->subscriptions()->exists()) {
            Subscription::where('organization_id', $organization->id)
                ->update([
                    'plan_id' => $newPlan,
                    'status' => 'active',
                ]);
        }

        AuditLog::record(
            $organization->id,
            $adminUser->id,
            'admin.plan_updated',
            $organization,
            ['plan' => $oldPlan],
            [
                'old_plan' => $oldPlan,
                'new_plan' => $newPlan,
                'updated_by' => $adminUser->email,
                'note' => $note,
            ],
            $request
        );
    }

    private function categorizeAction(string $action): string
    {
        if (str_starts_with($action, 'website.') || str_contains($action, 'integration') || str_contains($action, 'gsc') || str_contains($action, 'ga4')) {
            return 'websites';
        }
        if (str_starts_with($action, 'crawler.') || str_starts_with($action, 'audit.')) {
            return 'audits';
        }
        if (str_starts_with($action, 'speed.')) {
            return 'speed';
        }
        if (str_starts_with($action, 'content_studio.') || str_contains($action, 'article') || str_contains($action, 'blog')) {
            return 'content';
        }
        if (str_starts_with($action, 'admin.plan') || str_contains($action, 'billing') || str_contains($action, 'subscription')) {
            return 'billing';
        }
        if (str_starts_with($action, 'user.')) {
            return 'auth';
        }
        return 'other';
    }

    private function humanizeAction(string $action): string
    {
        $map = [
            'user.registered' => 'Registered Account (Email)',
            'user.registered_google' => 'Registered Account (Google)',
            'user.logged_in' => 'Signed In (Email)',
            'user.logged_in_google' => 'Signed In (Google)',
            'user.profile_updated' => 'Updated Profile',
            'organization.created' => 'Created Workspace',
            'website.created' => 'Connected Website',
            'website.updated' => 'Updated Website Settings',
            'website.verified' => 'Verified Website Ownership',
            'website.archived' => 'Archived Website',
            'website.deleted' => 'Deleted Website',
            'integration.connected' => 'Connected Integration',
            'integration.disconnected' => 'Disconnected Integration',
            'crawler.dispatched' => 'Started Site Technical Audit',
            'speed.tested' => 'Ran Website Speed Test',
            'content_studio.brief_created' => 'Created AI Content Brief',
            'content_studio.article_drafted' => 'Generated AI Blog Draft',
            'content_studio.article_published' => 'Published Blog Post Live',
            'admin.plan_updated' => 'Admin Updated Plan Tier',
            'admin.logged_in' => 'Super Admin Signed In',
            'admin.created_admin' => 'Created New Super Admin',
            'admin.created_user' => 'Admin Created User Account',
            'admin.reset_password' => 'Admin Reset Account Password',
            'billing.bkash_payment_submitted' => 'Submitted bKash Upgrade Payment',
            'admin.payment_approved' => 'Admin Approved bKash Payment',
            'admin.payment_rejected' => 'Admin Rejected bKash Payment',
        ];

        return $map[$action] ?? ucwords(str_replace(['.', '_'], ' ', $action));
    }

    private function describeAuditLog(AuditLog $log, ?string $domain): string
    {
        $vals = is_array($log->new_values) ? $log->new_values : [];

        if ($log->action === 'billing.bkash_payment_submitted') {
            $trx = $vals['transaction_id'] ?? '';
            $num = $vals['sender_bkash_number'] ?? '';
            $bdt = isset($vals['amount_bdt']) ? '৳' . number_format((int) $vals['amount_bdt']) : '';
            $plan = $vals['plan_id'] ?? '';
            return "bKash {$bdt} for {$plan} • From {$num} • TrxID {$trx}";
        }

        if ($log->action === 'admin.payment_approved') {
            $trx = $vals['transaction_id'] ?? '';
            $plan = $vals['plan_id'] ?? '';
            return "Approved bKash TrxID {$trx} → Upgraded workspace to {$plan}";
        }

        if ($log->action === 'admin.payment_rejected') {
            $trx = $vals['transaction_id'] ?? '';
            $reason = $vals['reason'] ?? '';
            return "Rejected bKash TrxID {$trx}" . ($reason ? " ({$reason})" : '');
        }

        if ($log->action === 'admin.plan_updated') {
            $from = $vals['old_plan'] ?? 'previous';
            $to = $vals['new_plan'] ?? 'updated';
            $note = !empty($vals['note']) ? " • Note: {$vals['note']}" : '';
            return "Plan changed: {$from} → {$to}{$note}";
        }

        if ($log->action === 'speed.tested') {
            return sprintf(
                '%s — Mobile %s/100 • Desktop %s/100 (%d tasks)',
                $domain ?: ($vals['url'] ?? 'Website'),
                $vals['mobile_score'] ?? 'N/A',
                $vals['desktop_score'] ?? 'N/A',
                $vals['issues_count'] ?? 0
            );
        }

        if ($log->action === 'crawler.dispatched') {
            $pages = $vals['max_pages'] ?? 50;
            return ($domain ? "{$domain} — " : '') . "Technical crawl started (up to {$pages} pages)";
        }

        if (str_starts_with($log->action, 'content_studio.')) {
            $title = $vals['title'] ?? $vals['topic'] ?? $vals['keyword'] ?? null;
            return trim(($domain ? "{$domain}: " : '') . ($title ?: 'Content Studio action'));
        }

        if ($domain) {
            return $domain;
        }

        if (!empty($vals['email'])) {
            return (string) $vals['email'];
        }

        if (!empty($vals['name'])) {
            return (string) $vals['name'];
        }

        return $log->organization?->name ?? 'Workspace activity';
    }

    /**
     * Delete a workspace (blocked for the admin's own active agency_internal workspace).
     */
    public function deleteOrganization(Request $request, Organization $organization): JsonResponse
    {
        $isOwnInternal = $organization->billing_plan === 'agency_internal'
            && $organization->members()->where('user_id', $request->user()->id)->exists();

        if ($isOwnInternal) {
            return $this->error('Cannot delete your own primary platform internal workspace.', 'PRIMARY_ORG_PROTECTED', null, 422);
        }

        $name = $organization->name;
        $organization->delete();

        return $this->success([
            'message' => "Deleted workspace \"{$name}\" and all associated websites/data.",
        ]);
    }

    /**
     * List all websites across all organizations on the platform.
     */
    public function listWebsites(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = Website::with('organization')->latest();
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('domain', 'LIKE', "%{$search}%")
                    ->orWhere('name', 'LIKE', "%{$search}%");
            });
        }

        $websites = $query->limit(250)->get()->map(function (Website $w) {
            $gscConnected = WebsiteIntegration::where('website_id', $w->id)
                ->where('provider', WebsiteIntegration::PROVIDER_GSC)
                ->where('status', WebsiteIntegration::STATUS_CONNECTED)
                ->exists();
            $ga4Connected = WebsiteIntegration::where('website_id', $w->id)
                ->where('provider', WebsiteIntegration::PROVIDER_GA4)
                ->where('status', WebsiteIntegration::STATUS_CONNECTED)
                ->exists();

            return [
                'id' => $w->id,
                'name' => $w->name,
                'domain' => $w->domain,
                'platform' => $w->platform,
                'verification_status' => $w->verification_status,
                'health_score' => $w->health_score,
                'organization_id' => $w->organization_id,
                'organization_name' => $w->organization?->name ?? 'Unknown',
                'gsc_connected' => $gscConnected,
                'ga4_connected' => $ga4Connected,
                'created_at' => $w->created_at?->toIso8601String(),
            ];
        });

        return $this->success(['websites' => $websites]);
    }
}
