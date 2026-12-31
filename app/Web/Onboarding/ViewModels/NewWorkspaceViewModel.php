<?php

declare(strict_types=1);

namespace App\Web\Onboarding\ViewModels;

use App\Enums\OnboardingReferralSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Support\WorkspaceUrlPrefix;
use App\Web\Onboarding\Presenters\CrmPreview;
use App\Web\Onboarding\Presenters\OnboardingShell;
use App\Web\Onboarding\Presenters\SetupChoices;
use App\Web\Workspaces\Presenters\LogoUpload;
use Filament\Facades\Filament;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class NewWorkspaceViewModel implements ProvidesInertiaProperties
{
    public function __construct(#[CurrentUser] private User $user, private OnboardingShell $shell) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $isFirstRun = ! $this->user->ownedWorkspaces()->exists();
        $home = Filament::getUserDefaultTenant($this->user);

        return [
            'shell' => $this->shell->props($this->user),
            'isFirstRun' => $isFirstRun,
            // An invited member with a workspace of somebody else has a name there already.
            'userName' => $home instanceof Workspace ? null : $this->user->name,
            'prefix' => WorkspaceUrlPrefix::get(),
            'logoRules' => LogoUpload::rules(),
            'sources' => $isFirstRun ? SetupChoices::of(OnboardingReferralSource::cases()) : [],
            'preview' => [
                ...new WorkspacePreviewViewModel($this->user, '', '')->toArray(),
                'icons' => CrmPreview::iconPaths(),
            ],
            'urls' => [
                'store' => route('filament.app.new.store'),
                'check' => route('filament.app.new.check'),
                'preview' => route('filament.app.new.preview'),
                'cancel' => $home instanceof Workspace ? Filament::getUrl($home) : null,
            ],
            'strings' => [
                ...Words::of('filament/pages/workspaces.create_workspace'),
                'logo' => LogoUpload::words(),
            ],
        ];
    }
}
