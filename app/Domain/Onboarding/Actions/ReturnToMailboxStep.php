<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Actions;

use App\Actions\Onboarding\MoveWorkspaceSetup;
use App\Domain\Onboarding\Support\MailboxOffer;
use App\Enums\WorkspaceSetupStep;
use App\Models\User;
use App\Models\Workspace;

final readonly class ReturnToMailboxStep
{
    public function __construct(private MoveWorkspaceSetup $move, private MailboxOffer $offer) {}

    public function execute(User $user, Workspace $workspace): bool
    {
        return $this->offer->canReturnTo($user, $workspace)
            && $this->move->execute($user, $workspace, WorkspaceSetupStep::UseCase, WorkspaceSetupStep::Email);
    }
}
