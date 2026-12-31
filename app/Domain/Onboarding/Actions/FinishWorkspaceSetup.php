<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Actions;

use App\Actions\Onboarding\MoveWorkspaceSetup;
use App\Data\Notice;
use App\Domain\Workspaces\Actions\SendWorkspaceInvitations;
use App\Enums\WorkspaceSetupStep;
use App\Models\User;
use App\Models\Workspace;
use Throwable;

final readonly class FinishWorkspaceSetup
{
    public function __construct(private MoveWorkspaceSetup $move, private SendWorkspaceInvitations $invite) {}

    /**
     * @param  list<string>  $emails
     * @return list<Notice>|null null when the setup was not on its last step
     */
    public function execute(User $user, Workspace $workspace, array $emails, string $role): ?array
    {
        if (! $this->move->execute($user, $workspace, WorkspaceSetupStep::Invite, null)) {
            return null;
        }

        return [
            ...$this->invite($user, $workspace, $emails, $role),
            new Notice(
                'success',
                __('filament/pages/workspaces.create_workspace.notifications.workspace_created.title'),
                __('filament/pages/workspaces.create_workspace.notifications.workspace_created.body', ['name' => $workspace->name]),
            ),
        ];
    }

    /**
     * The workspace is ready either way, so a mail that fails never holds its owner back.
     *
     * @param  list<string>  $emails
     * @return list<Notice>
     */
    private function invite(User $user, Workspace $workspace, array $emails, string $role): array
    {
        try {
            return $this->invite->execute($user, $workspace, $emails, $role);
        } catch (Throwable $exception) {
            report($exception);

            return [new Notice(
                'warning',
                __('filament/pages/workspaces.setup_workspace.invite.not_sent.title'),
                __('filament/pages/workspaces.setup_workspace.invite.not_sent.body'),
            )];
        }
    }
}
