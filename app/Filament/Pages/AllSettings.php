<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Clusters\Settings;
use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Models\Workspace;
use App\Web\Settings\Controllers\AllSettingsController;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;

final class AllSettings extends Page
{
    protected static ?string $slug = 'settings/all';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|array $routeMiddleware = 'react.pages:'.AllSettingsController::class;

    protected string $view = 'filament.pages.all-settings';

    public static function isParentOf(object $page): bool
    {
        return ($page instanceof Page && $page::getCluster() === Settings::class)
            || in_array(HasWorkspaceSettingsNavigation::class, class_uses_recursive($page), true);
    }

    public function getTitle(): string
    {
        return __('filament/panel.user_menu.settings');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var Workspace $workspace */
        $workspace = Filament::getTenant();
        /** @var array<class-string<Page>> $settingsPages */
        $settingsPages = Settings::getClusteredComponents();

        return [
            'groups' => [
                __('filament/panel.phone.your_settings') => $this->visible($this->generateNavigationItems($settingsPages)),
                $workspace->name => $this->visible(resolve(EditWorkspace::class)->getSubNavigation()),
            ],
        ];
    }

    /**
     * @param  array<array-key, NavigationItem>  $items
     * @return list<NavigationItem>
     */
    private function visible(array $items): array
    {
        return array_values(collect($items)
            ->filter(fn (NavigationItem $item): bool => $item->isVisible())
            ->sortBy(fn (NavigationItem $item): int => $item->getSort())
            ->all());
    }
}
