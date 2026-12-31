<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Actions;

use App\Actions\Onboarding\MoveWorkspaceSetup;
use App\Domain\Onboarding\Support\MailboxOffer;
use App\Enums\WorkspaceSetupStep;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceActivationFacts;

/**
 * Leaves the mailbox steps behind once there is nothing to connect, or nothing left to connect.
 */
final readonly class SettleMailboxStep
{
    public function __construct(private MoveWorkspaceSetup $move, private MailboxOffer $offer, private WorkspaceActivationFacts $facts) {}

    public function execute(User $user, Workspace $workspace): void
    {
        $step = $workspace->onboarding_step;

        if (! in_array($step, [WorkspaceSetupStep::Email, WorkspaceSetupStep::Sharing], true)) {
            return;
        }

        if (! $this->offer->isOpen()) {
            $this->move->execute($user, $workspace, $step, WorkspaceSetupStep::UseCase);
        } elseif ($step === WorkspaceSetupStep::Email && $this->facts->hasConnectedMailbox($user, $workspace)) {
            $this->move->execute($user, $workspace, $step, WorkspaceSetupStep::Sharing);
        }
    }
}
