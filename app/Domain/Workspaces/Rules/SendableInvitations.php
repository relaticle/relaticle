<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Rules;

use App\Actions\Jetstream\InviteWorkspaceMember;
use App\Domain\Workspaces\Support\InvitationPace;
use App\Exceptions\WorkspaceInvitationRateLimitedException;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Support\EmailAddress;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

/**
 * Names every address that cannot be invited, before the first mail leaves. None at all is fine.
 */
final readonly class SendableInvitations implements ValidationRule
{
    public function __construct(private User $inviter) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $emails = EmailAddress::listIn(is_string($value) ? $value : '');

        if ($emails === []) {
            return;
        }

        if (count($emails) > WorkspaceInvitation::MAX_INVITES_PER_SUBMISSION) {
            $fail(__('workspaces.validation.too_many_invites', ['max' => WorkspaceInvitation::MAX_INVITES_PER_SUBMISSION]));

            return;
        }

        $malformed = array_filter($emails, fn (string $email): bool => ! $this->isInvitable($email));

        if ($malformed !== []) {
            $fail(__('filament/pages/workspaces.setup_workspace.invite.invalid_emails', ['emails' => implode(', ', $malformed)]));

            return;
        }

        $retryAfter = resolve(InvitationPace::class)->retryAfter($this->inviter);

        if ($retryAfter !== null) {
            $fail(WorkspaceInvitationRateLimitedException::retryMessage($retryAfter));
        }
    }

    private function isInvitable(string $email): bool
    {
        return Validator::make(
            ['email' => EmailAddress::canonicalize($email)],
            ['email' => InviteWorkspaceMember::emailRules()],
        )->passes();
    }
}
