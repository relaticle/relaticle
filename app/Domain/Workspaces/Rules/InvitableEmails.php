<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Rules;

use App\Models\WorkspaceInvitation;
use App\Support\EmailAddress;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final readonly class InvitableEmails implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $count = count(EmailAddress::listIn(is_string($value) ? $value : ''));

        if ($count === 0) {
            $fail(__('workspaces.validation.no_valid_emails'));
        } elseif ($count > WorkspaceInvitation::MAX_INVITES_PER_SUBMISSION) {
            $fail(__('workspaces.validation.too_many_invites', ['max' => WorkspaceInvitation::MAX_INVITES_PER_SUBMISSION]));
        }
    }
}
