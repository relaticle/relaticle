<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Enums\CreationSource;
use App\Enums\WorkspaceCapability;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;

final readonly class EnrichmentAccess
{
    public static function offered(User $user, string $workspaceId): bool
    {
        return LinkedInPilot::configuredFor($workspaceId, $user)
            && $user->hasWorkspaceCapability($workspaceId, WorkspaceCapability::RecordsView)
            && $user->hasWorkspaceCapability($workspaceId, WorkspaceCapability::RecordsUpdate);
    }

    public static function allowed(User $user): bool
    {
        $workspace = resolve(CurrentWorkspace::class)->get()?->getKey();
        if (! $workspace || ! self::offered($user, $workspace)) {
            return false;
        }

        /** @var object|null $token */
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $current = $token->fresh();

            return $current && $current->workspace_id === $workspace && ! $current->expires_at?->isPast()
                && in_array(User::ENRICHMENT_PERMISSION, $current->abilities, true)
                && $current->can('read') && $current->can('update');
        }

        if (! $token instanceof AccessToken || ! in_array(User::ENRICHMENT_PERMISSION, $token->oauth_scopes ?? [], true)) {
            return false;
        }

        $current = Passport::token()->newQuery()->find($token->oauth_access_token_id);

        return $current && ! $current->revoked && ! $current->expires_at?->isPast() && $current->workspace_id === $workspace
            && (CurrentSource::get() === CreationSource::API
                ? $token->can('read') && $token->can('update')
                : $token->can(Registrar::OAUTH_SCOPE));
    }

    public static function connection(User $user): string
    {
        /** @var object|null $token */
        $token = $user->currentAccessToken();

        return match (true) {
            $token instanceof PersonalAccessToken => 'pat:'.$token->getKey(),
            $token instanceof AccessToken => 'oauth:'.$token->oauth_access_token_id,
            default => 'panel',
        };
    }
}
