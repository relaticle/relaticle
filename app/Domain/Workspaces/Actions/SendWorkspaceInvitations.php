<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Actions;

use App\Actions\Jetstream\InviteWorkspaceMember;
use App\Data\Notice;
use App\Domain\Workspaces\Support\InvitationPace;
use App\Exceptions\WorkspaceInvitationRateLimitedException;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;

final readonly class SendWorkspaceInvitations
{
    public function __construct(private InviteWorkspaceMember $invite, private InvitationPace $pace) {}

    /**
     * @param  list<string>  $emails
     * @return list<Notice>
     */
    public function execute(User $user, Workspace $workspace, array $emails, string $role): array
    {
        if ($emails === []) {
            return [];
        }

        $retryAfter = $this->pace->retryAfter($user);

        if ($retryAfter !== null) {
            return [$this->tooMany($retryAfter)];
        }

        $this->pace->count($user, count($emails));

        $notices = [];
        $failures = [];
        $sent = 0;

        foreach ($emails as $index => $email) {
            try {
                $this->invite->invite($user, $workspace, $email, $role);

                $sent++;
            } catch (WorkspaceInvitationRateLimitedException $exception) {
                foreach (array_slice($emails, $index) as $unsent) {
                    $failures[] = "{$unsent}: ".__('workspaces.notifications.some_invites_failed.not_sent_limit');
                }

                $notices[] = $this->tooMany($exception->retryAfterSeconds);

                break;
            } catch (ValidationException $exception) {
                $failures[] = "{$email}: {$exception->validator->errors()->first()}";
            }
        }

        if ($sent > 0) {
            $notices[] = new Notice('success', $sent === 1
                ? __('workspaces.notifications.workspace_invitation_sent.success')
                : __('workspaces.notifications.workspace_invitation_sent.success_many', ['count' => $sent]));
        }

        if ($failures !== []) {
            $notices[] = new Notice('warning', __('workspaces.notifications.some_invites_failed.title'), implode("\n", $failures));
        }

        return $notices;
    }

    private function tooMany(int $seconds): Notice
    {
        return new Notice('danger', __('workspaces.notifications.invite_rate_limited.title'), WorkspaceInvitationRateLimitedException::retryMessage($seconds));
    }
}
