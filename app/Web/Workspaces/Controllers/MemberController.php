<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Actions\Jetstream\RemoveWorkspaceMember;
use App\Actions\Jetstream\UpdateWorkspaceMemberRole;
use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Workspaces\ViewModels\MembersViewModel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class MemberController
{
    public function index(#[ActiveWorkspace] Workspace $workspace): Response
    {
        Gate::authorize('manageMembers', $workspace);

        return Inertia::render('Workspace/Members', resolve(MembersViewModel::class));
    }

    public function update(Request $request, #[RouteParameter('member')] string $id, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateWorkspaceMemberRole $update): RedirectResponse
    {
        Gate::authorize('updateWorkspaceMember', $workspace);

        try {
            $update->update($user, $workspace, $id, $request->string('role')->toString());
        } catch (AuthorizationException) {
            return $this->tell('danger', __('workspaces.notifications.permission_denied.cannot_promote_to_admin'));
        }

        return $this->tell('success', __('workspaces.notifications.role_updated.success'));
    }

    public function destroy(#[RouteParameter('member')] string $id, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RemoveWorkspaceMember $remove): RedirectResponse
    {
        Gate::authorize('removeWorkspaceMember', $workspace);

        $remove->remove($user, $workspace, $workspace->users()->findOrFail($id));

        return $this->tell('success', __('workspaces.notifications.workspace_member_removed.success'));
    }

    private function tell(string $status, string $title): RedirectResponse
    {
        Inertia::flash('toast', ['status' => $status, 'title' => $title]);

        return back();
    }
}
