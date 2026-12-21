<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Commands;

use App\Enums\StripeSubscriptionStatus;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Subscription;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Billing\Actions\ClaimTrialCredits;
use Relaticle\Cloud\Billing\Actions\ConfirmSubscriptionPayment;
use Relaticle\Cloud\Billing\SubscriptionPayment;
use Relaticle\Cloud\Entitlements\PlanEntitlements;
use Throwable;

#[Signature('billing:reconcile-subscription-payments
    {--force : Apply the reported changes}
    {--prepare : Check payment coverage before rollout without capping balances}')]
#[Description('Verify existing subscriptions against Stripe and cap unpaid trial balances')]
final class ReconcileSubscriptionPaymentsCommand extends Command
{
    /** @var array<string, true> */
    private array $previewedOwners = [];

    public function __construct(
        private readonly SubscriptionPayment $payments,
        private readonly ConfirmSubscriptionPayment $confirm,
        private readonly PlanEntitlements $entitlements,
        private readonly ClaimTrialCredits $claimTrialCredits,
        private readonly CreditService $credits,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        // A failed deploy resumes the scheduler with the previous release's cached settings.
        if (! config()->has('services.stripe.complimentary_ai_subscriptions')) {
            $this->error('Refresh the billing configuration before reconciling subscription payments.');

            return self::FAILURE;
        }

        $this->previewedOwners = [];
        $failed = false;
        $workspaces = Workspace::query()->where(fn (Builder $query): Builder => $query
            ->whereHas('latestDefaultSubscription')
            ->orWhere('trial_ends_at', '>', now()))->with('subscriptions');

        foreach ($workspaces->lazyById() as $workspace) {
            try {
                $this->reconcile($workspace);
            } catch (Throwable $exception) {
                $failed = true;
                report($exception);
                $this->error("{$workspace->getKey()}: {$exception->getMessage()}");
            }
        }

        return $failed && $this->option('prepare') ? self::FAILURE : self::SUCCESS;
    }

    private function reconcile(Workspace $workspace): void
    {
        $subscription = $workspace->subscription();
        if (! $subscription?->valid()) {
            if (! $this->option('prepare') && $workspace->onGenericTrial()) {
                DB::transaction(function () use ($workspace): void {
                    $this->capBalance($workspace, fn (Workspace $locked): bool => ! $locked->subscription()?->valid() && $locked->onGenericTrial());
                });
            }

            return;
        }

        if ($workspace->plan->isManaged() || $this->payments->isPaid($subscription->stripe_id)) {
            return;
        }

        throw_if($workspace->stripe_id === null, 'Missing Stripe customer for a current subscription.');

        foreach ($this->payments->history((string) $workspace->stripe_id, $subscription->stripe_id) as $invoice) {
            $this->line("{$workspace->getKey()}: verified payment");
            if ($this->option('force')) {
                $this->confirm->execute($invoice, reconciling: true);
                throw_unless($this->payments->isPaid($subscription->stripe_id), 'Could not record the verified payment.');
            }

            return;
        }

        $this->line("{$workspace->getKey()}: no verified payment");
        if ($this->option('prepare')) {
            throw_if(
                $subscription->stripe_status === StripeSubscriptionStatus::Active->value && ! $this->entitlements->hasPremiumAi($workspace),
                'Active subscription has no verified payment or premium AI grant. Check Stripe before deploying.',
            );

            return;
        }

        DB::transaction(function () use ($workspace, $subscription): void {
            $this->capBalance($workspace, fn (Workspace $locked): bool => $this->stillUnpaid($locked->subscription(), $subscription->stripe_id));
        });
    }

    private function stillUnpaid(?Subscription $current, string $stripeId): bool
    {
        return $current?->stripe_id === $stripeId && $current->valid() && ! $this->payments->isPaid($stripeId);
    }

    /** @param callable(Workspace): bool $applies */
    private function capBalance(Workspace $workspace, callable $applies): void
    {
        $locked = Workspace::query()->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
        $balance = AiCreditBalance::query()->where('workspace_id', $locked->getKey())->lockForUpdate()->first();
        if (! $applies($locked) || ! $balance instanceof AiCreditBalance || $this->entitlements->hasPremiumAi($locked)) {
            return;
        }

        if ($this->option('force')) {
            $this->claimTrialCredits->execute($locked);
        }

        $allowance = $this->entitlements->creditAllowance($locked);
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
            $this->credits->capUnpaidBalance($locked, $balance, $allowance);
        }
    }
}
