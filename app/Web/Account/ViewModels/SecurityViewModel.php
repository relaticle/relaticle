<?php

declare(strict_types=1);

namespace App\Web\Account\ViewModels;

use App\Domain\Account\Data\BrowserSession;
use App\Domain\Account\Queries\BrowserSessionsQuery;
use App\Enums\SocialiteProvider;
use App\Models\User;
use App\Models\UserSocialAccount;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Account\Presenters\IdentityProps;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Passkeys\Passkey;

final readonly class SecurityViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        private SettingsMenu $menu,
        private IdentityProps $identity,
        private BrowserSessionsQuery $sessions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'identity' => fn (): array => $this->identity->for($this->user, $context->request),
            'passkeys' => $this->passkeys(...),
            'accounts' => $this->accounts(...),
            'providers' => fn (): array => array_map(static fn (SocialiteProvider $provider): array => [
                'label' => $provider->label(),
                'icon' => IconPath::for($provider->icon()),
                'name' => $provider->value,
                'url' => route('auth.socialite.link.redirect', ['provider' => $provider->value]),
            ], SocialiteProvider::available()),
            'sessions' => fn (): array => $this->sessions->of($this->user, $context->request->session()->getId())
                ->map(static fn (BrowserSession $session): array => [
                    'platform' => $session->platform,
                    'browser' => $session->browser,
                    'isDesktop' => $session->isDesktop,
                    'address' => $session->ipAddress,
                    'isCurrent' => $session->isCurrent,
                    'lastActive' => $session->lastActiveAt->diffForHumans(),
                ])->values()->all(),
            'strings' => [
                'title' => __('profile.security'),
                ...Words::of('profile'),
                ...IdentityProps::words(),
            ],
        ];
    }

    /**
     * @return list<array{id: int, name: string, authenticator: ?string, added: string, lastUsed: ?string}>
     */
    private function passkeys(): array
    {
        return array_values($this->user->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(static fn (Passkey $passkey): array => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'added' => $passkey->created_at?->diffForHumans() ?? '',
                'lastUsed' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->all());
    }

    /**
     * @return list<array{id: string, label: string, address: ?string, icon: string, provider: string, added: string, canLeave: bool}>
     */
    private function accounts(): array
    {
        $accounts = $this->user->socialAccounts()->available()->oldest()->get();

        return array_values($accounts->map(fn (UserSocialAccount $account): array => [
            'id' => $account->id,
            'label' => $account->label(),
            'address' => $account->email,
            'icon' => IconPath::for($account->provider()->icon()),
            'provider' => $account->provider()->label(),
            'added' => $account->created_at?->diffForHumans() ?? '',
            'canLeave' => $accounts->count() > 1 || $this->user->canSignInWithout($account),
        ])->all());
    }
}
