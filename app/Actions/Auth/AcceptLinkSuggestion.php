<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\Auth\AuthenticationSession;
use Illuminate\Validation\ValidationException;

final readonly class AcceptLinkSuggestion
{
    public function __construct(private LinkSocialAccount $linkSocialAccount) {}

    public function execute(User $user): UserSocialAccount
    {
        $suggestion = AuthenticationSession::linkSuggestionFor($user);

        if ($suggestion === null) {
            throw ValidationException::withMessages(['identity' => [__('auth.confirm.state_mismatch')]]);
        }

        $provider = SocialiteProvider::from($suggestion['provider']);

        // The provider proved this identity before the sign-in that led here, so both proofs are fresh.
        $grantId = AuthenticationSession::startOperation($user, 'link_provider', null);
        AuthenticationSession::bindOperationTarget($user, 'link_provider', $grantId, $provider->value.':'.$suggestion['provider_id']);

        return $this->linkSocialAccount->execute($user, $provider, $suggestion['provider_id'], $suggestion['email']);
    }
}
