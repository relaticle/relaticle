<?php

declare(strict_types=1);

namespace App\Web\Workspaces\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Contracts\Billing;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Support\WorkspaceUrlPrefix;
use App\Web\Settings\Presenters\SettingsMenu;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Number;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\WebAccess;

final readonly class WorkspaceViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
        private Billing $billing,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'workspace' => fn (): array => [
                ...$this->workspace->only(['name', 'slug']),
                'prefix' => WorkspaceUrlPrefix::get(),
                'image' => Filament::getTenantAvatarUrl($this->workspace),
                'logo' => $this->workspace->getFirstMediaUrl(Workspace::LOGO_MEDIA_COLLECTION) ?: null,
            ],
            'canEdit' => $this->user->can('update', $this->workspace),
            'logoRules' => ['types' => Workspace::LOGO_MIME_TYPES, 'kilobytes' => Workspace::LOGO_MAX_KILOBYTES],
            'webSearch' => $this->webSearch(...),
            'deletion' => $this->deletion(...),
            'leaveText' => fn (): ?string => $this->user->canLeaveWorkspace($this->workspace)
                ? __(Feature::active(EmailIntegration::class) ? 'workspaces.modals.leave_workspace.mailbox_notice' : 'workspaces.modals.leave_workspace.notice')
                : null,
            'strings' => $this->words(),
        ];
    }

    /**
     * @return array{isOn: bool, isOpen: bool}|null
     */
    private function webSearch(): ?array
    {
        return $this->user->can('update', $this->workspace)
            ? ['isOn' => $this->workspace->ai_settings->webSearch, 'isOpen' => WebAccess::availableOnThisInstall()]
            : null;
    }

    /**
     * @return array{scheduled: ?string, notice: string, question: string}|null
     */
    private function deletion(): ?array
    {
        if ($this->workspace->isPersonalWorkspace() || $this->user->cannot('delete', $this->workspace)) {
            return null;
        }

        $days = ['days' => config()->integer('relaticle.deletion.grace_period_days')];

        return [
            'scheduled' => $this->workspace->isScheduledForDeletion()
                ? (string) __('workspaces.sections.delete_workspace.scheduled_notice', ['date' => $this->workspace->scheduled_deletion_at?->isoFormat('LL')])
                : null,
            'notice' => __('workspaces.sections.delete_workspace.notice', $days),
            'question' => collect([__('workspaces.modals.delete_workspace.notice', $days), $this->billing->deletionNotice($this->workspace)])->filter()->implode(' '),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        $assistant = config()->string('chat.assistant_name');

        return [
            'title' => __('workspaces.edit_workspace'),
            'form' => [
                ...Words::of('workspaces.form'),
                'web_search' => [
                    'label' => __('workspaces.form.web_search.label', ['assistant' => $assistant]),
                    'hint' => __('workspaces.form.web_search.'.(WebAccess::availableOnThisInstall() ? 'helper_text' : 'unavailable')),
                ],
            ],
            'sections' => [
                ...Words::of('workspaces.sections'),
                'assistant' => ['title' => $assistant, 'description' => __('workspaces.sections.assistant.description', ['assistant' => $assistant])],
            ],
            'actions' => Words::of('workspaces.actions'),
            'modals' => ['cancel_deletion' => Words::of('workspaces.modals.cancel_deletion')],
            'logo' => [
                ...Words::of('uploads.logo'),
                'description' => __('uploads.logo.description', ['max' => Number::fileSize(Workspace::LOGO_MAX_KILOBYTES * 1024)]),
                'too_large' => __('uploads.errors.too_large', ['max' => intdiv(Workspace::LOGO_MAX_KILOBYTES, 1024)]),
                'wrong_type' => __('uploads.errors.mime_not_allowed', ['mime' => ':type', 'allowed' => 'JPEG, PNG, WEBP']),
            ],
        ];
    }
}
