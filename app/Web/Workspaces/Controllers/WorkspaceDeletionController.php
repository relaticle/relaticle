<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Jetstream\CancelWorkspaceDeletion;
use App\Actions\Jetstream\ScheduleWorkspaceDeletion;
use App\Attributes\ActiveWorkspace;
use App\Contracts\Billing;
use App\Data\Notice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class WorkspaceDeletionController
{
    public function store(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ScheduleWorkspaceDeletion $schedule): RedirectResponse
    {
        try {
            $schedule->schedule($user, $workspace);
        } catch (AuthorizationException) {
            Inertia::flash('toast', ['status' => 'danger', 'title' => __('workspaces.notifications.permission_denied.cannot_delete_workspace')]);

            return back();
        }

        Inertia::flash('toast', [
            'status' => 'success',
            'title' => __('workspaces.notifications.workspace_deletion_scheduled.success', ['date' => $workspace->refresh()->scheduled_deletion_at?->isoFormat('LL')]),
        ]);

        return back();
    }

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
