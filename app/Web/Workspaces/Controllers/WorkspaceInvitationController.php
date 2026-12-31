<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Workspaces\Actions\ResendWorkspaceInvitation;
use App\Domain\Workspaces\Actions\RevokeWorkspaceInvitation;
use App\Domain\Workspaces\Actions\SendWorkspaceInvitations;
use App\Domain\Workspaces\Rules\InvitableEmails;
use App\Models\User;
use App\Models\Workspace;
use App\Support\EmailAddress;
use App\Support\Workspaces\RoleOptions;
use App\Web\Workspaces\ViewModels\InvitationFormViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final readonly class WorkspaceInvitationController
{
    public function create(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        Gate::authorize('addWorkspaceMember', $workspace);

        return response()->json(new InvitationFormViewModel($user, $workspace));
    }

    public function store(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SendWorkspaceInvitations $send): JsonResponse
    {
        Gate::authorize('addWorkspaceMember', $workspace);

        $request->validate([
            'emails' => ['required', 'string', new InvitableEmails],
            'role' => ['required', Rule::in(array_keys(RoleOptions::assignable($user, $workspace)))],
        ], attributes: [
            'emails' => Str::lcfirst(__('workspaces.form.emails.label')),
            'role' => Str::lcfirst(__('workspaces.form.invite_as.label')),
        ]);

        return response()->json($send->execute($user, $workspace, EmailAddress::listIn($request->string('emails')->toString()), $request->string('role')->toString()));
    }

    // Sends the invitation again.
    public function update(#[RouteParameter('invitation')] string $id, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ResendWorkspaceInvitation $resend): RedirectResponse
    {
        Inertia::flash('toast', (array) $resend->execute($user, $workspace->workspaceInvitations()->findOrFail($id)));

        return back();
    }

    public function destroy(#[RouteParameter('invitation')] string $id, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RevokeWorkspaceInvitation $revoke): RedirectResponse
    {
        $revoke->execute($user, $workspace->workspaceInvitations()->findOrFail($id));

        Inertia::flash('toast', ['status' => 'success', 'title' => __('workspaces.notifications.workspace_invitation_revoked.success')]);

        return back();
    }
}
