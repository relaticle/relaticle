<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Queries;

use App\Enums\BillingStatus;
use App\Enums\Plan;
use App\Enums\StripeSubscriptionStatus;
use App\Models\Workspace;
use Laravel\Cashier\Subscription;
use Relaticle\Cloud\Billing\Data\BillingSummary;
use Relaticle\Cloud\Billing\Data\Renewal;

final readonly class BillingSummaryQuery
{
    public function forWorkspace(Workspace $workspace, bool $canManageBilling): BillingSummary
    {
        $plan = $workspace->currentPlan();
        $isManaged = $plan?->isManaged() ?? false;
        $subscription = $workspace->subscription();
        $billed = $isManaged ? $workspace->managedSubscription() : $subscription;
        $renewal = $billed instanceof Subscription && $billed->valid() ? Renewal::remembered($billed->stripe_id) : null;
        $onTrial = ! $isManaged && $workspace->onGenericTrial();
        $subscribed = $subscription?->valid() ?? false;
        $legacyFree = $workspace->hasLegacyPlan();

        [$status, $tone, $headline] = match (true) {
            $isManaged && ($billed?->pastDue() ?? false) => ['past_due', 'danger', $this->managedTagline($billed, $canManageBilling)],
            $isManaged && ($billed?->onGracePeriod() ?? false) => ['managed', 'gray', __('cloud::billing.summary.ends', ['date' => $billed->ends_at?->isoFormat('ll')])],
            $isManaged => ['managed', 'gray', $renewal instanceof Renewal ? $this->renews($renewal) : $this->managedTagline($billed, $canManageBilling)],
            $workspace->billingStatus() === BillingStatus::PastDue => ['past_due', 'danger', $this->pastDue($renewal)],
            $subscription?->onGracePeriod() ?? false => ['canceling', 'warning', __('cloud::billing.summary.ends', ['date' => $subscription->ends_at?->isoFormat('ll')])],
            ($subscription?->onTrial() ?? false) || $subscription?->stripe_status === StripeSubscriptionStatus::Trialing->value => ['trialing', 'primary', $this->firstCharge($subscription, $renewal)],
            $onTrial => ['trialing', 'primary', $this->trialLeft($workspace)],
            $subscribed => ['active', 'success', $renewal instanceof Renewal ? $this->renews($renewal) : __('cloud::billing.manage.auto_renews')],
            $legacyFree => ['grandfathered', 'gray', __('cloud::billing.legacy_free.tagline')],
            default => ['managed', 'gray', __('cloud::billing.pro_plan.tagline')],
        };

        $displayPlan = $plan ?? ($subscription?->onGracePeriod() ? Plan::fromStripePrice($subscription->stripe_price) : null);

        return new BillingSummary(
            plan: $displayPlan?->marketingLabel() ?? __($legacyFree ? 'billing.plans.legacy_free' : 'billing.plans.cloud_pro'),
            status: __("cloud::billing.status.{$status}"),
            tone: $tone,
            headline: $headline,
            card: $renewal?->card(),
            refreshSubscriptionId: $billed instanceof Subscription && $billed->valid() && ! $renewal instanceof Renewal ? $billed->stripe_id : null,
        );
    }

    private function renews(Renewal $renewal): string
    {
        return __('cloud::billing.summary.renews', ['date' => $renewal->renewsAt->isoFormat('ll'), 'amount' => $renewal->amount()]);
    }

    private function firstCharge(Subscription $subscription, ?Renewal $renewal): string
    {
        return match (true) {
            $renewal instanceof Renewal => __('cloud::billing.summary.first_charge', ['date' => $renewal->renewsAt->isoFormat('ll'), 'amount' => $renewal->amount()]),
            $subscription->trial_ends_at !== null => __('cloud::billing.manage.first_charge', ['date' => $subscription->trial_ends_at->isoFormat('ll')]),
            default => __('cloud::billing.trial.active_title'),
        };
    }

    private function pastDue(?Renewal $renewal): string
    {
        $owed = $renewal?->amountDue();

        return $owed === null ? __('cloud::billing.manage.past_due_tagline') : __('cloud::billing.summary.payment_failed', ['amount' => $owed]);
    }

    private function trialLeft(Workspace $workspace): string
    {
        $days = max(0, (int) ceil(now()->diffInDays($workspace->trial_ends_at ?? now())));

        return __('cloud::billing.trial.active_title').' ('.trans_choice('cloud::billing.trial.days_left', $days, ['days' => $days]).')';
    }

    private function managedTagline(?Subscription $managed, bool $canManageBilling): string
    {
        return $managed instanceof Subscription && $canManageBilling ? __('cloud::billing.managed.tagline_portal') : __('cloud::billing.managed.tagline');
    }
}
