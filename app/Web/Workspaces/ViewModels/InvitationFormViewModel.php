<?php

declare(strict_types=1);

namespace App\Web\Workspaces\ViewModels;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Web\Workspaces\Presenters\RoleChoices;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class InvitationFormViewModel implements Arrayable
{
    public function __construct(private User $user, private Workspace $workspace) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'text' => __('workspaces.sections.invite_people.description', ['workspace' => $this->workspace->name]),
            'role' => WorkspaceRole::Member->value,
            'roles' => RoleChoices::of($this->user, $this->workspace),
            'compare' => RoleChoices::comparison(),
            'strings' => [
                'actions' => Words::of('workspaces.actions'),
                'form' => Words::of('workspaces.form'),
                'role_matrix' => Words::of('workspaces.role_matrix'),
            ],
        ];
    }
}
