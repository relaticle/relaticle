<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use App\Enums\EmailGrant;
use App\Models\PersonalAccessToken;
use Laravel\Passport\AccessToken as PassportAccessToken;

final readonly class AgentConnection
{
    public function __construct(
        public string $name,
        public ?string $oauthClientId = null,
        public ?int $personalAccessTokenId = null,
        public bool $holdsSendGrant = false,
    ) {}

    public static function fromToken(?object $token, string $name = ''): self
    {
        $granted = match (true) {
            $token instanceof PassportAccessToken => (array) $token->oauth_scopes,
            $token instanceof PersonalAccessToken => (array) $token->abilities,
            default => [],
        };

        return new self(
            $name,
            $token instanceof PassportAccessToken ? ($token->oauth_client_id ?: null) : null,
            $token instanceof PersonalAccessToken && $token->getKey() ? (int) $token->getKey() : null,
            in_array(EmailGrant::Send, EmailGrant::fromValues(array_values(array_filter($granted, is_string(...)))), true),
        );
    }

    public function isCredential(): bool
    {
        return $this->oauthClientId !== null || $this->personalAccessTokenId !== null;
    }

    /** @return array{oauth_client_id: ?string, personal_access_token_id: ?int} */
    public function credential(): array
    {
        return [
            'oauth_client_id' => $this->oauthClientId,
            'personal_access_token_id' => $this->personalAccessTokenId,
        ];
    }
}
