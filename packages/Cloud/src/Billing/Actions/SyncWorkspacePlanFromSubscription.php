<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Actions;

use App\Actions\Jetstream\CancelInactivityDeletion;
use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Enums\StripeSubscriptionStatus;
use App\Enums\SubscriptionType;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Subscription;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Billing\Mail\ProEndedMail;

final readonly class SyncWorkspacePlanFromSubscription
{
    public function __construct(
        private CreditService $credits,
        private CancelInactivityDeletion $cancelInactivityDeletion,
        private Entitlements $entitlements,
        private ClaimTrialCredits $claimTrialCredits,
    ) {}

    public function execute(Workspace $workspace, Subscription $subscription): void
    {
        $subscriptionPlan = $this->subscriptionPlan($subscription);

        if (! $subscriptionPlan instanceof Plan) {
            Log::warning('Stripe subscription price is not mapped to a plan', [
                'workspace_id' => $workspace->getKey(),
                'subscription_id' => $subscription->stripe_id,
                'stripe_price' => $subscription->stripe_price,
            ]);

            return;
        }

        DB::transaction(function () use ($workspace, $subscription, $subscriptionPlan): void {
            $locked = Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $this->sync($locked, $subscription, $subscriptionPlan);
        });
    }

    private function sync(Workspace $workspace, Subscription $subscription, Plan $subscriptionPlan): void
    {
        $target = $this->targetPlan($workspace, $subscription, $subscriptionPlan);

        if (! $target instanceof Plan) {
            return;
        }

        if ($subscription->valid() && ! $this->entitlements->hasPremiumAi($workspace)) {
            $this->claimTrialCredits->execute($workspace);
        }

        if ($workspace->plan === $target) {
            if ($this->holdsReducedAllowance($workspace)) {
                $this->credits->resetPeriod($workspace);
            } else {
                $this->keepTrialBalance($workspace, $subscription);
            }

            return;
        }

        $workspace->plan = $target;
        $workspace->save();

        if (! $this->keepTrialBalance($workspace, $subscription)) {
            $this->credits->resetPeriod($workspace);
        }

        if ($target !== Plan::default()) {
            $this->cancelInactivityDeletion->execute($workspace);
        }

        Log::info('Workspace plan synced from Stripe subscription', [
            'workspace_id' => $workspace->getKey(),
            'plan' => $target->value,
            'subscription_id' => $subscription->stripe_id,
        ]);

        if ($target === Plan::default() && $workspace->owner instanceof User && ! $workspace->isScheduledForDeletion()) {
            Mail::to($workspace->owner)->queue($this->endedMail($workspace, $subscriptionPlan)->afterCommit());
        }
    }

    private function subscriptionPlan(Subscription $subscription): ?Plan
    {
        if (! in_array($subscription->type, SubscriptionType::managed(), true)) {
            return Plan::fromStripePrice($subscription->stripe_price);
        }

        return Plan::soldBy($subscription);
    }

    private function endedMail(Workspace $workspace, Plan $endedPlan): ProEndedMail
    {
        return $endedPlan->isManaged()
            ? ProEndedMail::afterManagedPlan($workspace, $endedPlan)
            : ProEndedMail::afterSubscription($workspace);
    }

    private function leavesPlanToManagedGrant(Workspace $workspace, Subscription $subscription): bool
    {
        return match ($subscription->type) {
            SubscriptionType::ManagedPending->value => true,
            SubscriptionType::Managed->value => $subscription->valid() || $this->hasOtherValidManagedSubscription($workspace, $subscription),
            default => false,
        };
    }

    private function hasOtherValidManagedSubscription(Workspace $workspace, Subscription $subscription): bool
    {
        return Subscription::query()
            ->where($workspace->getForeignKey(), $workspace->getKey())
            ->where('type', SubscriptionType::Managed->value)
            ->where('stripe_id', '!=', $subscription->stripe_id)
            ->get()
            ->contains(fn (Subscription $other): bool => $other->valid());
    }

    private function restartsLapsedManagedPlan(Workspace $workspace, Subscription $subscription, Plan $subscriptionPlan): bool
    {
        return $subscription->type === SubscriptionType::Managed->value
            && $subscription->valid()
            && $subscriptionPlan->isManaged()
            && $workspace->plan === Plan::default();
    }

    private function targetPlan(Workspace $workspace, Subscription $subscription, Plan $subscriptionPlan): ?Plan
    {
        if ($this->restartsLapsedManagedPlan($workspace, $subscription, $subscriptionPlan)) {
            return $subscriptionPlan;
        }

        if ($this->leavesPlanToManagedGrant($workspace, $subscription)) {
            return null;
        }

        if ($workspace->plan->isManaged() && $subscriptionPlan !== $workspace->plan) {
            return null;
        }

        if ($subscription->valid()) {
            return $subscriptionPlan;
        }

        // A subscription that never charged (abandoned or failed checkout) has
        // granted nothing, so it must not take anything away either.
        if (in_array($subscription->stripe_status, StripeSubscriptionStatus::neverGranted(), true)) {
            return null;
        }

        // A running trial grants the same plan a subscription would, so plan
        // equality alone cannot prove this subscription is what granted it.
        if ($workspace->onGenericTrial()) {
            return null;
        }

        // Only downgrade a plan this subscription granted. A sysadmin-assigned
        // plan (e.g. Enterprise) must survive an unrelated subscription ending.
        if ($workspace->plan === $subscriptionPlan) {
            return Plan::default();
        }

        return null;
    }

    private function keepTrialBalance(Workspace $workspace, Subscription $subscription): bool
    {
        if (! $subscription->valid() || $this->entitlements->hasPremiumAi($workspace)) {
            return false;
        }

        $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->lockForUpdate()->first();

        if (! $balance instanceof AiCreditBalance) {
            return false;
        }

        if ($subscription->onTrial() && $balance->period_ends_at < $subscription->trial_ends_at) {
            $balance->update(['period_ends_at' => $subscription->trial_ends_at]);
        }

        $this->credits->capUnpaidBalance($workspace, $balance, $this->credits->allowanceFor($workspace));

        return true;
    }

    private function holdsReducedAllowance(Workspace $workspace): bool
    {
        if ($this->credits->allowanceFor($workspace) <= Plan::trialCredits()) {
            return false;
        }

        $lastGrant = AiCreditTransaction::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('metadata->action', 'reset_period')
            ->latest('created_at')
            ->latest('id')
            ->first();

        return $lastGrant instanceof AiCreditTransaction
            && (int) ($lastGrant->metadata['allowance_granted'] ?? 0) < $this->credits->allowanceFor($workspace);
    }
}
