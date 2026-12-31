<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Support\IconPath;
use App\Support\PlainText;
use Filament\Navigation\NavigationItem;

/**
 * One page in a menu of the panel, the way every React menu draws it.
 */
final readonly class MenuLink
{
    /**
     * @return array{label: string, icon: string, url: string, isActive: bool}
     */
    public static function of(NavigationItem $item): array
    {
        return [
            'label' => PlainText::of($item->getLabel()),
            'icon' => self::icon($item->getIcon()),
            'url' => (string) $item->getUrl(),
            'isActive' => $item->isActive(),
        ];
    }

    public static function icon(mixed $icon): string
    {
        return IconPath::for(is_string($icon) ? $icon : 'lucide-circle');
    }
}
