<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Presenters;

use App\Enums\Plan;
use App\Models\Workspace;
use Illuminate\Support\Number;
use Relaticle\Cloud\Billing\UpgradeOffers;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

/**
 * The plans a workspace without a subscription chooses from.
 *
 * @phpstan-type Price array{price: string, terms: string}
 * @phpstan-type PlanCard array{name: string, label: string, tagline: string, save: string, badge: ?string, includes: ?string, features: list<string>, button: string, yearly: Price, monthly: Price}
 */
final readonly class PlanCards
{
    public function __construct(private UpgradeOffers $offers, private PlanEntitlements $entitlements) {}

    /**
     * @return array{legacy: array{title: string, body: string}|null, canStartTrial: bool, trialNotice: ?string, plans: list<PlanCard>}
     */
    public function of(Workspace $workspace): array
    {
        $legacy = ['plan' => __('billing.plans.legacy_free')];
        $isOnTrial = $workspace->onGenericTrial();

        return [
            'legacy' => $workspace->hasLegacyPlan()
                ? ['title' => __('cloud::billing.legacy_free.title', $legacy), 'body' => __('cloud::billing.legacy_free.body', $legacy)]
                : null,
            'canStartTrial' => $this->entitlements->offersTrial($workspace),
            'trialNotice' => $this->offers->trialNotice($workspace),
            'plans' => array_map(fn (Plan $plan): array => $this->card($plan, $isOnTrial), [Plan::Pro, Plan::Scale]),
        ];
    }

    /**
     * @return PlanCard
     */
    private function card(Plan $plan, bool $isOnTrial): array
    {
        $words = "cloud::billing.{$plan->value}_plan";
        $isScale = $plan === Plan::Scale;

        return [
            'name' => $plan->value,
            'label' => $plan->marketingLabel(),
            'tagline' => __("{$words}.tagline"),
            'save' => __('cloud::billing.yearly_save', ['percent' => $plan->yearlySavingPercent()]),
            'badge' => $isScale ? (string) __("{$words}.badge") : null,
            'includes' => $isScale ? (string) __("{$words}.includes") : null,
            'features' => [
                __('cloud::billing.allowance.line', ['credits' => Number::format($plan->credits()), 'replies' => Number::format($plan->typicalReplies())]),
                ...array_values((array) __("{$words}.features")),
            ],
            'button' => $isOnTrial ? __('cloud::billing.subscribe.button') : __('cloud::billing.upgrade.button', ['plan' => $plan->marketingLabel()]),
            'yearly' => [
                'price' => '$'.$plan->yearlyPricePerMonth(),
                'terms' => __('cloud::billing.billed_yearly', ['price' => Number::format($plan->yearlyPrice())]),
            ],
            'monthly' => ['price' => '$'.$plan->monthlyPrice(), 'terms' => __('cloud::billing.billed_monthly')],
        ];
    }
}
