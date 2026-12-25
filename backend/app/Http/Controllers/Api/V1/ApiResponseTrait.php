<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;

trait ApiResponseTrait
{
    /**
     * Return a standardized success response envelope.
     */
    protected function success(mixed $data = null, ?array $meta = null, int $status = 200): JsonResponse
    {
        $payload = [
            'success' => true,
            'data' => $data,
        ];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        $payload['timestamp'] = now()->toIso8601String();

        return response()->json($payload, $status);
    }

    /**
     * Return a standardized error response envelope.
     */
    protected function error(string $message, string $code = 'ERROR', mixed $details = null, int $status = 400): JsonResponse
    {
        $payload = [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
            'timestamp' => now()->toIso8601String(),
        ];

        if ($details !== null) {
            $payload['error']['details'] = $details;
        }

        return response()->json($payload, $status);
    }

    /**
     * Standardized plan upgrade gate response (HTTP 402 Payment Required).
     */
    protected function planUpgradeRequired(
        string $featureLabel,
        string $requiredPlan,
        ?\App\Models\Organization $org = null,
        ?string $customMessage = null
    ): JsonResponse {
        $currentPlan = $org ? $org->getEffectivePlan() : ['id' => 'free', 'name' => 'Free Plan'];
        $requiredPlanName = match ($requiredPlan) {
            'starter' => 'Starter Plan',
            'agency_pro' => 'Agency Pro',
            'enterprise' => 'Enterprise Agency',
            default => ucfirst(str_replace('_', ' ', $requiredPlan)),
        };

        $message = $customMessage
            ?? "{$featureLabel} is not included in your {$currentPlan['name']}. Upgrade to {$requiredPlanName} to unlock this feature.";

        return $this->error(
            $message,
            'PLAN_UPGRADE_REQUIRED',
            [
                'feature' => $featureLabel,
                'required_plan' => $requiredPlan,
                'required_plan_name' => $requiredPlanName,
                'current_plan' => $currentPlan['id'] ?? 'free',
                'current_plan_name' => $currentPlan['name'] ?? 'Free Plan',
            ],
            402
        );
    }
}
