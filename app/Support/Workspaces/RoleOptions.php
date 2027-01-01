<?php

declare(strict_types=1);

namespace App\Support\Workspaces;

use App\Enums\BillingStatus;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Collection;

final readonly class RoleOptions
{
    /**
     * @return array<string, string>
     */
    public static function assignable(User $user, Workspace $workspace): array
    {
        $roles = self::labels();

        if (! $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::MembersPromoteAdmin)) {
            $roles = $roles->except(WorkspaceRole::Admin->value);
        }

        return $roles->all();
    }

    /**
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        return collect(WorkspaceRole::cases())
            ->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->description()])
            ->all();
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public static function matrix(): array
    {
        $roleCapabilities = collect(WorkspaceRole::cases())
            ->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->capabilities()])
            ->prepend(WorkspaceCapability::forOwner(), 'owner');

        return collect(WorkspaceCapability::cases())
            ->reject(fn (WorkspaceCapability $capability): bool => $capability === WorkspaceCapability::BillingManage && ! BillingStatus::billingEnabled())
            ->mapWithKeys(fn (WorkspaceCapability $capability): array => [
                $capability->value => $roleCapabilities
                    ->map(fn (array $granted): bool => in_array($capability, $granted, true))
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return Collection<string, string>
     */
    private static function labels(): Collection
    {
        return collect(WorkspaceRole::cases())
            ->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->label()]);
    }
}
