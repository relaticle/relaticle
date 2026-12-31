<?php

declare(strict_types=1);

namespace App\Web\Account\ViewModels;

use App\Enums\AccentColor;
use App\Support\BrandColors;
use App\Support\Words;
use App\Web\Settings\Presenters\SettingsMenu;
use Filament\Enums\ThemeMode;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

/**
 * The browser keeps the choice, so the page only brings what there is to choose from.
 */
final readonly class AppearanceViewModel implements ProvidesInertiaProperties
{
    public function __construct(private SettingsMenu $menu) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'themes' => array_column(ThemeMode::cases(), 'value'),
            'accents' => [
                ['name' => null, 'label' => __('appearance.accent.brand_default'), 'color' => BrandColors::primary()['DEFAULT']],
                ...array_map(static fn (AccentColor $accent): array => ['name' => $accent->name, 'label' => $accent->label(), 'color' => $accent->value], AccentColor::cases()),
            ],
            'strings' => Words::of('appearance'),
        ];
    }
}
