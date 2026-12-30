<?php

declare(strict_types=1);

namespace App\Livewire\App\Onboarding;

use App\Actions\Onboarding\DismissActivationChecklist;
use App\Actions\Onboarding\RemoveSampleData;
use App\Data\ActivationStepData;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Auth\LoginDestination;
use App\Web\Onboarding\Presenters\ActivationGuide;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Draws the {@see ActivationGuide} in the sidebar of the Livewire pages.
 *
 * @property-read list<ActivationStepData> $steps
 * @property-read int $completedCount
 */
final class ActivationChecklist extends Component
{
    private ActivationGuide $guide;

    public function boot(ActivationGuide $guide): void
    {
        $this->guide = $guide;
    }

    public function dismiss(): void
    {
        $workspace = $this->workspace();

        if (! $workspace instanceof Workspace) {
            return;
        }

        resolve(DismissActivationChecklist::class)->execute($this->user(), $workspace);

        unset($this->steps);
    }

    public function refreshEmailSyncProgress(): void
    {
        unset($this->emailSyncProgress);
    }

    public function removeSampleData(): void
    {
        $workspace = $this->workspace();

        if (! $workspace instanceof Workspace) {
            return;
        }

        resolve(RemoveSampleData::class)->execute($this->user(), $workspace);

        $this->redirect($this->returnUrl(), navigate: true);
    }

    private function returnUrl(): string
    {
        $referer = request()->header('Referer');

        if (is_string($referer) && resolve(LoginDestination::class)->isAccessible($this->user(), $referer)) {
            return $referer;
        }

        return Dashboard::getUrl();
    }

    public function render(): View
    {
        return view('livewire.app.onboarding.activation-checklist');
    }

    #[Computed]
    public function visible(): bool
    {
        return $this->steps !== [];
    }

    /**
     * @return list<ActivationStepData>
     */
    #[Computed]
    public function steps(): array
    {
        $workspace = $this->workspace();

        return $workspace instanceof Workspace ? $this->guide->openSteps($this->user(), $workspace) ?? [] : [];
    }

    /**
     * @return array{percent: int, showsPercent: bool}|null
     */
    #[Computed]
    public function emailSyncProgress(): ?array
    {
        $workspace = $this->workspace();

        return $workspace instanceof Workspace ? $this->guide->emailSyncProgress($this->user(), $workspace) : null;
    }

    #[Computed]
    public function completedCount(): int
    {
        return count(array_filter(
            $this->steps,
            fn (ActivationStepData $step): bool => $step->complete,
        ));
    }

    #[Computed]
    public function hasSampleData(): bool
    {
        $workspace = $this->workspace();

        return $workspace instanceof Workspace && $this->guide->hasSampleData($workspace);
    }

    #[Computed]
    public function canRemoveSampleData(): bool
    {
        $workspace = $this->workspace();

        return $workspace instanceof Workspace && $this->guide->canRemoveSampleData($this->user(), $workspace);
    }

    private function workspace(): ?Workspace
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Workspace ? $tenant : null;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }
}
