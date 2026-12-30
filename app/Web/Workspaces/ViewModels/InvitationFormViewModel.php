<?php

declare(strict_types=1);

namespace App\Web\Workspaces\ViewModels;

use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Support\Workspaces\RoleOptions;
use Illuminate\Contracts\Support\Arrayable;
use Relaticle\Documentation\Support\DocUrl;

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
            'roles' => $this->roles(),
            'compare' => $this->comparison(),
            'strings' => [
                'actions' => Words::of('workspaces.actions'),
                'form' => Words::of('workspaces.form'),
                'role_matrix' => Words::of('workspaces.role_matrix'),
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    private function roles(): array
    {
        $roles = RoleOptions::assignable($this->user, $this->workspace);

        return array_map(static fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'description' => RoleOptions::descriptions()[$value]], array_keys($roles), $roles);
    }

    /**
     * @return array{roles: list<string>, rows: list<array{label: string, granted: list<bool>}>, helpUrl: string}
     */
    private function comparison(): array
    {
        $matrix = RoleOptions::matrix();

        return [
            'roles' => array_map(static fn (string $role): string => __("workspaces.roles.{$role}.label"), array_keys(array_first($matrix) ?? [])),
            'rows' => array_map(static fn (string $capability, array $granted): array => ['label' => WorkspaceCapability::from($capability)->label(), 'granted' => array_values($granted)], array_keys($matrix), $matrix),
            'helpUrl' => DocUrl::helpPage('workspace', 'manage-members-and-roles'),
        ];
    }
}
