<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\LinkSocialAccount;
use App\Enums\SocialiteProvider;
use App\Http\Controllers\Auth\Concerns\ResolvesConfirmingUser;
use App\Http\Controllers\Auth\Concerns\ResolvesSocialiteUsers;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

/**
 * Complete a brand-new provider association. Only the exact grant id stashed
 * before the redirect may be spent here, never whatever operation happens to
 * occupy the single session slot on return; a freshly completed OAuth
 * transaction is what proves the provider identity being bound to it.
 */
final readonly class LinkSocialAccountCallbackController
{
    use ResolvesConfirmingUser;
    use ResolvesSocialiteUsers;

    public function __construct(private LinkSocialAccount $linkSocialAccount) {}

    public function __invoke(Request $request, SocialiteProvider $provider): RedirectResponse
    {
        $user = $this->user($request);

        // Consumed unconditionally, before any early return, so a stash from
        // this redirect never leaks into a later, unrelated link attempt.
        $stashedGrantId = AuthenticationSession::consumeStashedProviderOperationGrantId();

        if (! $request->has('code')) {
            return $this->handleLinkError($user, __('auth.confirm.cancelled'));
        }

        try {
            $socialUser = $this->retrieveSocialUser($provider->value, route('auth.socialite.link.callback', ['provider' => $provider->value]));
        } catch (InvalidStateException) {
            return $this->handleLinkError($user, __('auth.confirm.state_mismatch'));
        } catch (Throwable $e) {
            report($e);

            return $this->handleLinkError($user, $this->parseProviderError($e->getMessage(), $provider));
        }

        $pending = AuthenticationSession::pendingOperation();
        $grantValid = $stashedGrantId !== null
            && $pending !== []
            && $pending['id'] === $stashedGrantId
            && $pending['user_id'] === (string) $user->getAuthIdentifier();

        if (! $grantValid) {
            return $this->handleLinkError($user, __('auth.confirm.required'));
        }

        try {
            AuthenticationSession::bindOperationTarget($user, 'link_provider', $stashedGrantId, $provider->value.':'.$socialUser->getId());
            $account = $this->linkSocialAccount->execute($user, $provider, (string) $socialUser->getId(), $socialUser->getEmail());
        } catch (ValidationException $e) {
            return $this->handleLinkError($user, $e->validator->errors()->first());
        }

        Notification::make()
            ->title(__('auth.link.suggestion.connected', ['email' => $account->email ?? $provider->label()]))
            ->success()
            ->send();

        return $this->redirectToSecurity($user);
    }

    private function handleLinkError(User $user, string $message): RedirectResponse
    {
        Notification::make()
            ->title(__('auth.link.failed_title'))
            ->body($message)
            ->danger()
            ->persistent()
            ->send();

        return $this->redirectToSecurity($user);
    }
}
