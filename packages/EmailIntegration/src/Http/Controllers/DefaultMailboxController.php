<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Data\Notice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\EmailIntegration\Actions\SetDefaultConnectedAccountAction;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

final readonly class DefaultMailboxController
{
    public function update(#[RouteParameter('account')] string $account, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SetDefaultConnectedAccountAction $setDefault): JsonResponse
    {
        $mailbox = ConnectedAccount::query()->ownedBy($user, $workspace)->findOrFail($account);

        $setDefault->execute($mailbox);

        return response()->json(new Notice('success', __('filament/pages/email-accounts.notifications.default_set.title'), __('filament/pages/email-accounts.notifications.default_set.body', ['email' => $mailbox->email_address])));
    }
}
