<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\SubscriptionEnding;
use App\Domain\Billing\Data\BillingNotice;
use App\Domain\Billing\Data\UpgradeOffer;
use App\Models\User;
use App\Models\Workspace;

interface Billing
{
    public function url(Workspace $workspace): ?string;

    public function sidebarNotice(User $user, Workspace $workspace): ?BillingNotice;

    public function upgradeOffer(User $user, Workspace $workspace): ?UpgradeOffer;

    public function sellsCredits(Workspace $workspace): bool;

    public function startTrial(User $owner, Workspace $workspace): void;

    public function cancelForDeletion(Workspace $workspace, bool $immediately): void;

    public function blocksDeletion(Workspace $workspace): bool;

    public function deletionNotice(Workspace $workspace): ?string;

    public function inactivityDeletionStands(Workspace $workspace): bool;

    public function subscriptionEnding(Workspace $workspace): ?SubscriptionEnding;
}
