<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Models\User;
use App\Support\Words;
use App\Web\Auth\Presenters\AccountShell;
use App\Web\Frame\Presenters\PanelMenu;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class EmailVerificationViewModel implements ProvidesInertiaProperties
{
    public function __construct(#[CurrentUser] private User $user, private AccountShell $shell, private PanelMenu $menu) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'shell' => $this->shell->props(),
            'member' => $this->menu->member($this->user),
            'email' => $this->user->getEmailForVerification(),
            'wait' => $this->user->verificationEmailCooldown(),
            'urls' => ['send' => route('filament.app.auth.email-verification.prompt.store'), 'signOut' => Filament::getLogoutUrl()],
            'strings' => [
                ...Words::of('auth.verify_email'),
                'title' => __('filament-panels::auth/pages/email-verification/email-verification-prompt.title'),
                'ui' => [...$this->shell->strings(), ...$this->menu->memberStrings()],
            ],
        ];
    }
}
