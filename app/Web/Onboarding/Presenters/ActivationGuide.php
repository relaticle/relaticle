<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Presenters;

use App\Actions\Onboarding\DismissActivationChecklist;
use App\Data\ActivationStepData;
use App\Enums\ActivationStep;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Filament\Pages\Workspace\Members;
use App\Filament\Resources\PeopleResource;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceActivationFacts;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccountsPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\ImportWizard\Filament\Pages\ImportPeople;
use Spatie\Onboard\OnboardingStep;

/**
 * First-run guide. Each step is a fact about the workspace, not a stored flag, so progress
 * stays truthful however the record was created (form, import, API, chat).
 */
final readonly class ActivationGuide
{
    public function __construct(private WorkspaceActivationFacts $facts, private DismissActivationChecklist $dismiss) {}

    /**
     * The steps to show. Null once the workspace is set up, so a working CRM is never
     * topped by a checklist of things already done.
     *
     * @return list<ActivationStepData>|null
     */
    public function openSteps(User $user, Workspace $workspace): ?array
    {
        if ($workspace->activation_checklist_dismissed_at !== null || ! $user->can('update', $workspace)) {
            return null;
        }

        $steps = $this->steps($workspace);

        if (array_any($steps, static fn (ActivationStepData $step): bool => ! $step->complete)) {
            return $steps;
        }

        // The sidebar asks on every page, so a finished checklist is stored instead of re-proven per request.
        $this->dismiss->execute($user, $workspace);

        return null;
    }

    /**
     * @return list<ActivationStepData>
     */
    private function steps(Workspace $workspace): array
    {
        return array_values($workspace->onboarding()->steps()
            ->map(function (OnboardingStep $step) use ($workspace): ActivationStepData {
                $key = $this->stepKey($step);

                return new ActivationStepData(
                    key: $key->value,
                    label: $this->stepLabel($workspace, $key, $step),
                    description: __((string) $step->attribute('description_key')),
                    url: $this->stepUrl($key),
                    prompt: $this->stepPrompt($workspace, $key),
                    icon: (string) $step->attribute('icon'),
                    complete: $step->complete(),
                );
            })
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
     * Progress of the user's mailbox import, shown on the sync_email row while the
     * initial history backfill is in flight.
     *
     * @return array{percent: int, showsPercent: bool}|null
     */
    public function emailSyncProgress(User $user, Workspace $workspace): ?array
    {
        if (! Feature::active(EmailIntegration::class)) {
            return null;
        }

        $syncingAccounts = ConnectedAccount::query()
            ->ownedBy($user, $workspace)
            ->get()
            ->filter(fn (ConnectedAccount $account): bool => $account->showsHomeMailboxImportProgress());

        return $syncingAccounts->isEmpty() ? null : $this->buildEmailSyncProgress($syncingAccounts);
    }

    /**
     * Whether the workspace still holds the demo records seeded at sign-up. Drives
     * the "this is sample data" line, which would be a lie in a second workspace.
     */
    public function hasSampleData(Workspace $workspace): bool
    {
        return $this->facts->hasSampleData($workspace);
    }

    public function canRemoveSampleData(User $user, Workspace $workspace): bool
    {
        return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::WorkspaceManage)
            && $this->facts->hasSampleData($workspace)
            && $this->facts->hasNonSampleRecord($workspace);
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
    private function stepPrompt(Workspace $workspace, ActivationStep $step): ?string
    {
        if ($step !== ActivationStep::AskRela) {
            return null;
        }

        return __($this->facts->hasAnyRecord($workspace)
            ? 'filament/pages/dashboard.activation.steps.ask_rela.prompt'
            : 'filament/pages/dashboard.activation.steps.ask_rela.prompt_empty');
    }

    /**
     * Follows the prompt: a row promising an answer about the pipeline must not
     * type a question about setting the workspace up.
     */
    private function stepLabel(Workspace $workspace, ActivationStep $key, OnboardingStep $step): string
    {
        if ($key === ActivationStep::AskRela && ! $this->facts->hasAnyRecord($workspace)) {
            return __('filament/pages/dashboard.activation.steps.ask_rela.label_empty');
        }

        return __((string) $step->attribute('label_key'));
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
