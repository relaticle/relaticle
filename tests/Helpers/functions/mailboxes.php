<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

function settingsMailbox(User $user, Workspace $workspace, array $values = []): ConnectedAccount
{
    return ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $user->getKey(), 'workspace_id' => $workspace->getKey(), ...$values]));
}
