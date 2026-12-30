<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Controllers;

use App\Domain\Workspaces\Actions\SendWorkspaceInvitations;
use App\Domain\Workspaces\Rules\InvitableEmails;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\EmailAddress;
use App\Support\Words;
use App\Support\Workspaces\RoleOptions;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Relaticle\Documentation\Support\DocUrl;

final readonly class WorkspaceInvitationController
{
    public function __construct(private CurrentWorkspace $current) {}

    public function create(#[CurrentUser] User $user): JsonResponse
    {
        $workspace = $this->workspace();
        $roles = RoleOptions::assignable($user, $workspace);
        $matrix = RoleOptions::matrix();

        return response()->json([
            'text' => __('workspaces.sections.invite_people.description', ['workspace' => $workspace->name]),
            'role' => WorkspaceRole::Member->value,
            'roles' => array_map(static fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'description' => RoleOptions::descriptions()[$value]], array_keys($roles), $roles),
            'compare' => [
                'roles' => array_map(static fn (string $role): string => __("workspaces.roles.{$role}.label"), array_keys(array_first($matrix) ?? [])),
                'rows' => array_map(static fn (string $capability, array $granted): array => ['label' => WorkspaceCapability::from($capability)->label(), 'granted' => array_values($granted)], array_keys($matrix), $matrix),
                'helpUrl' => DocUrl::helpPage('workspace', 'manage-members-and-roles'),
            ],
            'strings' => [
                'actions' => Words::of('workspaces.actions'),
                'form' => Words::of('workspaces.form'),
                'role_matrix' => Words::of('workspaces.role_matrix'),
            ],
        ]);
    }

    public function store(Request $request, #[CurrentUser] User $user, SendWorkspaceInvitations $send): JsonResponse
    {
        $workspace = $this->workspace();

        $request->validate([
            'emails' => ['required', 'string', new InvitableEmails],
            'role' => ['required', Rule::in(array_keys(RoleOptions::assignable($user, $workspace)))],
        ], attributes: [
            'emails' => Str::lcfirst(__('workspaces.form.emails.label')),
            'role' => Str::lcfirst(__('workspaces.form.invite_as.label')),
        ]);

        return response()->json($send->execute($user, $workspace, EmailAddress::listIn($request->string('emails')->toString()), $request->string('role')->toString()));
    }

    private function workspace(): Workspace
    {
        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);
        Gate::authorize('addWorkspaceMember', $workspace);

        return $workspace;
    }
}
