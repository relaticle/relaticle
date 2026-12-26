<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Exceptions\InboundGapChanged;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\InboundCoverage;

final readonly class ConfirmInboundCheck
{
    /** @throws InboundGapChanged */
    public function execute(User $user, string $accountId, string $seen): void
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace !== null, 403);
        $account = ConnectedAccount::query()->where('workspace_id', $workspace->id)->findOrFail($accountId);
        abort_unless($account->user_id === $user->id && $user->belongsToWorkspace($workspace), 403);

        InboundCoverage::confirm($account, $user->id, $seen);
    }
}
