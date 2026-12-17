<?php

declare(strict_types=1);

namespace App\Enums;

use App\Features\Billing;
use App\Models\Workspace;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Cashier\Subscription;
use Laravel\Pennant\Feature;

/**
 * Why a workspace has the plan it has.
 *
 * `workspaces.plan` records capability, not provenance: a trial writes `Plan::Pro`
 * so that the workspace gets Pro credits and rate limits, which makes a
 * trialling workspace indistinguishable from a paying one wherever the plan
 * column is rendered on its own. This answers the question that column cannot.
 *
 * Read-only and derived. Nothing persists it. It is the one owner of billing
 * state: the access gate, the sidebar, the paused screen, and the ended email
 * all read it. `PlanEntitlements::allowsAccess()` returns `grantsAccess()`; with the
 * billing flag off, `SelfHostedEntitlements` grants every workspace access.
 */
enum BillingStatus: string implements HasColor, HasDescription, HasLabel
{
    case PastDue = 'past_due';

    case Subscribed = 'subscribed';

    case Enterprise = 'enterprise';

    case Trialing = 'trialing';

    case Grandfathered = 'grandfathered';

    case SubscriptionEnded = 'subscription_ended';

    case TrialEnded = 'trial_ended';

    case Granted = 'granted';

    case NoSubscription = 'no_subscription';

    public static function billingEnabled(): bool
    {
        return Feature::active(Billing::class);
    }

    /**
     * Ordered by precedence, most specific first. Past due comes before
     * subscribed because this app calls `Cashier::keepPastDueSubscriptionsActive()`,
     * which leaves `valid()` true for a subscription that has stopped paying.
     */
    public static function fromWorkspace(Workspace $workspace): self
    {
        if ($workspace->managedSubscription()?->pastDue() === true) {
            return self::PastDue;
        }

        $subscription = $workspace->subscription();

        if ($subscription?->pastDue() === true && ! $subscription->ended()) {
            return self::PastDue;
        }

        if ($subscription?->valid() === true) {
            return self::Subscribed;
        }

        if ($workspace->plan === Plan::Enterprise) {
            return self::Enterprise;
        }

        if ($workspace->onGenericTrial()) {
            return self::Trialing;
        }

        if ($workspace->hosted_free_grandfathered_at !== null) {
            return self::Grandfathered;
        }

        if ($workspace->plan === Plan::Baseline && self::hasPriorSubscription($workspace)) {
            return self::SubscriptionEnded;
        }

        if ($workspace->trial_ends_at !== null) {
            return self::TrialEnded;
        }

        // The trial downgrade clears trial_ends_at, so only the trial marker is left.
        if ($workspace->plan === Plan::Baseline && $workspace->pro_trial_used_at !== null) {
            return self::TrialEnded;
        }

        if ($workspace->plan !== Plan::Baseline) {
            return self::Granted;
        }

        return self::NoSubscription;
    }

    /**
     * The query counterpart of fromWorkspace(), so a table can be filtered by the
     * badge it renders.
     *
     * fromWorkspace() returns on the first predicate that holds, which a filter has
     * to reproduce: matching Subscribed on its own would also return every
     * past-due workspace. Case declaration order is the precedence order, so
     * every status that outranks this one is excluded before its own predicate
     * applies.
     *
     * @param  Builder<Workspace>  $query
     * @return Builder<Workspace>
     */
    public function applyToQuery(Builder $query): Builder
    {
        foreach (self::cases() as $case) {
            if ($case === $this) {
                break;
            }

            $query->whereNot(fn (Builder $outranking): Builder => $case->constrain($outranking));
        }

        return $this->constrain($query);
    }

    /**
     * @param  Builder<Workspace>  $query
     * @return Builder<Workspace>
     */
    public static function grantingAccess(Builder $query): Builder
    {
        $outrankingDenials = [];

        foreach (self::cases() as $case) {
            if (! $case->grantsAccess()) {
                $outrankingDenials[] = $case;

                continue;
            }

            $query->orWhere(function (Builder $status) use ($case, $outrankingDenials): void {
                foreach ($outrankingDenials as $denial) {
                    $status->whereNot(fn (Builder $denied): Builder => $denial->constrain($denied));
                }

                $case->constrain($status);
            });
        }

        return $query;
    }

    public function grantsAccess(): bool
    {
        return match ($this) {
            self::PastDue, self::Subscribed, self::Enterprise, self::Trialing, self::Grandfathered, self::Granted => true,
            self::SubscriptionEnded, self::TrialEnded, self::NoSubscription => false,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::PastDue => __('enums/billing-status.past_due'),
            self::Subscribed => __('enums/billing-status.subscribed'),
            self::Enterprise => __('enums/billing-status.enterprise'),
            self::Trialing => __('enums/billing-status.trialing'),
            self::Grandfathered => __('enums/billing-status.grandfathered'),
            self::SubscriptionEnded => __('enums/billing-status.subscription_ended'),
            self::TrialEnded => __('enums/billing-status.trial_ended'),
            self::Granted => __('enums/billing-status.granted'),
            self::NoSubscription => __('enums/billing-status.no_subscription'),
        };
    }

    /**
     * The one-line reason behind the badge, for the tooltip the sysadmin
     * tables hang off it. A label alone cannot separate a plan someone paid
     * for from one an admin typed in.
     */
    public function getDescription(): string
    {
        return match ($this) {
            self::PastDue => __('enums/billing-status.descriptions.past_due'),
            self::Subscribed => __('enums/billing-status.descriptions.subscribed'),
            self::Enterprise => __('enums/billing-status.descriptions.enterprise'),
            self::Trialing => __('enums/billing-status.descriptions.trialing'),
            self::Grandfathered => __('enums/billing-status.descriptions.grandfathered'),
            self::SubscriptionEnded => __('enums/billing-status.descriptions.subscription_ended'),
            self::TrialEnded => __('enums/billing-status.descriptions.trial_ended'),
            self::Granted => __('enums/billing-status.descriptions.granted'),
            self::NoSubscription => __('enums/billing-status.descriptions.no_subscription'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PastDue, self::SubscriptionEnded, self::TrialEnded => 'danger',
            self::Subscribed => 'success',
            self::Enterprise => 'primary',
            self::Trialing => 'info',
            self::Grandfathered, self::NoSubscription => 'gray',
            self::Granted => 'warning',
        };
    }

    /**
     * This status's own predicate, blind to the statuses that outrank it.
     * Only applyToQuery() and grantingAccess() may call it.
     *
     * @param  Builder<Workspace>  $query
     * @return Builder<Workspace>
     */
    private function constrain(Builder $query): Builder
    {
        return match ($this) {
            self::PastDue => $query->where(fn (Builder $overdue): Builder => $overdue
                ->whereHas('latestDefaultSubscription', self::pastDue(...))
                ->orWhere(self::managedPlanPastDue(...))),
            self::Subscribed => $query->whereHas('latestDefaultSubscription', self::valid(...)),
            self::Enterprise => $query->where('plan', Plan::Enterprise),
            self::Trialing => $query->onGenericTrial(),
            self::Grandfathered => $query->whereNotNull('hosted_free_grandfathered_at'),
            // Any row, not the latest: a later abandoned checkout must not hide one that ended.
            self::SubscriptionEnded => $query->where('plan', Plan::Baseline)->whereHas('subscriptions', self::priorSubscription(...)),
            self::TrialEnded => $query->where(fn (Builder $ended): Builder => $ended
                ->whereNotNull('trial_ends_at')
                ->orWhere(fn (Builder $downgraded): Builder => $downgraded->where('plan', Plan::Baseline)->whereNotNull('pro_trial_used_at'))),
            self::Granted => $query->whereNot('plan', Plan::Baseline),
            self::NoSubscription => $query->where('plan', Plan::Baseline),
        };
    }

    private static function hasPriorSubscription(Workspace $workspace): bool
    {
        return $workspace->subscriptions->contains(
            fn (Model $subscription): bool => $subscription instanceof Subscription
                && $subscription->type !== SubscriptionType::ManagedPending->value
                && ! in_array($subscription->stripe_status, StripeSubscriptionStatus::neverGranted(), true),
        );
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private static function priorSubscription(Builder $query): Builder
    {
        return $query
            ->where('type', '!=', SubscriptionType::ManagedPending->value)
            ->whereNotIn('stripe_status', StripeSubscriptionStatus::neverGranted());
    }

    /**
     * @param  Builder<Workspace>  $query
     * @return Builder<Workspace>
     */
    private static function managedPlanPastDue(Builder $query): Builder
    {
        foreach (Plan::cases() as $plan) {
            $product = $plan->stripeProduct();

            if ($product === null) {
                continue;
            }

            $query->orWhere(fn (Builder $held): Builder => $held
                ->where('plan', $plan)
                ->whereHas('managedSubscriptions', fn (Builder $subscription): Builder => self::pastDue($subscription)
                    ->whereHas('items', fn (Builder $item): Builder => $item->where('stripe_product', $product))));
        }

        return $query;
    }

    /**
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    private static function pastDue(Builder $query): Builder
    {
        return $query->pastDue()->where(fn (Builder $live): Builder => $live
            ->notCanceled()
            ->orWhere(fn (Builder $grace): Builder => $grace->onGracePeriod()));
    }

    /**
     * Cashier's `Subscription::valid()` as a query. Cashier ships no
     * `scopeValid`, so the three scopes behind it are OR'd here rather than a
     * stripe_status list being hardcoded and drifting from the predicate the
     * badge uses.
     *
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    private static function valid(Builder $query): Builder
    {
        return $query->where(fn (Builder $subscription): Builder => $subscription
            ->where(fn (Builder $active): Builder => $active->active())
            ->orWhere(fn (Builder $onTrial): Builder => $onTrial->onTrial())
            ->orWhere(fn (Builder $onGracePeriod): Builder => $onGracePeriod->onGracePeriod()));
    }
}
