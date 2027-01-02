<?php

declare(strict_types=1);

namespace App\Queries\Tokens;

use App\Enums\CredentialStatus;
use App\Enums\EmailGrant;
use App\Models\PersonalAccessToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class LiveAgentCredentialsQuery
{
    public function oauthClientIds(string $userId): Builder
    {
        return $this->liveAccessTokens($userId)->select('client_id');
    }

    public function accessTokenIds(string $userId): Builder
    {
        return $this->liveAccessTokens($userId)->select('id');
    }

    public function isLive(string $userId, ?string $oauthClientId, ?int $personalAccessTokenId): bool
    {
        if ($personalAccessTokenId !== null && ! $this->holdsAccessToken($userId, $personalAccessTokenId)) {
            return false;
        }

        if ($oauthClientId !== null) {
            return $this->oauthClientIds($userId)->where('client_id', $oauthClientId)->exists();
        }

        return true;
    }

    public function personalAccessTokenCanSend(?int $personalAccessTokenId): bool
    {
        return $personalAccessTokenId === null
            || PersonalAccessToken::query()->find($personalAccessTokenId)?->can(EmailGrant::Send->value) === true;
    }

    public function sendStatus(string $userId, string $workspaceId, ?string $oauthClientId, ?int $personalAccessTokenId): CredentialStatus
    {
        $token = $personalAccessTokenId === null ? CredentialStatus::Live : $this->accessTokenSendStatus($userId, $workspaceId, $personalAccessTokenId);

        if ($oauthClientId === null) {
            return $personalAccessTokenId === null ? CredentialStatus::Revoked : $token;
        }

        return $token === CredentialStatus::Live ? $this->connectorSendStatus($userId, $workspaceId, $oauthClientId) : $token;
    }

    private function accessTokenSendStatus(string $userId, string $workspaceId, int $personalAccessTokenId): CredentialStatus
    {
        $token = PersonalAccessToken::query()->whereKey($personalAccessTokenId)
            ->where('tokenable_type', new User()->getMorphClass())->where('tokenable_id', $userId)->first();

        if (! $token instanceof PersonalAccessToken || ! in_array($token->workspace_id, [null, $workspaceId], true)) {
            return CredentialStatus::Revoked;
        }

        if ($token->expires_at?->isPast()) {
            return CredentialStatus::Expired;
        }

        return $this->grantsSend((array) $token->abilities) ? CredentialStatus::Live : CredentialStatus::Ungranted;
    }

    private function connectorSendStatus(string $userId, string $workspaceId, string $oauthClientId): CredentialStatus
    {
        $connected = fn (Builder $tokens): Builder => $tokens->where('client_id', $oauthClientId)->where('workspace_id', $workspaceId);
        $scopes = $connected($this->liveAccessTokens($userId))->pluck('scopes');

        if ($scopes->isEmpty()) {
            return $connected(DB::table('oauth_access_tokens')->where('user_id', $userId)->where('revoked', false))->exists()
                ? CredentialStatus::Expired
                : CredentialStatus::Revoked;
        }

        return $scopes->contains(fn (mixed $granted): bool => $this->grantsSend((array) json_decode((string) $granted, true)))
            ? CredentialStatus::Live
            : CredentialStatus::Ungranted;
    }

    /** @param  array<array-key, mixed>  $granted */
    private function grantsSend(array $granted): bool
    {
        return in_array(EmailGrant::Send, EmailGrant::fromValues(array_values(array_filter($granted, is_string(...)))), true);
    }

    // A connector whose access token expired is still live while its refresh token can mint a new one.
    private function liveAccessTokens(string $userId): Builder
    {
        return DB::table('oauth_access_tokens')
            ->where('user_id', $userId)
            ->where('revoked', false)
            ->where(fn (Builder $live): Builder => $live
                ->where('expires_at', '>', now())
                ->orWhereExists(fn (Builder $refresh): Builder => $refresh
                    ->from('oauth_refresh_tokens')
                    ->whereColumn('oauth_refresh_tokens.access_token_id', 'oauth_access_tokens.id')
                    ->where('oauth_refresh_tokens.revoked', false)
                    ->where('oauth_refresh_tokens.expires_at', '>', now())));
    }

    private function holdsAccessToken(string $userId, int $personalAccessTokenId): bool
    {
        return PersonalAccessToken::query()
            ->whereKey($personalAccessTokenId)
            ->where('tokenable_id', $userId)
            ->where(fn (EloquentBuilder $query): EloquentBuilder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }
}
