<?php

declare(strict_types=1);

namespace App\Web\Workspaces\Presenters;

use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\RoleOptions;
use Relaticle\Documentation\Support\DocUrl;

final readonly class RoleChoices
{
    /**
     * The roles this member may give.
     *
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function of(User $user, Workspace $workspace): array
    {
        $roles = RoleOptions::assignable($user, $workspace);

        return array_map(static fn (string $value, string $label): array => ['value' => $value, 'label' => $label, 'description' => RoleOptions::descriptions()[$value]], array_keys($roles), $roles);
    }

    /**
     * @return array{roles: list<string>, rows: list<array{label: string, granted: list<bool>}>, helpUrl: string}
     */
    public static function comparison(): array
    {
        $matrix = RoleOptions::matrix();

        return [
            'roles' => array_map(static fn (string $role): string => __("workspaces.roles.{$role}.label"), array_keys(array_first($matrix) ?? [])),
            'rows' => array_map(static fn (string $capability, array $granted): array => ['label' => WorkspaceCapability::from($capability)->label(), 'granted' => array_values($granted)], array_keys($matrix), $matrix),
            'helpUrl' => DocUrl::helpPage('workspace', 'manage-members-and-roles'),
        ];
    }
}
