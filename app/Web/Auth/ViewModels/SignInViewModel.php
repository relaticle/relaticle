<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Enums\SocialiteProvider;
use App\Models\Workspace;
use App\Rules\TurnstileChallenge;
use App\Support\Auth\AuthenticationSession;
use App\Support\Words;
use App\Web\Auth\Presenters\AccountShell;
use App\Web\Auth\Presenters\DeveloperAccounts;
use App\Web\Auth\Support\IntendedInvitation;
use Filament\Facades\Filament;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Spatie\Honeypot\Honeypot;

final readonly class SignInViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        private AccountShell $shell,
        private DeveloperAccounts $developers,
        private IntendedInvitation $invitation,
        private Honeypot $honeypot,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $workspace = $this->invitation->workspace();
        $suggestion = AuthenticationSession::linkSuggestion();

        return [
            'shell' => $this->shell->props(),
            'error' => AuthenticationSession::pullSignInError(),
            'canResetLinkedAccount' => $suggestion !== [],
            // The page puts the name in, so a name with markup in it stays a name.
            'invitedTo' => $workspace instanceof Workspace ? ['text' => __('You\'ve been invited to join <strong>:workspace</strong>'), 'workspace' => $workspace->name] : null,
            'email' => $this->invitation->find()->email ?? $suggestion['email'] ?? '',
            'providers' => array_map(static fn (SocialiteProvider $provider): array => [
                'name' => $provider->value,
                'label' => __('auth.login.continue_with', ['provider' => $provider->label()]),
                'url' => route('auth.socialite.redirect', $provider->value),
            ], SocialiteProvider::available()),
            'passkeys' => [
                'routes' => ['options' => route('passkey.login-options'), 'submit' => route('passkey.login')],
                'challenge' => route('two-factor.login'),
                'home' => Filament::getUrl(),
            ],
            'honeypot' => [
                'name' => $this->honeypot->nameFieldName(),
                'validFrom' => $this->honeypot->validFromFieldName(),
                'time' => $this->honeypot->encryptedValidFrom(),
            ],
            'challenge' => TurnstileChallenge::isEnabled() ? ['key' => config('services.turnstile.key'), 'blocked' => $this->blockedText()] : null,
            'developers' => $this->developers->list(),
            'urls' => [
                'method' => route('filament.app.auth.login.method'),
                'signIn' => route('filament.app.auth.login.store'),
                'signUp' => route('filament.app.auth.register.store'),
                'reset' => Filament::getRequestPasswordResetUrl(),
            ],
            'strings' => [
                'login' => Words::of('auth.login'),
                'turnstile' => Words::of('auth.turnstile'),
                'title' => __('filament-panels::auth/pages/login.title'),
                'email' => __('filament-panels::auth/pages/login.form.email.label'),
                'password' => __('filament-panels::auth/pages/login.form.password.label'),
                'sign_in' => __('filament-panels::auth/pages/login.form.actions.authenticate.label'),
                'forgot' => __('filament-panels::auth/pages/login.actions.request_password_reset.label'),
                'failed' => __('auth.provider.failed_title'),
                'or' => __('or'),
                'ui' => $this->shell->strings(),
            ],
        ];
    }

    private function blockedText(): string
    {
        $providers = SocialiteProvider::availableLabels();

        return $providers === null ? __('auth.turnstile.blocked') : __('auth.turnstile.blocked_with_providers', ['providers' => $providers]);
    }
}
