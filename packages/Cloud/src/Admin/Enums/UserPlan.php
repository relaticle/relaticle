<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Enums;

use App\Enums\BillingStatus;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Cashier\Subscription;

enum UserPlan: string
{
    case Trial = 'trial';
    case TrialEnded = 'trial_ended';
    case NoSubscription = 'no_subscription';
    case Granted = 'granted';
    case LegacyFree = 'legacy_free';
    case SubscriptionEnded = 'subscription_ended';
    case ActiveUnpaid = 'active_unpaid';
    case Paid = 'paid';
    case PastDue = 'past_due';

    public static function of(User $user): self
    {
        if ((bool) $user->getAttribute('pays')) {
            return self::Paid;
        }

        $workspace = $user->currentWorkspace ?? $user->ownedWorkspaces()->with('subscriptions')->oldest()->first();

        if (! $workspace instanceof Workspace) {
            return self::NoSubscription;
        }

        return match ($workspace->displayBillingStatus()) {
            BillingStatus::Trialing => self::Trial,
            BillingStatus::Subscribed => self::ActiveUnpaid,
            BillingStatus::TrialEnded => self::TrialEnded,
            BillingStatus::PastDue => self::PastDue,
            BillingStatus::Enterprise => $workspace->managedSubscription() instanceof Subscription ? self::ActiveUnpaid : self::Granted,
            BillingStatus::Granted => self::Granted,
            BillingStatus::Grandfathered => $workspace->hasLegacyPlan() ? self::LegacyFree : self::Granted,
            BillingStatus::SubscriptionEnded => self::SubscriptionEnded,
            BillingStatus::NoSubscription => self::NoSubscription,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::TrialEnded => 'Trial ended',
            self::NoSubscription => 'No subscription',
            self::Granted => 'Granted',
            self::LegacyFree => 'Legacy Cloud Free',
            self::SubscriptionEnded => 'Subscription ended',
            self::ActiveUnpaid => 'Active unpaid',
            self::Paid => 'Paid',
            self::PastDue => 'Past due',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Paid => 0,
            self::PastDue => 1,
            self::ActiveUnpaid => 2,
            self::Granted => 3,
            self::Trial => 4,
            self::LegacyFree => 5,
            self::SubscriptionEnded => 6,
            self::TrialEnded => 7,
            self::NoSubscription => 8,
        };
    }
}
