<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Models\User;
use App\Support\Words;
use App\Web\Auth\Presenters\AccountShell;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class AccountDeletionViewModel implements ProvidesInertiaProperties
{
    public function __construct(#[CurrentUser] private User $user, private AccountShell $shell) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        /** @var CarbonImmutable $date */
        $date = $this->user->scheduled_deletion_at;
        $days = (int) now()->diffInDays($date, absolute: false);
        $workspaces = $this->user->ownedWorkspaces()->count();

        return [
            'countdown' => [
                'days' => $days > 0 ? $days : null,
                'text' => match (true) {
                    $days > 0 => trans_choice('day remaining|days remaining', $days),
                    $days === 0 => __('Deletion is scheduled for today'),
                    default => __('Deletion is overdue'),
                },
            ],
            'date' => $date->isoFormat('LL'),
            'workspaces' => trans_choice('profile.scheduled_deletion_interstitial.details.workspaces', $workspaces, ['count' => $workspaces]),
            'legal' => $this->shell->legalLinks(),
            'copyright' => __('auth.footer.copyright', ['year' => now()->year]),
            'urls' => ['cancel' => route('filament.app.scheduled-deletion.destroy'), 'signOut' => Filament::getLogoutUrl()],
            'strings' => [
                ...Words::of('profile.scheduled_deletion_interstitial'),
                'ui' => [...$this->shell->strings(), 'cancel' => __('filament-actions::modal.actions.cancel.label')],
            ],
        ];
    }
}
