<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing;

use App\Domain\Billing\Data\UpgradeOffer;
use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Features\Billing as BillingFeature;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;

/**
 * What the upgrade window sells and to whom, for the Livewire pages and the React ones.
 *
 * @phpstan-import-type PlanChoice from UpgradeOffer
 */
final readonly class UpgradeOffers
{
    public function isOpenTo(User $user, Workspace $workspace): bool
    {
        return Feature::active(BillingFeature::class)
            && $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage)
            && ! $workspace->subscribed()
            && ! $workspace->plan->isManaged();
    }

    public function for(User $user, Workspace $workspace): ?UpgradeOffer
    {
        return $this->isOpenTo($user, $workspace) ? new UpgradeOffer(
            url: route('filament.app.checkout', ['tenant' => $workspace]),
            trialNotice: $this->trialNotice($workspace),
            plans: $this->plans($workspace),
            words: [...Words::of('cloud::billing.upgrade'), 'per_workspace' => __('cloud::billing.per_workspace'), 'yearly' => __('cloud::billing.yearly'), 'monthly' => __('cloud::billing.monthly')],
        ) : null;
    }

    public function trialNotice(Workspace $workspace): ?string
    {
        return $workspace->onGenericTrial()
            ? (string) __('cloud::billing.upgrade.trial_notice', ['date' => $workspace->trial_ends_at?->isoFormat('ll')])
            : null;
    }

    /**
     * @return non-empty-list<PlanChoice>
     */
    public function plans(Workspace $workspace): array
    {
        $review = 'cloud::billing.upgrade.review';

        return array_map(static fn (Plan $plan): array => [
            'name' => $plan->value,
            'label' => $plan->marketingLabel(),
            'tagline' => __("cloud::billing.{$plan->value}_plan.tagline"),
            'save' => __('cloud::billing.yearly_save', ['percent' => $plan->yearlySavingPercent()]),
            'lineItem' => __("{$review}.line_item", ['plan' => $plan->marketingLabel(), 'workspace' => $workspace->name]),
            'credits' => __("{$review}.credits", ['credits' => Number::format($plan->credits())]),
            'yearly' => [
                'rate' => __("{$review}.rate", ['price' => $plan->yearlyPricePerMonth()]),
                'amount' => __("{$review}.amount", ['amount' => Number::format($plan->yearlyPrice())]),
            ],
            'monthly' => [
                'rate' => __("{$review}.rate", ['price' => $plan->monthlyPrice()]),
                'amount' => __("{$review}.amount", ['amount' => Number::format($plan->monthlyPrice())]),
            ],
        ], [Plan::Pro, Plan::Scale]);
    }
}
