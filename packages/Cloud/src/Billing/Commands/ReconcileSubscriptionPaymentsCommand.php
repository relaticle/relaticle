<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Commands;

use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Cloud\Billing\Actions\ClaimTrialCredits;
use Relaticle\Cloud\Billing\Actions\ConfirmSubscriptionPayment;
use Relaticle\Cloud\Billing\SubscriptionPayment;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

#[Signature('billing:reconcile-subscription-payments {--force : Apply the reported changes}')]
#[Description('Verify existing subscriptions against Stripe and cap unpaid trial balances')]
final class ReconcileSubscriptionPaymentsCommand extends Command
{
    /** @var array<string, true> */
    private array $previewedOwners = [];

    public function handle(SubscriptionPayment $payments, ConfirmSubscriptionPayment $confirm): int
    {
        $this->previewedOwners = [];
        $workspaces = Workspace::query()->where(fn (Builder $query): Builder => $query
            ->whereNotNull('stripe_id')->whereHas('latestDefaultSubscription')
            ->orWhere('trial_ends_at', '>', now()))->with('subscriptions');

        foreach ($workspaces->lazyById() as $workspace) {
            $subscription = $workspace->subscription();
            if (! $subscription?->valid()) {
                if ($workspace->onGenericTrial()) {
                    DB::transaction(function () use ($workspace): void {
                        $this->capBalance($workspace, null);
                    });
                }

                continue;
            }

            if ($workspace->stripe_id === null || $workspace->plan->isManaged() || DB::table('paid_subscriptions')->where('stripe_id', $subscription->stripe_id)->exists()) {
                continue;
            }

            foreach ($payments->history((string) $workspace->stripe_id, $subscription->stripe_id) as $invoice) {
                $this->line("{$workspace->getKey()}: verified payment");
                if ($this->option('force')) {
                    $confirm->execute($invoice, reconciling: true);
                }

                continue 2;
            }

            $this->line("{$workspace->getKey()}: no verified payment");
            DB::transaction(function () use ($workspace, $subscription): void {
                $this->capBalance($workspace, $subscription->stripe_id);
            });
        }

        return self::SUCCESS;
    }

    private function capBalance(Workspace $workspace, ?string $stripeId): void
    {
        $locked = Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
        $subscription = $locked->subscription();
        if ($stripeId === null) {
            if ($subscription?->valid() || ! $locked->onGenericTrial()) {
                return;
            }
        } elseif ($subscription?->stripe_id !== $stripeId || ! $subscription->valid()
            || DB::table('paid_subscriptions')->where('stripe_id', $stripeId)->exists()) {
            return;
        }

        $balance = AiCreditBalance::query()->where('workspace_id', $locked->getKey())->lockForUpdate()->first();
        if (! $balance instanceof AiCreditBalance) {
            return;
        }

        $entitlements = resolve(PlanEntitlements::class);
        if ($entitlements->hasPremiumAi($locked)) {
            return;
        }

        if ($this->option('force')) {
            resolve(ClaimTrialCredits::class)->execute($locked);
        }

        $allowance = $entitlements->creditAllowance($locked);
        if (! $this->option('force') && $allowance > 0 && $locked->hosted_free_grandfathered_at === null) {
            if (isset($this->previewedOwners[$locked->user_id])) {
                $allowance = 0;
            }
            $this->previewedOwners[$locked->user_id] = true;
        }

        $cap = $balance->cappedTrialBalance($allowance);
        if ($balance->credits_remaining <= $cap) {
            return;
        }

        $this->line("{$locked->getKey()}: {$balance->credits_remaining} to {$cap} credits");
        if ($this->option('force')) {
            $balance->update(['credits_remaining' => $cap]);
        }
    }
}
