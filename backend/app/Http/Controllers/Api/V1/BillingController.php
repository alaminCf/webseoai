<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Billing\BillingManager;
use App\Domain\Billing\QuotaEnforcementService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\PaymentRequest;
use App\Models\PlatformSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    use ApiResponseTrait;

    protected BillingManager $billingManager;
    protected QuotaEnforcementService $quotaService;

    public function __construct(BillingManager $billingManager, QuotaEnforcementService $quotaService)
    {
        $this->billingManager = $billingManager;
        $this->quotaService = $quotaService;
    }

    /**
     * List available SaaS subscription plans.
     */
    public function indexPlans(Request $request): JsonResponse
    {
        $plans = config('saas.plans', []);
        /** @var Organization|null $org */
        $org = $request->attributes->get('organization');

        return $this->success([
            'plans' => array_values($plans),
            'current_plan' => $org ? $org->getEffectivePlan() : null,
        ]);
    }

    /**
     * Get real-time usage and quota metrics for current organization.
     */
    public function getUsage(Request $request): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $usage = $this->quotaService->getUsageSummary($org);

        return $this->success($usage);
    }

    /**
     * Create Checkout Session for upgrade or subscription creation.
     */
    public function createCheckoutSession(Request $request): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->isAdmin()) {
            return $this->error('Only owners or admins can manage subscription billing.', 'UNAUTHORIZED_BILLING', null, 403);
        }

        $validated = $request->validate([
            'plan_id' => ['required', 'string', Rule::in(array_keys(config('saas.plans', [])))],
            'billing_cycle' => ['nullable', 'string', Rule::in(['monthly', 'yearly'])],
            'success_url' => ['nullable', 'url'],
            'cancel_url' => ['nullable', 'url'],
        ]);

        $session = $this->billingManager->createCheckoutSession(
            $org,
            $validated['plan_id'],
            $validated['billing_cycle'] ?? 'monthly',
            $validated['success_url'] ?? null,
            $validated['cancel_url'] ?? null
        );

        return $this->success($session);
    }

    /**
     * Create Stripe Customer Billing Portal Session.
     */
    public function createPortalSession(Request $request): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->isAdmin()) {
            return $this->error('Only owners or admins can access the billing portal.', 'UNAUTHORIZED_BILLING', null, 403);
        }

        $validated = $request->validate([
            'return_url' => ['nullable', 'url'],
        ]);

        $session = $this->billingManager->createCustomerPortalSession($org, $validated['return_url'] ?? null);

        return $this->success($session);
    }

    /**
     * Cancel subscription.
     */
    public function cancelSubscription(Request $request): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->isOwner()) {
            return $this->error('Only organization owners can cancel subscriptions.', 'UNAUTHORIZED_BILLING', null, 403);
        }

        $validated = $request->validate([
            'immediate' => ['nullable', 'boolean'],
        ]);

        $sub = $this->billingManager->cancelSubscription($org, (bool) ($validated['immediate'] ?? false));

        return $this->success([
            'status' => $sub->status,
            'cancel_at_period_end' => $sub->cancel_at_period_end,
            'message' => $sub->cancel_at_period_end
                ? 'Subscription will be canceled at the end of the current billing cycle.'
                : 'Subscription canceled immediately.',
        ]);
    }

    /**
     * Resume a canceled subscription before end of period.
     */
    public function resumeSubscription(Request $request): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->isAdmin()) {
            return $this->error('Only owners or admins can resume subscriptions.', 'UNAUTHORIZED_BILLING', null, 403);
        }

        $sub = $this->billingManager->resumeSubscription($org);

        return $this->success([
            'status' => $sub->status,
            'cancel_at_period_end' => $sub->cancel_at_period_end,
            'message' => 'Subscription resumed successfully.',
        ]);
    }

    /**
     * Public verified webhook receiver from Stripe.
     */
    public function webhook(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature', '');

        $result = $this->billingManager->handleWebhook($payload, $signature);

        if (!$result['success']) {
            return response()->json($result, $result['status'] ?? 400);
        }

        return response()->json($result, 200);
    }

    /**
     * Get manual bKash payment configuration & plan prices in USD + BDT.
     */
    public function paymentConfig(Request $request): JsonResponse
    {
        /** @var Organization|null $org */
        $org = $request->attributes->get('organization');
        $paymentSettings = PlatformSetting::getValue('payment');
        $rate = max(1, (int) ($paymentSettings['usd_to_bdt_rate'] ?? 120));
        $bkashNumber = (string) ($paymentSettings['bkash_number'] ?? '01610296460');
        $bkashType = (string) ($paymentSettings['bkash_type'] ?? 'Personal (Send Money)');

        $plans = collect(config('saas.plans', []))
            ->filter(fn ($p) => ($p['id'] ?? '') !== 'agency_internal')
            ->map(function ($p) use ($rate) {
                $monthlyUsd = (float) ($p['price_monthly'] ?? 0);
                $yearlyUsd = (float) ($p['price_yearly'] ?? 0);
                return array_merge($p, [
                    'price_monthly_bdt' => (int) round($monthlyUsd * $rate),
                    'price_yearly_bdt' => (int) round($yearlyUsd * $rate),
                ]);
            })
            ->values();

        return $this->success([
            'payment_method' => 'bkash',
            'bkash_number' => $bkashNumber,
            'bkash_type' => $bkashType,
            'usd_to_bdt_rate' => $rate,
            'plans' => $plans,
            'current_plan' => $org ? $org->getEffectivePlan() : null,
            'current_plan_id' => $org ? $org->getEffectivePlanId() : 'free',
        ]);
    }

    /**
     * List the current workspace's submitted bKash payment requests.
     */
    public function listPaymentRequests(Request $request): JsonResponse
    {
        PaymentRequest::ensureTableExists();
        /** @var Organization $org */
        $org = $request->attributes->get('organization');

        $requests = PaymentRequest::with(['user:id,name,email,avatar_url', 'organization:id,name,billing_plan', 'reviewer:id,name,email'])
            ->where('organization_id', $org->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (PaymentRequest $pr) => $pr->toApiArray())
            ->values();

        return $this->success(['requests' => $requests]);
    }

    /**
     * Submit a bKash Send Money payment proof for Admin verification & plan activation.
     */
    public function submitPaymentRequest(Request $request): JsonResponse
    {
        PaymentRequest::ensureTableExists();
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        $user = $request->user();

        $request->merge([
            'sender_bkash_number' => preg_replace('/[\s\-]+/', '', trim((string) $request->input('sender_bkash_number', ''))),
            'transaction_id' => strtoupper(trim((string) $request->input('transaction_id', ''))),
        ]);

        $validated = $request->validate([
            'plan_id' => ['required', 'string', Rule::in(['starter', 'agency_pro', 'enterprise'])],
            'billing_cycle' => ['required', 'string', Rule::in(['monthly', 'yearly'])],
            'sender_bkash_number' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'transaction_id' => ['required', 'string', 'min:6', 'max:60', 'regex:/^[A-Z0-9\-_]+$/'],
            'amount_bdt' => ['nullable', 'integer', 'min:100', 'max:10000000'],
            'note' => ['nullable', 'string', 'max:400'],
        ], [
            'sender_bkash_number.regex' => 'Enter a valid 11-digit Bangladesh bKash number (e.g. 017XXXXXXXX).',
            'transaction_id.regex' => 'Transaction ID should contain only letters and numbers (e.g. BH74K9L2M1).',
        ]);

        // Prevent duplicate transaction ID reuse across pending/approved payments
        $duplicate = PaymentRequest::where('transaction_id', $validated['transaction_id'])
            ->whereIn('status', [PaymentRequest::STATUS_PENDING, PaymentRequest::STATUS_APPROVED])
            ->exists();

        if ($duplicate) {
            return $this->error(
                'This bKash Transaction ID has already been submitted. Please check your payment history or enter a new Transaction ID.',
                'DUPLICATE_TRANSACTION_ID',
                null,
                422
            );
        }

        $plans = config('saas.plans', []);
        $plan = $plans[$validated['plan_id']];
        $paymentSettings = PlatformSetting::getValue('payment');
        $rate = max(1, (int) ($paymentSettings['usd_to_bdt_rate'] ?? 120));
        $bkashNumber = (string) ($paymentSettings['bkash_number'] ?? '01610296460');

        $amountUsd = $validated['billing_cycle'] === 'yearly'
            ? (float) ($plan['price_yearly'] ?? 0)
            : (float) ($plan['price_monthly'] ?? 0);
        $expectedBdt = (int) round($amountUsd * $rate);

        $pr = PaymentRequest::create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'plan_id' => $validated['plan_id'],
            'billing_cycle' => $validated['billing_cycle'],
            'amount_usd' => $amountUsd,
            'amount_bdt' => (int) ($validated['amount_bdt'] ?? $expectedBdt),
            'payment_method' => 'bkash',
            'receiver_number' => $bkashNumber,
            'sender_bkash_number' => $validated['sender_bkash_number'],
            'transaction_id' => $validated['transaction_id'],
            'note' => $validated['note'] ?? null,
            'status' => PaymentRequest::STATUS_PENDING,
        ]);

        AuditLog::record(
            $org->id,
            $user->id,
            'billing.bkash_payment_submitted',
            $pr,
            null,
            [
                'plan_id' => $pr->plan_id,
                'billing_cycle' => $pr->billing_cycle,
                'amount_bdt' => $pr->amount_bdt,
                'sender_bkash_number' => $pr->sender_bkash_number,
                'transaction_id' => $pr->transaction_id,
            ],
            $request
        );

        return $this->success([
            'message' => 'Your bKash payment request has been submitted! Our Admin team will verify your Transaction ID and activate your plan shortly.',
            'request' => $pr->load(['user:id,name,email,avatar_url', 'organization:id,name,billing_plan'])->toApiArray(),
        ], null, 201);
    }

    /**
     * Administrative manual plan override (internal/owner testing).
     */
    public function adminOverride(Request $request): JsonResponse
    {
        /** @var Organization $org */
        $org = $request->attributes->get('organization');
        /** @var OrganizationMember $membership */
        $membership = $request->attributes->get('membership');

        if (!$membership->isOwner()) {
            return $this->error('Only owners can execute administrative subscription overrides.', 'FORBIDDEN', null, 403);
        }

        $validated = $request->validate([
            'plan_id' => ['required', 'string', Rule::in(array_keys(config('saas.plans', [])))],
            'status' => ['nullable', 'string'],
        ]);

        $sub = $this->billingManager->adminSetPlan($org, $validated['plan_id'], $validated['status'] ?? 'active');

        return $this->success([
            'plan_id' => $sub->plan_id,
            'status' => $sub->status,
            'message' => "Plan successfully set to {$sub->plan_id}",
        ]);
    }
}
