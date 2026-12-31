<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Models\User;
use App\Support\Words;
use App\Web\Account\Presenters\IdentityProps;
use App\Web\Auth\Presenters\AccountShell;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class IdentityViewModel implements ProvidesInertiaProperties
{
    public function __construct(private User $user) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $hasPassword = $this->user->hasPassword();

        return [
            'error' => $context->request->session()->get('error'),
            'hasPassword' => $hasPassword,
            'passkey' => $this->user->hasPasskey() ? IdentityProps::passkeyRoutes() : null,
            'providers' => $hasPassword ? [] : array_map(static fn (array $provider): array => [
                ...$provider,
                'url' => route('auth.socialite.confirm.redirect', ['provider' => $provider['name']]),
            ], IdentityProps::providers($this->user)),
            'action' => route('password.confirm.store'),
            'strings' => [
                ...Words::of('auth.confirm'),
                'password' => __('profile.form.password.label'),
                'unsupported' => __('auth.login.unsupported'),
                'or' => __('or'),
                'ui' => resolve(AccountShell::class)->strings(),
            ],
        ];
    }
}
