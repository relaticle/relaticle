<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Support\Words;
use App\Web\Auth\Presenters\AccountShell;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class NewPasswordViewModel implements ProvidesInertiaProperties
{
    public function __construct(private AccountShell $shell) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'shell' => $this->shell->props(),
            'email' => (string) $context->request->query('email'),
            // The signed link itself, because the address and the token count only with its signature.
            'url' => $context->request->fullUrl(),
            'strings' => [
                ...Words::of('filament-panels::auth/pages/password-reset/reset-password'),
                'helper' => __('auth.login.password_helper'),
                'ui' => $this->shell->strings(),
            ],
        ];
    }
}
