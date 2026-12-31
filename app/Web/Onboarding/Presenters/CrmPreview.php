<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Presenters;

use App\Enums\CrmEntity;
use App\Enums\PhoneTab;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Web\Home\Presenters\Greeting;
use Laravel\Pennant\Feature;

/**
 * The small drawing of the app beside the form of a new workspace.
 */
final readonly class CrmPreview
{
    /**
     * @return array{workspaceAvatarUrl: string, userAvatarUrl: string, greeting: string}
     */
    public static function names(User $user, string $workspaceName, string $userName, ?string $logoUrl = null): array
    {
        $previewUser = clone $user;
        $previewUser->name = $userName;

        return [
            'workspaceAvatarUrl' => $logoUrl ?? new Workspace(['name' => $workspaceName])->getFilamentAvatarUrl(),
            'userAvatarUrl' => $previewUser->getFilamentAvatarUrl(),
            'greeting' => Greeting::of($previewUser),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function navigationIcons(): array
    {
        return [
            'dashboard' => PhoneTab::Home->icon(),
            'people' => CrmEntity::People->icon(),
            'companies' => CrmEntity::Company->icon(),
            'opportunities' => CrmEntity::Opportunity->icon(),
            'tasks' => CrmEntity::Task->icon(),
            'notes' => CrmEntity::Note->icon(),
            ...Feature::active(EmailIntegration::class) ? ['emails' => 'lucide-mail'] : [],
        ];
    }

    /**
     * @return list<array{name: string, path: string}>
     */
    public static function iconPaths(): array
    {
        $icons = self::navigationIcons();

        return array_map(static fn (string $name, string $icon): array => ['name' => $name, 'path' => IconPath::for($icon)], array_keys($icons), $icons);
    }

    /**
     * @param  array<string, string>  $stages  the color of each stage by its name
     * @return list<array{name: string, color: string}>
     */
    public static function stages(array $stages): array
    {
        return array_map(static fn (string $name, string $color): array => ['name' => $name, 'color' => $color], array_keys($stages), $stages);
    }
}
