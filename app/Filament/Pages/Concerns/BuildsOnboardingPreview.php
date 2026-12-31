<?php

declare(strict_types=1);

namespace App\Filament\Pages\Concerns;

use App\Models\User;
use App\Web\Onboarding\Presenters\CrmPreview;

trait BuildsOnboardingPreview
{
    /**
     * @param  array<string, string>  $stages
     * @return array{
     *     companyPlaceholder: string,
     *     workspaceName: string,
     *     workspaceAvatarUrl: string,
     *     userAvatarUrl: string,
     *     greeting: string,
     *     navigationIcons: array<string, string>,
     *     stages: list<array{name: string, color: string}>
     * }
     */
    protected function onboardingPreview(string $workspaceName, ?string $logoUrl, string $userName, array $stages): array
    {
        /** @var User $user */
        $user = auth('web')->user();

        return [
            'companyPlaceholder' => (string) __('filament/pages/workspaces.create_workspace.preview.company_placeholder'),
            'workspaceName' => $workspaceName,
            ...CrmPreview::names($user, $workspaceName, $userName, $logoUrl),
            'navigationIcons' => CrmPreview::navigationIcons(),
            'stages' => CrmPreview::stages($stages),
        ];
    }
}
