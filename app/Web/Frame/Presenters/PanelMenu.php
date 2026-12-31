<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Models\User;
use App\Support\PlainText;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;

/**
 * The menus come from the panel while Livewire pages still draw them too, so both list the same pages.
 *
 * @phpstan-type MenuRow array{name: string, label: string, icon: string, url: string, isNewTab: bool, isPost: bool}
 */
final readonly class PanelMenu
{
    /**
     * @return array{user: array{id: string, name: string, image: string}, userMenu: list<list<MenuRow>>}
     */
    public function member(User $user): array
    {
        return [
            'user' => ['id' => $user->getKey(), 'name' => $user->name, 'image' => Filament::getUserAvatarUrl($user)],
            'userMenu' => array_values(collect(Filament::getCurrentOrDefaultPanel()->getUserMenuItemGroups())
                ->map(fn (array $group): array => $this->rows($this->visible([$group])))
                ->reject(static fn (array $rows): bool => $rows === [])
                ->all()),
        ];
    }

    /**
     * @return array{before: list<MenuRow>, after: list<MenuRow>}
     */
    public function workspace(): array
    {
        [$before, $after] = $this->visible(Filament::getCurrentOrDefaultPanel()->getTenantMenuItemGroups())
            ->partition(static fn (Action $action): bool => $action->getSort() < 0);

        return ['before' => $this->rows($before), 'after' => $this->rows($after)];
    }

    /**
     * @return array<string, string>
     */
    public function memberStrings(): array
    {
        return array_map(trans()->string(...), [
            'user_menu' => 'filament-panels::layout.actions.open_user_menu.label',
            'theme' => 'filament-panels::layout.actions.theme_switcher.label',
            'light' => 'filament-panels::layout.actions.theme_switcher.light.label',
            'dark' => 'filament-panels::layout.actions.theme_switcher.dark.label',
            'system' => 'filament-panels::layout.actions.theme_switcher.system.label',
        ]);
    }

    /**
     * @param  array<int, array<string|int, Action>>  $groups
     * @return Collection<int, Action>
     */
    private function visible(array $groups): Collection
    {
        return collect($groups)
            ->collapse()
            ->filter(static fn (Action $action): bool => $action->isVisible() && filled($action->getUrl()) && $action->getName() !== 'phone_settings')
            ->sortBy(static fn (Action $action): int => $action->getSort())
            ->values();
    }

    /**
     * @param  Collection<int, Action>  $actions
     * @return list<MenuRow>
     */
    private function rows(Collection $actions): array
    {
        return array_values($actions->map(static fn (Action $action): array => [
            'name' => (string) $action->getName(),
            'label' => PlainText::of($action->getLabel()),
            'icon' => MenuLink::icon($action->getIcon()),
            'url' => (string) $action->getUrl(),
            'isNewTab' => $action->shouldOpenUrlInNewTab(),
            'isPost' => $action->shouldPostToUrl(),
        ])->all());
    }
}
