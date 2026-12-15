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
use Relaticle\Chat\Support\ModelDescriptor;

final readonly class PlanEntitlements implements Entitlements
{
    public const int HQ_ENRICHMENT_ALLOWANCE = 500;

    public function metersCredits(Workspace $workspace): bool
    {
        return true;
    }

    public function creditAllowance(Workspace $workspace): int
    {
        if ($this->hasPremiumAi($workspace)) {
            return $workspace->plan->credits();
        }

        if ($workspace->hosted_free_grandfathered_at !== null) {
            return Plan::Free->credits();
        }

        return DB::table('trial_credit_grants')->where('user_id', $workspace->user_id)
            ->where('workspace_id', '!=', $workspace->getKey())->exists() ? 0 : Plan::trialCredits();
    }

    public function canStartTrial(Workspace $workspace): bool
    {
        if ($workspace->plan !== Plan::Free || $workspace->pro_trial_used_at !== null || $workspace->subscriptions()->exists()) {
            return false;
        }

        $others = Workspace::query()->where('user_id', $workspace->user_id)->whereKeyNot($workspace->getKey());
        if (! DB::table('trial_credit_grants')->where('user_id', $workspace->user_id)->exists()
            && ! (clone $others)->whereNotNull('pro_trial_used_at')->exists()) {
            return true;
        }

        $paid = fn (Builder $subscription): Builder => $subscription
            ->where('stripe_status', StripeSubscriptionStatus::Active->value)
            ->whereIn('stripe_id', DB::table('paid_subscriptions')->select('stripe_id'));

        return $others->where(fn (Builder $paying): Builder => $paying
            ->where('plan', Plan::Enterprise)
            ->orWhereHas('latestDefaultSubscription', $paid)
            ->orWhereHas('managedSubscriptions', $paid))->exists();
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

        return match ($workspace->billingStatus()) {
            BillingStatus::Granted, BillingStatus::Grandfathered => $workspace->plan !== Plan::Free,
            BillingStatus::Subscribed => DB::table('paid_subscriptions')->where('stripe_id', $workspace->subscription()?->stripe_id)->exists(),
            default => false,
        };
    }

    public function allowsModel(?Workspace $workspace, ModelDescriptor $model): bool
    {
        return $model->allowedForPlan($workspace instanceof Workspace && $this->hasPremiumAi($workspace) ? $workspace->plan : Plan::Free);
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
        $hq = config('hq.workspace_id');

        return filled($hq) && $workspace->getKey() === $hq ? self::HQ_ENRICHMENT_ALLOWANCE : 0;
    }
}
