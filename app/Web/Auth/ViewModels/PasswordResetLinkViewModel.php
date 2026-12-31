<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Support\Auth\AuthenticationSession;
use App\Support\Words;
use App\Web\Auth\Presenters\AccountShell;
use Filament\Facades\Filament;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class PasswordResetLinkViewModel implements ProvidesInertiaProperties
{
    public function __construct(private AccountShell $shell) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'shell' => $this->shell->props(),
            'email' => AuthenticationSession::signInEmail() ?? '',
            'urls' => ['signIn' => Filament::getLoginUrl(), 'send' => route('filament.app.auth.password-reset.request.store')],
            'strings' => [
                ...Words::of('filament-panels::auth/pages/password-reset/request-password-reset'),
                'placeholder' => __('auth.login.email_placeholder'),
                'check_inbox' => __('auth.verify_email.heading'),
                'spam_hint' => __('auth.verify_email.spam_hint'),
                'ui' => $this->shell->strings(),
            ],
        ];
    }
}
