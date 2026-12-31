<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Actions;

use App\Data\Notice;
use App\Exceptions\WorkspaceInvitationRateLimitedException;
use App\Mail\WorkspaceInvitationMail;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Support\Workspaces\InvitationCeiling;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

final readonly class ResendWorkspaceInvitation
{
    private const int SECONDS_BETWEEN = 60;

    public function __construct(private InvitationCeiling $ceiling) {}

    public function execute(User $user, WorkspaceInvitation $invitation): Notice
    {
        Gate::forUser($user)->authorize('updateWorkspaceMember', $invitation->workspace);

        $key = "resend-invitation:{$invitation->getKey()}";

        if (RateLimiter::tooManyAttempts($key, 1)) {
            return new Notice('warning', __('workspaces.notifications.resend_throttled', ['seconds' => RateLimiter::availableIn($key)]));
        }

        RateLimiter::hit($key, self::SECONDS_BETWEEN);

        try {
            $this->send($user, $invitation);
        } catch (WorkspaceInvitationRateLimitedException $exception) {
            return new Notice(
                'danger',
                __('workspaces.notifications.invite_rate_limited.title'),
                WorkspaceInvitationRateLimitedException::retryMessage($exception->retryAfterSeconds),
            );
        }

        return new Notice('success', __('workspaces.notifications.workspace_invitation_sent.success'));
    }

    private function send(User $user, WorkspaceInvitation $invitation): void
    {
        $this->ceiling->ensureAvailable($user, $invitation->workspace);

        $rawToken = $invitation->issueToken();
        $invitation->save();

        // Queued so a slow provider cannot hold the admin's request open, and
        // deferred to commit so the two invitation mail paths stay identical.
        Mail::to($invitation->email)->queue(new WorkspaceInvitationMail($invitation, $rawToken)->afterCommit());

        $this->ceiling->recordSent($user, $invitation->workspace);
    }
}
