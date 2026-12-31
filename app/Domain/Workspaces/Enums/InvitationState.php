<?php

declare(strict_types=1);

namespace App\Domain\Workspaces\Enums;

enum InvitationState: string
{
    case Ready = 'ready';
    case WrongAccount = 'wrong-account';
    case Expired = 'expired';
    // The workspace is about to go, so it takes no new member.
    case Deleting = 'deleting';
    // The user is a member and has the workspace open.
    case Joined = 'joined';
}
