<?php

declare(strict_types=1);

namespace App\Domain\Auth\Queries;

use App\Contracts\Entitlements;
use App\Domain\Auth\Data\ConnectorConsent;
use App\Enums\EmailGrant;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Collection;
use Laravel\Mcp\Server\Registrar;

final readonly class ConnectorConsentQuery
{
    public function __construct(private Entitlements $access) {}

    /**
     * @param  array<int, string>  $scopes  what the connector asks for
     * @return ?ConnectorConsent null when the person has no workspace to connect
     */
    public function for(User $user, array $scopes): ?ConnectorConsent
    {
        $workspaces = $user->allWorkspaces();

        if ($workspaces->isEmpty()) {
            return null;
        }

        $paused = $this->paused($workspaces);
        $choosesWorkspace = $workspaces->count() > 1 || $paused !== [];

        return new ConnectorConsent(
            workspaces: $workspaces,
            pausedWorkspaceIds: $paused,
            choosesWorkspace: $choosesWorkspace,
            selectedWorkspaceId: $choosesWorkspace ? $this->preselected($user, $workspaces, $paused) : (string) $workspaces->first()->getKey(),
            abilitiesByWorkspace: $workspaces->mapWithKeys(static fn (Workspace $workspace): array => [
                (string) $workspace->getKey() => $user->grantableTokenPermissions((string) $workspace->getKey()),
            ])->all(),
            permissionGroups: $this->permissions($scopes),
        );
    }

    /**
     * Reads the workspaces again with their subscriptions: allowsAccess() reaches for $workspace->subscription(), and
     * strict lazy loading throws on more than one row.
     *
     * @param  Collection<int, Workspace>  $workspaces
     * @return list<string>
     */
    private function paused(Collection $workspaces): array
    {
        return array_values(Workspace::query()
            ->whereKey($workspaces->pluck('id')->all())
            ->with('subscriptions')
            ->get()
            ->reject(fn (Workspace $workspace): bool => $this->access->allowsAccess($workspace))
            ->map(static fn (Workspace $workspace): string => (string) $workspace->getKey())
            ->all());
    }

    /**
     * Never one the connector could not use: the person would approve a token that answers 402 on every call.
     *
     * @param  Collection<int, Workspace>  $workspaces
     * @param  list<string>  $paused
     */
    private function preselected(User $user, Collection $workspaces, array $paused): ?string
    {
        $current = $user->currentWorkspace?->getKey();

        return is_string($current) && ! in_array($current, $paused, true)
            ? $current
            : $workspaces->first(static fn (Workspace $workspace): bool => ! in_array((string) $workspace->getKey(), $paused, true))?->getKey();
    }

    /**
     * @param  array<int, string>  $scopes
     * @return array<string, list<array{label: string, abilities: list<string>}>>
     */
    private function permissions(array $scopes): array
    {
        $connectsOverMcp = in_array(Registrar::OAUTH_SCOPE, $scopes, true);
        $records = [
            ['label' => __('mcp.consent.permissions.read'), 'abilities' => ['read']],
            ['label' => __('mcp.consent.permissions.write'), 'abilities' => ['create', 'update']],
            ['label' => __('mcp.consent.permissions.delete'), 'abilities' => ['delete']],
        ];

        return array_filter([
            __('mcp.consent.permissions.records') => array_values(array_filter(
                $records,
                static fn (array $line): bool => $connectsOverMcp || array_intersect($line['abilities'], $scopes) !== [],
            )),
            __('mcp.consent.permissions.email') => $connectsOverMcp ? array_map(
                static fn (EmailGrant $grant): array => ['label' => $grant->consentTitle(), 'abilities' => [$grant->value]],
                EmailGrant::offered(),
            ) : [],
        ]);
    }
}
