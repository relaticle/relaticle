<?php

declare(strict_types=1);

namespace App\Web\Settings\ViewModels;

use App\Web\Settings\Presenters\SettingsMenu;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class AllSettingsViewModel implements ProvidesInertiaProperties
{
    public function __construct(private SettingsMenu $menu) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'groups' => fn (): array => $this->menu->groups(),
            'strings' => ['title' => __('filament/panel.user_menu.settings')],
        ];
    }
}
