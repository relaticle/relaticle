<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Admin\Enums;

use App\Enums\BillingStatus;
use App\Models\User;
use App\Models\Workspace;

enum UserPlan: string
{
    case Trial = 'trial';
    case TrialEnded = 'trial_ended';
    case Free = 'free';
    case Paid = 'paid';
    case PastDue = 'past_due';

    public static function of(User $user): self
    {
        $workspace = $user->currentWorkspace ?? $user->ownedWorkspaces()->with('subscriptions')->oldest()->first();

        // Cashier keeps a past-due subscription active, so it also counts as paying.
        if ($workspace instanceof Workspace && $workspace->billingStatus() === BillingStatus::PastDue) {
            return self::PastDue;
        }

        if ((bool) $user->getAttribute('pays')) {
            return self::Paid;
        }

        if (! $workspace instanceof Workspace) {
            return self::Free;
        }

        // A subscription Stripe still holds in its trial reads as Subscribed, but nothing was paid yet.
        return match ($workspace->billingStatus()) {
            BillingStatus::Trialing, BillingStatus::Subscribed => self::Trial,
            BillingStatus::TrialEnded => self::TrialEnded,
            BillingStatus::PastDue => self::PastDue,
            BillingStatus::Enterprise => self::Paid,
            BillingStatus::Grandfathered, BillingStatus::SubscriptionEnded, BillingStatus::Granted, BillingStatus::Free => self::Free,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Trial => 'Trial',
            self::TrialEnded => 'Trial ended',
            self::Free => 'Free',
            self::Paid => 'Paid',
            self::PastDue => 'Past due',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Paid => 0,
            self::PastDue => 1,
            self::Trial => 2,
            self::TrialEnded => 3,
            self::Free => 4,
        };
    }
}
