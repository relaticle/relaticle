<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Entitlements;

use App\Contracts\Entitlements;
use App\Enums\BillingStatus;
use App\Enums\Plan;
use App\Enums\StripeSubscriptionStatus;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\Billing\SubscriptionPayment;

final readonly class PlanEntitlements implements Entitlements
{
    public const int HQ_ENRICHMENT_ALLOWANCE = 500;

    public function __construct(private SubscriptionPayment $payments) {}

    public function metersCredits(Workspace $workspace): bool
    {
        return true;
    }

    public function creditAllowance(Workspace $workspace): int
    {
        if ($this->hasPremiumAi($workspace)) {
            return ! $workspace->plan->isManaged() && $workspace->subscription()?->pastDue() === true
                ? Plan::Baseline->credits()
                : $workspace->plan->credits();
        }

        if ($workspace->hosted_free_grandfathered_at !== null) {
            return Plan::Baseline->credits();
        }

        return DB::table('trial_credit_grants')->where('user_id', $workspace->user_id)
            ->where('workspace_id', '!=', $workspace->getKey())->exists() ? 0 : Plan::trialCredits();
    }

    public function canStartTrial(Workspace $workspace): bool
    {
        if ($workspace->plan !== Plan::Baseline || $workspace->pro_trial_used_at !== null || $workspace->subscriptions()->exists()) {
            return false;
        }

        $others = Workspace::query()->where('user_id', $workspace->user_id)->whereKeyNot($workspace->getKey());
        if (! DB::table('trial_credit_grants')->where('user_id', $workspace->user_id)->exists()
            && ! (clone $others)->whereNotNull('pro_trial_used_at')->exists()) {
            return true;
        }

        $paid = fn (Builder $subscription): Builder => $subscription
            ->where('stripe_status', StripeSubscriptionStatus::Active->value)
            ->whereIn('stripe_id', $this->payments->paidIds());

        return $others->where(fn (Builder $paying): Builder => $paying
            ->where('plan', Plan::Enterprise)
            ->orWhereHas('latestDefaultSubscription', $paid)
            ->orWhereHas('managedSubscriptions', $paid))->exists();
    }

    // A paused workspace subscribes instead.
    public function offersTrial(Workspace $workspace): bool
    {
        return $this->allowsAccess($workspace) && $this->canStartTrial($workspace);
    }

    public function hasPremiumAi(Workspace $workspace): bool
    {
        $workspace->loadMissing('subscriptions');

        if ($workspace->plan->isManaged()) {
            return true;
        }

        $grant = $workspace->getAttribute('admin_trial_ends_at');
        if ($grant !== null && Date::parse($grant)->isFuture() && $workspace->plan === Plan::Pro) {
            return true;
        }

        $subscription = $workspace->subscription();
        if ($workspace->plan === Plan::Pro && $subscription?->stripe_status === StripeSubscriptionStatus::Active->value
            && ! $subscription->ended() && in_array($subscription->stripe_id, config('services.stripe.complimentary_ai_subscriptions', []), true)) {
            return true;
        }

        return match ($workspace->billingStatus()) {
            BillingStatus::Granted, BillingStatus::Grandfathered => $workspace->plan !== Plan::Baseline,
            BillingStatus::Subscribed, BillingStatus::PastDue => $this->payments->isPaid($subscription?->stripe_id),
            default => false,
        };
    }

    public function modelPlan(?Workspace $workspace): Plan
    {
        return $workspace instanceof Workspace && $this->hasPremiumAi($workspace) ? $workspace->plan : Plan::Baseline;
    }

    public function chatRateLimit(Workspace $workspace): int
    {
        return $workspace->plan->rateLimit();
    }

    public function allowsAccess(Workspace $workspace): bool
    {
        return $workspace->billingStatus()->grantsAccess();
    }

    public function mailboxLimit(Workspace $workspace): ?int
    {
        $workspace->loadMissing('subscriptions');

        if ($workspace->billingStatus() === BillingStatus::Trialing) {
            return Plan::trialConnectedMailboxes();
        }

        return $workspace->plan->connectedMailboxes();
    }

    public function enrichmentAllowance(Workspace $workspace): int
    {
        return $this->isHq($workspace) ? self::HQ_ENRICHMENT_ALLOWANCE : 0;
    }

    public function allowsAutofill(Workspace $workspace): bool
    {
        return $this->isHq($workspace);
    }

    private function isHq(Workspace $workspace): bool
    {
        $hq = config('hq.workspace_id');

        return filled($hq) && $workspace->getKey() === $hq;
    }
}
