<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Workspaces\Actions\SendWorkspaceInvitations;
use App\Domain\Workspaces\Rules\InvitableEmails;
use App\Models\User;
use App\Models\Workspace;
use App\Support\EmailAddress;
use App\Support\Workspaces\RoleOptions;
use App\Web\Workspaces\ViewModels\InvitationFormViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
}
