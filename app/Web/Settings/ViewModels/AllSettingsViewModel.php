<?php

declare(strict_types=1);

namespace App\Web\Settings\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Models\Workspace;
use App\Web\Settings\Presenters\SettingsMenu;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class AllSettingsViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'groups' => fn (): array => $this->menu->groups($this->workspace),
            'strings' => ['title' => __('filament/panel.user_menu.settings')],
        ];
    }
}
