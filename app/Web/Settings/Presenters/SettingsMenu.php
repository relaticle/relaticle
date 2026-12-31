<?php

declare(strict_types=1);

namespace App\Web\Settings\Presenters;

use App\Models\Workspace;
use App\Web\Frame\Presenters\MenuLink;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Http\Request;

/**
 * The menus come from the panel while its own settings pages still draw them too, so both list the same pages.
 *
 * @phpstan-type SettingsLink array{label: string, icon: string, url: string, isActive: bool}
 */
final readonly class SettingsMenu
{
    /**
     * The pages beside the one that is open.
     *
     * @return list<SettingsLink>
     */
    public function of(Request $request): array
    {
        return $this->links((string) $request->route()?->getControllerClass());
    }

    /**
     * Every settings page the member can open.
     *
     * @return list<array{label: string, links: list<SettingsLink>}>
     */
    public function groups(Workspace $workspace): array
    {
        return [
            ['label' => __('filament/panel.phone.your_settings'), 'links' => $this->links(...Filament::getCurrentOrDefaultPanel()->getClusters())],
            ['label' => $workspace->name, 'links' => $this->links((string) Filament::getTenantProfilePage())],
        ];
    }

    /**
     * @return list<SettingsLink>
     */
    private function links(string ...$pages): array
    {
        return array_values(collect($pages)
            ->map(static fn (string $page): mixed => resolve($page))
            ->whereInstanceOf(Page::class)
            ->flatMap(static fn (Page $page): array => $page->getSubNavigation())
            ->whereInstanceOf(NavigationItem::class)
            ->filter(static fn (NavigationItem $item): bool => $item->isVisible())
            ->sortBy(static fn (NavigationItem $item): int => $item->getSort())
            ->map(MenuLink::of(...))
            ->all());
    }
}
