<?php

declare(strict_types=1);

namespace App\Web\Frame\Presenters;

use App\Support\IconPath;

/**
 * One page in a menu, the way every menu draws it.
 *
 * @phpstan-type Link array{label: string, icon: string, url: string, isActive: bool}
 */
final readonly class MenuLink
{
    /**
     * @return Link
     */
    public static function to(string $label, string $icon, string $url, bool $isActive): array
    {
        return ['label' => $label, 'icon' => IconPath::for($icon), 'url' => $url, 'isActive' => $isActive];
    }
}
