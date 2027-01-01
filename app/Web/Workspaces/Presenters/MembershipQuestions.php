<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Presenters;

use App\Features\EmailIntegration;
use Laravel\Pennant\Feature;

/**
 * What a member reads before somebody loses access, also about the mailbox that goes with it.
 */
final readonly class MembershipQuestions
{
    public static function leave(): string
    {
        return __(Feature::active(EmailIntegration::class) ? 'workspaces.modals.leave_workspace.mailbox_notice' : 'workspaces.modals.leave_workspace.notice');
    }

    // The page fills in the name.
    public static function remove(): string
    {
        return __(Feature::active(EmailIntegration::class) ? 'workspaces.modals.remove_workspace_member.mailbox_notice' : 'filament-actions::modal.confirmation');
    }
}
