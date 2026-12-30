<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Jetstream\CancelWorkspaceDeletion;
use App\Attributes\ActiveWorkspace;
use App\Contracts\Billing;
use App\Data\Notice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final readonly class WorkspaceDeletionController
{
    public function destroy(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CancelWorkspaceDeletion $cancel, Billing $billing): JsonResponse
    {
        try {
            $cancel->cancel($user, $workspace);
        } catch (AuthorizationException) {
            return response()->json(new Notice('danger', __('workspaces.notifications.permission_denied.cannot_cancel_workspace_deletion')));
        }

        return response()->json(Notice::deletionCancelled($billing->subscriptionEnding($workspace->refresh())));
    }
}
