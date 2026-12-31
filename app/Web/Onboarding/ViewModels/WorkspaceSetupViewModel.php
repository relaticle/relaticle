<?php

declare(strict_types=1);

namespace App\Web\Onboarding\ViewModels;

use App\Actions\Onboarding\SaveOnboardingSharing;
use App\Domain\Onboarding\Queries\SetupMailboxQuery;
use App\Domain\Onboarding\Support\MailboxOffer;
use App\Enums\OnboardingUseCase;
use App\Enums\WorkspaceRole;
use App\Enums\WorkspaceSetupStep;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Support\Workspaces\RoleOptions;
use App\Web\Onboarding\Presenters\CrmPreview;
use App\Web\Onboarding\Presenters\OnboardingShell;
use App\Web\Onboarding\Presenters\SetupChoices;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;

final readonly class WorkspaceSetupViewModel implements ProvidesInertiaProperties
{
    public function __construct(private User $user, private Workspace $workspace) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'step' => $this->workspace->onboarding_step?->view(),
            // One set of props for the step the workspace is on. The sharing step reads it again while the mailbox syncs.
            'question' => fn (): array => match ($this->workspace->onboarding_step) {
                WorkspaceSetupStep::Email => $this->mailbox(),
                WorkspaceSetupStep::Sharing => $this->sharing(),
                WorkspaceSetupStep::Invite => $this->invitation(),
                default => $this->useCase(),
            },
            'shell' => fn (): array => resolve(OnboardingShell::class)->props($this->user),
            'preview' => fn (): array => [
                'workspaceName' => $this->workspace->name,
                ...CrmPreview::names($this->user, $this->workspace->name, $this->user->name, $this->workspace->getFilamentAvatarUrl()),
                'icons' => CrmPreview::iconPaths(),
            ],
            'urls' => fn (): array => array_map(fn (string $name): string => route("filament.app.setup.{$name}", ['tenant' => $this->workspace->slug]), [
                'mailbox' => 'mailbox.store',
                'sharing' => 'sharing.update',
                'useCase' => 'use-case.update',
                'invitations' => 'invitations.store',
            ]),
            'strings' => fn (): array => [
                ...Words::of('filament/pages/workspaces.setup_workspace'),
                'create' => Words::of('filament/pages/workspaces.create_workspace'),
                'invite_as' => __('workspaces.form.invite_as.label'),
                'ui' => ['cancel' => __('filament-actions::modal.actions.cancel.label'), 'close' => __('Close')],
            ],
        ];
    }

    /**
     * @return array{providers: list<string>, likely: ?string}
     */
    private function mailbox(): array
    {
        $offer = resolve(MailboxOffer::class);

        return ['providers' => $offer->providersFor($this->user), 'likely' => $offer->likelyProviderFor($this->user)];
    }

    /**
     * @return array{mailbox: array{provider: string, address: string, isActive: bool}|null, found: ?string, tier: string, tiers: list<array{value: string, label: string, description: string, isSubjectShown: bool}>}
     */
    private function sharing(): array
    {
        $query = resolve(SetupMailboxQuery::class);
        $mailbox = $query->connected($this->user, $this->workspace);
        $isActive = $mailbox?->isActive() === true;

        return [
            'mailbox' => $mailbox instanceof ConnectedAccount ? ['provider' => $mailbox->provider->value, 'address' => $mailbox->email_address, 'isActive' => $isActive] : null,
            'found' => $isActive ? trans_choice('filament/pages/workspaces.setup_workspace.preview.found', $query->peopleFound($this->workspace)) : null,
            'tier' => $query->sharingTier($mailbox)->value,
            'tiers' => array_map(static fn (EmailPrivacyTier $tier): array => [
                'value' => $tier->value,
                'label' => $tier->getLabel(),
                'description' => $tier->getDescription(),
                'isSubjectShown' => $tier === EmailPrivacyTier::SUBJECT,
            ], SaveOnboardingSharing::OFFERED_TIERS),
        ];
    }

    /**
     * @return array{canGoBack: bool, choices: list<array<string, mixed>>, stages: array<string, list<array{name: string, color: string}>>}
     */
    private function useCase(): array
    {
        return [
            'canGoBack' => resolve(MailboxOffer::class)->canReturnTo($this->user, $this->workspace),
            'choices' => SetupChoices::of(OnboardingUseCase::cases()),
            'stages' => collect(OnboardingUseCase::cases())
                ->mapWithKeys(static fn (OnboardingUseCase $useCase): array => [$useCase->value => CrmPreview::stages($useCase->pipelineStages())])
                ->all(),
        ];
    }

    /**
     * @return array{role: string, roles: list<array{value: string, label: string}>}
     */
    private function invitation(): array
    {
        $roles = RoleOptions::assignable($this->user, $this->workspace);

        return [
            'role' => WorkspaceRole::Member->value,
            'roles' => array_map(static fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($roles), $roles),
        ];
    }
}
