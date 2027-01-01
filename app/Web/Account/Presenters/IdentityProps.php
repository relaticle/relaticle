<?php

declare(strict_types=1);

namespace App\Web\Account\Presenters;

use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Support\Auth\AuthenticationSession;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Account\Enums\GuardedChange;
use App\Web\Account\Support\IdentityCheck;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * How the member can prove who they are, for the dialogs of the page.
 *
 * @phpstan-type Proven array{change: string, target: ?string}
 */
final readonly class IdentityProps
{
    /**
     * @return array{hasPassword: bool, passkey: array{options: string, submit: string}|null, hasMfa: bool, providers: list<array{name: string, label: string, icon: string}>, settled: list<string>, proven: Proven|null, resumed: Proven|null}
     */
    public function for(User $user, Request $request): array
    {
        $hasPasskey = $user->hasPasskey();

        return [
            'hasPassword' => $user->hasPassword(),
            'passkey' => $hasPasskey ? self::passkeyRoutes() : null,
            'hasMfa' => $user->hasEnabledTwoFactorAuthentication(),
            'providers' => $user->hasPassword() || $hasPasskey ? [] : self::providers($user),
            'settled' => array_values(array_map(
                static fn (GuardedChange $change): string => $change->value,
                array_filter([GuardedChange::LinkAccount, GuardedChange::EndSessions], static fn (GuardedChange $change): bool => IdentityCheck::isRecentProofEnough($user, $change)),
            )),
            'proven' => $this->proven($user),
            // A link read ahead of a click opens nothing, so the dialog waits for the page itself.
            'resumed' => $request->prefetch() ? null : $this->resumed($user),
        ];
    }

    /**
     * @return array{options: string, submit: string}
     */
    public static function passkeyRoutes(): array
    {
        return ['options' => route('passkey.confirm-options'), 'submit' => route('passkey.confirm')];
    }

    /**
     * @return list<array{name: string, label: string, icon: string}>
     */
    public static function providers(User $user): array
    {
        return array_map(static fn (SocialiteProvider $provider): array => [
            'name' => $provider->value,
            'label' => __('auth.confirm.continue_with_provider', ['provider' => $provider->label()]),
            'icon' => IconPath::for($provider->icon()),
        ], $user->signInProviders());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function words(): array
    {
        return [
            'confirm' => Words::of('auth.confirm'),
            'code' => Words::of('auth.mfa'),
            'reveal' => [
                'show' => __('filament-forms::components.text_input.actions.show_password.label'),
                'hide' => __('filament-forms::components.text_input.actions.hide_password.label'),
            ],
        ];
    }

    /**
     * @return Proven|null
     */
    private function proven(User $user): ?array
    {
        $pending = AuthenticationSession::pendingOperation();

        if ($pending === []) {
            return null;
        }

        try {
            AuthenticationSession::requireOperation($user, $pending['operation'], $pending['target_id']);
        } catch (ValidationException) {
            return null;
        }

        $change = GuardedChange::ofGrant($pending['operation'], $pending['target_id']);

        return $change instanceof GuardedChange ? ['change' => $change->value, 'target' => $pending['target_id']] : null;
    }

    /**
     * @return Proven|null
     */
    private function resumed(User $user): ?array
    {
        $resumed = AuthenticationSession::pullResumableAction($user, IdentityCheck::PAGE);

        return $resumed === null ? null : ['change' => $resumed['action'], 'target' => $resumed['arguments']['target'] ?? null];
    }
}
