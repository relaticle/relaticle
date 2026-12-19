<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Responses;

use App\Contracts\Billing;
use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\CreditService;

final readonly class CreditsExhaustedResponse
{
    public function __construct(
        private CreditService $creditService,
        private Billing $billing,
        private Entitlements $entitlements,
    ) {}

    public function for(Workspace $workspace): JsonResponse
    {
        $balance = AiCreditBalance::query()
            ->where('workspace_id', $workspace->getKey())
            ->first();

        $plan = $workspace->currentPlan();
        $legacy = $workspace->hasLegacyPlan();
        $label = $workspace->customerPlanLabel();
        $canTopUp = $plan instanceof Plan && $this->billing->sellsCredits($workspace);
        $awaitingPayment = $plan instanceof Plan && ! $this->entitlements->hasPremiumAi($workspace);
        $billingUrl = $this->billing->url($workspace);
        $allowance = $this->creditService->allowanceFor($workspace);

        return response()->json([
            'error' => 'credits_exhausted',
            'message' => match (true) {
                $awaitingPayment => __("Trial credits don't refill. Your plan's monthly credits start with your first subscription payment."),
                $label === null => __("You've used all your AI credits"),
                default => __('You have used all :allowance credits for this :plan plan period.', ['allowance' => $allowance, 'plan' => $label]),
            },
            'plan' => $legacy ? Plan::Baseline->value : $plan?->value,
            'allowance' => $allowance,
            'reset_on' => $balance?->period_ends_at?->isoFormat('ll'),
            'upgrade_available' => ! $plan instanceof Plan,
            'upgrade_url' => ! $plan instanceof Plan || $awaitingPayment ? $billingUrl : null,
            'awaiting_payment' => $awaitingPayment,
            // A top-up is only offered when a pack can actually be bought;
            // otherwise the CTA lands on a billing page with nothing to buy.
            'top_up_available' => $canTopUp,
            'top_up_url' => $canTopUp ? $billingUrl : null,
        ], 402);
    }
}
