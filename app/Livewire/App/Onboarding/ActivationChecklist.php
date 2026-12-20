<?php

declare(strict_types=1);

namespace App\Livewire\App\Onboarding;

use App\Actions\Onboarding\DismissActivationChecklist;
use App\Actions\Onboarding\RemoveSampleData;
use App\Data\ActivationStepData;
use App\Enums\ActivationStep;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Workspace\Members;
use App\Filament\Resources\PeopleResource;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceActivationFacts;
use App\Support\Auth\LoginDestination;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\ImportWizard\Filament\Pages\ImportPeople;
use Spatie\Onboard\OnboardingStep;

/**
 * First-run guide on the dashboard. Each step is a fact about the workspace, not a
 * stored flag, so progress stays truthful however the record was created (form,
 * import, API, chat).
 *
 * @property-read list<ActivationStepData> $steps
 * @property-read int $completedCount
 */
final class ActivationChecklist extends Component
{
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

    /**
     * Hidden once the workspace is set up, so a working CRM is never topped by a
     * checklist of things already done.
     */
    #[Computed]
    public function visible(): bool
    {
        $workspace = $this->workspace();

        if (! $workspace instanceof Workspace) {
            return false;
        }

        if ($workspace->activation_checklist_dismissed_at !== null) {
            return false;
        }

        if (! $this->user()->can('update', $workspace)) {
            return false;
        }

        if ($this->completedCount < count($this->steps)) {
            return true;
        }

        // The sidebar mounts this on every page, so a finished checklist is stored instead of re-proven per request.
        resolve(DismissActivationChecklist::class)->execute($this->user(), $workspace);

        return false;
    }

    /**
     * @return list<ActivationStepData>
     */
    #[Computed]
    public function steps(): array
    {
        $workspace = $this->workspace();

        if (! $workspace instanceof Workspace) {
            return [];
        }

        return array_values($workspace->onboarding()->steps()
            ->map(fn (OnboardingStep $step): ActivationStepData => new ActivationStepData(
                key: $this->stepKey($step)->value,
                label: $this->stepLabel($this->stepKey($step), $step),
                description: __((string) $step->attribute('description_key')),
                url: $this->stepUrl($this->stepKey($step)),
                prompt: $this->stepPrompt($this->stepKey($step)),
                icon: (string) $step->attribute('icon'),
                complete: $step->complete(),
            ))
            ->all());
    }

    private function stepKey(OnboardingStep $step): ActivationStep
    {
        $key = $step->attribute('key');

        return $key instanceof ActivationStep ? $key : ActivationStep::from((string) $key);
    }

    /**
     * Every registered step needs a destination. Matching the key exhaustively
     * means a step added to ActivationSteps without one fails here rather than
     * quietly rendering a row that links to the People list.
     *
     * AskRela has no transcript to open, so it seeds the composer instead: an
     * id-less chat URL is not a destination, the page bounces straight back to
     * the dashboard.
     */
    private function stepUrl(ActivationStep $step): ?string
    {
        return match ($step) {
            ActivationStep::FirstRecord => PeopleResource::getUrl('index'),
            ActivationStep::SyncEmail => EmailAccountsPage::getUrl(),
            ActivationStep::Import => ImportPeople::getUrl(),
            ActivationStep::Invite => Members::getUrl(),
            ActivationStep::AskRela => null,
        };
    }

    /**
     * Progress for the current user's mailbox import, shown inline on the
     * sync_email row while the initial history backfill is in flight.
     *
     * @return array{percent: int, showsPercent: bool}|null
     */
    #[Computed]
    public function emailSyncProgress(): ?array
    {
        if (! Feature::active(EmailIntegration::class)) {
            return null;
        }

        $workspace = $this->workspace();

        if (! $workspace instanceof Workspace) {
            return null;
        }

        $syncingAccounts = ConnectedAccount::query()
            ->ownedBy($this->user(), $workspace)
            ->get()
            ->filter(fn (ConnectedAccount $account): bool => $account->showsHomeMailboxImportProgress());

        if ($syncingAccounts->isEmpty()) {
            return null;
        }

        return $this->buildEmailSyncProgress($syncingAccounts);
    }

    /**
     * The question dropped into the dashboard composer for a step that has
     * nowhere to navigate. It is seeded, never sent: a checklist click must
     * not spend the workspace's credits on the user's behalf.
     *
     * A workspace holding no records cannot answer a pipeline question: the
     * assistant spends a tool round-trip to report the zero this component
     * already knows, then offers to create a deal in a workspace with no
     * companies and no contacts. The capability question below answers the same
     * workspace with a setup plan it can act on. Empty means no records at all,
     * not `hasOwnRecord()` -- a freshly seeded workspace has no record of its
     * own either, and that one has a real pipeline to talk about.
     */
    private function stepPrompt(ActivationStep $step): ?string
    {
        if ($step !== ActivationStep::AskRela) {
            return null;
        }

        return __($this->hasAnyRecord()
            ? 'filament/pages/dashboard.activation.steps.ask_rela.prompt'
            : 'filament/pages/dashboard.activation.steps.ask_rela.prompt_empty');
    }

    /**
     * Follows the prompt: a row promising an answer about the pipeline must not
     * type a question about setting the workspace up.
     */
    private function stepLabel(ActivationStep $key, OnboardingStep $step): string
    {
        if ($key === ActivationStep::AskRela && ! $this->hasAnyRecord()) {
            return __('filament/pages/dashboard.activation.steps.ask_rela.label_empty');
        }

        return __((string) $step->attribute('label_key'));
    }

    private function hasAnyRecord(): bool
    {
        $workspace = $this->workspace();

        return $workspace instanceof Workspace && resolve(WorkspaceActivationFacts::class)->hasAnyRecord($workspace);
    }

    #[Computed]
    public function completedCount(): int
    {
        return count(array_filter(
            $this->steps,
            fn (ActivationStepData $step): bool => $step->complete,
        ));
    }

    /**
     * Whether the workspace still holds the demo records seeded at sign-up. Drives
     * the "this is sample data" line, which would be a lie in a second workspace.
     */
    #[Computed]
    public function hasSampleData(): bool
    {
        $workspace = $this->workspace();

        return $workspace instanceof Workspace && resolve(WorkspaceActivationFacts::class)->hasSampleData($workspace);
    }

    #[Computed]
    public function canRemoveSampleData(): bool
    {
        $workspace = $this->workspace();

        if (! $workspace instanceof Workspace || ! $this->user()->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage)) {
            return false;
        }

        $facts = resolve(WorkspaceActivationFacts::class);

        return $facts->hasSampleData($workspace) && $facts->hasNonSampleRecord($workspace);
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

    /**
     * @param  Collection<int, ConnectedAccount>  $syncingAccounts
     * @return array{percent: int, showsPercent: bool}
     */
    private function buildEmailSyncProgress(Collection $syncingAccounts): array
    {
        $percents = $syncingAccounts->map(fn (ConnectedAccount $account): ?int => $account->syncDisplayPercent());
        $percent = (int) $percents->max();

        if ($percents->containsStrict(null)) {
            return ['percent' => $percent, 'showsPercent' => false];
        }

        return [
            'percent' => $percent,
            'showsPercent' => $syncingAccounts->contains(
                fn (ConnectedAccount $account): bool => $account->isImportingHistory(),
            ) || $percent > 0,
        ];
    }
}
