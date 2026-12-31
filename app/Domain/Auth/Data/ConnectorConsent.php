<?php

declare(strict_types=1);

namespace App\Domain\Auth\Data;

use App\Models\Workspace;
use Illuminate\Support\Collection;

/**
 * What a person decides before an AI assistant or another app may connect.
 */
final readonly class ConnectorConsent
{
    /**
     * @param  Collection<int, Workspace>  $workspaces
     * @param  list<string>  $pausedWorkspaceIds
     * @param  bool  $choosesWorkspace  false when there is one workspace and the connector can use it
     * @param  array<string, list<string>>  $abilitiesByWorkspace  what the role of the person allows in each
     * @param  array<string, list<array{label: string, abilities: list<string>}>>  $permissionGroups  what the connector asks for, by the name of the group
     */
    public function __construct(
        public Collection $workspaces,
        public array $pausedWorkspaceIds,
        public bool $choosesWorkspace,
        public ?string $selectedWorkspaceId,
        public array $abilitiesByWorkspace,
        public array $permissionGroups,
    ) {}
}
