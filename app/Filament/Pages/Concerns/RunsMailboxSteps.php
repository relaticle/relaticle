<?php

declare(strict_types=1);

namespace App\Filament\Pages\Concerns;

use App\Actions\Onboarding\MoveWorkspaceSetup;
use App\Actions\Onboarding\SaveOnboardingSharing;
use App\Domain\Onboarding\Actions\ReturnToMailboxStep;
use App\Domain\Onboarding\Queries\SetupMailboxQuery;
use App\Domain\Onboarding\Support\MailboxOffer;
use App\Enums\WorkspaceSetupStep;
use App\Features\EmailIntegration;
use Filament\Actions\Action;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Support\MailboxOAuthWorkspace;

trait RunsMailboxSteps
{
    public string $sharingTier = EmailPrivacyTier::METADATA_ONLY->value;

    public function saveSharing(): void
    {
        $this->validate(['sharingTier' => ['required', Rule::enum(EmailPrivacyTier::class)->only(SaveOnboardingSharing::OFFERED_TIERS)]]);

        resolve(SaveOnboardingSharing::class)->execute($this->authUser(), $this->workspace, EmailPrivacyTier::from($this->sharingTier));
    }

    public function skipMailboxAction(): Action
    {
        return Action::make('skipMailbox')
            ->label(__('filament/pages/workspaces.setup_workspace.email.skip'))
            ->link()
            ->color('gray')
            ->modalWidth(Width::Large)
            ->modalCloseButton(false)
            ->modalHeading(__('filament/pages/workspaces.setup_workspace.email.skip_confirm.heading'))
            ->modalDescription(__('filament/pages/workspaces.setup_workspace.email.skip_confirm.description'))
            ->modalContent(view('filament.pages.setup-workspace.benefits', ['boxed' => true]))
            ->modalSubmitAction(fn (Action $action): Action => $action
                ->label(__('filament/pages/workspaces.setup_workspace.email.skip_confirm.submit'))
                ->color('danger'))
            ->modalFooterActionsAlignment(Alignment::End)
            ->action(function (): void {
                resolve(MoveWorkspaceSetup::class)->execute($this->authUser(), $this->workspace, WorkspaceSetupStep::Email, WorkspaceSetupStep::UseCase);

                $this->dispatch('analytics-event', name: 'mailbox_skipped', id: (string) Str::uuid());
            });
    }

    public function backToMailbox(): void
    {
        resolve(ReturnToMailboxStep::class)->execute($this->authUser(), $this->workspace);
    }

    public function canGoBackToMailbox(): bool
    {
        return resolve(MailboxOffer::class)->canReturnTo($this->authUser(), $this->workspace);
    }

    public function connectMailbox(string $provider): void
    {
        if ($this->step() !== WorkspaceSetupStep::Email || ! Feature::active(EmailIntegration::class)) {
            return;
        }

        if (! in_array($provider, $this->offeredProviders(), true)) {
            return;
        }

        $workspace = $this->workspace;

        $this->redirect(MailboxOAuthWorkspace::redirectUrl($provider, $workspace, self::getUrl(['tenant' => $workspace])));
    }

    public function emphasizedProvider(): ?string
    {
        return once(fn (): ?string => resolve(MailboxOffer::class)->likelyProviderFor($this->authUser()));
    }

    /**
     * @return list<string>
     */
    public function offeredProviders(): array
    {
        return resolve(MailboxOffer::class)->providersFor($this->authUser());
    }

    public function connectedMailbox(): ?ConnectedAccount
    {
        return once(fn (): ?ConnectedAccount => resolve(SetupMailboxQuery::class)->connected($this->authUser(), $this->workspace));
    }

    /**
     * @return array<string, array{label: string, description: string, subjectShown: bool}>
     */
    public function sharingOptions(): array
    {
        return collect(SaveOnboardingSharing::OFFERED_TIERS)
            ->mapWithKeys(fn (EmailPrivacyTier $tier): array => [$tier->value => [
                'label' => $tier->getLabel(),
                'description' => $tier->getDescription(),
                'subjectShown' => $tier === EmailPrivacyTier::SUBJECT,
            ]])
            ->all();
    }

    private function preselectedSharingTier(): string
    {
        return resolve(SetupMailboxQuery::class)->sharingTier($this->connectedMailbox())->value;
    }

    private function mailboxProgress(): string
    {
        return trans_choice('filament/pages/workspaces.setup_workspace.preview.found', resolve(SetupMailboxQuery::class)->peopleFound($this->workspace));
    }
}
