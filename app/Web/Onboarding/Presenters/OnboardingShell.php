<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Presenters;

use App\Models\User;
use App\Web\Auth\Presenters\AccountShell;
use Filament\Facades\Filament;

/**
 * The small print below the pages that make a workspace.
 */
final readonly class OnboardingShell
{
    public function __construct(private AccountShell $account) {}

    /**
     * @return array<string, mixed>
     */
    public function props(User $user): array
    {
        return [
            'signedInAs' => __('auth.signed_in_as', ['email' => $user->email]),
            'signOut' => ['label' => __('auth.verify_email.sign_out'), 'url' => Filament::getLogoutUrl()],
            'copyright' => __('auth.footer.copyright', ['year' => now()->year]),
            'legal' => $this->account->legalLinks(),
        ];
    }
}
